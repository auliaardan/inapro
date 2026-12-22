@php($r = config('registry'))
<x-layout :title="$title">
<p><a href="{{ route('patients.show', $patient) }}">Back to {{ $patient->name }}</a></p>
<h1>{{ $record->exists ? 'Edit' : 'Add' }} {{ $type === 'psa' ? $title : Str::lower($title) }}</h1>
<form method="post" action="{{ $record->exists ? route('records.edit', [$patient, $type, $record->id]) : route('records.store', [$patient, $type]) }}" class="sheet narrow" data-dirty>
@csrf @if ($record->exists) @method('put') @endif
<div class="fields">
  <x-field name="happened_on" :label="$type === 'treatment' ? 'Start date' : 'Date'" type="date" :value="$record->happened_on" required :max="today()->toDateString()" />
@if ($type === 'psa')
  <x-field name="value" label="PSA, ng/mL" type="number" step="0.001" min="0" :value="$record->value" required hint="For results such as &lt;0.01, enter 0.01." />
  <x-field name="testosterone" label="Testosterone, ng/dL" type="number" step="0.01" min="0" :value="$record->testosterone" />
@elseif ($type === 'treatment')
  <x-field name="type" label="Treatment" :value="$record->type" :options="$r['treatment']" empty="Choose a treatment" required />
  <x-field name="ended_on" label="End date" type="date" :value="$record->ended_on" hint="Leave empty if ongoing or a single procedure." />
  <x-field name="doctor_id" label="Doctor" :value="$record->doctor_id" :options="$doctors->all()" />
  <x-field name="margin" label="Surgical margins" :value="$record->margin" :options="$r['margin']" data-when="type=radical_prostatectomy" />
  <x-field name="details" label="Details" type="textarea" :value="$record->details" hint="For example dose, drug or approach." />
  <x-field name="complications" label="Complications" type="textarea" :value="$record->complications" />
@elseif ($type === 'imaging')
  <x-field name="modality" label="Imaging type" :value="$record->modality" :options="$r['modality']" empty="Choose a type" required />
  <x-field name="result" label="Result" :value="$record->result" :options="$r['imaging_result']" />
  <x-field name="findings" label="Findings" type="textarea" :value="$record->findings" />
@else
  <x-field name="doctor_id" label="Doctor" :value="$record->doctor_id" :options="$doctors->all()" />
  <x-field name="disease_status" label="Disease status" :value="$record->disease_status" :options="$r['disease_status']" />
  <x-field name="ipss" label="IPSS, 0 to 35" type="number" min="0" max="35" :value="$record->ipss" />
  <x-field name="iief5" label="IIEF-5, 1 to 25" type="number" min="1" max="25" :value="$record->iief5" />
  <x-field name="pads_per_day" label="Pads per day" type="number" min="0" max="20" :value="$record->pads_per_day" />
  @foreach (['subjective' => 'Subjective', 'objective' => 'Objective', 'assessment' => 'Assessment', 'plan' => 'Plan'] as $k => $l)<x-field :name="$k" :label="$l" type="textarea" :value="$record->$k" />@endforeach
@endif
</div>
<div class="actions"><button class="btn main">Save</button><a class="btn" href="{{ route('patients.show', $patient) }}">Cancel</a></div>
</form>
@if ($record->exists)
<form method="post" action="{{ route('records.edit', [$patient, $type, $record->id]) }}" data-confirm="Delete this record? This cannot be undone.">@csrf @method('delete')<button class="btn danger">Delete this record</button></form>
@endif
</x-layout>
