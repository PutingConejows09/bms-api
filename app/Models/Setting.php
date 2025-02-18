<?php

namespace App\Models;

use App\Traits\HasUserTracking;
use Illuminate\Database\Eloquent\Model;

class Setting extends Model {
  use HasUserTracking;

  public $incrementing = false;
  protected $primaryKey = 'key';
  protected $with = ['creator', 'updater'];

  protected $fillable = [
    'key',
    'value',
    'fields'
  ];

  protected function casts(): array
  {
    return [
      'fields' => 'json'
    ];
  }
}
