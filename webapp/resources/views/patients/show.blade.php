@php
    $r = config('registry');
    $id = $user->seesIdentity();
    $start = $d->diagnosed_on;
    // Researchers get time since diagnosis instead of dates.
    $when = function ($date) use ($id, $start) {
        if ($id) { return $date->format('j M Y'); }
        if (! $start) { return 'Date withheld'; }
        $months = (int) round($start->diffInDays($date) / 30.4375);
        return $months === 0 ? 'At diagnosis' : abs($months).' mo '.($months > 0 ? 'after' : 'before').' diagnosis';
    };
    $events = collect();
    foreach ($patient->treatments as $t) { $events->push(['treatment', $t, $r['treatment'][$t->type], collect([$t->margin ? 'Margins '.Str::lower($r['margin'][$t->margin]) : null, $id && $t->ended_on ? 'Ended '.$t->ended_on->format('j M Y') : null, $id ? $t->doctor?->name : null])->filter()->join(', '), $id ? ['' => $t->details, 'Complications' => $t->complications] : []]); }
    foreach ($patient->imagings as $t) { $events->push(['imaging', $t, $r['modality'][$t->modality], $t->result ? $r['imaging_result'][$t->result] : '', $id ? ['' => $t->findings] : []]); }
    foreach ($patient->followUps as $t) { $events->push(['follow-up', $t, $t->disease_status ? $r['disease_status'][$t->disease_status] : 'Follow-up visit', collect([$t->ipss !== null ? "IPSS {$t->ipss}" : null, $t->iief5 !== null ? "IIEF-5 {$t->iief5}" : null, $t->pads_per_day !== null ? "{$t->pads_per_day} pads a day" : null, $id ? $t->doctor?->name : null])->filter()->join(', '), $id ? ['Subjective' => $t->subjective, 'Objective' => $t->objective, 'Assessment' => $t->assessment, 'Plan' => $t->plan] : []]); }
    $events = $events->sortByDesc(fn ($e) => $e[1]->happened_on->toDateString())->values();
    $latest = $patient->psaResults->last();
    $flag = $patient->recurrenceFlag();
    $missing = $patient->missingCore();
    $points = $patient->psaResults->map(fn ($p) => ['x' => $start ? round($start->diffInDays($p->happened_on) / 30.4375, 1) : null, 'v' => $p->value, 'l' => $when($p->happened_on)])->filter(fn ($p) => $p['x'] !== null)->values();
    $marks = $patient->treatments->map(fn ($t) => ['x' => $start ? round($start->diffInDays($t->happened_on) / 30.4375, 1) : null, 'l' => $r['treatment'][$t->type]])->filter(fn ($t) => $t['x'] !== null)->values();
@endphp
<x-layout :title="$patient->labelFor($user)">
<div class="head">
  <div><h1>{{ $patient->labelFor($user) }}</h1>
  <p class="lead">@if ($id){{ $patient->registry_code }}, RM {{ $patient->medical_record_number }}, born {{ $patient->date_of_birth->format('j M Y') }}, @endif{{ $patient->hospital->name }}@if ($patient->vital_status === 'deceased'), <strong>deceased{{ $id && $patient->died_on ? ' '.$patient->died_on->format('j M Y') : '' }}</strong>@endif</p></div>
  @can('edit-patients')<div class="actions"><a class="btn" href="{{ route('patients.edit', $patient) }}">Edit patient</a>
  @can('admin')<form method="post" action="{{ route('patients.destroy', $patient) }}" data-confirm="Delete {{ $patient->registry_code }}? An admin can restore it later.">@csrf @method('delete')<button class="btn danger">Delete</button></form>@endcan</div>@endcan
</div>
@if ($flag)<p class="flash bad"><strong>Check for biochemical recurrence.</strong> The PSA pattern meets the usual definition from {{ $id ? \Illuminate\Support\Carbon::parse($flag)->format('j M Y') : $when(\Illuminate\Support\Carbon::parse($flag)) }}. This is an automatic prompt, not a diagnosis.</p>@endif
<dl class="figures five">
  <div><dt>Risk group</dt><dd class="text"><x-risk :group="$d->risk_group" /></dd></div>
  <div><dt>Gleason</dt><dd>{{ $d->gleason() ?? 'Missing' }}</dd>@if ($d->isup)<small>ISUP grade {{ $d->isup }}</small>@endif</div>
  <div><dt>Clinical stage</dt><dd>{{ $d->tnm() ?? 'Missing' }}</dd></div>
  <div><dt>PSA at diagnosis</dt><dd>{{ $d->psa ?? 'Missing' }}</dd>@if ($patient->ageAtDiagnosis() !== null)<small>age {{ ! $id && $patient->ageAtDiagnosis() >= 90 ? '90+' : $patient->ageAtDiagnosis() }}@if ($start), {{ $id ? $start->format('j M Y') : $start->year }}@endif</small>@endif</div>
  <div><dt>Latest PSA</dt><dd>{{ $latest?->value ?? 'None' }}</dd>@if ($latest)<small>{{ $when($latest->happened_on) }}</small>@endif</div>
