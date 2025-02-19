<?php

namespace App\Http\Controllers;

use App\Models\ActivityLog;
use App\Models\Device;
use App\Models\Setting;
use App\Models\User;
use Carbon\Carbon;
use Exception;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Log;

class DeviceController extends Controller {

  public function getAll(Request $request) {

    $authorizationHeader = $request->header('Authorization');
    $appToken = Setting::where('key', 'APP_TOKEN')->first()?->value ?? 'client-123456';

    if ($authorizationHeader !== "Bearer $appToken") {
        return response()->json(['message' => 'Unauthorized'], 401);
    }

    return response()->json(Device::all());
  }

  public function pushUpdate(Device $device){

    $device->update([
      'push_status' => 'on',
    ]);

    return response()->json([
      'status' => 'ok'
    ]);
  }

  public function pullUpdate(Device $device){

    $device->update([
      'pull_status' => 'on',
    ]);

    return response()->json([
      'status' => 'ok'
    ]);
  }

public function updatePushOrPullStatus(Request $request){

    $validated = $request->validate([
      'status' => 'required|in:push_status,pull_status',
      'value' => 'required|in:off,pending',
      'serial_no' => 'required|exists:devices,serial_no',
    ]);

    $device = Device::where('serial_no', $validated['serial_no'])->firstOrFail();

    $device->update([
      $validated['status'] => $validated['value'],
      'is_online' => true,
      'last_sync' => Carbon::now(),
      'last_activity' => Carbon::now(),
    ]);


    return response()->json([
      'status' => 'ok'
    ]);
  }

  public function sync(Request $request) {

    Log::alert('Syncing devices', ['request' => $request->all()]);

    $validated = $request->validate([
      'lat' => 'sometimes',
      'lon' => 'sometimes',
      'model' => 'required',
      'serial_no' => 'required',
      'group_id' => 'nullable',
      'is_online' => 'required',
      'last_sync' => 'required',
      'last_activity' => 'required',
      'manual_time_entry' => 'sometimes',
      'check_in' => 'sometimes',
      'check_out' => 'sometimes',
      'break_in' => 'sometimes',
      'break_out' => 'sometimes',
      'overtime_in' => 'sometimes',
      'overtime_out' => 'sometimes',
      'metadata' => 'sometimes',
      'push_status' => 'sometimes',
      'pull_status' => 'sometimes',
    ]);

    $device = Device::where('serial_no', $validated['serial_no'])->first();

    if(!$device) {
      $device = Device::create($validated);
    }else{
      $device->update($validated);
    }

    return response()->json($device);
  }

  public function list(Request $request): JsonResponse {
    if($request->user()->role !== 'superadmin') {
      return response()->json('Unauthorized.', 401);
    }

    $limit = 20;
    if($request->has('limit')) {
      $limit = (int) $request->input('limit');
      if($limit > 100) {
        $limit = 100;
      }
    }

    $devices = Device::withTrashed()->latest();

    if($request->has('status') && !empty($request->input('status'))) {
      if (count($request->input('status')) === 1) {
        $devices = match($request->input('status')[0]) {
          'active' => Device::whereNull('deleted_at'),
          'inactive' => Device::onlyTrashed(),
          default => Device::withTrashed()
        };
      }
    }

    if($request->has('groupId') && !empty($request->input('groupId'))) {
      $devices->where('group_id', $request->input('groupId'));
    }

    if($request->has('search') && !empty($request->input('search'))) {
      $devices->where('model', 'like', '%' . $request->search . '%')
        ->orWhere('group_id', 'like', '%' . $request->search . '%')
        ->orWhere('serial_no', 'like', '%' . $request->search . '%');
    }

    if($request->has('available') && !empty($request->input('available'))) {
      $request->get('available') ?
        $devices->doesntHave('group') :
        $devices->has('group');
    }

    $devices = $devices->paginate($limit);

    return response()->json([
      'content' => $devices->items(),
      'meta' => [
        'current_page' => $devices->currentPage(),
        'last_page' => $devices->lastPage(),
        'per_page' => $devices->perPage(),
        'from' => $devices->firstItem(),
        'to' => $devices->lastItem(),
        'total' => $devices->total()
      ]
    ]);
  }

  /**
   * Adds a new device
   */
  public function create(Request $request): JsonResponse {
    if($request->user()->role !== 'superadmin') {
      return response()->json('Unauthorized.', 401);
    }

    $formFields = $request->validate([
      'logo' => 'file|nullable',
      'nickname' => 'nullable',
      'group_id' => 'required|exists:groups,id',
      'model' => 'required',
      'serial_no' => 'required|unique:devices',
      'lat' => 'nullable',
      'lon' => 'nullable'
    ]);

    $devicesInGroups = Device::select('model')->where('group_id', $formFields['group_id'])->get()->groupBy('model');
    if(!isset($devicesInGroups[$formFields['model']]) && count($devicesInGroups) > 0) {
      return response()->json([
        'message' => 'Group should contain only device model: ' . array_key_first($devicesInGroups->toArray())
      ], 400);
    }

    $device = Device::create($formFields);

    if($request->hasFile('logo')) {
      $device->addMediaFromRequest('logo')->usingName($device->serial_no)->toMediaCollection();
    }

    $request->user()->activityLogs()->create([
      'action' => 'DeviceCreate',
      'related_id' => $device->id,
      'description' => 'Device successfully created with id of ' . $device->id
    ]);

    return response()->json('Device successfully created');
  }

