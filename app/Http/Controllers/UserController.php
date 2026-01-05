<?php

namespace App\Http\Controllers;

use App\Http\Resources\UserResource;
use App\Models\Biometric;
use App\Models\Employee;
use App\Models\Setting;
use App\Models\User;
use App\Rules\UniqueWithinTransaction;
use Carbon\Carbon;
use Exception;
use Hash;
use Illuminate\Database\Query\Builder;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Rules\File;
use Password;
use Throwable;
use function Sodium\add;

class UserController extends Controller
{

  public function mergeUser(Request $request): JsonResponse
  {
    $request->validate([
      'id' => 'required|exists:users',
      'merge_to' => 'required|exists:users,id'
    ]);

    $user = Employee::findOrFail($request->id);
    $mergeTo = Employee::findOrFail($request->merge_to);

    // transfer all time entries
    $user->timeEntries()->update([
      'user_id' => $mergeTo->id
    ]);

    // transfer all biometrics
    $user->biometrics()->update([
      'user_id' => $mergeTo->id
    ]);

    // delete the user
    $user->delete();

    return response()->json([
      'message' => 'User has been successfully merged.'
    ]);
  }


  /**
   * Returns the list of users in paginated form (20)
   */
  public function users(Request $request): JsonResponse
  {
    $user = $request->user();
    $role = $user->role;
    $groupId = $user->group_id ?? null;

    $limit = 20;
    if ($request->has('limit')) {
      $limit = (int) $request->input('limit');
    }

    $query = User::whereNot('id', $request->user()->id);

    if ($request->has('search_type') && !empty($request->input('search_type')) && !empty($request->has('search_value'))) {
      if ($request->input('search_type') === 'full_name') {
        $query->whereRaw("CONCAT(first_name, ' ', last_name, ' ', COALESCE(middle_name, '')) LIKE ?", ["%{$request->input('search_value')}%"]);
      } else {
        $query->whereLike($request->input('search_type'), '%' . $request->search_value . '%');
      }
    }

    if ($request->user()->role === 'superadmin') {
      if ($request->has('roles') && !empty($request->input('roles'))) {
        $query->whereIn('role', $request->input('roles'));
      }
    }

    if ($request->has('status') && !empty($request->input('status')) && $request->status !== 'conflict') {
      $query->whereIn('status', $request->input('status'));
    } else if ($request->has('status') && !empty($request->input('status')) && $request->status === 'conflict') {
      $query->where('email', 'like', '%+conflict@%');
    }

    if ($request->has('available') && $request->input('available') !== '') {
      $request->get('available') ?
        $query->whereNull('group_id') :
        $query->whereNotNull('group_id');
    }

    $userList = match ($role) {
      'superadmin' => $query,
      'groupadmin' => $query->where(function ($q) use ($groupId) {
        return $q->where('group_id', $groupId)->orWhereNull('group_id');
      })->where('role', 'employee'),
      default => $user
    };

    if ($request->has('selectall') && $request->input('selectall') !== '') {
      return response()->json(['content' => $userList->orderByDesc('id')->limit(5000)->get()]);
    }

    $userList = $userList->orderByDesc('id')->paginate($limit);

    return response()->json([
      'content' => $userList->items(),
      'meta' => [
        'current_page' => $userList->currentPage(),
        'last_page' => $userList->lastPage(),
        'per_page' => $userList->perPage(),
        'from' => $userList->firstItem(),
        'to' => $userList->lastItem(),
        'total' => $userList->total(),
      ]
    ]);
  }


  public function syncLogin(Request $request)
  {

    $authorizationHeader = $request->header('Authorization');
    $appToken = Setting::where('key', 'APP_TOKEN')->first()?->value ?? 'client-123456';

    if ($authorizationHeader !== "Bearer $appToken") {
      return response()->json(['message' => 'Unauthorized'], 401);
    }


    // return all superadmin and groupadmin users
    $users = User::with('biometrics.fingerprints')->where('status', 'active')->latest()->get();

    return response()->json(UserResource::collection($users));
  }

