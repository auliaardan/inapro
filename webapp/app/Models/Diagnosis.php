<?php

namespace App\Models;

use App\Support\Clinical;
use Illuminate\Database\Eloquent\Model;

class Diagnosis extends Model
{
    use Audited;

    // isup and risk_group are derived on save and deliberately not fillable.
    protected $fillable = [
        'diagnosed_on', 'psa', 'prostate_volume', 'biopsied_on', 'biopsy_method', 'cores_taken', 'cores_positive',
        'histology', 'gleason_primary', 'gleason_secondary', 'ct', 'cn', 'cm', 'ecog',
    ];

    protected function casts(): array
    {
        return [
            'diagnosed_on' => 'date:Y-m-d', 'biopsied_on' => 'date:Y-m-d',
            'psa' => 'float', 'prostate_volume' => 'float',
            'gleason_primary' => 'integer', 'gleason_secondary' => 'integer', 'isup' => 'integer', 'ecog' => 'integer',
        ];
    }

    protected static function booted(): void
    {
        static::saving(function (Diagnosis $d) {
            $d->isup = Clinical::isup($d->gleason_primary, $d->gleason_secondary);
            $d->risk_group = Clinical::risk($d->psa, $d->isup, $d->ct, $d->cn, $d->cm);
        });
    }

    public function patient()
    {
        return $this->belongsTo(Patient::class);
    }

    public function gleason(): ?string
    {
        return $this->isup ? "{$this->gleason_primary}+{$this->gleason_secondary}=".($this->gleason_primary + $this->gleason_secondary) : null;
    }

    public function tnm(): ?string
    {
        return $this->ct || $this->cn || $this->cm ? 'c'.implode(' ', array_filter([$this->ct, $this->cn, $this->cm])) : null;
    }
}
