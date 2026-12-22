<?php

namespace Database\Seeders;

use App\Models\AuditLog;
use App\Models\Hospital;
use App\Models\Patient;
use App\Models\User;
use Illuminate\Database\Seeder;
use Illuminate\Support\Str;
use RuntimeException;

/** Fictional demo data. Refuses to run unless DEMO_MODE is on and the registry is empty. */
class DatabaseSeeder extends Seeder
{
    public function run(): void
    {
        if (! config('registry.demo')) {
            throw new RuntimeException('Set DEMO_MODE=true to load fictional patients. For a real registry use: php artisan registry:admin');
        }
        if (Patient::withTrashed()->exists() || User::exists()) {
            throw new RuntimeException('The registry is not empty, so demo data was not added.');
        }
        mt_srand(2026);

        // Invented hospitals and people. NIKs start with 00, which no real NIK does.
        $hospitals = collect([['RS Contoh Jakarta', 'JKT', 'Jakarta'], ['RS Contoh Surabaya', 'SBY', 'Surabaya'], ['RS Contoh Bandung', 'BDG', 'Bandung'], ['RS Contoh Makassar', 'MKS', 'Makassar']])
            ->map(function ($h) {
                $hospital = Hospital::create(['name' => $h[0], 'code' => $h[1], 'city' => $h[2]]);
                foreach (['A' => 'Urology', 'B' => 'Urology', 'C' => 'Radiation oncology'] as $letter => $specialty) {
                    $hospital->doctors()->create(['name' => "dr. Contoh $letter ({$h[1]})", 'specialty' => $specialty]);
                }

                return $hospital->load('doctors');
            });

        $password = config('registry.demo_password') ?: Str::password(14, symbols: false);
        foreach ([['Demo Admin', 'admin', null], ['Demo Clinician', 'clinician', $hospitals[0]->id], ['Demo Researcher', 'researcher', null]] as [$name, $role, $hospital]) {
            User::create(['name' => $name, 'email' => "$role@demo.test", 'password' => $password, 'role' => $role, 'hospital_id' => $hospital, 'must_change_password' => false]);
        }

        for ($i = 1; $i <= 260; $i++) {
            $this->patient($i, $hospitals[$this->pick([0 => 40, 1 => 27, 2 => 20, 3 => 13])]);
        }
        AuditLog::query()->delete(); // the demo trail starts with the first visitor
        $this->command?->info("Demo accounts: admin@demo.test, clinician@demo.test, researcher@demo.test. Password: $password");
    }

