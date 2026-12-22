<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class Imaging extends Model
{
    use Audited;

    protected $fillable = ['modality', 'happened_on', 'result', 'findings'];

    protected $casts = ['happened_on' => 'date:Y-m-d'];

    public function patient()
    {
        return $this->belongsTo(Patient::class);
    }
}
