<?php

namespace App\Support;

/** Derived clinical values. Pure functions, covered by tests/Unit/ClinicalTest.php. */
class Clinical
{
    /** ISUP grade group from the two Gleason patterns. */
    public static function isup(?int $primary, ?int $secondary): ?int
    {
        if (! $primary || ! $secondary) {
            return null;
        }

        return match (true) {
            $primary + $secondary <= 6 => 1,
            $primary === 3 && $secondary === 4 => 2,
            $primary === 4 && $secondary === 3 => 3,
            $primary + $secondary === 8 => 4,
            default => 5,
        };
    }

    /**
     * EAU-style risk group. Returns null when the data cannot rule out a higher group,
     * rather than guessing. NX and MX count as "no evidence of", as in routine practice
     * where low-risk patients are not imaged.
     */
    public static function risk(?float $psa, ?int $isup, ?string $t, ?string $n, ?string $m): ?string
    {
        if ($m !== null && str_starts_with($m, 'M1')) {
            return 'metastatic';
        }
        if ($n === 'N1' || in_array($t, ['T3a', 'T3b', 'T4'], true)) {
            return 'locally_advanced';
        }
        if ($psa === null || $isup === null || $t === null || $t === 'TX') {
            return null;
        }

        return match (true) {
            $psa > 20 || $isup >= 4 || $t === 'T2c' => 'high',
            $psa >= 10 || $isup >= 2 || $t === 'T2b' => 'intermediate',
            default => 'low',
        };
    }

    /**
     * Flag a PSA pattern that meets the usual biochemical recurrence definitions:
     * two consecutive values >= 0.2 after prostatectomy (from 6 weeks on), or
     * nadir + 2 after radiotherapy (Phoenix). A prompt to review, not a diagnosis.
     *
     * @param  array<int, array{date: string, value: float}>  $psa  oldest first, ISO dates
     */
    public static function recurrence(array $psa, ?string $surgeryOn, ?string $radiotherapyOn): ?string
    {
        // Radiotherapy after surgery is usually salvage or adjuvant: neither rule fits cleanly.
        if ($surgeryOn && $radiotherapyOn) {
            return null;
        }

        if ($surgeryOn) {
            $from = date('Y-m-d', strtotime($surgeryOn.' +42 days'));
            $run = 0;
            foreach ($psa as $p) {
                if ($p['date'] < $from) {
                    continue;
                }
                $run = $p['value'] >= 0.2 ? $run + 1 : 0;
                if ($run === 2) {
                    return $p['date'];
                }
            }
        }

        if ($radiotherapyOn) {
            $nadir = null;
            foreach ($psa as $p) {
                if ($p['date'] <= $radiotherapyOn) {
                    continue;
                }
                if ($nadir !== null && $p['value'] >= $nadir + 2) {
                    return $p['date'];
                }
                $nadir = $nadir === null ? $p['value'] : min($nadir, $p['value']);
            }
        }

        return null;
    }

    /**
     * Kaplan-Meier estimate.
     *
     * @param  array<int, array{0: float, 1: bool}>  $subjects  [time, event happened]
     * @return array<int, array{t: float, s: float, n: int}> one step per event time, n = number at risk just before
     */
    public static function kaplanMeier(array $subjects): array
    {
        usort($subjects, fn ($a, $b) => $a[0] <=> $b[0]);
        $steps = [['t' => 0.0, 's' => 1.0, 'n' => count($subjects)]];
        $s = 1.0;
        $total = count($subjects);

        for ($i = 0; $i < $total;) {
            $t = $subjects[$i][0];
            $atRisk = $total - $i;
            $events = 0;
            for (; $i < $total && $subjects[$i][0] === $t; $i++) {
                $events += $subjects[$i][1] ? 1 : 0;
            }
            if ($events > 0) {
                $s *= 1 - $events / $atRisk;
                $steps[] = ['t' => $t, 's' => $s, 'n' => $atRisk];
            }
        }

        return $steps;
    }
}
