<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class Doctor extends Model
{
    use Audited;

    protected $fillable = ['name', 'specialty'];

    public function hospital()
    {
        return $this->belongsTo(Hospital::class);
    }
}
