<?php

namespace App\Support;

use App\Models\AuditLog;
use App\Models\Patient;
use Illuminate\Support\Str;

class Audit
{
    /** Record who did what. Never pass clinical values or identifiers in $detail. */
    public static function log(string $action, ?string $subject = null, Patient|int|null $patient = null, ?string $detail = null): void
    {
        $user = auth()->user();

        AuditLog::create([
            'user_id' => $user?->id,
            'user_label' => $user ? "{$user->name} ({$user->role})" : null,
            'action' => $action,
            'subject' => $subject,
            'patient_id' => $patient instanceof Patient ? $patient->id : $patient,
            'detail' => $detail === null ? null : Str::limit($detail, 990),
            'ip' => app()->runningInConsole() && ! app()->runningUnitTests() ? 'console' : request()->ip(),
        ]);
    }
}
