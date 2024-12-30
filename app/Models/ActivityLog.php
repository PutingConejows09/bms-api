<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class ActivityLog extends Model {
  protected $guarded = ['id'];

  protected $with = ['user'];

  protected function casts(): array
  {
    return [
      'metadata' => 'json'
    ];
  }
  public function user(): BelongsTo {
    return $this->belongsTo(User::class);
  }
}
