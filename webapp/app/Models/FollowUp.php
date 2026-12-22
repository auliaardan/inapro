<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class FollowUp extends Model
{
    use Audited;

    protected $fillable = ['happened_on', 'doctor_id', 'disease_status', 'ipss', 'iief5', 'pads_per_day', 'subjective', 'objective', 'assessment', 'plan'];

    protected $casts = ['happened_on' => 'date:Y-m-d'];

    public function patient()
    {
        return $this->belongsTo(Patient::class);
    }

    public function doctor()
    {
        return $this->belongsTo(Doctor::class);
    }
}
