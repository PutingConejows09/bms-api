<?php

namespace App\Http\Controllers;

use App\Models\Announcement;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Validation\Rule;
use Log;

class AnnouncementController extends Controller
{

  public function sync(Request $request)
  {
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

  public function index() {
    $announcements = Announcement::where('user_id', auth()->user()->id)->where('expiration', '>=', Carbon::now());

    return response()->json($announcements->get());
  }

  public function store(Request $request) {
    $formFields = $request->validate([
      'user_id' => ['required', 'exists:users,id'],
      'title' => 'required',
      'message' => 'required',
      'expiration' => 'required',
    ]);

    Announcement::create($formFields);

    return response()->json(['message' => 'Announcement has been successfully created']);
  }

  public function update(Request $request, Announcement $announcement) {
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
