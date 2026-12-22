<x-layout title="Indonesian prostate cancer registry" guest>
<section class="hero">
  @include('partials.kawung')
  <div class="hero-text">
    <p class="brand"><img src="{{ asset('favicon.svg') }}" alt="" width="34" height="34">{{ config('app.name') }}</p>
    <h1>The Indonesian prostate cancer registry</h1>
    <p>One structured record per patient, from the first PSA to the latest follow-up, so hospitals can see what happens to the men they treat.</p>
    <a class="btn main big" href="{{ auth()->check() ? route('dashboard') : route('login') }}">{{ auth()->check() ? 'Open the registry' : 'Sign in' }}</a>
  </div>
</section>
<section class="band">
  <h2>What is recorded</h2>
  <dl class="cols">
    <div><dt>Diagnosis</dt><dd>PSA, biopsy cores, Gleason patterns and clinical TNM. ISUP grade and risk group are worked out from them.</dd></div>
    <div><dt>Treatment</dt><dd>Surveillance, surgery, radiotherapy and systemic therapy, with dates, margins and complications.</dd></div>
    <div><dt>Follow-up</dt><dd>PSA over time, imaging, disease status, and urinary and sexual function scores (IPSS, IIEF-5).</dd></div>
    <div><dt>Outcome</dt><dd>Prompts for possible recurrence, cause of death, and survival by stage and year of diagnosis.</dd></div>
  </dl>
</section>
<section class="band ink">
  <h2>Who can see a patient's record</h2>
  <dl class="cols three">
    <div><dt>The treating hospital</dt><dd>Clinicians see and edit patients of their own hospital only.</dd></div>
    <div><dt>Researchers</dt><dd>Researchers see records without names, contacts or exact dates, and only where consent or an ethics waiver is recorded.</dd></div>
    <div><dt>A permanent trail</dt><dd>Every record opened, changed or exported is logged with the person and time.</dd></div>
  </dl>
</section>
<footer class="band foot"><p>Accounts are created by the registry admin. There is no public sign-up.</p></footer>
</x-layout>
