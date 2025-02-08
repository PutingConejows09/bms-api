<?php

namespace App\Http\Controllers;

use App\Http\Resources\TimeEntryResource;
use App\Models\Device;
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

    $authorizationHeader = $request->header('Authorization');
    $appToken = Setting::where('key', 'APP_TOKEN')->first()?->value ?? 'client-123456';
    
    if ($authorizationHeader !== "Bearer $appToken") {
        return response()->json(['message' => 'Unauthorized'], 401);
    }


    $data = TimeEntry::with('device')->whereHas('employee', function($query) use ($groupId) {
      return $query->where('group_id', $groupId);
    })->get();

    return response()->json(TimeEntryResource::collection($data));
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
      Log::info($request->all());
      
      $user = $request->user();
      $role = $user->role;
  
      if (!in_array($role, ['groupadmin', 'superadmin'])) {
          return response()->json([
              'message' => 'Unauthorized'
          ], 401);
      }
  
      $validated = $request->validate([
          'time_entries' => 'required',
          'snapshots' => 'required'
      ]);
  
      $validated['time_entries'] = json_decode($validated['time_entries'], true);
      $timeEntries = $validated['time_entries'];
  
      Log::info("Syncing time entries, count: " . count($timeEntries));
  
      $users = User::whereIn('email', collect($timeEntries)->pluck('email'))->get();
  
      $snapshots = $request->file('snapshots');
      $snapshotPaths = [];
  
      foreach ($snapshots as $snapshot) {
          $path = $snapshot->store('snapshots', 'public');
          $snapshotPaths[$snapshot->getClientOriginalName()] = $path;
      }
<<<<<<< Updated upstream

      $snapshotRetention = (int) Setting::where('key', 'SNAPSHOT_RETENTION')->get()->first()?->value ?? [];
      if(!empty($snapshotRetention)) {
        $snapshotRetention = ['expiration_date' => Carbon::now()->addMinutes($snapshotRetention)];
      }else{
        $snapshotRetention = [];
      }
=======
>>>>>>> Stashed changes
  
      foreach ($timeEntries as $timeEntry) {
          $snapshotPath = isset($timeEntry['snapshot']) && isset($snapshotPaths[$timeEntry['snapshot']]) ? $snapshotPaths[$timeEntry['snapshot']] : null;
  
<<<<<<< Updated upstream
          Log::info($snapshotRetention);
          TimeEntry::create(array_merge([
            'user_id' => $users->where('email', $timeEntry['email'])->first()->id,
            'type' => isset($timeEntry['type']) ? $timeEntry['type'] : '',
            'datetime' => $timeEntry['datetime'],
            'is_synced' => true,
            'lat' => $timeEntry['lat'],
            'lon' => $timeEntry['lon'],
            'snapshot_path' => $snapshotPath,
            'device_id' => Device::where('serial_no', $timeEntry['serial_no'])->first()->id
        ], $snapshotRetention));
=======
          TimeEntry::create([
              'user_id' => $users->where('email', $timeEntry['email'])->first()->id,
              'type' => isset($timeEntry['type']) ? $timeEntry['type'] : '',
              'datetime' => $timeEntry['datetime'],
              'is_synced' => true,
              'lat' => $timeEntry['lat'],
              'lon' => $timeEntry['lon'],
              'snapshot_path' => $snapshotPath
          ]);
>>>>>>> Stashed changes
      }
  
      Log::info('Time entries synced');
  
      return response()->json('Synced');
  }
  
<<<<<<< Updated upstream
  
=======
>>>>>>> Stashed changes
}
