<?php

namespace App\Http\Controllers;

use App\Models\Announcement;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;

class AnnouncementController extends Controller
{
  public function index() {
    $announcements = Announcement::where('user_id', auth()->user()->id)->whereLt('expiration', Carbon::now());

    return response()->json($announcements->get());
  }
}
