<?php

namespace App\Traits;

use App\Models\User;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Facades\Auth;

/**
 * @method static creating(\Closure $param)
 * @method static updating(\Closure $param)
 */
trait HasUserTracking
{
  protected static function bootHasUserTracking(): void
  {
    static::creating(function ($model) {
      $model->created_by = Auth::id();
      $model->updated_by = Auth::id();
    });

    static::updating(function ($model) {
      $model->updated_by = Auth::id();
    });
  }

  public function creator(): BelongsTo
  {
    return $this->belongsTo(User::class, 'created_by')->select(['id', 'first_name', 'last_name']);
  }

  public function updater(): BelongsTo
  {
    return $this->belongsTo(User::class, 'updated_by')->select(['id', 'first_name', 'last_name']);
  }
}
