<?php

namespace App\Support;

use App\Models\Patient;
use DateTimeImmutable;
use DateTimeInterface;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\Rule;
use OpenSpout\Reader\XLSX\Reader;
use RuntimeException;

/** Reads a spreadsheet, checks every row and says exactly what is wrong. Saving is a separate, confirmed step. */
class PatientImport
{
    public const COLUMNS = [
        'medical_record_number', 'name', 'date_of_birth', 'nik', 'phone', 'address', 'ethnic_group', 'insurance', 'family_history',
        'consent_status', 'consent_on', 'vital_status', 'died_on', 'cause_of_death',
        'diagnosed_on', 'psa', 'prostate_volume', 'biopsied_on', 'biopsy_method', 'cores_taken', 'cores_positive', 'histology',
        'gleason_primary', 'gleason_secondary', 'ct', 'cn', 'cm', 'ecog', 'treatment_type', 'treatment_on',
    ];

    private const DATES = ['date_of_birth', 'consent_on', 'died_on', 'diagnosed_on', 'biopsied_on', 'treatment_on'];

    /** @return array<int, array{line: int, data: array, problem: ?string}> */
    public static function read(string $path, string $extension): array
    {
        $rows = [];
        $header = null;
        foreach ($extension === 'csv' ? self::csv($path) : self::xlsx($path) as $line => $cells) {
            if (! array_filter($cells, fn ($c) => trim(is_scalar($c) ? (string) $c : 'x') !== '')) {
                continue;
            }
            if ($header === null) {
                $header = array_map(fn ($c) => is_scalar($c) ? strtolower(trim((string) $c)) : '', $cells);
                if ($missing = array_diff(['medical_record_number', 'name', 'date_of_birth'], $header)) {
                    throw new RuntimeException('Missing column: '.implode(', ', $missing).'. Start from the template.');
                }
                if ($unknown = array_diff(array_filter($header), self::COLUMNS)) {
                    throw new RuntimeException('Unknown column: '.implode(', ', $unknown).'. Nothing was read, so no data is silently dropped.');
                }

                continue;
            }
            if (count($rows) >= config('registry.import_max_rows')) {
                throw new RuntimeException('Import at most '.config('registry.import_max_rows').' rows at a time.');
            }
            $data = ['consent_status' => 'pending', 'vital_status' => 'alive'] + array_fill_keys(self::COLUMNS, null);
            $problem = null;
            foreach ($header as $i => $column) {
                if ($column === '') {
                    continue;
                }
                $cell = $cells[$i] ?? null;
                // Excel keeps 15 digits, so a NIK stored as a number has already lost its last one.
                if ($column === 'nik' && (is_int($cell) || is_float($cell))) {
                    $problem = 'NIK is stored as a number, and Excel changes the 16th digit. Format the column as Text and re-enter it.';
                }
                $data[$column] = self::clean($column, $cell);
            }
            $rows[] = ['line' => $line, 'data' => $data, 'problem' => $problem];
        }

        return $rows;
    }

    /**
     * @return array<int, array{line: int, data: array, errors: string[], warnings: string[]}>
     */
    public static function check(array $rows, int $hospitalId): array
    {
        $rules = PatientRules::rules($hospitalId) + [
            'treatment_type' => ['nullable', Rule::in(array_keys(config('registry.treatment'))), 'required_with:treatment_on'],
            'treatment_on' => ['nullable', 'date_format:Y-m-d', 'before_or_equal:today', 'after_or_equal:date_of_birth', 'required_with:treatment_type'],
        ];
        $seen = [];

        return array_map(function (array $row) use ($rules, $hospitalId, &$seen) {
            $d = $row['data'];
            $errors = $row['problem'] ? [$row['problem']] : Validator::make($d, $rules, [], PatientRules::names())->errors()->all();

            foreach (['medical_record_number', 'nik'] as $key) {
                if ($d[$key] === null) {
                    continue;
                }
                $id = $key.':'.mb_strtolower($d[$key]);
                if (isset($seen[$id])) {
                    $errors[] = 'Same '.str_replace('_', ' ', $key)." as row {$seen[$id]} of this file.";
                }
                $seen[$id] ??= $row['line'];
            }

            // Same name and birth date is a hint, never a reason to merge two people.
            $warnings = [];
            if (! $errors) {
                $twin = Patient::where('hospital_id', $hospitalId)->where('name', $d['name'])
                    ->whereDate('date_of_birth', $d['date_of_birth'])->value('registry_code');
                if ($twin) {
                    $warnings[] = "Same name and birth date as $twin. It will be added as a separate patient.";
                }
            }

            return ['line' => $row['line'], 'data' => $d, 'errors' => array_values(array_unique($errors)), 'warnings' => $warnings];
        }, $rows);
    }

