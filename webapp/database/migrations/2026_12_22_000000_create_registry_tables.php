<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('doctors', function (Blueprint $table) {
            $table->id();
            $table->foreignId('hospital_id')->constrained()->restrictOnDelete();
            $table->string('name', 150);
            $table->string('specialty', 100);
            $table->timestamps();
        });

        Schema::create('patients', function (Blueprint $table) {
            $table->id();
            $table->string('registry_code', 20)->nullable()->unique();
            $table->foreignId('hospital_id')->constrained()->restrictOnDelete();
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->string('medical_record_number', 40);
            $table->string('name', 150)->index();
            $table->date('date_of_birth');
            $table->text('nik')->nullable();                      // encrypted
            $table->string('nik_hash', 64)->nullable()->unique(); // keyed hash, for duplicate checks
            $table->text('phone')->nullable();                    // encrypted
            $table->text('address')->nullable();                  // encrypted
            $table->string('ethnic_group', 60)->nullable();
            $table->string('insurance', 20)->nullable();
            $table->string('family_history', 10)->nullable();
            $table->string('consent_status', 20)->default('pending')->index();
            $table->date('consent_on')->nullable();
            $table->string('vital_status', 10)->default('alive');
            $table->date('died_on')->nullable();
            $table->string('cause_of_death', 20)->nullable();
            $table->timestamps();
            $table->softDeletes();
            $table->unique(['hospital_id', 'medical_record_number']);
        });

        Schema::create('diagnoses', function (Blueprint $table) {
            $table->id();
            $table->foreignId('patient_id')->unique()->constrained()->cascadeOnDelete();
            $table->date('diagnosed_on')->nullable()->index();
            $table->string('icd10', 10)->default('C61');
            $table->decimal('psa', 9, 3)->nullable();
            $table->decimal('prostate_volume', 6, 1)->nullable();
            $table->date('biopsied_on')->nullable();
            $table->string('biopsy_method', 20)->nullable();
            $table->unsignedSmallInteger('cores_taken')->nullable();
            $table->unsignedSmallInteger('cores_positive')->nullable();
            $table->string('histology', 20)->nullable();
            $table->unsignedTinyInteger('gleason_primary')->nullable();
            $table->unsignedTinyInteger('gleason_secondary')->nullable();
            $table->unsignedTinyInteger('isup')->nullable();      // derived
            $table->string('ct', 4)->nullable();
            $table->string('cn', 4)->nullable();
            $table->string('cm', 4)->nullable();
            $table->unsignedTinyInteger('ecog')->nullable();
            $table->string('risk_group', 20)->nullable()->index(); // derived
            $table->timestamps();
        });

        Schema::create('psa_results', function (Blueprint $table) {
            $table->id();
            $table->foreignId('patient_id')->constrained()->cascadeOnDelete();
            $table->date('happened_on');
            $table->decimal('value', 9, 3);
            $table->decimal('testosterone', 8, 2)->nullable();
            $table->timestamps();
            $table->index(['patient_id', 'happened_on']);
        });

        Schema::create('treatments', function (Blueprint $table) {
            $table->id();
            $table->foreignId('patient_id')->constrained()->cascadeOnDelete();
            $table->foreignId('doctor_id')->nullable()->constrained()->restrictOnDelete();
            $table->string('type', 30)->index();
            $table->date('happened_on');
            $table->date('ended_on')->nullable();
            $table->string('margin', 20)->nullable();
            $table->text('details')->nullable();
            $table->text('complications')->nullable();
            $table->timestamps();
            $table->index(['patient_id', 'happened_on']);
        });

        Schema::create('imagings', function (Blueprint $table) {
            $table->id();
            $table->foreignId('patient_id')->constrained()->cascadeOnDelete();
            $table->string('modality', 20);
            $table->date('happened_on');
            $table->string('result', 20)->nullable();
            $table->text('findings')->nullable();
            $table->timestamps();
            $table->index(['patient_id', 'happened_on']);
        });

        Schema::create('follow_ups', function (Blueprint $table) {
            $table->id();
            $table->foreignId('patient_id')->constrained()->cascadeOnDelete();
            $table->foreignId('doctor_id')->nullable()->constrained()->restrictOnDelete();
            $table->date('happened_on');
            $table->string('disease_status', 30)->nullable();
            $table->unsignedTinyInteger('ipss')->nullable();
            $table->unsignedTinyInteger('iief5')->nullable();
            $table->unsignedTinyInteger('pads_per_day')->nullable();
            $table->text('subjective')->nullable();
            $table->text('objective')->nullable();
            $table->text('assessment')->nullable();
            $table->text('plan')->nullable();
            $table->timestamps();
            $table->index(['patient_id', 'happened_on']);
        });

        Schema::create('attachments', function (Blueprint $table) {
            $table->id();
            $table->foreignId('patient_id')->constrained()->cascadeOnDelete();
            $table->string('category', 20);
            $table->date('happened_on');
            $table->string('path');
            $table->string('original_name');
            $table->string('mime', 60);
            $table->unsignedInteger('size');
            $table->timestamps();
        });

        // No foreign keys: the trail must survive deletion of what it describes.
        Schema::create('audit_logs', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('user_id')->nullable()->index();
            $table->string('user_label')->nullable();
            $table->string('action', 40)->index();
            $table->string('subject', 60)->nullable();
            $table->unsignedBigInteger('patient_id')->nullable()->index();
            $table->string('detail', 1000)->nullable();
            $table->string('ip', 45)->nullable();
            $table->timestamp('created_at')->index();
        });
    }

    public function down(): void
    {
        foreach (['audit_logs', 'attachments', 'follow_ups', 'imagings', 'treatments', 'psa_results', 'diagnoses', 'patients', 'doctors'] as $table) {
            Schema::dropIfExists($table);
        }
    }
};