</dl>
@if ($missing)<p class="flash note">Missing for a complete record: {{ Str::lower(implode(', ', $missing)) }}.</p>@endif
<section>
  <div class="head"><h2>PSA over time</h2>@can('edit-patients')<a class="btn" href="{{ route('records.create', [$patient, 'psa']) }}">Add PSA</a>@endcan</div>
  @if ($points->count() > 1)<div class="chart" data-chart="psa" data-values="{{ json_encode(['points' => $points, 'marks' => $marks]) }}" role="img" aria-label="PSA in ng/mL on a log scale by months since diagnosis. The table below has the numbers."></div><p class="quiet">ng/mL on a log scale, by months since diagnosis. Dashed lines mark the start of a treatment.</p>@endif
  @if ($patient->psaResults->isEmpty())<p class="quiet">No PSA results yet.</p>
  @else<details @if ($points->count() < 2) open @endif><summary>All {{ $patient->psaResults->count() }} results</summary><div class="scroll"><table class="plain"><thead><tr><th>Date</th><th class="num">PSA, ng/mL</th><th class="num">Testosterone, ng/dL</th>@if ($id)<th></th>@endif</tr></thead><tbody>
  @foreach ($patient->psaResults->reverse() as $p)<tr><td>{{ $when($p->happened_on) }}</td><td class="num">{{ $p->value }}</td><td class="num">{{ $p->testosterone }}</td>@if ($id)<td class="num"><a href="{{ route('records.edit', [$patient, 'psa', $p->id]) }}">Edit</a></td>@endif</tr>@endforeach
  </tbody></table></div></details>@endif
</section>
<div class="grid">
<section class="span2">
  <div class="head"><h2>Treatment, imaging and visits</h2>
  @can('edit-patients')<div class="actions"><a class="btn" href="{{ route('records.create', [$patient, 'treatment']) }}">Add treatment</a><a class="btn" href="{{ route('records.create', [$patient, 'imaging']) }}">Add imaging</a><a class="btn" href="{{ route('records.create', [$patient, 'follow-up']) }}">Add visit</a></div>@endcan</div>
  @if ($events->isEmpty())<p class="quiet">Nothing recorded yet.</p>@else
  <ol class="timeline">@foreach ($events as [$type, $rec, $title, $meta, $notes])
    <li class="{{ $type }}"><p class="when">{{ $when($rec->happened_on) }}@if ($id)<a href="{{ route('records.edit', [$patient, $type, $rec->id]) }}" aria-label="Edit {{ $title }}">Edit</a>@endif</p>
    <div><strong>{{ $title }}</strong>@if ($meta)<span class="meta">{{ $meta }}</span>@endif
    @foreach (array_filter($notes) as $k => $text)<p class="pre">@if ($k)<b>{{ $k }}:</b> @endif{{ $text }}</p>@endforeach</div></li>
  @endforeach</ol>@endif
</section>
<section>
  <h2>Details</h2>
  <dl class="facts">
  @foreach (array_filter([
      'NIK' => $id && $patient->nik ? str_repeat('•', 12).substr($patient->nik, -4) : null, 'Phone' => $id ? $patient->phone : null, 'Address' => $id ? $patient->address : null,
      'Ethnic group' => $patient->ethnic_group, 'Insurance' => $r['insurance'][$patient->insurance] ?? null, 'Family history' => $r['family_history'][$patient->family_history] ?? null,
      'Consent' => $r['consent'][$patient->consent_status], 'Biopsy' => collect([$r['biopsy_method'][$d->biopsy_method] ?? null, $d->cores_taken ? "{$d->cores_positive} of {$d->cores_taken} cores positive" : null])->filter()->join(', '),
      'Histology' => $r['histology'][$d->histology] ?? null, 'Prostate volume' => $d->prostate_volume ? "{$d->prostate_volume} mL" : null, 'ECOG' => $d->ecog === null ? null : (string) $d->ecog,
      'Cause of death' => $r['cause_of_death'][$patient->cause_of_death] ?? null,
  ], fn ($v) => $v !== null && $v !== '') as $k => $v)<div><dt>{{ $k }}</dt><dd>{{ $v }}</dd></div>@endforeach
  </dl>
  @if ($id)
  <h2>Files</h2>
  @if ($patient->attachments->isEmpty())<p class="quiet">No files yet.</p>@endif
  <ul class="files">@foreach ($patient->attachments as $f)<li><a href="{{ route('files.show', [$patient, $f->id]) }}" target="_blank" rel="noopener">{{ $r['attachment'][$f->category] }}</a><small>{{ $f->happened_on->format('j M Y') }}, {{ Number::fileSize($f->size) }}</small>
    <form method="post" action="{{ route('files.show', [$patient, $f->id]) }}" data-confirm="Delete this file for good?">@csrf @method('delete')<button class="link">Delete</button></form></li>@endforeach</ul>
  <details @if ($errors->file->any()) open @endif><summary>Add a file</summary>
  <form method="post" action="{{ route('files.store', $patient) }}" enctype="multipart/form-data" class="stack">@csrf
    <x-field name="category" label="Type" :options="$r['attachment']" empty="Choose a type" required bag="file" />
    <x-field name="happened_on" label="Date" type="date" required :max="today()->toDateString()" bag="file" />
    <x-field name="file" label="JPG, PNG or PDF, up to 10 MB" type="file" accept=".jpg,.jpeg,.png,.pdf" required bag="file" />
    <div><button class="btn main">Upload</button></div>
  </form></details>
  @endif
</section>
</div>
</x-layout>
