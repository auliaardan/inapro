<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class AuditLog extends Model
{
    public const UPDATED_AT = null;

    protected $guarded = [];

    public function patient()
    {
        return $this->belongsTo(Patient::class)->withTrashed();
    }
}
