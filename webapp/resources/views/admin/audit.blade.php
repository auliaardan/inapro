<x-layout title="Audit log">
<h1>Audit log</h1>
<p class="lead">Who opened, changed or exported what. Changed fields are named, but their values are not kept here.</p>
<form class="filters bar" method="get">
<label>Person<select name="user_id" data-submit><option value="">Anyone</option>@foreach ($users as $k => $v)<option value="{{ $k }}" @selected(request('user_id') == $k)>{{ $v }}</option>@endforeach</select></label>
<label>Action<select name="action" data-submit><option value="">Any</option>@foreach ($actions as $a)<option @selected(request('action') === $a)>{{ $a }}</option>@endforeach</select></label>
<label>Patient code<input name="code" value="{{ request('code') }}" placeholder="INA-00001"></label>
<label>Date<input type="date" name="on" value="{{ request('on') }}"></label><button class="btn">Filter</button></form>
@if ($logs->isEmpty())<section class="empty"><h2>No entries match</h2></section>@else
<div class="scroll"><table class="list cards"><thead><tr><th>Time</th><th>Person</th><th>Action</th><th>Item</th><th>Patient</th><th>Detail</th><th>IP address</th></tr></thead><tbody>
@foreach ($logs as $l)<tr><td data-l="Time">{{ $l->created_at->format('j M Y H:i:s') }}</td><td data-l="Person">{{ $l->user_label ?? 'Not signed in' }}</td><td data-l="Action">{{ $l->action }}</td><td data-l="Item">{{ $l->subject }}</td><td data-l="Patient">{{ $l->patient?->registry_code }}</td><td data-l="Detail">{{ $l->detail }}</td><td data-l="IP address">{{ $l->ip }}</td></tr>@endforeach
</tbody></table></div>{{ $logs->links() }}@endif
</x-layout>
