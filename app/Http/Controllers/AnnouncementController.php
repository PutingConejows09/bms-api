<?php

namespace App\Http\Controllers;

use App\Models\Announcement;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Validation\Rule;

class AnnouncementController extends Controller
{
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