  /**
   * Import users
   */
  public function import(Request $request)
  {
    if (!in_array($request->user()->role, ['superadmin', 'groupadmin'])) {
      return response()->json('Unauthorized', 401);
    }

    $request->validate(['file' => ['required', 'mimetypes:text/csv,text/plain,application/csv,text/comma-separated-values,text/anytext,application/octet-stream,application/txt', 'max:12288']]);

    $fileContents = file($request->file('file')->getPathname());
    $permissionDeniedCount = 0;
    $insertPayload = [];
    $consolidatedErrors = [];

    // Skip header row
    array_shift($fileContents);

    $existingEmailPhones = collect();
    $affected = 0;

    try {
      DB::beginTransaction();

      foreach ($fileContents as $key => $line) {
        $row = str_getcsv($line);
        $rowNumber = $key + 1;

        if (empty(array_filter($row))) {
          continue;
        }

        if (count($row) !== 16) {
          $message = 'Invalid number of columns. Expected 16, got ' . count($row);
          if (!isset($consolidatedErrors[$message])) {
            $consolidatedErrors[$message] = [];
          }
          $consolidatedErrors[$message][] = $rowNumber;
          continue;
        }

        // Skip if this is the test.
        if ($row[0] === 'sample@bms.com') {
          continue;
        }

        $affected++;

        // Create data array matching registration format
        $rowData = [
          'email' => $row[0],
          'password' => $row[1],
          'first_name' => $row[2],
          'middle_name' => $row[3],
          'last_name' => $row[4],
          'phone_number' => '63' . $row[5],
          'birth_date' => $row[6],
          'gender' => $row[7],
          'emergency_contact_name' => $row[8],
          'emergency_contact_no' => '63' . $row[9],
          'address1' => $row[10],
          'address2' => $row[11],
          'barangay' => $row[12],
          'municipality' => $row[13],
          'zip_code' => $row[14],
          'province' => $row[15]
        ];

        // Validate using Laravel's validator
        $validator = Validator::make($rowData, [
          'group_id' => 'nullable',
          'first_name' => 'required',
          'last_name' => 'required',
          'middle_name' => 'nullable',
          'email' => ['email', 'required', new UniqueWithinTransaction('users', 'email')],
          'phone_number' => ['required', 'numeric', 'min_digits:10', 'max_digits:15', 'different:emergency_contact_no', new UniqueWithinTransaction('users', 'phone_number')],
          'birth_date' => 'required|date',
          'gender' => 'required',
          'emergency_contact_name' => 'required',
          'emergency_contact_no' => ['required', 'numeric', 'min_digits:10', 'max_digits:15', 'different:phone_number'],
          'address1' => 'required',
          'address2' => 'nullable',
          'barangay' => 'required',
          'municipality' => 'required',
          'zip_code' => 'required',
          'province' => 'required',
          'password' => 'required'
        ]);

        $validator->after(function ($validator) use ($existingEmailPhones, $rowData) {
          if ($existingEmailPhones->where('email', $rowData['email'])->count() > 0 && !$validator->errors()->has('email')) {
            $validator->errors()->add('email', 'The email has already been taken.');
          }

          if ($existingEmailPhones->where('phone_number', $rowData['phone_number'])->count() > 0 && !$validator->errors()->has('phone_number')) {
            $validator->errors()->add('phone_number', 'The phone number has already been taken.');
          }
        });

        if ($validator->fails()) {
          $existingEmailPhones->add([
            'row_number' => $rowNumber,
            'email' => $rowData['email'],
            'phone_number' => $rowData['phone_number']
          ]);

          $validationErrors = $validator->errors()->toArray();
          foreach ($validationErrors as $field => $messages) {
            foreach ($messages as $message) {
              $errorKey = $field . ': ' . $message;
              if (!isset($consolidatedErrors[$errorKey])) {
                $consolidatedErrors[$errorKey] = [];
              }
              $consolidatedErrors[$errorKey][] = $rowNumber;
            }
          }
          continue;
        }

        $existingEmailPhones->add([
          'row_number' => $rowNumber,
          'email' => $rowData['email'],
          'phone_number' => $rowData['phone_number']
        ]);

        $rowData['role'] = 'employee';
        $rowData['phone_number'] = '+' . $rowData['phone_number'];
        $rowData['emergency_contact_no'] = '+' . $rowData['emergency_contact_no'];
        $rowData['birth_date'] = Carbon::parse($rowData['birth_date']);
        $rowData['created_by'] = $request->user()->id;

        if ($request->user()->role === 'groupadmin' && !is_null($request->user()->group_id)) {
          $rowData['group_id'] = $request->user()->group_id;
        }

        User::create($rowData);

        $insertPayload[] = $rowData;
      }

      // If there are any validation errors, return them
      if (!empty($consolidatedErrors)) {
        $formattedErrors = [];
        foreach ($consolidatedErrors as $message => $rows) {
          $formattedErrors[] = [
            'message' => $message,
            'rows' => $rows
          ];
        }

        DB::rollBack();

        return response()->json([
          'message' => 'Validation errors found in CSV file',
          'errors' => $formattedErrors,
          'permission_denied_count' => $permissionDeniedCount
        ], 422);
      }

      // If no valid rows to insert
      if (empty($insertPayload)) {
        DB::rollBack();

        return response()->json(
          'No valid users to import.' .
            ($permissionDeniedCount > 0 ? ' Ignored ' . $permissionDeniedCount . ' users due to role restriction.' : ''),
          422
        );
      }
    } catch (Throwable $e) {
      return response()->json(['message' => $e->getMessage()], 400);
    }

    try {
      DB::commit();
      $request->user()->activityLogs()->create([
        'action' => 'ImportUsers',
        'description' => $affected . ' employees imported by ' . $request->user()->first_name . ' ' . $request->user()->last_name . ' (' . $request->user()->id . ')',
        'metadata' => [
          'users' => $insertPayload
        ]
      ]);

      return response()->json([
        'message' => 'Imported ' . $affected . ' users!' .
          ($permissionDeniedCount > 0 ? ' Ignored ' . $permissionDeniedCount . ' users due to role restriction.' : ''),
        'affected' => $affected,
        'total_rows' => $affected
      ]);
    } catch (Exception $e) {
      return response()->json(['message' => $e->getMessage()], 400);
    } catch (Throwable $e) {
      return response()->json(['message' => $e->getMessage()], 400);
    }
  }

