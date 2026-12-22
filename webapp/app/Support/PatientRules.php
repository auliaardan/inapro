<?php

namespace App\Support;

use App\Models\Patient;
use Closure;
use Illuminate\Validation\Rule;

/** One rule set for the entry form and the spreadsheet import, so both accept exactly the same data. */
class PatientRules
{
    public static function rules(?int $hospitalId, ?Patient $existing = null): array
    {
        $r = fn (string $key) => Rule::in(array_keys(config("registry.$key")));
        $date = ['nullable', 'date_format:Y-m-d', 'before_or_equal:today', 'after_or_equal:date_of_birth'];

        return [
            'medical_record_number' => ['required', 'string', 'max:40',
                Rule::unique('patients')->where('hospital_id', $hospitalId)->ignore($existing?->id)],
            'name' => ['required', 'string', 'max:150'],
            'date_of_birth' => ['required', 'date_format:Y-m-d', 'before:today', 'after:1900-01-01'],
            'nik' => ['nullable', 'digits:16', function (string $attribute, mixed $value, Closure $fail) use ($existing) {
                $taken = Patient::withTrashed()->where('nik_hash', Patient::hashNik((string) $value))
                    ->when($existing, fn ($q) => $q->whereKeyNot($existing->id))->exists();
                if ($taken) {
                    $fail('A patient with this NIK is already in the registry. Ask the registry admin if you cannot see them.');
                }
            }],
            'phone' => ['nullable', 'string', 'max:25'],
            'address' => ['nullable', 'string', 'max:255'],
            'ethnic_group' => ['nullable', 'string', 'max:60'],
            'insurance' => ['nullable', $r('insurance')],
            'family_history' => ['nullable', $r('family_history')],
            'consent_status' => ['required', $r('consent')],
            'consent_on' => [...$date, 'required_if:consent_status,obtained'],
            'vital_status' => ['required', $r('vital_status')],
            'died_on' => [...$date, 'required_if:vital_status,deceased', 'prohibited_unless:vital_status,deceased'],
            'cause_of_death' => ['nullable', $r('cause_of_death'), 'prohibited_unless:vital_status,deceased'],

            'diagnosed_on' => $date,
            'psa' => ['nullable', 'numeric', 'min:0', 'max:99999', 'decimal:0,3'],
            'prostate_volume' => ['nullable', 'numeric', 'min:1', 'max:1000'],
            'biopsied_on' => $date,
            'biopsy_method' => ['nullable', $r('biopsy_method')],
            'cores_taken' => ['nullable', 'integer', 'min:1', 'max:100', 'required_with:cores_positive'],
            'cores_positive' => ['nullable', 'integer', 'min:0', 'lte:cores_taken'],
            'histology' => ['nullable', $r('histology')],
            'gleason_primary' => ['nullable', Rule::in(config('registry.gleason')), 'required_with:gleason_secondary'],
            'gleason_secondary' => ['nullable', Rule::in(config('registry.gleason')), 'required_with:gleason_primary'],
            'ct' => ['nullable', Rule::in(config('registry.ct'))],
            'cn' => ['nullable', Rule::in(config('registry.cn'))],
            'cm' => ['nullable', Rule::in(config('registry.cm'))],
            'ecog' => ['nullable', 'integer', 'between:0,4'],
        ];
    }

    public static function names(): array
    {
        return ['nik' => 'NIK', 'psa' => 'PSA', 'ct' => 'T stage', 'cn' => 'N stage', 'cm' => 'M stage', 'ecog' => 'ECOG',
            'died_on' => 'date of death', 'consent_on' => 'consent date', 'diagnosed_on' => 'diagnosis date', 'biopsied_on' => 'biopsy date'];
    }
}
