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

    // Update
    if($request->has('key') && !empty($request->post('key'))) {
      $formFields = $request->validate([
        'value' => 'required'
      ]);

      Setting::where('key', $request->post('key'))->update($formFields);

      return response()->json([
        'message' => 'Setting ' . $request->post('key') . ' successfully updated.'
      ]);
    }

    $formFields = $request->validate([
      'key' => ['required', Rule::unique('settings')->ignore($request->post('key'))],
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

    if($request->has('key') && !empty($request->get('key'))) {
      try {
        $setting = Setting::where('key', $request->get('key'))->get()->first();

        return response()->json($setting->value);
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
}