  /**
   * Returns the users count per role
   */
  public function usersCount(Request $request): JsonResponse
  {
    if (!in_array($request->user()->role, ['superadmin', 'groupadmin'])) {
      return response()->json('Unauthorized', 401);
    }

    $statusCounts = DB::table('users')
      ->select('status', DB::raw('COUNT(*) as count'))
      ->whereNot('id', $request->user()->id)
      ->whereNull('deleted_at');

    if ($request->has('search_type') && !empty($request->input('search_type')) && !empty($request->has('search_value'))) {
      if ($request->input('search_type') === 'full_name') {
        $statusCounts->whereRaw("CONCAT(first_name, ' ', last_name, ' ', COALESCE(middle_name, '')) LIKE ?", ["%{$request->input('search_value')}%"]);
      } else {
        $statusCounts->whereLike($request->input('search_type'), '%' . $request->search_value . '%');
      }
    }

    if ($request->user()->role === 'superadmin') {
      if ($request->has('roles') && !empty($request->input('roles'))) {
        $statusCounts->whereIn('role', $request->input('roles'));
      }
    }

    if ($request->has('status') && !empty($request->input('status'))) {
      $statusCounts->whereIn('status', $request->input('status'));
    }

    if (($request->has('available') && $request->get('available') !== '')) {
      $request->get('available') ?
        $statusCounts->whereNull('group_id') :
        $statusCounts->whereNotNull('group_id');
    }

    if ($request->user()->role === 'superadmin') {
      $statusCounts = match ($request->get('page')) {
        'employee' => $statusCounts->where('role', 'employee'),
        default => $statusCounts->whereNot('role', 'employee')
      };
    } else {
      $statusCounts = $statusCounts->where(function (Builder $query) use ($request) {
        $query->where('group_id', $request->user()->group_id)
          ->orWhereNull('group_id');
      })->where('role', 'employee');
    }

    $statusCounts = $statusCounts->groupBy('status')->get();
    $response = [];
    foreach ($statusCounts as $statusCount) {
      $response[$statusCount->status] = $statusCount->count;
    }

    return response()->json($response);
  }