  /**
   * Show a device
   */
  public function show(Request $request, string $deviceId): JsonResponse {
    if($request->user()->role !== 'superadmin') {
      return response()->json('Unauthorized', 401);
    }

    try {
      $device = Device::findOrFail($deviceId);
    }
    catch(Exception $e) {
      $request->user()->activityLogs()->create([
        'action' => 'DeviceNotFound',
        'related_id' => $deviceId,
        'description' => 'Device ' . $deviceId . ' was not found'
      ]);

      return response()->json('No device found with id: ' . $deviceId, 404);
    }

    return response()->json($device);
  }

  public function showBySerial(Request $request, string $serialNo): JsonResponse {
    if($request->user()->role !== 'superadmin') {
      return response()->json('Unauthorized', 401);
    }

    try {
      $device = Device::where('serial_no', $serialNo)->firstOrFail();
    }
    catch(Exception $e) {
      $request->user()->activityLogs()->create([
        'action' => 'DeviceNotFound',
        'related_id' => null,
        'description' => 'Device ' . $serialNo . ' was not found'
      ]);

      return response()->json('No device found with id: ' . $serialNo, 404);
    }

    return response()->json($device);
  }

  public function bulkUpdateSettings(Request $request){

    $formFields = $request->validate([
      'manual_time_entry' => 'nullable|boolean',
      'check_in' => 'nullable|boolean',
      'check_out' => 'nullable|boolean',
      'break_in' => 'nullable|boolean',
      'break_out' => 'nullable|boolean',
      'overtime_in' => 'nullable|boolean',
      'overtime_out' => 'nullable|boolean',
      'ids' => 'array|nullable',
      'ids.*' => 'exists:devices,id'
    ]);

    if($formFields['ids'] || empty($formFields['ids'])){
      $devices = Device::whereIn('id', $formFields['ids'])->get();
    }else{
      $devices = Device::all();
    }

    foreach($devices as $device){
      $device->update([
        'manual_time_entry' => $formFields['manual_time_entry'],
        'check_in' => $formFields['check_in'],
        'check_out' => $formFields['check_out'],
        'break_in' => $formFields['break_in'],
        'break_out' => $formFields['break_out'],
        'overtime_in' => $formFields['overtime_in'],
        'overtime_out' => $formFields['overtime_out'],
      ]);
    }

    return response()->json('Settings updated');
  }

  public function update(Request $request, string $deviceId): JsonResponse {
    if($request->user()->role !== 'superadmin') {
      return response()->json('Unauthorized.', 401);
    }

    $formFields = $request->validate([
      'group_id' => 'nullable|exists:groups,id',
      'nickname' => 'nullable',
      'model' => 'required',
      'serial_no' => ['required', Rule::unique('devices')->ignore($deviceId)],
      'logo_url' => 'nullable|url',
      'manual_time_entry' => 'nullable|boolean',
      'check_in' => 'nullable|boolean',
      'check_out' => 'nullable|boolean',
      'break_in' => 'nullable|boolean',
      'break_out' => 'nullable|boolean',
      'overtime_in' => 'nullable|boolean',
      'overtime_out' => 'nullable|boolean'
    ]);

    try {
      $device = Device::withTrashed()->where('id', $deviceId)->get()->first();
      $device->update($formFields);

      $request->user()->activityLogs()->create([
        'action' => 'DeviceUpdated',
        'related_id' => $deviceId,
        'description' => 'Device ' . $deviceId . ' was updated by ' . $request->user()->first_name . ' ' . $request->user()->last_name . ' (' . $request->user()->id . ')',
        'metadata' => $formFields
      ]);
    }
    catch(Exception $e) {
      return response()->json('No device found with id: ' . $deviceId, 404);
    }

    return response()->json('Device successfully updated');
  }


  /**
   * Delete Devices
   */
  public function deleteDevices(Request $request): JsonResponse {
    if($request->user()->role !== 'superadmin') {
      return response()->json('Unauthorized.', 401);
    }

    $request->validate(['devices' => 'array|required']);

    if($request->user()->role !== 'superadmin') {
      $request->user()->activityLogs()->create([
        'action' => 'DeviceDeleteUnauthorized',
        'description' => 'Attempted to delete devices, but was unauthorized.',
        'metadata' => [
          'devices' => $request->input('devices')
        ]
      ]);

      return response()->json('Unauthorized.', 401);
    }

    $devicesAffected = Device::whereIn('id', $request->get('devices'))->whereNull('deleted_at')->forceDelete();

    if($devicesAffected === 0) {
      return response()->json('No devices to delete');
    }

    $request->user()->activityLogs()->create([
      'action' => 'DeviceDelete',
      'description' => 'Deleted ' . $devicesAffected . ' ' . ($devicesAffected > 1 ? 'Devices' : 'Device'),
      'metadata' => [
        'devices' => $request->input('devices')
      ]
    ]);

    return response()->json(($devicesAffected > 1 ? 'Devices' : 'Device') . ' has been successfully deleted');
  }

  /**
   * Restore devices
   */
  public function restoreDevices(Request $request): JsonResponse
  {
    $request->validate(['devices' => 'array|required']);

    if ($request->user()->role !== 'superadmin') {
      return response()->json('Unauthorized.', 401);
    }

    $devices = Device::onlyTrashed()->whereIn('id', $request->get('devices'));
    $devicesAffected = $devices->count();

    if(!$devices->restore()) {
      return response()->json('An unknown error has occurred while trying to restore devices. Please try again.');
    }

    if ($devicesAffected === 0) {
      return response()->json('No devices to delete');
    }

    $devices->update(['status' => 'active']);
    $request->user()->activityLogs()->create([
      'action' => 'DeviceRestore',
      'description' => 'Restored ' . $devicesAffected . ' ' . ($devicesAffected > 1 ? 'Devices' : 'Device'),
      'metadata' => [
        'devices' => $request->input('devices')
      ]
    ]);
    return response()->json(($devicesAffected > 1 ? 'Devices' : 'Device') . ' has been successfully restored');
  }
}
