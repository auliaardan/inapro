<?php

namespace Tests\Feature;

use App\Support\TwoFactor;
use Illuminate\Foundation\Testing\RefreshDatabase;
use PragmaRX\Google2FA\Google2FA;
use Tests\TestCase;

class SignInTest extends TestCase
{
    use RefreshDatabase;

    public function test_password_sign_in_and_generic_failure(): void
    {
        $u = $this->user('admin');
        $off = $this->user('admin', null, ['is_active' => false]);
        foreach ([[$u->email, 'wrong'], ['nobody@example.test', 'wrong'], [$off->email, 'correct-horse-9']] as [$email, $password]) {
            $this->post('/login', compact('email', 'password'))->assertSessionHasErrors(['email' => 'Email or password is incorrect.']);
            $this->assertGuest();
        }
        $this->post('/login', ['email' => $u->email, 'password' => 'correct-horse-9'])->assertRedirect('/dashboard');
        $this->assertAuthenticatedAs($u);
    }

    public function test_repeated_guesses_are_blocked(): void
    {
        $u = $this->user('admin');
        for ($i = 0; $i < 5; $i++) {
            $this->post('/login', ['email' => $u->email, 'password' => 'wrong']);
        }
        $this->post('/login', ['email' => $u->email, 'password' => 'correct-horse-9'])->assertTooManyRequests();
        $this->assertGuest();
    }

    public function test_two_factor_is_needed_after_the_password_and_codes_work_once(): void
    {
        $u = $this->user('admin');
        $secret = TwoFactor::newSecret();
        $app = new Google2FA;
        $recovery = TwoFactor::enable($u, $secret, $app->getCurrentOtp($secret));
        $this->assertCount(8, $recovery);
        $login = fn () => $this->post('/login', ['email' => $u->email, 'password' => 'correct-horse-9'])->assertRedirect('/login/code');

        $login();
        $this->assertGuest();
        $this->get('/dashboard')->assertRedirect('/login');
        $this->post('/login/code', ['code' => $app->getCurrentOtp($secret)])->assertSessionHasErrors('code'); // already used to turn it on
        $this->assertGuest();
        $this->post('/login/code', ['code' => $recovery[0]])->assertRedirect('/dashboard');
        $this->assertAuthenticatedAs($u);

        $this->post('/logout');
        $login();
        $this->post('/login/code', ['code' => $recovery[0]])->assertSessionHasErrors('code');
        $u->refresh()->forceFill(['two_factor_last_used' => 1])->save();
        $this->post('/login/code', ['code' => $app->getCurrentOtp($secret)])->assertRedirect('/dashboard');
    }

    public function test_new_accounts_must_change_password_then_turn_on_two_factor(): void
    {
        config(['registry.require_2fa' => true]);
        $u = $this->user('admin', null, ['must_change_password' => true]);
        $this->actingAs($u)->get('/patients')->assertRedirect('/account');
        $this->put('/account/password', ['current_password' => 'correct-horse-9', 'password' => 'short1', 'password_confirmation' => 'short1'])->assertSessionHasErrors('password');
        $this->put('/account/password', ['current_password' => 'correct-horse-9', 'password' => 'another-horse-77', 'password_confirmation' => 'another-horse-77'])->assertSessionHasNoErrors();
        $this->get('/patients')->assertRedirect('/account');
        $this->get('/account')->assertOk()->assertSee('Scan this');
        $this->post('/account/two-factor', ['code' => (new Google2FA)->getCurrentOtp(session('2fa.setup'))])->assertSessionHas('recovery');
        $this->get('/patients')->assertOk();
    }

    public function test_disabling_an_account_ends_its_session(): void
    {
        $u = $this->user('clinician', $this->hospital());
        $this->actingAs($u)->get('/patients')->assertOk();
        $u->update(['is_active' => false]);
        $this->get('/patients')->assertRedirect('/login');
        $this->assertGuest();
    }

    public function test_admin_creates_accounts_but_cannot_lock_themselves_out(): void
    {
        $admin = $this->user('admin');
        $this->actingAs($admin);
        $this->post('/users', ['name' => 'Dr New', 'email' => 'new@example.test', 'role' => 'clinician'])->assertSessionHasErrors('hospital_id');
        $this->post('/users', ['name' => 'Dr New', 'email' => 'new@example.test', 'role' => 'clinician', 'hospital_id' => $this->hospital()->id])->assertSessionHas('password');
        $this->assertDatabaseHas('users', ['email' => 'new@example.test', 'must_change_password' => true]);
        $this->put("/users/{$admin->id}", ['name' => 'Me', 'email' => $admin->email, 'role' => 'researcher', 'is_active' => 1])->assertSessionHasErrors('role');
        $this->assertSame('admin', $admin->refresh()->role);
    }

    public function test_security_headers(): void
    {
        config(['app.debug' => false]);
        $r = $this->get('/login')->assertHeader('X-Frame-Options', 'DENY');
        $this->assertStringContainsString("script-src 'self'", $r->headers->get('Content-Security-Policy'));
        $this->assertStringContainsString('no-store', $this->actingAs($this->user('admin'))->get('/patients')->headers->get('Cache-Control'));
    }
}
