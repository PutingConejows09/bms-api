<?php

namespace App\Http\Controllers;

use App\Models\Setting;
use App\Models\TimeEntry;
use App\Models\User;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Log;

class TimeEntryController extends Controller {


  public function syncData(Request $request, $groupId): JsonResponse{

     // Check if the Authorization header contains the bearer token with value 123456
     $authorizationHeader = $request->header('Authorization');
     if ($authorizationHeader !== 'Bearer client-123456') {
         return response()->json(['message' => 'Unauthorized'], 401);
     }


    $data = TimeEntry::whereHas('employee', function($query) use ($groupId) {
      return $query->where('group_id', $groupId);
    })->get();

    return response()->json($data);
  }

  public function index(Request $request): JsonResponse
  {
    $user = $request->user();
    $role = $user->role;

    if(!in_array($role, ['groupadmin', 'superadmin'])) {
      return response()->json('Unauthorized', 401);
    }

    $limit = 20;
    if ($request->has('limit')) {
      $limit = (int)$request->input('limit');
      if ($limit > 100) {
        $limit = 100;
      }
    }

    $query = TimeEntry::query();

    if($request->has('search_type') && !empty($request->input('search_type')) && !empty($request->has('search_value'))) {
      if($request->input('search_type') === 'full_name') {
        $query->whereRaw("CONCAT(first_name, ' ', last_name, ' ', COALESCE(middle_name, '')) LIKE ?", ["%{$request->input('search_value')}%"]);
      }
      else {
        $query->whereLike($request->input('search_type'), '%' . $request->search_value . '%');
      }
    }

    if($request->has('date_start') && !empty($request->input('date_start'))) {
      $query->where('datetime', '>=', Carbon::parse($request->date_start));
    }

    if($request->has('date_end') && !empty($request->input('date_end'))) {
      $query->where('datetime', '<=', Carbon::parse($request->date_end)->endOfDay());
    }

    $timeEntries = match($role) {
      'superadmin' => $query->latest()->paginate($limit),
      'groupadmin' => $query->latest()->whereHas('employee', function($query) use ($user) {
        return $query->where('group_id', $user->group_id);
      })->paginate($limit)
    };

    return response()->json([
      'content' => $request->has('grouped') && $request->get('grouped') ? collect($timeEntries->items())->groupBy('user_id') : $timeEntries->items(),
      'meta' => [
        'current_page' => $timeEntries->currentPage(),
        'last_page' => $timeEntries->lastPage(),
        'per_page' => $timeEntries->perPage(),
        'from' => $timeEntries->firstItem(),
        'to' => $timeEntries->lastItem(),
        'total' => $timeEntries->total(),
      ]
    ]);
  }

  public function sync(Request $request): JsonResponse
  {
    $user = $request->user();
    $role = $user->role;

    if(!in_array($role, ['groupadmin', 'superadmin'])) {
      return response()->json([
        'message' => 'Unauthorized'
      ], 401);
    }

    $validated = $request->validate([
      'time_entries' => 'required|array',
    ]);


    $timeEntries = $validated['time_entries'];


    Log::info("Syncing time entries, count: " . count($timeEntries));

    $users = User::whereIn('email', collect($timeEntries)->pluck('email'))->get();

    foreach ($timeEntries as $timeEntry) {
      $snapshotRetention = (int) Setting::where('key', 'snapshot_retention')->get()->first()->value ?? [];
      if(!empty($snapshotRetention)) {
        $snapshotRetention = ['expiration_date' => Carbon::now()->addDays($snapshotRetention)];
      }

      $timeEntry = TimeEntry::create([
        'user_id' => $users->where('email', $timeEntry['email'])->first()->id,
        'type' => $timeEntry['type'],
        'datetime' => $timeEntry['datetime'],
        'metadata' =>$timeEntry['metadata'] === 'null' ? null : $timeEntry['metadata'],
        'is_synced' => true,
        'lat' => $timeEntry['lat'],
        'lon' => $timeEntry['lon'],
        ...$snapshotRetention
      ]);

      if($request->hasFile('snapshot')) {
        $timeEntries->addMediaFromRequest('snapshot')->toMediaCollection();
      }
    }

    Log::info('Time entries synced');

    return response()->json('Synced');
  }

  public function createTimeEntry(Request $request) {
    $snapshotRetention = Setting::where('key', 'SNAPSHOT_RETENTION')->get();
    if(!$snapshotRetention->isEmpty()) {
      $snapshotRetention = ['expiration_date' => Carbon::now()->addDays(intval($snapshotRetention->first()->value))];
    }

    $formFields = $request->validate([
      'user_id' => 'required',
      'type' => 'required',
      'datetime' => 'required',
      'metadata' => 'required',
      'is_synced' => 'required|boolean',
      'lat' => 'nullable',
      'lon' => 'nullable',
    ]);

    $formFields['expiration_date'] = $snapshotRetention;
    $timeEntry = TimeEntry::create($formFields);
    if($request->hasFile('snapshot')) {
      $timeEntry->addMediaFromRequest('snapshot')->toMediaCollection();
    }
  }
}
