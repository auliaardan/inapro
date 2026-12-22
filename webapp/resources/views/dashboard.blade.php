<x-layout title="Dashboard">
<div class="head">
  <div><h1>{{ number_format($s['total']) }} {{ Str::plural('patient', $s['total']) }}@if ($user->role === 'clinician') at {{ $user->hospital->name }}@endif</h1>
  <p class="lead">{{ $s['recent'] }} diagnosed in the last 12 months.@if ($user->isResearcher()) Showing only patients with consent or an ethics waiver.@endif</p></div>
  <form class="filters" method="get">
    @if ($hospitals->isNotEmpty())
    <label>Hospital<select name="hospital_id" data-submit><option value="">All hospitals</option>@foreach ($hospitals as $h)<option value="{{ $h->id }}" @selected(request('hospital_id') == $h->id)>{{ $h->name }}</option>@endforeach</select></label>
    @endif
    @foreach (['from' => 'Diagnosed from', 'to' => 'to'] as $name => $label)
    <label>{{ $label }}<select name="{{ $name }}" data-submit><option value="">Any year</option>@for ($y = now()->year; $y >= now()->year - 15; $y--)<option @selected(request($name) == $y)>{{ $y }}</option>@endfor</select></label>
    @endforeach
    <noscript><button class="btn">Apply</button></noscript>
  </form>
</div>
@if ($s['total'] === 0)
<section class="empty"><h2>No patients here yet</h2><p>@can('edit-patients')<a href="{{ route('patients.create') }}">Add a patient</a> or <a href="{{ route('import') }}">import a spreadsheet</a>.@else Try a wider filter.@endcan</p></section>
@else
<dl class="figures">
  <div><dt>Metastatic at diagnosis</dt><dd>{{ $s['metastatic'] === null ? 'n/a' : $s['metastatic'].'%' }}</dd><small>of {{ $s['staged'] }} with a known M stage</small></div>
  <div><dt>Median PSA at diagnosis</dt><dd>{{ $s['median_psa'] === null ? 'n/a' : round($s['median_psa'], 1) }}</dd><small>ng/mL</small></div>
  <div><dt>Complete core records</dt><dd>{{ $s['complete'] }}%</dd><small><a href="{{ route('patients.index', ['show' => 'incomplete']) }}">See incomplete records</a></small></div>
  <div><dt>Follow-up overdue</dt><dd>{{ $s['overdue_total'] }}</dd><small>no contact for over {{ config('registry.follow_up_months') }} months</small></div>
</dl>
<div class="grid">
  <section class="span2"><h2>Overall survival from diagnosis</h2>
    @if ($s['survival'])
    <p class="key">@foreach ($s['survival'] as $i => $g)<span><i class="k{{ $g['name'] === 'Metastatic' ? 2 : 1 }}"></i>{{ $g['name'] }} ({{ $g['n'] }})</span>@endforeach</p>
    <div class="chart" data-chart="survival" data-values="{{ json_encode($s['survival']) }}" role="img" aria-label="Kaplan-Meier survival curves. The table below has the numbers."></div>
    <div class="scroll"><table class="plain"><thead><tr><th>Still followed at</th>@foreach ([0, 12, 24, 36, 48, 60] as $m)<th class="num">{{ $m }} mo</th>@endforeach</tr></thead>
    <tbody>@foreach ($s['survival'] as $g)<tr><th scope="row">{{ $g['name'] }}</th>@foreach ($g['at_risk'] as $v)<td class="num">{{ $v }}</td>@endforeach</tr>@endforeach</tbody></table></div>
    <p class="quiet">Kaplan-Meier estimate, unadjusted. Curves stop when fewer than five patients remain.</p>
    @else<p class="quiet">Needs at least five staged patients with follow-up in a group.</p>@endif
  </section>
  <section><h2>Risk group at diagnosis</h2><x-bars :rows="$s['risk']" ramp />
    <p class="quiet">{{ $s['unclassified'] }} not classified because PSA, Gleason or T stage is missing.</p></section>
  <section class="span2"><h2>New diagnoses by quarter</h2>
    <div class="chart short" data-chart="columns" data-values="{{ json_encode($s['quarters']) }}" role="img" aria-label="New diagnoses per quarter. The table below has the numbers."></div>
    <details><summary>Show as a table</summary><div class="scroll"><table class="plain"><tbody>@foreach ($s['quarters'] as $q)<tr><th scope="row">{{ $q['label'] }}</th><td class="num">{{ $q['value'] }}</td></tr>@endforeach</tbody></table></div></details></section>
  <section><h2>ISUP grade</h2><x-bars :rows="$s['isup']" /></section>
  <section><h2>First treatment</h2><x-bars :rows="$s['treatment']" /></section>
  <section><h2>PSA at diagnosis, ng/mL</h2><x-bars :rows="$s['psa']" /></section>
  <section><h2>Missing data</h2><x-bars :rows="$s['missing']" unit="%" :max="100" /></section>
</div>
@if ($s['overdue_total'])
<section><h2>Longest without contact</h2>
<div class="scroll"><table class="list"><thead><tr><th>Patient</th><th>Risk group</th><th>Last contact</th></tr></thead><tbody>
@foreach ($s['overdue'] as $p)<tr><td><a href="{{ route('patients.show', $p) }}">{{ $p->labelFor($user) }}</a></td><td><x-risk :group="$p->diagnosis?->risk_group" /></td><td>{{ $user->seesIdentity() ? $p->lastContact()->format('j M Y') : $p->lastContact()->year }}</td></tr>@endforeach
</tbody></table></div>
<p><a href="{{ route('patients.index', ['show' => 'overdue']) }}">See all {{ $s['overdue_total'] }} overdue patients</a></p></section>
@endif
@endif
</x-layout>
