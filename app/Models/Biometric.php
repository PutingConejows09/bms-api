<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class Biometric extends Model
{
    protected $guarded = ['id','user_id'];

    public function fingerprints() {
        return $this->hasMany(Fingerprint::class);
    }
}