    private function patient(int $i, Hospital $hospital): void
    {
        $first = ['Agung', 'Bambang', 'Cahyo', 'Darman', 'Eko', 'Fajar', 'Gunawan', 'Hendra', 'Iwan', 'Joko', 'Kusno', 'Lukman', 'Mulyadi', 'Nanang', 'Paiman', 'Rahmat', 'Slamet', 'Teguh', 'Untung', 'Wahyu'];
        $last = ['Contohwan', 'Fiktifianto', 'Sampelman', 'Demokusumo', 'Ujicoba', 'Rekayasa', 'Percontohan', 'Misalnya', 'Dataputra', 'Simulasi', 'Prototipe', 'Andaikata', 'Karangan'];
        $dx = today()->subDays(mt_rand(20, 365 * 5));
        $gleason = $this->pick(['3,3' => 20, '3,4' => 22, '4,3' => 16, '4,4' => 20, '4,5' => 16, '5,4' => 6]);
        [$g1, $g2] = array_map('intval', explode(',', $gleason));
        $severity = ['3,3' => 0, '3,4' => 1, '4,3' => 2, '4,4' => 3, '4,5' => 4, '5,4' => 4][$gleason];
        $meta = $this->chance([3, 8, 16, 42, 62][$severity]);
        $t = $meta ? $this->pick(['T2c' => 1, 'T3a' => 3, 'T3b' => 4, 'T4' => 3])
            : $this->pick([['T1c' => 6, 'T2a' => 4, 'T2b' => 1], ['T1c' => 4, 'T2a' => 4, 'T2b' => 3, 'T2c' => 1], ['T2a' => 3, 'T2b' => 3, 'T2c' => 3, 'T3a' => 1], ['T2b' => 2, 'T2c' => 4, 'T3a' => 3, 'T3b' => 1], ['T2c' => 3, 'T3a' => 4, 'T3b' => 3]][$severity]);
        $psa = round(exp($this->normal(log($meta ? 110 : [7, 10, 14, 24, 32][$severity]), $meta ? 1.0 : 0.5)), 1);
        $age = max(47, min(92, (int) round($this->normal(68, 7.5))));

        // Time to death depends on stage, so the survival curves have something to show.
        $deathDays = (int) round(-log(mt_rand(1, 9999) / 10000) * 365 * ($meta ? 4.2 : 26));
        $lostDays = $this->chance(16) ? mt_rand(90, 1200) : PHP_INT_MAX;
        $available = (int) $dx->diffInDays(today());
        $died = $deathDays < min($available, $lostDays);
        $until = min($available, $died ? $deathDays : PHP_INT_MAX, $lostDays);

        $consent = $this->pick(['obtained' => 80, 'waived' => 8, 'pending' => 10, 'withdrawn' => 2]);
        $p = new Patient([
            'medical_record_number' => str_pad((string) (10000 + $i * 7), 6, '0', STR_PAD_LEFT),
            'name' => $first[mt_rand(0, 19)].' '.$last[mt_rand(0, 12)],
            'date_of_birth' => $dx->copy()->subYears($age)->subDays(mt_rand(0, 360)),
            'nik' => '00'.str_pad((string) $i, 14, '0', STR_PAD_LEFT), 'phone' => '0800-555-'.str_pad((string) $i, 4, '0', STR_PAD_LEFT),
            'address' => "Jalan Contoh No. $i, {$hospital->city}",
            'ethnic_group' => $this->pick(['Jawa' => 40, 'Sunda' => 18, 'Betawi' => 10, 'Bugis' => 9, 'Batak' => 8, 'Tionghoa' => 8, 'Minang' => 7]),
            'insurance' => $this->pick(['bpjs' => 80, 'private' => 12, 'self' => 8]),
            'family_history' => $this->pick(['no' => 70, 'yes' => 8, 'unknown' => 22]),
            'consent_status' => $consent, 'consent_on' => $consent === 'obtained' ? $dx : null,
            'vital_status' => $died ? 'deceased' : 'alive', 'died_on' => $died ? $dx->copy()->addDays($until) : null,
            'cause_of_death' => $died ? ($meta ? $this->pick(['prostate_cancer' => 80, 'other' => 20]) : $this->pick(['prostate_cancer' => 20, 'other' => 70, 'unknown' => 10])) : null,
        ]);
        $p->hospital_id = $hospital->id;
        $p->save();

        $gap = fn (int $percent, $value) => $this->chance($percent) ? null : $value; // realistic missing data
        $cores = $this->pick([12 => 80, 10 => 10, 14 => 10]);
        $noGleason = $this->chance(4);
        $p->diagnosis()->create([
            'diagnosed_on' => $dx, 'psa' => $gap(5, $psa), 'prostate_volume' => $gap(25, round(max(18, $this->normal(48, 16)), 1)),
            'biopsied_on' => $dx->copy()->subDays(mt_rand(5, 20)), 'biopsy_method' => $this->pick(['trus' => 78, 'transperineal' => 10, 'mri_fusion' => 4, 'turp' => 8]),
            'cores_taken' => $cores, 'cores_positive' => min($cores, mt_rand(1, 3) + $severity * 2), 'histology' => $this->pick(['acinar' => 97, 'ductal' => 3]),
            'gleason_primary' => $noGleason ? null : $g1, 'gleason_secondary' => $noGleason ? null : $g2,
            'ct' => $gap(6, $t), 'cn' => $gap(8, $meta ? $this->pick(['N1' => 6, 'N0' => 3, 'NX' => 1]) : $this->pick(['N0' => 85, 'NX' => 8, 'N1' => $severity])),
            'cm' => $gap(7, $meta ? $this->pick(['M1b' => 8, 'M1a' => 1, 'M1c' => 1]) : $this->pick(['M0' => 90, 'MX' => 10])), 'ecog' => $this->pick($meta ? [0 => 2, 1 => 5, 2 => 3] : [0 => 7, 1 => 3]),
        ]);

        $urologist = $hospital->doctors[mt_rand(0, 1)]->id;
        $radiation = $hospital->doctors[2]->id;
        $main = $meta ? $this->pick(['adt' => 60, 'orchiectomy' => 40]) : $this->pick([
            ['active_surveillance' => 5, 'radical_prostatectomy' => 4, 'ebrt' => 2], ['radical_prostatectomy' => 6, 'ebrt' => 3, 'active_surveillance' => 1],
            ['radical_prostatectomy' => 6, 'ebrt' => 4], ['radical_prostatectomy' => 4, 'ebrt' => 5, 'adt' => 1], ['ebrt' => 5, 'radical_prostatectomy' => 3, 'adt' => 2],
        ][$severity]);
        $startDay = mt_rand(14, 80);
        $treated = $startDay < $until && ! $this->chance(3);
        if ($treated) {
            $margin = $main === 'radical_prostatectomy' ? $this->pick(['negative' => 10 - $severity, 'positive' => 2 + $severity]) : null;
            $p->treatments()->create(['type' => $main, 'happened_on' => $dx->copy()->addDays($startDay), 'doctor_id' => $main === 'ebrt' ? $radiation : $urologist, 'margin' => $margin,
                'ended_on' => $main === 'ebrt' && $startDay + 50 < $until ? $dx->copy()->addDays($startDay + 50) : null,
                'details' => ['radical_prostatectomy' => 'Laparoscopic approach with bilateral lymph node dissection.', 'ebrt' => '78 Gy in 39 fractions.', 'adt' => 'LHRH agonist every 3 months.'][$main] ?? null]);
            if ($meta && $this->chance(30) && $startDay + 30 < $until) {
                $p->treatments()->create(['type' => $this->pick(['chemotherapy' => 1, 'arpi' => 1]), 'happened_on' => $dx->copy()->addDays($startDay + 30), 'doctor_id' => $urologist]);
            }
        }
        $p->imagings()->create(['modality' => 'mri', 'happened_on' => $dx->copy()->subDays(mt_rand(1, 15)), 'result' => 'positive', 'findings' => 'Lesion in the peripheral zone.']);
        if ($severity >= 2 || $meta) {
            $p->imagings()->create(['modality' => $this->pick(['bone_scan' => 8, 'psma_pet' => 2]), 'happened_on' => $dx->copy()->addDays(min(9, $until)), 'result' => $meta ? 'positive' : 'negative',
                'findings' => $meta ? 'Multiple foci of uptake in the axial skeleton.' : 'No suspicious uptake.']);
        }

        // PSA: diagnosis value, a fall after treatment, then flat or rising.
        $p->psaResults()->create(['happened_on' => $dx, 'value' => $psa]);
        $rises = $this->chance($meta ? 55 : 6 + $severity * 6);
        $riseFrom = mt_rand(300, 900);
        for ($day = $startDay + mt_rand(60, 90); $treated && $day <= $until; $day += mt_rand(85, 190)) {
            $since = $day - $startDay;
            $value = match (true) {
                $main === 'active_surveillance' => $psa * (1 + $since / 2500) * exp($this->normal(0, 0.08)),
                $main === 'radical_prostatectomy' => 0.02 + mt_rand(0, 3) / 100,
                $main === 'ebrt' => max(0.25, $psa * exp(-$since / 130)) * exp($this->normal(0, 0.1)),
                default => max($meta ? 0.6 : 0.2, $psa * exp(-$since / 45)) * exp($this->normal(0, 0.15)),
            };
            if ($rises && $since > $riseFrom && $main !== 'active_surveillance') {
                $value += ($main === 'radical_prostatectomy' ? 0.15 : 1.2) * exp(($since - $riseFrom) / 220);
            }
            $on = $dx->copy()->addDays($day);
            $p->psaResults()->create(['happened_on' => $on, 'value' => round(min($value, 4000), 2), 'testosterone' => in_array($main, ['adt', 'orchiectomy']) ? mt_rand(8, 45) : null]);
            $surgery = $main === 'radical_prostatectomy';
            $p->followUps()->create([
                'happened_on' => $on, 'doctor_id' => $urologist,
                'disease_status' => $rises && $since > $riseFrom + 150 && $main !== 'active_surveillance' ? ($meta ? 'crpc' : 'biochemical_recurrence') : ($meta || $main === 'active_surveillance' ? 'stable' : 'no_evidence'),
                'ipss' => max(0, min(35, (int) round($this->normal($surgery ? 6 : 11, 3)))),
                'iief5' => $this->chance(30) ? null : max(1, min(25, (int) round($this->normal($surgery ? 9 : 13, 4)))),
                'pads_per_day' => $surgery ? max(0, (int) round(3 - $since / 110 + $this->normal(0, 0.6))) : 0,
                'plan' => 'Repeat PSA at the next visit.',
            ]);
        }
    }

    private function chance(int|float $percent): bool
    {
        return mt_rand(1, 100) <= $percent;
    }

    private function pick(array $weights): int|string
    {
        $n = mt_rand(1, (int) array_sum($weights));
        foreach ($weights as $key => $weight) {
            if ($weight > 0 && ($n -= $weight) <= 0) {
                return $key;
            }
        }

        return array_key_first($weights);
    }

    private function normal(float $mean, float $sd): float
    {
        return $mean + $sd * sqrt(-2 * log(mt_rand(1, 1000000) / 1000000)) * cos(2 * M_PI * mt_rand(0, 1000000) / 1000000);
    }
}
