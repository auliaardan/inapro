<?php

namespace App\Support;

use App\Models\Patient;
use App\Models\User;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;

class RegistryStats
{
    private Collection $patients;

    public function __construct(User $user, array $filters)
    {
        $this->patients = Patient::visibleTo($user)
            ->select(['id', 'registry_code', 'name', 'hospital_id', 'date_of_birth', 'consent_status', 'vital_status', 'died_on'])
            ->with(['diagnosis', 'treatments:id,patient_id,type,happened_on'])
            ->withLastContact()
            ->when($filters['hospital_id'] ?? null, fn ($q, $id) => $q->where('hospital_id', $id))
            ->when($filters['from'] ?? null, fn ($q, $y) => $q->whereRelation('diagnosis', 'diagnosed_on', '>=', "$y-01-01"))
            ->when($filters['to'] ?? null, fn ($q, $y) => $q->whereRelation('diagnosis', 'diagnosed_on', '<=', "$y-12-31"))
            ->get();
    }

    public function all(): array
    {
        $n = $this->patients->count();
        $dx = $this->patients->pluck('diagnosis')->filter();
        $staged = $dx->filter(fn ($d) => $d->cm && $d->cm !== 'MX');
        $psa = $dx->pluck('psa')->filter(fn ($v) => $v !== null);
        $missing = $this->patients->mapWithKeys(fn ($p) => [$p->id => $p->missingCore()]);
        $cutoff = today()->subMonths(config('registry.follow_up_months'));
        $overdue = $this->patients
            ->filter(fn ($p) => $p->vital_status === 'alive' && $p->lastContact()?->lt($cutoff))
            ->sortBy(fn ($p) => $p->lastContact());

        $count = fn (Collection $values, array $labels) => collect($labels)
            ->map(fn ($label, $key) => ['label' => $label, 'value' => $values->filter(fn ($v) => $v !== null && (string) $v === (string) $key)->count()])->values()->all();
        $first = $this->patients->map(fn ($p) => $p->treatments->first()?->type)->filter();

        return [
            'total' => $n,
            'recent' => $dx->filter(fn ($d) => $d->diagnosed_on?->gte(today()->subYear()))->count(),
            'metastatic' => $staged->count() ? round(100 * $staged->filter(fn ($d) => str_starts_with($d->cm, 'M1'))->count() / $staged->count()) : null,
            'staged' => $staged->count(),
            'median_psa' => $psa->median(),
            'complete' => $n ? round(100 * $missing->filter(fn ($m) => ! $m)->count() / $n) : null,
            'quarters' => $this->quarters($dx),
            'risk' => $count($dx->pluck('risk_group'), config('registry.risk')),
            'unclassified' => $n - $dx->whereNotNull('risk_group')->count(),
            'isup' => $count($dx->pluck('isup'), [1 => 'Grade 1 (3+3)', 2 => 'Grade 2 (3+4)', 3 => 'Grade 3 (4+3)', 4 => 'Grade 4 (sum 8)', 5 => 'Grade 5 (sum 9-10)']),
            'psa' => $this->psaBands($psa),
            'treatment' => collect($count($first, config('registry.treatment')))->filter(fn ($r) => $r['value'] > 0)->sortByDesc('value')->values()->all(),
            'missing' => collect(['Diagnosis date', 'PSA at diagnosis', 'Gleason score', 'T stage', 'N stage', 'M stage', 'Any treatment', 'Consent'])
                ->map(fn ($f) => ['label' => $f, 'value' => $n ? (int) round(100 * $missing->filter(fn ($m) => in_array($f, $m, true))->count() / $n) : 0])
                ->sortByDesc('value')->values()->all(),
            'overdue' => $overdue->take(6)->values(),
            'overdue_total' => $overdue->count(),
            'survival' => $this->survival(),
        ];
    }

    private function quarters(Collection $dx): array
    {
        $from = today()->startOfQuarter()->subQuarters(11);
        $counts = $dx->filter(fn ($d) => $d->diagnosed_on?->gte($from))->countBy(fn ($d) => $d->diagnosed_on->year.'-'.$d->diagnosed_on->quarter);

        return collect(range(0, 11))->map(function ($i) use ($from, $counts) {
            /** @var Carbon $q */
            $q = $from->copy()->addQuarters($i);

            return ['label' => "Q{$q->quarter} {$q->year}", 'value' => $counts["{$q->year}-{$q->quarter}"] ?? 0];
        })->all();
    }

    private function psaBands(Collection $psa): array
    {
        return collect([['Under 4', 0, 4], ['4 to 9.9', 4, 10], ['10 to 19.9', 10, 20], ['20 to 99.9', 20, 100], ['100 or more', 100, INF]])
            ->map(fn ($b) => ['label' => $b[0], 'value' => $psa->filter(fn ($v) => $v >= $b[1] && $v < $b[2])->count()])->all();
    }

    /** Overall survival in months from diagnosis, for non-metastatic and metastatic disease. */
    private function survival(): array
    {
        $groups = ['Non-metastatic' => [], 'Metastatic' => []];
        foreach ($this->patients as $p) {
            $start = $p->diagnosis?->diagnosed_on;
            $end = $p->died_on ?? $p->lastContact();
            if (! $start || ! $p->diagnosis->risk_group || ! $end || $end->lt($start)) {
                continue;
            }
            $groups[$p->diagnosis->risk_group === 'metastatic' ? 'Metastatic' : 'Non-metastatic'][] = [(float) round($start->diffInDays($end) / 30.4375, 2), $p->died_on !== null];
        }

        return collect($groups)->filter()->map(function ($subjects, $name) {
            // Stop at five years, or earlier once fewer than five patients remain: the tail means nothing.
            $times = collect($subjects)->pluck(0)->sortDesc()->values();
            $until = min(60, count($times) >= 5 ? $times[4] : 0);

            return [
                'name' => $name, 'n' => count($subjects), 'until' => $until,
                'steps' => array_values(array_filter(Clinical::kaplanMeier($subjects), fn ($s) => $s['t'] <= $until)),
                'at_risk' => collect([0, 12, 24, 36, 48, 60])->map(fn ($m) => $times->filter(fn ($t) => $t >= $m)->count())->all(),
            ];
        })->filter(fn ($g) => $g['until'] > 0)->values()->all();
    }
}
