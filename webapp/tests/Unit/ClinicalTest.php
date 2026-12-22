<?php

namespace Tests\Unit;

use App\Support\Clinical;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

class ClinicalTest extends TestCase
{
    #[DataProvider('grades')]
    public function test_isup_grade(?int $a, ?int $b, ?int $expected): void
    {
        $this->assertSame($expected, Clinical::isup($a, $b));
    }

    public static function grades(): array
    {
        return [[3, 3, 1], [3, 4, 2], [4, 3, 3], [4, 4, 4], [3, 5, 4], [5, 3, 4], [4, 5, 5], [5, 4, 5], [5, 5, 5], [null, 4, null], [3, null, null]];
    }

    #[DataProvider('risks')]
    public function test_risk_group(?float $psa, ?int $isup, ?string $t, ?string $n, ?string $m, ?string $expected): void
    {
        $this->assertSame($expected, Clinical::risk($psa, $isup, $t, $n, $m));
    }

    public static function risks(): array
    {
        return [
            'low' => [9.9, 1, 'T2a', 'N0', 'M0', 'low'],
            'psa 10 is intermediate' => [10, 1, 'T1c', 'N0', 'M0', 'intermediate'],
            'psa 20 is intermediate' => [20, 1, 'T1c', 'N0', 'M0', 'intermediate'],
            'isup 3' => [5, 3, 'T1c', 'N0', 'M0', 'intermediate'],
            'T2b' => [5, 1, 'T2b', 'N0', 'M0', 'intermediate'],
            'psa over 20' => [20.1, 1, 'T1c', 'N0', 'M0', 'high'],
            'isup 4' => [5, 4, 'T1c', 'N0', 'M0', 'high'],
            'T2c' => [5, 1, 'T2c', 'N0', 'M0', 'high'],
            'T3a' => [5, 1, 'T3a', 'N0', 'M0', 'locally_advanced'],
            'N1' => [null, null, null, 'N1', 'M0', 'locally_advanced'],
            'M1 wins over everything' => [5, 1, 'T1c', 'N0', 'M1b', 'metastatic'],
            'not imaged' => [5, 1, 'T1c', 'NX', 'MX', 'low'],
            'missing psa is not guessed' => [null, 1, 'T1c', 'N0', 'M0', null],
            'TX could be locally advanced' => [50, 5, 'TX', 'N0', 'M0', null],
        ];
    }

    public function test_recurrence_after_surgery_needs_two_values_after_six_weeks(): void
    {
        $psa = fn (array $rows) => array_map(fn ($d, $v) => ['date' => $d, 'value' => $v], array_keys($rows), $rows);
        $this->assertSame('2024-10-01', Clinical::recurrence($psa(['2024-01-20' => 5.0, '2024-04-01' => 0.05, '2024-07-01' => 0.2, '2024-10-01' => 0.3]), '2024-01-10', null));
        $this->assertNull(Clinical::recurrence($psa(['2024-04-01' => 0.3, '2024-07-01' => 0.1, '2024-10-01' => 0.3]), '2024-01-10', null));
        $this->assertNull(Clinical::recurrence($psa(['2024-01-15' => 4.0, '2024-01-30' => 1.0, '2024-04-01' => 0.05]), '2024-01-10', null));
    }

    public function test_recurrence_after_radiotherapy_is_nadir_plus_two(): void
    {
        $rows = [['date' => '2024-01-01', 'value' => 15.0], ['date' => '2024-06-01', 'value' => 1.5], ['date' => '2024-12-01', 'value' => 0.5], ['date' => '2025-06-01', 'value' => 2.4]];
        $this->assertNull(Clinical::recurrence($rows, null, '2024-02-01'));
        $this->assertSame('2025-12-01', Clinical::recurrence([...$rows, ['date' => '2025-12-01', 'value' => 2.5]], null, '2024-02-01'));
        $this->assertNull(Clinical::recurrence([...$rows, ['date' => '2025-12-01', 'value' => 9.0]], '2024-01-15', '2024-02-01'));
    }

    /** Worked by hand: deaths at 6 (three, plus one censored), 7 and 10 among ten patients. */
    public function test_kaplan_meier(): void
    {
        $steps = Clinical::kaplanMeier([[6.0, true], [6.0, true], [6.0, true], [6.0, false], [7.0, true], [9.0, false], [10.0, true], [10.0, false], [11.0, false], [13.0, false]]);
        $this->assertSame([10, 10, 6, 4], array_column($steps, 'n'));
        $this->assertEqualsWithDelta([1, 0.7, 0.7 * 5 / 6, 0.7 * 5 / 6 * 3 / 4], array_column($steps, 's'), 1e-9);
    }
}
