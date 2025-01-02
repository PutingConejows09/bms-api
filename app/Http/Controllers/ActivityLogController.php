<?php

namespace App\Http\Controllers;

use App\Models\ActivityLog;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class ActivityLogController extends Controller {
  public function index(Request $request): JsonResponse {
    $role = $request->user()->role;
    if($role !== 'superadmin') {
      return response()->json('Unauthorized', 401);
    }

    $limit = 20;
    if($request->has('limit')) {
      $limit = (int) $request->input('limit');
      if($limit > 100) {
        $limit = 100;
      }
    }

    $logs = ActivityLog::orderBy('created_at', 'desc')->paginate($limit);

    if($request->has('search') && !empty($request->get('search'))) {
      $logs = ActivityLog::whereAny([
        'description',
        'action',
        'user_id',
        'related_id'
      ], 'like', '%' . $request->get('search') . '%')->orderBy('created_at', 'desc')->paginate($limit);
    }

    return response()->json([
      'content' => $logs->items(),
      'meta' => [
        'current_page' => $logs->currentPage(),
        'last_page' => $logs->lastPage(),
        'per_page' => $logs->perPage(),
        'from' => $logs->firstItem(),
        'to' => $logs->lastItem(),
        'total' => $logs->total(),
      ]
    ]);
  }
}