    /** Saves the valid rows, all or nothing. */
    public static function save(array $checked, int $hospitalId, int $userId): int
    {
        return DB::transaction(function () use ($checked, $hospitalId, $userId) {
            $saved = 0;
            foreach ($checked as $row) {
                if ($row['errors']) {
                    continue;
                }
                $patient = new Patient($row['data']);
                $patient->hospital_id = $hospitalId;
                $patient->created_by = $userId;
                $patient->save();
                $patient->diagnosis()->create($row['data']);
                if ($row['data']['treatment_type']) {
                    $patient->treatments()->create(['type' => $row['data']['treatment_type'], 'happened_on' => $row['data']['treatment_on']]);
                }
                $saved++;
            }

            return $saved;
        });
    }

    private static function clean(string $column, mixed $value): ?string
    {
        if (in_array($column, self::DATES, true)) {
            if ($value instanceof DateTimeInterface) {
                return $value->format('Y-m-d');
            }
            $value = is_scalar($value) ? trim((string) $value) : '';
            // Slashes and dashes are read day first, as written in Indonesia.
            foreach (['Y-m-d', 'd/m/Y', 'd-m-Y'] as $format) {
                $date = DateTimeImmutable::createFromFormat('!'.$format, $value);
                if ($date && $date->format($format) === $value) {
                    return $date->format('Y-m-d');
                }
            }

            return $value === '' ? null : $value; // left as is, so validation reports it
        }
        if (! is_scalar($value)) {
            return null;
        }
        $value = trim(is_float($value) ? rtrim(rtrim(number_format($value, 3, '.', ''), '0'), '.') : (string) $value);
        if (in_array($column, ['psa', 'prostate_volume'], true) && ! str_contains($value, '.')) {
            $value = str_replace(',', '.', $value);
        }
        if (in_array($column, ['consent_status', 'vital_status'], true) && $value === '') {
            return ['consent_status' => 'pending', 'vital_status' => 'alive'][$column];
        }

        return $value === '' ? null : $value;
    }

    private static function csv(string $path): iterable
    {
        $file = fopen($path, 'r');
        try {
            $first = (string) fgets($file);
            $delimiter = substr_count($first, ';') > substr_count($first, ',') ? ';' : ',';
            rewind($file);
            if (fread($file, 3) !== "\xEF\xBB\xBF") {
                rewind($file);
            }
            for ($line = 1; ($cells = fgetcsv($file, null, $delimiter, '"', '')) !== false; $line++) {
                yield $line => array_map(fn ($c) => mb_check_encoding((string) $c, 'UTF-8') ? $c : mb_convert_encoding($c, 'UTF-8', 'Windows-1252'), $cells);
            }
        } finally {
            fclose($file);
        }
    }

    private static function xlsx(string $path): iterable
    {
        $reader = new Reader;
        $reader->open($path);
        try {
            foreach ($reader->getSheetIterator() as $sheet) {
                foreach ($sheet->getRowIterator() as $line => $row) {
                    yield $line => $row->toArray();
                }
                break; // first sheet only
            }
        } finally {
            $reader->close();
        }
    }
}
