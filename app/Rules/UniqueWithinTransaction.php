<?php

namespace App\Rules;

use Closure;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;

class UniqueWithinTransaction implements ValidationRule
{
  protected string $table;
  protected string $column;

  public function __construct(string $table, string $column) {
    $this->table = $table;
    $this->column = $column;
  }

  /**
   * Run the validation rule.
   *
   * @param  \Closure(string, ?string=): \Illuminate\Translation\PotentiallyTranslatedString  $fail
   */
  public function validate(string $attribute, mixed $value, Closure $fail): void {
    if($this->column === 'phone_number') {
      $value = '+' . $value;
    }

    if (DB::table($this->table)->where($this->column, $value)->exists()) {
      $fail("The :attribute has already been taken.");
    }
  }
}
