<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class Attachment extends Model
{
    use Audited;

    protected $fillable = ['category', 'happened_on', 'path', 'original_name', 'mime', 'size'];

    protected $casts = ['happened_on' => 'date:Y-m-d'];

    public function patient()
    {
        return $this->belongsTo(Patient::class);
    }
}
