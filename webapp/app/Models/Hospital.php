<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class Hospital extends Model
{
    use Audited;

    protected $fillable = ['name', 'code', 'city'];

    public function doctors()
    {
        return $this->hasMany(Doctor::class)->orderBy('name');
    }

    public function patients()
    {
        return $this->hasMany(Patient::class);
    }
}
