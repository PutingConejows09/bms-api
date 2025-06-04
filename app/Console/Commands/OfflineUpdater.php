<?php

namespace App\Console\Commands;

use App\Models\Device;
use Illuminate\Console\Command;

class OfflineUpdater extends Command
{
    /**
     * The name and signature of the console command.
     *
     * @var string
     */
    protected $signature = 'app:offline-updater';

    /**
     * The console command description.
     *
     * @var string
     */
    protected $description = 'Update the devices to offline status if they have not synced for more than 5 minutes';

    /**
     * Execute the console command.
     */
    public function handle()
    {
        $devices = Device::where('last_sync', '<=', now()->subMinutes(5))
            ->where('is_online', true)
            ->get();

        if ($devices->isEmpty()) {
            $this->info('No devices to update.');
            return;
        }

        foreach ($devices as $device) {
            $device->update([
                'is_online' => false,
                'last_activity' => now(),
            ]);
            $this->info("Device {$device->id} updated to offline status.");
        }

        $this->info('All applicable devices have been updated.');
    }
}
