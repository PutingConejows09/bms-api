<?php

namespace App\Http\Controllers;

use App\Models\Device;
use App\Models\Employee;
use App\Models\Group;
use App\Models\Setting;
use App\Models\User;
use Carbon\Carbon;
use Exception;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;

class GroupController extends Controller {

  public function sync(Request $request)
  {

    $authorizationHeader = $request->header('Authorization');
    $appToken = Setting::where('key', 'APP_TOKEN')->first()?->value ?? 'client-123456';
    
    if ($authorizationHeader !== "Bearer $appToken") {
        return response()->json(['message' => 'Unauthorized'], 401);
    }

    $data = DB::table('groups')->whereNull('deleted_at')->get();
    return response()->json($data);
  }


  /**
   * Returns the list of users in paginated form (20)
   */
  public function list(Request $request): JsonResponse|RedirectResponse {
    $user = $request->user();
    $role = $user->role;

    if($role === 'groupadmin') {
      return redirect()->route('groups.show', $request->user()->group_id);
    }

    if($role !== 'superadmin') {
      return response()->json('Unauthorized.', 401);
    }

    $limit = 20;
    if($request->has('limit')) {
      $limit = (int) $request->input('limit');
      if($limit > 100) {
        $limit = 100;
      }
    }

    $query = Group::withTrashed();

    if($request->has('status') && !empty($request->input('status'))) {
      if(count($request->input('status')) === 1) {
        $query = match($request->input('status')[0]) {
          'active' => Group::withoutTrashed(),
          'inactive' => Group::onlyTrashed(),
          default => Group::withTrashed()
        };
      }
    }

    if($request->has('search') && !empty($request->input('search'))) {
      $query->where('name', 'like', '%' . $request->search . '%');
    }

    $query = $query->withCount('devices')->with('groupAdmin');

    $groupList = $query->paginate($limit);

    return response()->json([
      'content' => $groupList->items(),
      'meta' => [
        'current_page' => $groupList->currentPage(),
        'last_page' => $groupList->lastPage(),
        'per_page' => $groupList->perPage(),
        'from' => $groupList->firstItem(),
        'to' => $groupList->lastItem(),
        'total' => $groupList->total()
      ]
    ]);
  }

  /**
   * Create a group
   */
  public function create(Request $request): JsonResponse {
    if($request->user()->role !== 'superadmin') {
      return response()->json('Unauthorized.', 401);
    }

    $formFields = $request->validate([
      'group_id' => 'required|integer|exists:groups,id',
      'name' => 'required',
      'group_admin' => ['required', Rule::in(User::where('role', 'groupadmin')->whereNull('group_id')->get()->pluck('id')->toArray())],
      'employees' => ['required', 'array', Rule::in(User::where('role', 'employee')->whereNull('group_id')->get()->pluck('id')->toArray())],
    ]);

    $groupId = Group::create($formFields)->id;

    try {
      User::where('id', $formFields['group_admin'])->update(['group_id' => $groupId, 'role' => 'groupadmin']);

      if($request->has('employees')) {
        User::whereIn('id', $formFields['employees'])->update(['group_id' => $groupId]);
      }
    }
    catch(Exception $e) {
      return response()->json(['errors' => [$e->getMessage()]], 400);
    }

    $request->user()->activityLogs()->create([
      'action' => 'GroupCreate',
      'description' => 'Group created by ' . $request->user()->first_name . ' ' . $request->user()->last_name . ' (' . $request->user()->id . ')',
      'metadata' => [
        'details' => $formFields
      ]
    ]);
    return response()->json('Group has been successfully created');
  }

  /**
   * Delete Groups
   */
  public function deleteGroups(Request $request): JsonResponse
  {
    $request->validate(['groups' => 'array|required']);

    if($request->user()->role !== 'superadmin') {
      return response()->json('Unauthorized.', 401);
    }

    $groups = Group::with(['employees', 'groupadmin', 'devices'])->whereIn('id', $request->get('groups'))->whereNull('deleted_at')->get();
    $groupsAffected = 0;
    foreach($groups as $group) {
      Device::whereIn('id', $group->devices->pluck('id')->toArray())->update(['group_id' => null]);
      Employee::whereIn('id', $group->employees->pluck('id')->toArray())->update(['group_id' => null]);
      User::where('id', $group?->groupAdmin?->id)->update(['group_id' => null]);
      $group->update(['deleted_at' => Carbon::now()]);
      $groupsAffected++;
    }

    if($groupsAffected === 0) {
      return response()->json('No groups to delete');
    }

    $request->user()->activityLogs()->create([
      'action' => 'GroupDelete',
      'description' => 'Group deleted by ' . $request->user()->first_name . ' ' . $request->user()->last_name . ' (' . $request->user()->id . ')',
      'metadata' => [
        'groups' => $request->input('groups')
      ]
    ]);

    return response()->json(($groupsAffected > 1 ? 'Groups' : 'Group') . ' has been successfully deleted');
  }