  /**
   * Returns the current user object.
   */
  public function profile(Request $request): JsonResponse
  {
    return response()->json($request->user());
  }

  /**
   * Shows a specific user given a user id
   */
  public function show(string $userId): JsonResponse
  {
    try {
      $user = User::where('id', $userId)->get()->first();
      if ($user->exists) {
        if ($user->role === 'employee') {
          $user = Employee::where('id', $userId)->get()->first();

          $timeEntriesByDate = $user->timeEntries->groupBy(function ($timeEntry) {
            return Carbon::parse($timeEntry->datetime)->format('Y-m-d');
          });
          $user = json_decode($user->toJson(), true);
          $user['time_entries'] = $timeEntriesByDate;

          return response()->json($user);
        }

        return response()->json($user);
      }
    } catch (Exception $e) {
      return response()->json(['errors' => 'User not found.'], 404);
    }

    return response()->json(['errors' => 'An unknown error has occurred. Please try again.'], 500);
  }

  /**
   * Archive Users
   */
  public function archiveUsers(Request $request): JsonResponse
  {
    $request->validate(['users' => 'array|required']);

    if ($request->user()->role !== 'superadmin') {
      return response()->json('Unauthorized.', 401);
    }

    $superDuperAdminInDelete = in_array(1, $request->get('users'));
    $groupAdminsWithGroup = array_intersect($request->get('users'), User::where('role', 'groupadmin')->whereNotNull('group_id')->get()->pluck('id')->toArray());

    if (count($groupAdminsWithGroup) > 0) {
      return response()->json(['errors' => 'Unable to delete assigned users'], 422);
    }

    $usersAffected = User::whereIn('id', $request->get('users'))->whereNotIn('id', [1, ...$groupAdminsWithGroup])->whereNull('deleted_at')->update([
      'status' => 'inactive',
      'group_id' => null
    ]);

    Biometric::whereIn('user_id', $request->get('users'))->delete();

    $message = [];
    if ($superDuperAdminInDelete) {
      $message[] = 'User ID 1 is immune to archiving / deletion.';
    }

    if (count($groupAdminsWithGroup) > 0) {
      $message[] = 'Group admins with groups CANNOT be archived, found ' . count($groupAdminsWithGroup);
    }

    $message = implode(' ', $message);

    $request->user()->activityLogs()->create([
      'action' => 'UserDelete',
      'description' => 'Users ' . implode(', ', $request->get('users')) . ' archived by ' . $request->user()->first_name . ' ' . $request->user()->last_name . ' (' . $request->user()->id . ')',
      'metadata' => [
        'users' => $request->get('users'),
        'messages' => $message
      ]
    ]);

    if ($usersAffected === 0) {
      return response()->json(['errors' => 'Unable to archive assigned users'], 422);
    }

    return response()->json(($usersAffected > 1 ? 'Users' : 'User') . ' has been successfully archive. ');
  }

