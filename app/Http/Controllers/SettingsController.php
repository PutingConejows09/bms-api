<?php

namespace App\Http\Controllers;

use App\Models\Setting;
use Exception;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Validation\Rule;
use Log;
use Storage;

class SettingsController extends Controller {

  public function store(Request $request) {
    if ($request->user()->role !== 'superadmin') {
        return response('Unauthorized.', 401);
    }

    $formFields = $request->validate([
        'key' => 'required',
        'value' => 'required|nullable',
        'fields' => 'nullable'
    ]);


    if (in_array($request->post('key'), ['PRIMARY_LOGO', 'SECONDARY_LOGO'])) {
      if ($request->hasFile('value')) {
          $setting = Setting::where('key', $request->post('key'))->first();
          if ($setting && $setting->value) {
              Storage::disk('public')->delete($setting->value);
          }
          $file = $request->file('value');
          $path = $file->store('logos', 'public');
          $formFields['value'] = $path;
      } else {
          return response()->json(['message' => 'Invalid file upload.'], 400);
      }
    }

    $setting = Setting::where('key', $request->post('key'));

    if ($setting->count() > 0) {
        $setting->update($formFields);

        $request->user()->activityLogs()->create([
          'action' => 'SettingUpdate',
          'related_id' => null,
          'description' => 'Settings ' . $formFields['key'] . ' updated to value: ' . $formFields['value'],
          'metadata' => $formFields['fields'] ?? []
        ]);

        return response()->json([
            'message' => 'Setting ' . $request->post('key') . ' successfully updated.'
        ]);
    } else {
        Setting::create($formFields);

        $request->user()->activityLogs()->create([
          'action' => 'SettingCreate',
          'related_id' => null,
          'description' => 'Settings ' . $formFields['key'] . ' created with value of: ' . $formFields['value'],
          'metadata' => $formFields['fields'] ?? []
        ]);

        return response()->json([
            'message' => 'Setting ' . $request->post('key') . ' successfully created.'
        ]);
    }
  }

  public function list(Request $request) {
    if(!in_array($request->user()->role, ['superadmin', 'groupadmin'])) {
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

      if(in_array($setting->key, ['PRIMARY_LOGO', 'SECONDARY_LOGO'])) {
        $outputAssoc[$setting->key] = $setting->value ? Storage::disk('public')->url($setting->value) : null;
      }else{
        $outputAssoc[$setting->key] = $setting->value;
      }

      if($setting->key === 'STRANGER_DETECTION') {
        if(!in_array($setting->value, ['on', 'off'])) {
          $outputAssoc[$setting->key] = $setting->value == '1' ? 'on' : 'off';
        }
      }
    }

    return response()->json($outputAssoc);
  }
}