  /**
   * Restore groups
   */
  public function restoreGroups(Request $request): JsonResponse {
    $request->validate(['groups' => 'array|required']);

    if($request->user()->role !== 'superadmin') {
      return response()->json('Unauthorized.', 401);
    }

    $groups = Group::onlyTrashed()->whereIn('id', $request->get('groups'));
    $groupsAffected = $groups->count();

    if(!$groups->restore()) {
      return response()->json([
        'errors' => 'One or more of the groups is not archived.'
      ]);
    }

    if ($groupsAffected === 0) {
      return response()->json('No groups to delete');
    }

    $request->user()->activityLogs()->create([
      'action' => 'GroupRestore',
      'description' => 'Groups restored by ' . $request->user()->first_name . ' ' . $request->user()->last_name . ' (' . $request->user()->id . ')',
      'metadata' => [
        'groups' => $request->input('groups')
      ]
    ]);

    return response()->json(($groupsAffected > 1 ? 'Groups' : 'Group') . ' has been successfully restored');
  }

  /**
   * Show group
   */
  public function show(Request $request, string $groupId): JsonResponse {
    try {
      $group = Group::with(['devices', 'groupAdmin', 'employees'])->findOrFail($groupId);
    }
    catch(Exception $e) {
      return response()->json($e->getMessage(), 500);
    }

    return response()->json($group);
  }

  /**
   * Updates a particular group.
   */
  public function update(Request $request, Group $group): JsonResponse {
    if($request->user()->role !== 'superadmin') {
      return response()->json('Unauthorized.', 401);
    }

    $groupAdmins = User::where('role', 'groupadmin')->whereNotNull('group_id');
    if(!is_null($group->groupAdmin)) {
      $groupAdmins->whereNot('id', $group->groupAdmin->id);
    }
    $groupAdmins = $groupAdmins->get()->pluck('id')->toArray();

    $formFields = $request->validate([
      'name' => 'required',
      'group_admin' => ['required', Rule::notIn($groupAdmins)]
    ]);

    if(!isset($group->groupAdmin) || $group->groupAdmin->id !== $formFields['group_admin']) {
      User::where('role', 'groupadmin')->where('group_id', $group->id)->update(['group_id' => null]);
      User::where('id', $formFields['group_admin'])->update(['role' => 'groupadmin', 'group_id' => $group->id]);
    }

    $group->update($formFields);
    $request->user()->activityLogs()->create([
      'action' => 'GroupUpdate',
      'description' => 'Group ID ' . $group->id . ' updated by ' . $request->user()->first_name . ' ' . $request->user()->last_name . ' (' . $request->user()->id . ')',
      'metadata' => [
        'details' => $formFields
      ]
    ]);

    return response()->json([
      'message' => 'Group has been successfully updated.'
    ]);
  }

  public function removeEmployee(Request $request, string $groupId): JsonResponse {
    if(in_array($request->user()->role, ['superadmin', 'groupadmin'])) {
      return response()->json('Unauthorized.', 401);
    }

    $request->validate([
      'employees' => 'required|array'
    ]);

    Employee::whereIn('id', $request->post('employees'))->where('group_id', $groupId)->update(['group_id' => null]);
    $request->user()->activityLogs()->create([
      'action' => 'GroupRemoveEmployee',
      'description' => 'Employees ' . implode(', ', $request->post('employees')) . ' removed from group ' . $groupId . ' by ' . $request->user()->first_name . ' ' . $request->user()->last_name . ' (' . $request->user()->id . ')'
    ]);

    return response()->json('Employees has been successfully removed');
  }

  public function addEmployee(Request $request, string $groupId): JsonResponse {
    if(in_array($request->user()->role, ['superadmin', 'groupadmin'])) {
      return response()->json('Unauthorized.', 401);
    }

    $request->validate([
      'employees' => 'required|array'
    ]);

    Employee::whereIn('id', $request->post('employees'))->update(['group_id' => $groupId]);
    $request->user()->activityLogs()->create([
      'action' => 'GroupAddEmployee',
      'description' => 'Employees ' . implode(', ', $request->post('employees')) . ' added to group ' . $groupId . ' by ' . $request->user()->first_name . ' ' . $request->user()->last_name . ' (' . $request->user()->id . ')'
    ]);

    return response()->json('Employees has been successfully added');
  }
}
