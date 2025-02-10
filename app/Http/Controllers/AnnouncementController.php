<?php

namespace App\Http\Controllers;

use App\Models\Announcement;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Validation\Rule;
use Log;

class AnnouncementController extends Controller {
    public function sync(Request $request) {
      $user = $request->user();
      $role = $user->role;

      Log::info("User: " . $user);

      if (!in_array($role, ['groupadmin', 'superadmin'])) {
          Log::info("Unauthorized access to sync users.");
          return response()->json([
              'message' => 'Unauthorized'
          ], 401);
      }

      $announcements = Announcement::whereHas('user', function ($query) use ($role, $user) {
          if ($role === 'groupadmin') {
              $query->where('group_id', $user->group_id);
          }
      })->where('expiration', '>=', Carbon::now())->with('user:id,email')->get();

      $announcementsWithUserEmail = $announcements->map(function ($announcement) {
          return [
              'id' => $announcement->id,
              'user_id' => $announcement->user_id,
              'title' => $announcement->title,
              'message' => $announcement->message,
              'expiration' => $announcement->expiration,
              'email' => $announcement->user->email,
          ];
      });

      return response()->json($announcementsWithUserEmail);
    }

    public function index(Request $request) {
      if(!in_array($request->user()->role, ['superadmin', 'groupadmin'])) {
        return response()->json('Unauthorized.', 401);
      }

      if($request->has('general') && $request->get('general') !== '') {
        if($request->get('general') === '1') {
          $announcements = Announcement::whereNull('user_id');
        }
        else {
          $announcements = Announcement::where('user_id', auth()->user()->id);
        }
      }
      else {
        $announcements = Announcement::where(function (Builder $query) {
          $query->where('user_id', auth()->user()->id)
            ->orWhereNull('user_id');
        });
      }

      $limit = 20;
      if ($request->has('limit')) {
        $limit = (int) $request->input('limit');
        if ($limit > 100) {
          $limit = 100;
        }
      }

      $output = $announcements->where('expiration', '>=', Carbon::now())->paginate($limit);

      return response()->json([
        'content' => $output->items(),
        'meta' => [
          'current_page' => $output->currentPage(),
          'last_page' => $output->lastPage(),
          'per_page' => $output->perPage(),
          'from' => $output->firstItem(),
          'to' => $output->lastItem(),
          'total' => $output->total(),
        ]
      ]);

      return response()->json($output);
    }

  public function store(Request $request) {
    if($request->user()->role !== 'superadmin') {
      return response()->json('Unauthorized.', 401);
    }

    $formFields = $request->validate([
      'user_id' => ['exists:users,id', 'nullable'],
      'title' => 'required',
      'message' => 'required',
      'expiration' => 'required',
    ]);

    $insertPayload = [];
    if(is_array($formFields['user_id'])) {
      foreach($formFields['user_id'] as $userId) {
        $insertPayload[] = [
          'user_id' => $userId,
          'title' => $formFields['title'],
          'message' => $formFields['message'],
          'expiration' => Carbon::parse($formFields['expiration']),
        ];
      }
    }

    if(!empty($insertPayload)) {
      Announcement::insert($insertPayload);
    }
    else {
      Announcement::create($formFields);
    }

    return response()->json(['message' => 'Announcement has been successfully created']);
  }

  public function update(Request $request, Announcement $announcement) {
    if($request->user()->role !== 'superadmin') {
      return response()->json('Unauthorized.', 401);
    }

    $formFields = $request->validate([
      'user_id' => ['required', Rule::exists('users')],
      'title' => 'required',
      'message' => 'required',
      'expiration' => 'required',
    ]);

    $announcement->update($formFields);

    return response()->json(['message' => 'Announcement has been successfully updated']);
  }
}
