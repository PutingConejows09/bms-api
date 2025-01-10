<?php

namespace App\Http\Controllers;

use App\Models\TimeEntry;
use App\Models\User;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Log;

class TimeEntryController extends Controller {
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

    $timeEntries = match($role) {
      'superadmin' => TimeEntry::paginate($limit),
      'groupadmin' => TimeEntry::with('employee')->whereHas('employee', function($query) use ($user) {
        return $query->where('group_id', $user->group_id);
      })->paginate($limit),
      default => 'unauthorized'
    };

    if($timeEntries === 'unauthorized') {
      return response()->json('Unauthorized', 401);
    }

    return response()->json([
      'content' => $timeEntries->items(),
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
    foreach ($timeEntries as $timeEntry) {
      TimeEntry::create([
        'user_id' => $timeEntry['user_id'],
        'type' => $timeEntry['type'],
        'datetime' => $timeEntry['datetime'],
        'metadata' =>$timeEntry['metadata'] === 'null' ? null : $timeEntry['metadata'],
        'is_synced' => true,
      ]);
    }

    Log::info('Time entries synced');

    return response()->json('Synced');
  }
}
