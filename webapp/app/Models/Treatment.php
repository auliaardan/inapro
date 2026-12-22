<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class Treatment extends Model
{
    use Audited;

    protected $fillable = ['type', 'happened_on', 'ended_on', 'doctor_id', 'margin', 'details', 'complications'];

    protected $casts = ['happened_on' => 'date:Y-m-d', 'ended_on' => 'date:Y-m-d'];

    public function patient()
    {
        return $this->belongsTo(Patient::class);
    }

    public function doctor()
    {
        return $this->belongsTo(Doctor::class);
    }
}
