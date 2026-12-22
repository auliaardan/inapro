<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class PsaResult extends Model
{
    use Audited;

    protected $fillable = ['happened_on', 'value', 'testosterone'];

    protected $casts = ['happened_on' => 'date:Y-m-d', 'value' => 'float', 'testosterone' => 'float'];

    public function patient()
    {
        return $this->belongsTo(Patient::class);
    }
}
