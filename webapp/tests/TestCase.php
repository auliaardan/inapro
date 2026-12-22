<?php

namespace Tests;

use App\Models\Hospital;
use App\Models\Patient;
use App\Models\User;
use Illuminate\Foundation\Testing\TestCase as BaseTestCase;
use Illuminate\Http\UploadedFile;

abstract class TestCase extends BaseTestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        config(['registry.require_2fa' => false, 'registry.demo' => false]);
    }

    /** A fresh session as this user, as a different person on a different device would have. */
    protected function as(User $user): static
    {
        $this->flushSession();

        return $this->actingAs($user);
    }

    /** Unlike UploadedFile::fake(), this is type-checked by its real content. */
    protected function realFile(string $name, string $content): UploadedFile
    {
        $path = tempnam(sys_get_temp_dir(), 'up');
        file_put_contents($path, $content);

        return new UploadedFile($path, $name, null, null, true);
    }

    protected function hospital(string $code = 'AAA'): Hospital
    {
        return Hospital::firstOrCreate(['code' => $code], ['name' => "Hospital $code", 'city' => 'Jakarta']);
    }

    protected function user(string $role, ?Hospital $hospital = null, array $more = []): User
    {
        static $n = 0;

        return User::create($more + ['name' => ucfirst($role), 'email' => $role.(++$n).'@example.test', 'password' => 'correct-horse-9', 'role' => $role,
            'hospital_id' => $hospital?->id, 'is_active' => true, 'must_change_password' => false]);
    }

    protected function patient(Hospital $hospital, array $patient = [], array $diagnosis = []): Patient
    {
        static $n = 0;
        $n++;
        $p = Patient::create($patient + ['hospital_id' => $hospital->id, 'medical_record_number' => "MRN$n", 'name' => "Patient Number$n", 'date_of_birth' => '1950-06-15',
            'phone' => '0800-555-0101', 'consent_status' => 'obtained', 'consent_on' => '2024-01-10', 'vital_status' => 'alive']);
        $p->diagnosis()->create($diagnosis + ['diagnosed_on' => '2024-01-10', 'psa' => 12, 'gleason_primary' => 3, 'gleason_secondary' => 4, 'ct' => 'T2a', 'cn' => 'N0', 'cm' => 'M0']);

        return $p->refresh();
    }

    protected function form(array $more = []): array
    {
        return $more + ['medical_record_number' => 'NEW1', 'name' => 'New Person', 'date_of_birth' => '1955-03-21', 'consent_status' => 'pending', 'vital_status' => 'alive'];
    }
}
