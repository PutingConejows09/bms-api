<?php

namespace App\Http\Controllers;

use App\Models\Setting;
use Exception;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;

class SettingsController extends Controller {
  public function retrieve(Request $request, string $settingKey): Response|JsonResponse {
    if($request->user()->role !== 'superadmin') {
      return response('Unauthorized.', 401);
    }

    try {
      $setting = Setting::findOrFail($settingKey);

      return response()->json($setting);
    }
    catch(Exception $e) {
      return response()->json('Setting with key ' . $settingKey . ' not found!', 404);
    }
  }

  public function store(Request $request) {
    if($request->user()->role !== 'superadmin') {
      return response('Unauthorized.', 401);
    }

    $formFields = $request->validate([
      'key' => 'required|unique:settings',
      'value' => 'required'
    ]);

    Setting::createOrFail($formFields);

    return response()->json([
      'message' => 'Settings successfully saved'
    ]);
  }

  public function list(Request $request) {
    if($request->user()->role !== 'superadmin') {
      return response('Unauthorized.', 401);
    }

    $outputAssoc = [];
    foreach(Setting::all() as $setting) {
      $outputAssoc[$setting->key] = $setting->value;
    }

    return response()->json($outputAssoc);
  }
}
