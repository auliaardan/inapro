<x-layout title="Export">
<h1>Export data</h1>
<p class="lead">An Excel file with separate sheets for patients, PSA, treatments, imaging and follow-up. Every export is logged with its purpose.</p>
<form method="post" action="{{ route('export') }}" class="sheet narrow">@csrf
<fieldset><legend>What to include</legend>
  <label class="choice"><input type="radio" name="kind" value="deidentified" @checked(old('kind', 'deidentified') === 'deidentified')><span><strong>De-identified</strong> No names, contacts, exact dates or free text. Only patients with consent or a waiver. Still treat the file as confidential: rare combinations can point to a person.</span></label>
  @if ($user->seesIdentity())<label class="choice"><input type="radio" name="kind" value="identified" @checked(old('kind') === 'identified')><span><strong>With identities</strong> Everything, including NIK and notes, for {{ $user->isAdmin() ? 'all hospitals' : 'your hospital' }}. Use only for care or data checks, and delete the file afterwards.</span></label>@endif
</fieldset>
<div class="fields">
  @if ($hospitals)<x-field name="hospital_id" label="Hospital" :options="$hospitals->all()" empty="All hospitals" />@endif
  <x-field name="risk" label="Risk group" :options="config('registry.risk')" empty="All" />
  <x-field name="from" label="Diagnosed from year" type="number" min="1990" max="2100" />
  <x-field name="to" label="to year" type="number" min="1990" max="2100" />
  <x-field name="purpose" label="Purpose" type="textarea" required hint="For example the study title or the audit it supports. Do not name patients here." maxlength="300" />
</div>
<div class="actions"><button class="btn main">Download Excel file</button></div>
</form>
</x-layout>
