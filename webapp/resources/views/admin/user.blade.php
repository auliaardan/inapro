<x-layout :title="$account->exists ? 'Edit user' : 'Add user'">
<h1>{{ $account->exists ? "Edit {$account->name}" : 'Add user' }}</h1>
<form method="post" action="{{ $account->exists ? route('users.update', $account) : route('users.store') }}" class="sheet narrow">@csrf @if ($account->exists) @method('put') @endif
<div class="fields">
  <x-field name="name" label="Name" :value="$account->name" required />
  <x-field name="email" label="Email" type="email" :value="$account->email" required />
  <x-field name="role" label="Role" :value="$account->role" :options="config('registry.roles')" required hint="Clinicians edit their own hospital. Researchers see de-identified data." />
  <x-field name="hospital_id" label="Hospital" :value="$account->hospital_id" :options="$hospitals->all()" empty="None" hint="Required for clinicians." />
</div>
@if ($account->exists)
  <label class="choice"><input type="checkbox" name="is_active" value="1" @checked($account->is_active)><span><strong>Can sign in</strong> Clear this when someone leaves. Their audit history stays.</span></label>
  <label class="choice"><input type="checkbox" name="reset_password" value="1"><span><strong>Reset password</strong> Creates a new temporary password and signs them out.</span></label>
  @if ($account->hasTwoFactor())<label class="choice"><input type="checkbox" name="reset_two_factor" value="1"><span><strong>Reset two-factor sign-in</strong> For a lost phone. Confirm who is asking first.</span></label>@endif
@endif
<div class="actions"><button class="btn main">{{ $account->exists ? 'Save' : 'Create account' }}</button><a class="btn" href="{{ route('users.index') }}">Cancel</a></div>
</form>
</x-layout>