  /**
   * Delete Users
   */
  public function deleteUsers(Request $request): JsonResponse
  {
    $request->validate(['users' => 'array|required']);

    if ($request->user()->role !== 'superadmin') {
      return response()->json('Unauthorized.', 401);
    }

    $superDuperAdminInDelete = in_array(1, $request->get('users'));
    $groupAdminsWithGroup = array_intersect($request->get('users'), User::where('role', 'groupadmin')->whereNotNull('group_id')->get()->pluck('id')->toArray());

    if (count($groupAdminsWithGroup) > 0) {
      return response()->json(['errors' => 'Unable to delete assigned users'], 422);
    }

    $usersAffected = User::whereIn('id', $request->get('users'))->whereNotIn('id', [1, ...$groupAdminsWithGroup])->whereNull('deleted_at')->update([
      'status' => 'inactive',
      'deleted_at' => Carbon::now()
    ]);

    Biometric::whereIn('user_id', $request->get('users'))->delete();

    $message = [];
    if ($superDuperAdminInDelete) {
      $message[] = 'User ID 1 is immune to deletion.';
    }

    if (count($groupAdminsWithGroup) > 0) {
      $message[] = 'Group admins with groups CANNOT be deleted, found ' . count($groupAdminsWithGroup);
    }

    $message = implode(' ', $message);

    $request->user()->activityLogs()->create([
      'action' => 'UserDelete',
      'description' => 'Users ' . implode(', ', $request->get('users')) . ' deleted by ' . $request->user()->first_name . ' ' . $request->user()->last_name . ' (' . $request->user()->id . ')',
      'metadata' => [
        'users' => $request->get('users'),
        'messages' => $message
      ]
    ]);

    if ($usersAffected === 0) {
      return response()->json(['errors' => 'Unable to delete assigned users'], 422);
    }

    return response()->json(($usersAffected > 1 ? 'Users' : 'User') . ' has been successfully deleted. ');
  }

  /**
   * Restore users
   */
  public function restoreUsers(Request $request): JsonResponse
  {
    $request->validate(['users' => 'array|required']);

    if ($request->user()->role !== 'superadmin') {
      return response()->json('Unauthorized.', 401);
    }

    $users = User::whereIn('id', $request->get('users'));
    $usersAffected = $users->count();
    $users->update(['status' => 'active']);

    if ($usersAffected === 0) {
      return response()->json('No users to archive');
    }

    $request->user()->activityLogs()->create([
      'action' => 'UserRestore',
      'description' => 'Users ' . implode(', ', $request->get('users')) . ' restored by ' . $request->user()->first_name . ' ' . $request->user()->last_name . ' (' . $request->user()->id . ')',
      'metadata' => [
        'users' => $request->get('users')
      ]
    ]);

    return response()->json(($usersAffected > 1 ? 'Users' : 'User') . ' has been successfully restored');
  }

