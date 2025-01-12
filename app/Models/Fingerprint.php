<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class Fingerprint extends Model
{
    protected $guarded = ['id','biometric_id'];


    public function biometric() {
        return $this->belongsTo(Biometric::class);
    }
}
