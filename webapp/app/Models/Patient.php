<?php

namespace App\Models;

use App\Support\Clinical;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\SoftDeletes;
use Illuminate\Support\Carbon;

class Patient extends Model
{
    use Audited, SoftDeletes;

    protected $fillable = [
        'hospital_id', 'medical_record_number', 'name', 'date_of_birth', 'nik', 'phone', 'address',
        'ethnic_group', 'insurance', 'family_history', 'consent_status', 'consent_on',
        'vital_status', 'died_on', 'cause_of_death',
    ];

    protected $hidden = ['nik', 'nik_hash', 'phone', 'address'];

    protected function casts(): array
    {
        return [
            'date_of_birth' => 'date:Y-m-d',
            'consent_on' => 'date:Y-m-d',
            'died_on' => 'date:Y-m-d',
            'nik' => 'encrypted',
            'phone' => 'encrypted',
            'address' => 'encrypted',
        ];
    }

    protected static function booted(): void
    {
        static::saving(function (Patient $p) {
            $p->nik_hash = $p->nik ? self::hashNik($p->nik) : null;
        });
        static::created(function (Patient $p) {
            $p->registry_code = 'INA-'.str_pad((string) $p->id, 5, '0', STR_PAD_LEFT);
            $p->saveQuietly();
        });
    }

    /** Keyed so the 16-digit NIK space cannot be brute-forced from a leaked database alone. */
    public static function hashNik(string $nik): string
    {
        return hash_hmac('sha256', $nik, (string) config('app.key'));
    }

    public function getRouteKeyName(): string
    {
        return 'registry_code';
    }

    /** The single place that decides which patients a user can reach. */
    public function scopeVisibleTo(Builder $query, ?User $user): void
    {
        match ($user?->role) {
            'admin' => null,
            'clinician' => $query->where('patients.hospital_id', $user->hospital_id ?? 0),
            'researcher' => $query->whereIn('patients.consent_status', config('registry.research_consent')),
            default => $query->whereRaw('1 = 0'),
        };
    }

    public function scopeWithLastContact(Builder $query): void
    {
        $query->withMax('psaResults as last_psa_on', 'happened_on')
            ->withMax('treatments as last_treatment_on', 'happened_on')
            ->withMax('followUps as last_follow_up_on', 'happened_on')
            ->withMax('imagings as last_imaging_on', 'happened_on');
    }

    public function hospital()
    {
        return $this->belongsTo(Hospital::class);
    }

    public function diagnosis()
    {
        return $this->hasOne(Diagnosis::class);
    }

    public function psaResults()
    {
        return $this->hasMany(PsaResult::class)->orderBy('happened_on')->orderBy('id');
    }

    public function treatments()
    {
        return $this->hasMany(Treatment::class)->orderBy('happened_on')->orderBy('id');
    }

    public function imagings()
    {
        return $this->hasMany(Imaging::class)->orderBy('happened_on')->orderBy('id');
    }

    public function followUps()
    {
        return $this->hasMany(FollowUp::class)->orderBy('happened_on')->orderBy('id');
    }

    public function attachments()
    {
        return $this->hasMany(Attachment::class)->latest('happened_on');
    }

    public function labelFor(User $user): string
    {
        return $user->seesIdentity() ? $this->name : (string) $this->registry_code;
    }

    public function ageAtDiagnosis(): ?int
    {
        return $this->diagnosis?->diagnosed_on ? (int) $this->date_of_birth->diffInYears($this->diagnosis->diagnosed_on) : null;
    }

    /** Needs scopeWithLastContact. */
    public function lastContact(): ?Carbon
    {
        $dates = array_filter([
            $this->last_psa_on, $this->last_treatment_on, $this->last_follow_up_on, $this->last_imaging_on,
            $this->diagnosis?->diagnosed_on?->toDateString(),
        ]);

        return $dates ? Carbon::parse(substr(max($dates), 0, 10)) : null;
    }

    /** Needs psaResults and treatments. */
    public function recurrenceFlag(): ?string
    {
        $first = fn (array $types) => $this->treatments->whereIn('type', $types)->first()?->happened_on->toDateString();

        return Clinical::recurrence(
            $this->psaResults->map(fn ($r) => ['date' => $r->happened_on->toDateString(), 'value' => (float) $r->value])->all(),
            $first(['radical_prostatectomy']),
            $first(['ebrt', 'brachytherapy']),
        );
    }

    /** Core fields a usable registry record needs. Needs diagnosis and withLastContact. */
    public function missingCore(): array
    {
        $d = $this->diagnosis;

        return array_keys(array_filter([
            'Diagnosis date' => ! $d?->diagnosed_on,
            'PSA at diagnosis' => $d?->psa === null,
            'Gleason score' => ! $d?->isup,
            'T stage' => ! $d?->ct || $d->ct === 'TX',
            'N stage' => ! $d?->cn,
            'M stage' => ! $d?->cm,
            'Any treatment' => ! $this->last_treatment_on,
            'Consent' => $this->consent_status === 'pending',
        ]));
    }
}
