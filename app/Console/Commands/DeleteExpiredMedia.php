<?php

namespace App\Console\Commands;

use Illuminate\Console\Command;
use Illuminate\Support\Carbon;
use Spatie\MediaLibrary\MediaCollections\Models\Media;
use Symfony\Component\Console\Command\Command as CommandAlias;

class DeleteExpiredMedia extends Command {
  /**
   * The name and signature of the console command.
   *
   * @var string
   */
  protected $signature = 'media:delete-expired';

  /**
   * The console command description.
   *
   * @var string
   */
  protected $description = 'Delete expired media items based on expiration date';

  /**
   * Execute the console command.
   */
  public function handle(): int
  {
    $expiredMedia = Media::where('expiration_date', '<', Carbon::now())->get();

    foreach ($expiredMedia as $media) {
      // This will remove the record and the files
      $media->delete();
      $this->info('Deleted media ID: ' . $media->id);
    }

    return CommandAlias::SUCCESS;
  }
}
