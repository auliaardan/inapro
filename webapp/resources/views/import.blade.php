<x-layout title="Import">
@if ($rows === null)
<h1>Import patients</h1>
<p class="lead">Upload a spreadsheet, check every row, then save. Nothing is stored in the registry until you confirm.</p>
<div class="two">
<section><h2>1. Fill in the template</h2><p>One row per patient. The second sheet lists the allowed values. Replace the example row with your own.</p>
<a class="btn" href="{{ route('import.template') }}">Download template</a>
<p class="quiet">PSA history, imaging and visits are added on each patient's page afterwards.</p></section>
<section><h2>2. Upload it</h2>
<form method="post" action="{{ route('import.upload') }}" enctype="multipart/form-data" class="stack">@csrf
  @if ($hospitals)<x-field name="hospital_id" label="Hospital these patients belong to" :options="$hospitals->all()" empty="Choose a hospital" required />@endif
  <x-field name="file" label="Excel (.xlsx) or CSV" type="file" accept=".xlsx,.csv" required :hint="'Up to '.number_format(config('registry.import_max_rows')).' rows and 5 MB.'" />
  <div><button class="btn main">Check the file</button></div>
</form></section>
</div>
@else
@php($bad = collect($rows)->filter(fn ($r) => $r['errors'])->count())
@php($good = count($rows) - $bad)
<h1>{{ $good }} of {{ count($rows) }} rows are ready for {{ $hospital->name }}</h1>
<p class="lead">@if ($bad){{ $bad }} {{ Str::plural('row', $bad) }} with errors will not be saved. Fix them in the spreadsheet and upload again, or import the rest now.@else Check the dates below, then save.@endif</p>
<form method="post" action="{{ route('import.confirm') }}" class="actions">@csrf
  @if ($good)<button class="btn main">Save {{ $good }} {{ Str::plural('patient', $good) }}</button>@endif
  <button class="btn" name="cancel" value="1">Cancel</button></form>
<div class="scroll"><table class="list cards"><thead><tr><th class="num">Row</th><th>Check</th><th>Name</th><th>RM number</th><th>Born</th><th>Diagnosed</th><th class="num">PSA</th><th>Gleason</th><th>TNM</th></tr></thead><tbody>
@foreach (collect($rows)->sortBy(fn ($r) => [$r['errors'] ? 0 : 1, $r['line']]) as $r)
<tr @class(['bad' => $r['errors']])><td data-l="Row" class="num">{{ $r['line'] }}</td>
<td data-l="Check">@if ($r['errors'])<ul class="error">@foreach ($r['errors'] as $e)<li>{{ $e }}</li>@endforeach</ul>@elseif ($r['warnings'])<strong>Ready.</strong> {{ implode(' ', $r['warnings']) }}@else Ready @endif</td>
<td data-l="Name">{{ $r['data']['name'] }}</td><td data-l="RM number">{{ $r['data']['medical_record_number'] }}</td><td data-l="Born">{{ $r['data']['date_of_birth'] }}</td><td data-l="Diagnosed">{{ $r['data']['diagnosed_on'] }}</td>
<td data-l="PSA" class="num">{{ $r['data']['psa'] }}</td><td data-l="Gleason">{{ $r['data']['gleason_primary'] ? $r['data']['gleason_primary'].'+'.$r['data']['gleason_secondary'] : '' }}</td><td data-l="TNM">{{ implode(' ', array_filter([$r['data']['ct'], $r['data']['cn'], $r['data']['cm']])) }}</td></tr>
@endforeach
</tbody></table></div>
@endif
</x-layout>
