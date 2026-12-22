<?php

namespace App\Models;

use App\Support\Audit;

/** Logs create/update/delete with the names of changed fields, never their values. */
trait Audited
{
    public static function bootAudited(): void
    {
        foreach (['created', 'updated', 'deleted'] as $event) {
            static::$event(function ($model) use ($event) {
                $fields = null;
                if ($event === 'updated') {
                    $fields = implode(', ', array_diff(array_keys($model->getChanges()), [
                        'updated_at', 'remember_token', 'last_login_at', 'two_factor_last_used', 'nik_hash', 'password',
                    ]));
                    if ($fields === '') {
                        return;
                    }
                }
                $patient = $model instanceof Patient ? $model->id : ($model->patient_id ?? null);
                Audit::log($event, class_basename($model).' #'.$model->getKey(), $patient, $fields);
            });
        }
    }
}
