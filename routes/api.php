<?php

use App\Http\Controllers\ActivityLogController;
use App\Http\Controllers\AnnouncementController;
use App\Http\Controllers\AuthController;
use App\Http\Controllers\DeviceController;
use App\Http\Controllers\GroupController;
use App\Http\Controllers\SettingsController;
use App\Http\Controllers\TimeEntryController;
use App\Http\Controllers\UserController;
use App\Models\Announcement;
use App\Models\Device;
use App\Models\Employee;
use App\Models\Group;
use App\Models\Setting;
use App\Models\User;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Route;

Route::get('/health', function(Request $request) {
  return response()->json([
    'status' => 'ok'
  ]);
});


Route::post("refresh-token", [AuthController::class, 'refreshToken'])->name('auth.refreshToken');

Route::post('/login', [AuthController::class, 'login'])->name('auth.login');
Route::post('/forgot-password', [AuthController::class, 'forgotPassword'])->name('auth.forgot-password');
Route::post('/reset-password', [AuthController::class, 'resetPasswordSave'])->name('password.reset');

Route::get('/sync/users/login', [UserController::class, 'syncLogin'])->name('users.syncLogin');
Route::get('/sync/groups', [GroupController::class, 'sync'])->name('groups.sync');
Route::get('/sync/time-entries/{groupId}', [TimeEntryController::class, 'syncData'])->name('time-entries.syncData');
Route::get('/all/devices', [DeviceController::class, 'getAll'])->name('devices.getAll');
Route::get('/sync/settings', [SettingsController::class, 'getDeviceSettings'])->name('settings.getDeviceSettings');

Route::get('/migrate', function() {
  Setting::create([
    'key'=> 'APP_TOKEN',
    'value'=> 'client-123456'
  ]);

  Setting::create([
    'key'=> 'SNAPSHOT_RETENTION',
    'value'=> '43200' //30 DAYS
  ]);

  Setting::create([
    'key'=> 'STRANGER_DETECTION',
    'value'=> 'on'
  ]);

  Setting::create([
    'key'=> 'FINGERPRINT_SCORE_THRESHOLD',
    'value'=> '85'
  ]);

  Setting::create([
    'key'=> 'PRIMARY_LOGO',
    'value'=> 'https://dai-solutions.ph/wp-content/uploads/2024/07/logo-final-finale.png'
  ]);

  Setting::create([
    'key'=> 'SECONDARY_LOGO',
    'value'=> 'https://dai-solutions.ph/wp-content/uploads/2024/07/footer-logo.png'
  ]);

  Setting::create([
    'key'=> 'SCREEN_TIMEOUT',
    'value'=> '60000' //1 MINUTE
  ]);

  Setting::create([
    'key'=> 'DEVICE_SYNC_INTERVAL',
    'value'=> '60000' //1 MINUTE
  ]);
  
  return response()->json([
    'status' => 'ok'
  ]);
});

