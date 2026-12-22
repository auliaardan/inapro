<x-layout title="Hospitals">
<h1>Hospitals</h1>
@if ($hospitals->isNotEmpty())<div class="scroll"><table class="list cards"><thead><tr><th>Name</th><th>Code</th><th>City</th><th class="num">Doctors</th><th class="num">Patients</th></tr></thead><tbody>
@foreach ($hospitals as $h)<tr><td data-l="Name"><a href="{{ route('hospitals.edit', $h) }}"><strong>{{ $h->name }}</strong></a></td><td data-l="Code">{{ $h->code }}</td><td data-l="City">{{ $h->city }}</td><td data-l="Doctors" class="num">{{ $h->doctors_count }}</td><td data-l="Patients" class="num">{{ $h->patients_count }}</td></tr>@endforeach
</tbody></table></div>@endif
<section><h2>Add a hospital</h2><form method="post" action="{{ route('hospitals.store') }}" class="sheet">@csrf<div class="fields">
<x-field name="name" label="Name" required /><x-field name="code" label="Short code" required maxlength="12" /><x-field name="city" label="City" required /></div>
<div class="actions"><button class="btn main">Add hospital</button></div></form></section>
</x-layout>
