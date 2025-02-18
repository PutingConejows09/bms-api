<?php

namespace Database\Seeders;

use App\Models\Announcement;
use App\Models\Setting;
use App\Models\User;
// use Illuminate\Database\Console\Seeds\WithoutModelEvents;
use Illuminate\Database\Seeder;

class DatabaseSeeder extends Seeder {
  /**
   * Seed the application's database.
   */
  public function run(): void {
    $this->call([
      UsersSeeder::class,
      SettingsSeeder::class,
      // TimeEntriesSeeder::class,
      // GroupSeeder::class,
      // AnnouncementSeeder::class,
    ]);

    // Setting::create([
    //   'key'=> 'APP_TOKEN',
    //   'value'=> 'client-123456'
    // ]);

    // Setting::create([
    //   'key'=> 'SNAPSHOT_RETENTION',
    //   'value'=> '43200' //30 DAYS
    // ]);

    // Setting::create([
    //   'key'=> 'STRANGER_DETECTION',
    //   'value'=> 'on'
    // ]);

    // Setting::create([
    //   'key'=> 'FINGERPRINT_SCORE_THRESHOLD',
    //   'value'=> '85'
    // ]);

    // Setting::create([
    //   'key'=> 'PRIMARY_LOGO',
    //   'value'=> 'https://dai-solutions.ph/wp-content/uploads/2024/07/logo-final-finale.png'
    // ]);

    // Setting::create([
    //   'key'=> 'SECONDARY_LOGO',
    //   'value'=> 'https://dai-solutions.ph/wp-content/uploads/2024/07/footer-logo.png'
    // ]);

    // Setting::create([
    //   'key'=> 'SCREEN_TIMEOUT',
    //   'value'=> '60000' //1 MINUTE
    // ]);

    // Setting::create([
    //   'key'=> 'DEVICE_SYNC_INTERVAL',
    //   'value'=> '60000' //1 MINUTE
    // ]);
  }
}