Route::middleware(['auth:sanctum'])->group(function () {
  Route::post('/register', [AuthController::class, 'register'])->name('auth.register');
  Route::post('/logout', [AuthController::class, 'logout'])->name('auth.logout');

  Route::post("/sync/time_entries", [TimeEntryController::class, 'sync'])->name('time-entries.sync');

  Route::post("/sync/users", [UserController::class, 'sync'])->name('users.sync');

  Route::get('/dashboard/stats', function(Request $request){
    $role = $request->user()->role;
    if(!in_array($request->user()->role, ['superadmin', 'groupadmin'])) {
      return response()->json('Unauthorized', 401);
    }

    $devicesTotal = $role === 'superadmin' ? Device::count() : Device::where('group_id', $request->user()->group_id)->count();
    $devicesOnline = $role === 'superadmin' ? Device::where('is_online', true)->count() : Device::where('group_id', $request->user()->group_id)->where('is_online', true)->count();
    $devicesOffline = $devicesTotal - $devicesOnline;

    $employeesTotal = $role === 'superadmin' ? Employee::count() : Employee::where('group_id', $request->user()->group_id)->count();
    $employeesAssigned = $role === 'superadmin' ? Employee::whereNull('group_id')->count() : Employee::where('group_id', $request->user()->group_id)->whereNull('group_id')->count();
    $employeesUnassigned = $employeesTotal - $employeesAssigned;

    if($role === 'superadmin') {
      $groupAdminTotal = User::where('role', 'groupadmin')->count();
      $groupAdminAssigned = User::whereNotNull('group_id')->count();
      $groupAdminUnassigned = $groupAdminTotal - $groupAdminAssigned;

      $extraRules = [
        'group_admin' => [
          'total' => $groupAdminTotal,
          'assigned' => $groupAdminAssigned,
          'unassigned' => $groupAdminUnassigned
        ],
        'groups' => [
          'total' => Group::count()
        ],
        'announcements' => [
          'general' => Announcement::whereNull('user_id')->count(),
          'specific' => Announcement::whereNotNull('user_id')->count()
        ]
      ];
    }

    return response()->json(array_merge([
      'devices' => [
        'total' => $devicesTotal,
        'online' => $devicesOnline,
        'offline' => $devicesOffline
      ],
      'employees' => [
        'total' => $employeesTotal,
        'assigned' => $employeesAssigned,
        'unassigned' => $employeesUnassigned
      ],
    ], $extraRules ?? []));
  });

  Route::get('/logs', [ActivityLogController::class, 'index'])->name('logs.index');
  Route::get('/time-entries', [TimeEntryController::class, 'index'])->name('time-entries.index');
  Route::post('/time-entries', [TimeEntryController::class, 'createTimeEntry'])->name('time-entries.store');

  Route::get('/users', [UserController::class, 'users'])->name('users');
  Route::post('/users/import', [UserController::class, 'import'])->name('users.import');
  Route::post('/users/merge', [UserController::class, 'mergeUser'])->name('user.mergeUser');
  Route::get('/users/count', [UserController::class, 'usersCount'])->name('users.count');
  Route::post('/users/archive', [UserController::class, 'archiveUsers'])->name('users.archiveUsers');
  Route::post('/users/delete', [UserController::class, 'deleteUsers'])->name('users.deleteUsers');
  Route::post('/users/restore', [UserController::class, 'restoreUsers'])->name('users.restore');
  Route::get('/profile', [UserController::class, 'profile'])->name('user.profile');
  Route::get('/user/{user}', [UserController::class, 'show'])->name('user.show');
  Route::post('/user/{user}', [UserController::class, 'update'])->name('user.update');

  Route::post('/user/{user}/updatePassword', [UserController::class, 'updatePassword'])->name('user.updatePassword');

  Route::get('/sync/announcements', [AnnouncementController::class, 'sync'])->name('announcements.sync');
  Route::get('/announcements', [AnnouncementController::class, 'index'])->name('announcements.index');
  Route::post('/announcements/{announcement}', [AnnouncementController::class, 'update'])->name('announcements.update');
  Route::post('/announcements', [AnnouncementController::class, 'store'])->name('announcements.store');

  Route::get('/devices', [DeviceController::class, 'list'])->name('devices.list');
  Route::post('/devices/create', [DeviceController::class, 'create'])->name('devices.create');
  Route::post('/sync/devices', [DeviceController::class, 'sync'])->name('devices.sync');
  Route::post('/devices/delete', [DeviceController::class, 'deleteDevices'])->name('devices.delete');
  Route::post('/devices/restore', [DeviceController::class, 'restoreDevices'])->name('devices.restore');
  Route::get('/device/{device}', [DeviceController::class, 'show'])->name('devices.show');
  Route::get('/device/{device}/serial', [DeviceController::class, 'showBySerial'])->name('devices.showBySerial');
  Route::post('/device/{device}', [DeviceController::class, 'update'])->name('devices.update');
  Route::post('/bulk/devices', [DeviceController::class, 'bulkUpdateSettings'])->name('devices.bulkUpdateSettings');
  Route::post('/device/{device}/push', [DeviceController::class, 'pushUpdate'])->name('devices.pushUpdate');
  Route::post('/device/{device}/pull', [DeviceController::class, 'pullUpdate'])->name('devices.pullUpdate');
  Route::post('/sync/devices/status', [DeviceController::class, 'updatePushOrPullStatus'])->name('devices.updatePushOrPullStatus');

  Route::get('/groups', [GroupController::class, 'list'])->name('groups.list');
  Route::post('/groups/create', [GroupController::class, 'create'])->name('groups.create');
  Route::post('/groups/delete', [GroupController::class, 'deleteGroups'])->name('groups.deleteGroups');
  Route::post('/groups/restore', [GroupController::class, 'restoreGroups'])->name('groups.restore');
  Route::get('/group/{group}', [GroupController::class, 'show'])->name('groups.show');
  Route::post('/group/{group}', [GroupController::class, 'update'])->name('groups.update');
  Route::post('/group/{group}/employees/add', [GroupController::class, 'addEmployee'])->name('groups.addEmployee');
  Route::post('/group/{group}/employees/remove', [GroupController::class, 'removeEmployee'])->name('groups.removeEmployee');

  Route::get('/settings', [SettingsController::class, 'list'])->name('settings.list');
  Route::post('/settings', [SettingsController::class, 'store'])->name('settings.store');
  Route::get('/settings/{setting}', [SettingsController::class, 'retrieve'])->name('settings.retrieve');

  Route::get('/verify-token', function(Request $request) {
    return response()->json(true);
  });
});
