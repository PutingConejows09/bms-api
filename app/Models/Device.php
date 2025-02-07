<?php

namespace App\Models;

use App\Traits\HasUserTracking;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\SoftDeletes;
use Illuminate\Support\Carbon;

/**
 *
 *
 * @property-read \App\Models\Group|null $group
 * @method static \Illuminate\Database\Eloquent\Builder<static>|Device newModelQuery()
 * @method static \Illuminate\Database\Eloquent\Builder<static>|Device newQuery()
 * @method static \Illuminate\Database\Eloquent\Builder<static>|Device onlyTrashed()
 * @method static \Illuminate\Database\Eloquent\Builder<static>|Device query()
 * @method static \Illuminate\Database\Eloquent\Builder<static>|Device withTrashed()
 * @method static \Illuminate\Database\Eloquent\Builder<static>|Device withoutTrashed()
 * @mixin \Eloquent
 */
class Device extends Model {
  use SoftDeletes, HasUserTracking;

  protected $guarded = ['id'];

  protected $with = ['group', 'creator', 'updater'];

  protected function casts(): array
  {
    return [
      'lat' => 'float',
      'lon' => 'float',
      'last_sync' => 'datetime',
      'last_activity' => 'datetime',
      'manual_time_entry' => 'boolean',
      'check_in' => 'boolean',
      'check_out' => 'boolean',
      'break_in' => 'boolean',
      'break_out' => 'boolean',
      'overtime_in' => 'boolean',
      'overtime_out' => 'boolean'
    ];
  }

  public function getLastSyncAttribute($value): string {
    if(!is_null($value)) {
      return Carbon::parse($value)->diffForHumans();
    }

    return 'N/A';
  }

  public function getLastActivityAttribute($value): string {
    if(!is_null($value)) {
      return Carbon::parse($value)->diffForHumans();
    }

    return 'N/A';
  }

  public function group(): BelongsTo {
    return $this->belongsTo(Group::class);
  }
}
