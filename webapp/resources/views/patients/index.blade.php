<x-layout title="Patients">
<div class="head"><h1>Patients</h1>
@can('edit-patients')<a class="btn main" href="{{ route('patients.create') }}">Add patient</a>@endcan</div>
<form class="filters bar" method="get">
  <label class="grow">Search<input type="search" name="q" value="{{ request('q') }}" placeholder="{{ $user->seesIdentity() ? 'Name, medical record number or INA code' : 'INA code' }}"></label>
  <label>Risk group<select name="risk" data-submit><option value="">All</option>@foreach (config('registry.risk') + ['none' => 'Not classified'] as $k => $v)<option value="{{ $k }}" @selected(request('risk') === $k)>{{ $v }}</option>@endforeach</select></label>
  @if ($hospitals->isNotEmpty())<label>Hospital<select name="hospital_id" data-submit><option value="">All</option>@foreach ($hospitals as $h)<option value="{{ $h->id }}" @selected(request('hospital_id') == $h->id)>{{ $h->name }}</option>@endforeach</select></label>@endif
  <label>Show<select name="show" data-submit><option value="">Everyone</option><option value="overdue" @selected($show === 'overdue')>Follow-up overdue</option><option value="incomplete" @selected($show === 'incomplete')>Incomplete records</option>@if ($user->isAdmin())<option value="deleted" @selected($show === 'deleted')>Deleted</option>@endif</select></label>
  <button class="btn">Search</button>
</form>
@if ($patients->isEmpty())
<section class="empty"><h2>No patients match</h2><p>@if (request()->query())<a href="{{ route('patients.index') }}">Clear the filters</a>@else Add the first patient, or import a spreadsheet.@endif</p></section>
@else
<div class="scroll"><table class="list cards"><thead><tr><th>Patient</th><th>Hospital</th><th>Risk group</th><th>Stage</th><th class="num">PSA at diagnosis</th><th>Last contact</th></tr></thead><tbody>
@foreach ($patients as $p)
<tr>
  <td data-l="Patient">@if ($p->trashed())<strong>{{ $p->name }}</strong>@else<a href="{{ route('patients.show', $p) }}"><strong>{{ $p->labelFor($user) }}</strong></a>@endif
    <small>@if ($user->seesIdentity()){{ $p->registry_code }}, RM {{ $p->medical_record_number }}@elseif ($p->ageAtDiagnosis() !== null) Age {{ $p->ageAtDiagnosis() >= 90 ? '90+' : $p->ageAtDiagnosis() }} at diagnosis @endif</small></td>
  <td data-l="Hospital">{{ $p->hospital->code }}</td>
  <td data-l="Risk group"><x-risk :group="$p->diagnosis?->risk_group" /></td>
  <td data-l="Stage">{{ $p->diagnosis?->tnm() ?? 'Missing' }}</td>
  <td data-l="PSA at diagnosis" class="num">{{ $p->diagnosis?->psa ?? 'Missing' }}</td>
  <td data-l="Last contact">
    @if ($p->trashed())<form method="post" action="{{ route('patients.restore', $p->registry_code) }}">@csrf<button class="btn">Restore</button></form>
    @elseif ($p->vital_status === 'deceased') Deceased
    @else {{ $user->seesIdentity() ? $p->lastContact()?->format('j M Y') : $p->lastContact()?->year }}@endif</td>
</tr>
@endforeach
</tbody></table></div>
{{ $patients->links() }}
@endif
</x-layout>