  /**
   * FIXED: Sync users from Android devices
   * 
   * Changes from original:
   * 1. Accept 'users' as string instead of array (matches TimeEntryController pattern)
   * 2. Decode JSON string to array using json_decode()
   * 3. Validate each user individually after decoding
   * 4. Added face image file upload handling
   * 5. Store face_image_url in biometrics table for cross-device recognition
   */
  public function sync(Request $request): JsonResponse
  {
    Log::info('User sync request received');

    $user = $request->user();
    $role = $user->role;

    if (!in_array($role, ['groupadmin', 'superadmin'])) {
      return response()->json([
        'message' => 'Unauthorized'
      ], 401);
    }

    // ✅ FIX #1: Accept as string (like TimeEntryController), not array
    $validated = $request->validate([
      'users' => 'required',
      'face_images' => 'nullable'  // Face image files
    ]);

    // ✅ FIX #2: Decode JSON string to array
    $validated['users'] = json_decode($validated['users'], true);

    // ✅ FIX #3: Validate that decode was successful
    if (!is_array($validated['users'])) {
      return response()->json([
        'message' => 'Invalid users data format. Expected JSON array.'
      ], 422);
    }

    Log::info("Syncing users, count: " . count($validated['users']));

    // ✅ FIX #4: Validate each user in the decoded array
    foreach ($validated['users'] as $index => $userData) {
      $validator = Validator::make($userData, [
        'group_id' => 'required',
        'role' => 'required',
        'first_name' => 'required',
        'last_name' => 'required',
        'middle_name' => 'nullable',
        'email' => ['email', 'required'],
        'phone_number' => ['required'],
        'birth_date' => 'required|date',
        'gender' => 'required',
        'emergency_contact_name' => 'required',
        'emergency_contact_no' => 'required',
        'address1' => 'required',
        'address2' => 'nullable',
        'barangay' => 'required',
        'municipality' => 'required',
        'zip_code' => 'required',
        'source' => 'required',
        'province' => 'required',
        'biometrics' => 'array',
        'status' => 'required',
        'deleted_by' => 'nullable'
      ]);

      if ($validator->fails()) {
        return response()->json([
          'message' => "Validation failed for user at index {$index}",
          'errors' => $validator->errors()
        ], 422);
      }
    }

    // ✅ FIX #5: Handle face image uploads (critical for cross-device recognition)
    $faceImages = $request->file('face_images', []);
    $faceImagePaths = [];

    foreach ($faceImages as $key => $faceImage) {
      // Store in public/face_images directory
      $path = $faceImage->store('face_images', 'public');
      $faceImagePaths[$key] = $path;
      Log::info("Face image uploaded: {$key} -> {$path}");
    }

    DB::beginTransaction();

    try {
      foreach ($validated['users'] as $userData) {
        // check if email exists in the database
        $userExists = User::where('email', $userData['email'])->first();

        if ($userExists && $userData['source'] === 'existing') {
          $userExists->update(array_merge($userData, [
            'is_synced' => 1,
            'role' => $userExists->role,
            'group_id' => $userData['group_id'] == '0' ? null : $userData['group_id']
          ]));
        } else {
          $newUser = new User();
          if ($userExists) {
            $emailParts = explode('@', $userData['email']);
            $userData['email'] = $emailParts[0] . '+conflict@' . $emailParts[1];
          }

          // Check if phone number already exists
          $phoneExists = User::where('phone_number', $userData['phone_number'])->first();
          if ($phoneExists) {
            $userData['phone_number'] = $userData['phone_number'] . '+conflict' . rand(1000, 9999);
          }

          // Check if emergency contact number already exists
          $emergencyContactExists = User::where('emergency_contact_no', $userData['emergency_contact_no'])->first();
          if ($emergencyContactExists) {
            $userData['emergency_contact_no'] = $userData['emergency_contact_no'] . '+conflict' . rand(1000, 9999);
          }

          $userExists = $newUser->create(array_merge($userData, [
            'password' => bcrypt('the greatest password ever of bms'),
            'is_synced' => 1,
            'group_id' => $userData['group_id'] == '0' ? null : $userData['group_id']
          ]));
        }

        if (isset($userData['deleted_at'])) {
          $deletedByUser = User::where('email', $userData['deleted_by'])->first();
          DB::table('users')->where('email', $userData['email'])->update(['deleted_at' => $userData['deleted_at'], 'updated_by' => $deletedByUser->id]);
        }

        $biometrics = collect($userData['biometrics']);
        $userBiometrics = $userExists->biometrics;

        // Delete biometrics that are not present in the new biometrics collection
        $userBiometrics->whereNotIn('type', $biometrics->pluck('type'))->each(function ($biometric) {
          if ($biometric->type === 'fingerprint') {
            $biometric->fingerprints()->delete();
          }
          $biometric->delete();
        });

        $biometrics->where('is_synced', 0)->each(function ($biometric) use ($userExists, $userBiometrics, $faceImagePaths) {
          $biometric['is_synced'] = 1;
          $biometric['user_id'] = $userExists->id;

          // ✅ CRITICAL: Handle face image URL for cross-device recognition
          if ($biometric['type'] === 'face' && isset($biometric['face_image_key'])) {
            $faceImageKey = $biometric['face_image_key'];
            
            if (isset($faceImagePaths[$faceImageKey])) {
              // Generate public URL for the uploaded face image
              $biometric['face_image_url'] = asset('storage/' . $faceImagePaths[$faceImageKey]);
              Log::info("Face image URL set: {$biometric['face_image_url']}");
            }
          }

          $existingBiometric = $userBiometrics->firstWhere('type', $biometric['type']);
          if ($existingBiometric) {
            // Update existing biometric
            $existingBiometric->update($biometric);
          } else {
            // Create new biometric
            $existingBiometric = $userExists->biometrics()->create($biometric);
          }

          if ($existingBiometric->type === 'fingerprint') {
            $existingBiometric->fingerprints()->delete();
            foreach ($biometric['fingerprints'] as $fingerprint) {
              if (isset($fingerprint['key']) && $fingerprint['key']) {
                $existingBiometric->fingerprints()->create($fingerprint);
              }
            }
          }
        });
      }
      DB::commit();
      Log::info('User sync completed successfully');
    } catch (Exception $e) {
      DB::rollBack();
      Log::error("Error syncing users: " . $e->getMessage());
      return response()->json([
        'message' => $e->getMessage()
      ], 400);
    }

    return response()->json('Users have been successfully synced.');
  }

