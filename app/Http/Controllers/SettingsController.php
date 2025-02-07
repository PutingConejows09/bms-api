<?php

namespace App\Http\Controllers;

use App\Models\Setting;
use Exception;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Validation\Rule;

class SettingsController extends Controller {
  public function store(Request $request) {
    if($request->user()->role !== 'superadmin') {
      return response('Unauthorized.', 401);
    }

    $formFields = $request->validate([
      'key' => 'required',
      'value' => 'required|nullable',
      'fields' => 'nullable'
    ]);

    $setting = Setting::where('key', $request->post('key'));

    if($setting->count() > 0) {
      $setting->update($formFields);
      return response()->json([
        'message' => 'Setting ' . $request->post('key') . ' successfully updated.'
      ]);
    }
    else {
      Setting::create($formFields);

      return response()->json([
        'message' => 'Setting ' . $request->post('key') . ' successfully created.'
      ]);
    }
  }

  public function list(Request $request) {
    if($request->user()->role !== 'superadmin') {
      return response('Unauthorized.', 401);
    }

    if($request->has('key') && !empty($request->get('key'))) {
      try {
        $setting = Setting::where('key', $request->get('key'))->get()->first();
        return response()->json($setting);
      }
      catch(Exception $e) {
        return response()->json('Setting with key ' . $request->get('key') . ' not found!', 404);
      }
    }
    $outputAssoc = [];
    foreach(Setting::all() as $setting) {
      $outputAssoc[$setting->key] = $setting->value;
    }

    return response()->json($outputAssoc);
  }

  public function getDeviceSettings(Request $request){
    
    $authorizationHeader = $request->header('Authorization');
    $appToken = Setting::where('key', 'APP_TOKEN')->first()?->value ?? 'client-123456';
    
    if ($authorizationHeader !== "Bearer $appToken") {
        return response()->json(['message' => 'Unauthorized'], 401);
    }

    $outputAssoc = [];
    foreach(Setting::all() as $setting) {
      $outputAssoc[$setting->key] = $setting->value;
    }

    return response()->json($outputAssoc);
  }
}
