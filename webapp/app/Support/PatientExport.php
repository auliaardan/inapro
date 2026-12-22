<?php

namespace App\Support;

use App\Models\Patient;
use App\Models\User;
use Illuminate\Database\Eloquent\Builder;
use OpenSpout\Common\Entity\Cell;
use OpenSpout\Common\Entity\Cell\StringCell;
use OpenSpout\Common\Entity\Row;
use OpenSpout\Writer\XLSX\Writer;

class PatientExport
{
    public static function query(User $user, bool $identified, array $filters): Builder
    {
        return Patient::visibleTo($user)
            ->when(! $identified, fn ($q) => $q->whereIn('consent_status', config('registry.research_consent')))
            ->when($filters['hospital_id'] ?? null, fn ($q, $id) => $q->where('hospital_id', $id))
            ->when($filters['risk'] ?? null, fn ($q, $risk) => $q->whereRelation('diagnosis', 'risk_group', $risk))
            ->when($filters['from'] ?? null, fn ($q, $y) => $q->whereRelation('diagnosis', 'diagnosed_on', '>=', "$y-01-01"))
            ->when($filters['to'] ?? null, fn ($q, $y) => $q->whereRelation('diagnosis', 'diagnosed_on', '<=', "$y-12-31"));
    }

    /**
     * De-identified files carry no name, NIK, contact, exact date or free text. Events are given as days
     * from diagnosis and ages of 90 or more are pooled. They remain pseudonymised, not anonymous.
     */
    public static function write(Builder $query, string $path, bool $identified): int
    {
        $sheets = [
            'Patients' => [[...($identified ? ['registry_code', 'medical_record_number', 'name', 'nik', 'date_of_birth', 'phone', 'address', 'diagnosed_on', 'died_on'] : ['registry_code', 'diagnosis_year']),
                'hospital', 'age_at_diagnosis', 'ethnic_group', 'insurance', 'family_history', 'consent_status', 'psa_at_diagnosis', 'prostate_volume', 'biopsy_method',
                'cores_taken', 'cores_positive', 'histology', 'gleason_primary', 'gleason_secondary', 'isup', 'ct', 'cn', 'cm', 'ecog', 'risk_group',
                'vital_status', 'cause_of_death', 'days_to_last_contact_or_death']],
            'PSA' => [['registry_code', $identified ? 'date' : 'days_from_diagnosis', 'psa_ng_ml', 'testosterone']],
            'Treatments' => [['registry_code', $identified ? 'date' : 'days_from_diagnosis', 'type', 'margin', ...($identified ? ['details', 'complications'] : [])]],
            'Imaging' => [['registry_code', $identified ? 'date' : 'days_from_diagnosis', 'modality', 'result', ...($identified ? ['findings'] : [])]],
            'Follow-up' => [['registry_code', $identified ? 'date' : 'days_from_diagnosis', 'disease_status', 'ipss', 'iief5', 'pads_per_day', ...($identified ? ['subjective', 'objective', 'assessment', 'plan'] : [])]],
        ];
        $count = 0;

        $query->with(['hospital', 'diagnosis', 'psaResults', 'treatments', 'imagings', 'followUps'])->withLastContact()
            ->chunkById(300, function ($patients) use (&$sheets, &$count, $identified) {
                foreach ($patients as $p) {
                    $count++;
                    $d = $p->diagnosis;
                    $start = $d?->diagnosed_on;
                    $when = fn ($date) => $identified ? $date?->toDateString() : ($start && $date ? (int) $start->diffInDays($date) : null);
                    $age = $p->ageAtDiagnosis();
                    $sheets['Patients'][] = [
                        ...($identified
                            ? [$p->registry_code, $p->medical_record_number, $p->name, $p->nik, $p->date_of_birth->toDateString(), $p->phone, $p->address, $start?->toDateString(), $p->died_on?->toDateString()]
                            : [$p->registry_code, $start?->year]),
                        $p->hospital->code, $identified || $age < 90 ? $age : '90+', $p->ethnic_group, $p->insurance, $p->family_history, $p->consent_status,
                        $d?->psa, $d?->prostate_volume, $d?->biopsy_method, $d?->cores_taken, $d?->cores_positive, $d?->histology,
                        $d?->gleason_primary, $d?->gleason_secondary, $d?->isup, $d?->ct, $d?->cn, $d?->cm, $d?->ecog, $d?->risk_group,
                        $p->vital_status, $p->cause_of_death, $start ? (int) $start->diffInDays($p->died_on ?? $p->lastContact() ?? $start) : null,
                    ];
                    foreach ($p->psaResults as $r) {
                        $sheets['PSA'][] = [$p->registry_code, $when($r->happened_on), $r->value, $r->testosterone];
                    }
                    foreach ($p->treatments as $r) {
                        $sheets['Treatments'][] = [$p->registry_code, $when($r->happened_on), $r->type, $r->margin, ...($identified ? [$r->details, $r->complications] : [])];
                    }
                    foreach ($p->imagings as $r) {
                        $sheets['Imaging'][] = [$p->registry_code, $when($r->happened_on), $r->modality, $r->result, ...($identified ? [$r->findings] : [])];
                    }
                    foreach ($p->followUps as $r) {
                        $sheets['Follow-up'][] = [$p->registry_code, $when($r->happened_on), $r->disease_status, $r->ipss, $r->iief5, $r->pads_per_day,
                            ...($identified ? [$r->subjective, $r->objective, $r->assessment, $r->plan] : [])];
                    }
                }
            });

        self::xlsx($path, $sheets);

        return $count;
    }

    /** @param array<string, array<int, array>> $sheets */
    public static function xlsx(string $path, array $sheets): void
    {
        $writer = new Writer;
        $writer->openToFile($path);
        $first = true;
        foreach ($sheets as $name => $rows) {
            $sheet = $first ? $writer->getCurrentSheet() : $writer->addNewSheetAndMakeItCurrent();
            $sheet->setName($name);
            $first = false;
            foreach ($rows as $row) {
                // Strings are always written as text, so a value such as "=HYPERLINK(...)" can never run as a formula.
                $writer->addRow(new Row(array_map(
                    fn ($v) => is_string($v) && $v !== '' ? new StringCell($v) : Cell::fromValue($v),
                    array_values($row),
                )));
            }
        }
        $writer->close();
    }
}
