<x-layout :title="$hospital->name">
<p><a href="{{ route('hospitals.index') }}">All hospitals</a></p>
<h1>{{ $hospital->name }}</h1>
<form method="post" action="{{ route('hospitals.update', $hospital) }}" class="sheet">@csrf @method('put')<div class="fields">
<x-field name="name" label="Name" :value="$hospital->name" required /><x-field name="code" label="Short code" :value="$hospital->code" required maxlength="12" /><x-field name="city" label="City" :value="$hospital->city" required /></div>
<div class="actions"><button class="btn main">Save</button></div></form>
<section><h2>Doctors</h2>
@if ($hospital->doctors->isNotEmpty())<div class="scroll"><table class="list"><tbody>@foreach ($hospital->doctors as $doc)<tr><td>{{ $doc->name }}<small>{{ $doc->specialty }}</small></td><td class="num"><form method="post" action="{{ route('doctors.destroy', $doc) }}" data-confirm="Delete {{ $doc->name }}?">@csrf @method('delete')<button class="link">Delete</button></form></td></tr>@endforeach</tbody></table></div>@endif
@if ($errors->doctor->any())<ul class="error">@foreach ($errors->doctor->all() as $e)<li>{{ $e }}</li>@endforeach</ul>@endif
<form method="post" action="{{ route('doctors.store', $hospital) }}" class="filters bar">@csrf
<label class="grow">Doctor's name<input name="name" required maxlength="150"></label><label>Specialty<input name="specialty" value="Urology" required maxlength="100"></label><button class="btn">Add doctor</button></form></section>
</x-layout>
