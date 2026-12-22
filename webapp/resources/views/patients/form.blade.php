@php($r = config('registry'))
<x-layout :title="$patient->exists ? 'Edit patient' : 'Add patient'">
<h1>{{ $patient->exists ? "Edit {$patient->name}" : 'Add patient' }}</h1>
<p class="lead">Fields marked * are required. Leave anything you do not know empty and complete it later.</p>
<form method="post" action="{{ $patient->exists ? route('patients.update', $patient) : route('patients.store') }}" class="sheet" data-dirty>
@csrf @if ($patient->exists) @method('put') @endif
<fieldset><legend>Patient</legend><div class="fields">
  @if ($hospitals && ! $patient->exists)<x-field name="hospital_id" label="Hospital" :options="$hospitals->all()" empty="Choose a hospital" required />@endif
  <x-field name="medical_record_number" label="Medical record number" :value="$patient->medical_record_number" required maxlength="40" />
  <x-field name="name" label="Full name" :value="$patient->name" required maxlength="150" />
  <x-field name="date_of_birth" label="Date of birth" type="date" :value="$patient->date_of_birth" required :max="today()->toDateString()" />
  <x-field name="nik" label="NIK" :value="$patient->nik" hint="16 digits. Stored encrypted." inputmode="numeric" maxlength="16" autocomplete="off" />
  <x-field name="phone" label="Phone" :value="$patient->phone" maxlength="25" />
  <x-field name="address" label="Address" :value="$patient->address" maxlength="255" />
  <x-field name="ethnic_group" label="Ethnic group" :value="$patient->ethnic_group" maxlength="60" />
  <x-field name="insurance" label="Health insurance" :value="$patient->insurance" :options="$r['insurance']" />
  <x-field name="family_history" label="Prostate cancer in the family" :value="$patient->family_history" :options="$r['family_history']" />
</div></fieldset>
<fieldset><legend>Consent</legend><p class="quiet">Researchers see this patient only when consent is obtained or waived.</p><div class="fields">
  <x-field name="consent_status" label="Research consent" :value="$patient->consent_status" :options="$r['consent']" required />
  <x-field name="consent_on" label="Consent date" type="date" :value="$patient->consent_on" data-when="consent_status=obtained" />
</div></fieldset>
<fieldset><legend>Diagnosis</legend><div class="fields">
  <x-field name="diagnosed_on" label="Date of diagnosis" type="date" :value="$d->diagnosed_on" hint="Usually the date of the pathology report." />
  <x-field name="psa" label="PSA at diagnosis, ng/mL" type="number" step="0.001" min="0" :value="$d->psa" />
  <x-field name="prostate_volume" label="Prostate volume, mL" type="number" step="0.1" min="1" :value="$d->prostate_volume" />
  <x-field name="ecog" label="ECOG performance status" :value="$d->ecog" :options="[0 => '0, fully active', 1 => '1, light work', 2 => '2, up over half the day', 3 => '3, in bed over half the day', 4 => '4, bedbound']" />
</div></fieldset>
<fieldset><legend>Biopsy</legend><div class="fields">
  <x-field name="biopsied_on" label="Biopsy date" type="date" :value="$d->biopsied_on" />
  <x-field name="biopsy_method" label="Method" :value="$d->biopsy_method" :options="$r['biopsy_method']" />
  <x-field name="cores_taken" label="Cores taken" type="number" min="1" max="100" :value="$d->cores_taken" />
  <x-field name="cores_positive" label="Cores positive" type="number" min="0" max="100" :value="$d->cores_positive" />
  <x-field name="histology" label="Histology" :value="$d->histology" :options="$r['histology']" />
  <x-field name="gleason_primary" label="Gleason, primary pattern" :value="$d->gleason_primary" :options="$r['gleason']" />
  <x-field name="gleason_secondary" label="Gleason, secondary pattern" :value="$d->gleason_secondary" :options="$r['gleason']" hint="ISUP grade is worked out for you." />
</div></fieldset>
<fieldset><legend>Clinical stage</legend><p class="quiet">The risk group is worked out from PSA, Gleason and stage. X means not assessed.</p><div class="fields">
  <x-field name="ct" label="T stage" :value="$d->ct" :options="$r['ct']" />
  <x-field name="cn" label="N stage" :value="$d->cn" :options="$r['cn']" />
  <x-field name="cm" label="M stage" :value="$d->cm" :options="$r['cm']" />
</div></fieldset>
<fieldset><legend>Outcome</legend><div class="fields">
  <x-field name="vital_status" label="Vital status" :value="$patient->vital_status" :options="$r['vital_status']" required />
  <x-field name="died_on" label="Date of death" type="date" :value="$patient->died_on" data-when="vital_status=deceased" />
  <x-field name="cause_of_death" label="Cause of death" :value="$patient->cause_of_death" :options="$r['cause_of_death']" data-when="vital_status=deceased" />
</div></fieldset>
<div class="actions"><button class="btn main">Save patient</button><a class="btn" href="{{ $patient->exists ? route('patients.show', $patient) : route('patients.index') }}">Cancel</a></div>
</form>
</x-layout>
