<?php

namespace Database\Factories;

use App\Models\Employee;
use App\Models\TimeEntry;
use Illuminate\Database\Eloquent\Factories\Factory;
use Faker\Provider\Image;

/**
 * @extends Factory<TimeEntry>
 */
class TimeEntryFactory extends Factory
{
  protected $model = TimeEntry::class;

  /**
   * Define the model's default state.
   *
   * @return array<string, mixed>
   */
  public function definition(): array
  {
    return [
      'user_id' => Employee::inRandomOrder()->value('id'),
      'type' => 'time_in',
      'datetime' => $this->faker->dateTime(),
      'metadata' => [],
      'is_synced' => false,
    ];
  }

  /**
   * Configure the factory.
   */
  public function configure()
  {
    return $this->afterCreating(function (TimeEntry $timeEntry) {
      // Generate a fake image URL
      $fakeImageUrl = 'https://picsum.photos/200/300';

      // Attach media using Laravel Media Library
      $timeEntry
        ->addMediaFromUrl($fakeImageUrl)
        ->toMediaCollection('time_entry_images'); // Make sure this collection exists in your model
    });
  }
}