  public function updatePassword(Request $request, User $user): JsonResponse
  {
    $passwordRule = [
      'new_password' => 'required|min:8|confirmed',
      'password' => 'required_with:new_password'
    ];

    if ($request->user()->role === 'superadmin' && $user->id !== $request->user()->id) {
      unset($passwordRule['password']);
    }

    $formFields = $request->validate($passwordRule);

    if (isset($passwordRule['password']) && !Hash::check($formFields['password'], $user->password)) {
      return response()->json([
        'message' => 'The password is incorrect.',
        'errors' => [
          'password' => [
            'The password is incorrect.'
          ]
        ]
      ], 422);
    }

    $user->update([
      'password' => $formFields['new_password']
    ]);

    return response()->json([
      'message' => 'User password has been updated.'
    ]);
  }

  /**
   * Updates a particular user.
   */
  public function update(Request $request, User $user): JsonResponse
  {
    $extraRules = [];

    if ($request->user()->role === 'superadmin') {
      $extraRules = ['role' => 'nullable|in:superadmin,groupadmin,employee'];
    }

    $formFields = $request->validate(array_merge($extraRules, [
      'group_id' => 'nullable',
      'first_name' => 'required',
      'last_name' => 'required',
      'middle_name' => 'nullable',
      'email' => ['email', 'required', Rule::unique('users')->ignore($user)],
      'phone_number' => ['numeric', 'required', Rule::unique('users')->ignore($user)],
      'birth_date' => 'required',
      'gender' => 'required',
      'emergency_contact_name' => 'required',
      'emergency_contact_no' => 'required',
      'address1' => 'required',
      'address2' => 'nullable',
      'barangay' => 'required',
      'municipality' => 'required',
      'zip_code' => 'required',
      'province' => 'required'
    ]));

    $user->update($formFields);

    $request->user()->activityLogs()->create([
      'action' => 'UserUpdate',
      'description' => 'User ' . $user->id . ' updated by ' . $request->user()->first_name . ' ' . $request->user()->last_name . ' (' . $request->user()->id . ')',
      'metadata' => [
        'old' => $user,
        'details' => $formFields
      ]
    ]);

    return response()->json([
      'message' => 'User has been successfully updated.'
    ]);
  }
}