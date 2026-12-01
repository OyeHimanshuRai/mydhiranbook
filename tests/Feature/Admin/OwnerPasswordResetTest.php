<?php

namespace Tests\Feature\Admin;

use App\Models\{Shop, User};
use App\Models\Platform\PlatformAuditLog;
use App\Services\PlatformAuditService;
use App\Support\LoginCap;
use Illuminate\Support\Facades\{Auth, DB, Hash, Mail, Password, RateLimiter};

class OwnerPasswordResetTest extends AdminTestCase
{
    private function accounts(): array
    {
        $shop = self::createDhiranShop(['name' => 'Owner reset shop']);
        // Staff may have the oldest user ID and the legacy role column defaults to owner.
        $staff = self::userWithRole($shop, ['name' => 'Earlier staff', 'email' => 'staff@reset.test', 'password' => 'Staff-pass-12345'], 'manager');
        $owner = self::userWithRole($shop, ['name' => 'Shop creator', 'email' => 'owner@reset.test', 'mobile_number' => '9876509876', 'password' => 'Owner-pass-12345', 'email_verified_at' => now()]);
        return [$shop, $owner, $staff];
    }

    private function input(array $overrides = []): array
    {
        return array_replace(['_form' => 'owner-password', 'current_password' => 'Admin-pass-12345',
            'password' => 'Replacement-pass-12345', 'password_confirmation' => 'Replacement-pass-12345',
            'reason' => 'Owner requested help signing in'], $overrides);
    }

    public function test_reset_changes_only_the_real_owner_and_records_no_passwords(): void
    {
        [$shop, $owner, $staff] = $this->accounts();
        $foreign = self::userWithRole(self::createDhiranShop(['name' => 'Other shop']), ['name' => 'Other owner', 'email' => 'other@reset.test', 'password' => 'Other-pass-12345']);
        $staffBefore = $staff->fresh()->getAttributes(); $foreignBefore = $foreign->fresh()->getAttributes();
        $identity = $owner->only('email', 'mobile_number', 'shop_id', 'role_id', 'is_active', 'email_verified_at');
        $permissions = DB::table('role_permission')->orderBy('role_id')->orderBy('permission_id')->get()->toJson();
        $oldToken = Password::broker('users')->createToken($owner);
        $oldRemember = $owner->remember_token;
        LoginCap::failed('shop', $owner->email); LoginCap::failed('shop', $owner->mobile_number);
        LoginCap::failed('shop', $staff->email);
        $admin = $this->signIn($this->admin());

        $this->get('/admin/shops/'.$shop->id)->assertOk()->assertSee('Reset owner password');
        $this->post('/admin/shops/'.$shop->id.'/owner-password', $this->input(['user_id' => $staff->id]))
            ->assertRedirect('/admin/shops/'.$shop->id)->assertSessionHas('success');

        $this->assertTrue(Hash::check('Replacement-pass-12345', $owner->fresh()->password));
        $this->assertFalse(Hash::check('Owner-pass-12345', $owner->fresh()->password));
        $this->assertNotSame($oldRemember, $owner->fresh()->remember_token);
        $this->assertEquals($identity, $owner->fresh()->only(array_keys($identity)));
        $this->assertSame($staffBefore, $staff->fresh()->getAttributes());
        $this->assertSame($foreignBefore, $foreign->fresh()->getAttributes());
        $this->assertSame($permissions, DB::table('role_permission')->orderBy('role_id')->orderBy('permission_id')->get()->toJson());
        $this->assertFalse(Password::broker('users')->tokenExists($owner->fresh(), $oldToken));
        $this->assertSame(0, RateLimiter::attempts(LoginCap::key('shop', $owner->email)));
        $this->assertSame(0, RateLimiter::attempts(LoginCap::key('shop', $owner->mobile_number)));
        $this->assertSame(1, RateLimiter::attempts(LoginCap::key('shop', $staff->email)));
        $audit = PlatformAuditLog::where('action', 'shop.owner_password_reset')->sole();
        $this->assertSame($admin->id, $audit->actor_admin_id);
        $this->assertSame((string) $shop->id, (string) $audit->target_id);
        $this->assertSame(['owner_user_id' => $owner->id], $audit->after);
        foreach (['Owner-pass-12345', 'Replacement-pass-12345', 'Admin-pass-12345', $owner->fresh()->password] as $secret) {
            $this->assertStringNotContainsString($secret, $audit->toJson());
        }
        $this->assertAuthenticatedAs($admin, 'platform_admin');

        Auth::shouldUse('web'); Auth::forgetGuards(); $this->flushSession();
        $this->post('/reset-password', ['token' => $oldToken, 'email' => $owner->email,
            'password' => 'Replay-attack-pass-12345', 'password_confirmation' => 'Replay-attack-pass-12345'])->assertSessionHasErrors('email');
        $this->assertTrue(Hash::check('Replacement-pass-12345', $owner->fresh()->password));
        $this->post('/login', ['email' => $owner->email, 'password' => 'Owner-pass-12345'])->assertSessionHasErrors('email');
        $this->post('/login', ['email' => $owner->email, 'password' => 'Replacement-pass-12345'])->assertRedirect('/');
        $this->assertAuthenticatedAs($owner, 'web');
        Auth::guard('web')->logout(); $this->flushSession();
        $this->post('/login', ['email' => $owner->mobile_number, 'password' => 'Replacement-pass-12345'])->assertRedirect('/');
    }

    // Review 2026-12-01: a reset nobody expected must reach the owner; the email never carries the password.
    public function test_owner_is_told_by_email_and_the_email_never_holds_the_password(): void
    {
        [$shop, $owner] = $this->accounts();
        Mail::fake();
        $this->signIn($this->admin());
        $this->post('/admin/shops/'.$shop->id.'/owner-password', $this->input())->assertRedirect('/admin/shops/'.$shop->id)->assertSessionHas('success');
        Mail::assertSent(\App\Mail\OwnerPasswordResetMail::class, function ($mail) use ($owner) {
            $html = $mail->render();
            return $mail->hasTo($owner->email) && str_contains($html, 'Owner reset shop') && !str_contains($html, 'Replacement-pass-12345');
        });
        Mail::assertSentCount(1);
    }

    public function test_a_mail_failure_does_not_undo_the_reset(): void
    {
        [$shop, $owner] = $this->accounts();
        Mail::shouldReceive('to')->andThrow(new \RuntimeException('smtp down'));
        $this->signIn($this->admin());
        $this->post('/admin/shops/'.$shop->id.'/owner-password', $this->input())->assertRedirect('/admin/shops/'.$shop->id)->assertSessionHas('success');
        $this->assertTrue(Hash::check('Replacement-pass-12345', $owner->fresh()->password));
    }

    public function test_validation_never_changes_a_password_or_flashes_secrets(): void
    {
        [$shop, $owner] = $this->accounts(); $before = $owner->password;
        $this->signIn($this->admin());
        foreach ([['current_password' => 'Wrong-admin-pass-12345'], ['password' => 'short', 'password_confirmation' => 'short'],
            ['password_confirmation' => 'Does-not-match-12345'], ['reason' => '']] as $bad) {
            $this->from('/admin/shops/'.$shop->id)->post('/admin/shops/'.$shop->id.'/owner-password', $this->input($bad))->assertSessionHasErrors();
            $this->assertSame($before, $owner->fresh()->password);
            foreach (['current_password', 'password', 'password_confirmation'] as $field) {
                $this->assertArrayNotHasKey($field, session()->getOldInput());
            }
        }
        $this->assertDatabaseMissing('platform_audit_logs', ['action' => 'shop.owner_password_reset']);
    }

    public function test_shop_users_and_guests_cannot_reset_an_owner(): void
    {
        [$shop, $owner, $staff] = $this->accounts(); $before = $owner->password;
        $this->post('/admin/shops/'.$shop->id.'/owner-password', $this->input())->assertRedirect('/admin/login');
        foreach ([$owner, $staff] as $user) {
            $this->actingAs($user, 'web')->post('/admin/shops/'.$shop->id.'/owner-password', $this->input())->assertRedirect('/admin/login');
        }
        $this->assertSame($before, $owner->fresh()->password);
    }

    public function test_support_admin_cannot_reset_even_with_all_permission_flags(): void
    {
        [$shop, $owner] = $this->accounts(); $before = $owner->password;
        $this->limited(\App\Models\Platform\PlatformAdmin::PERMISSIONS);
        $this->get('/admin/shops/'.$shop->id)->assertOk()->assertDontSee('Reset owner password');
        $this->post('/admin/shops/'.$shop->id.'/owner-password', $this->input())->assertForbidden();
        $this->assertSame($before, $owner->fresh()->password);
    }

    public function test_missing_or_ambiguous_owner_never_falls_back_to_staff(): void
    {
        [$shop, $owner, $staff] = $this->accounts();
        $owner->forceFill(['role_id' => $staff->role_id])->save();
        $before = $owner->password; $staffBefore = $staff->password;
        $this->signIn($this->admin());
        $this->post('/admin/shops/'.$shop->id.'/owner-password', $this->input())->assertSessionHasErrors('owner');
        $ownerRole = \App\Models\Role::withoutTenant()->where('shop_id', $shop->id)->where('name', 'owner')->sole();
        $owner->forceFill(['role_id' => $ownerRole->id])->save();
        $staff->forceFill(['role_id' => $ownerRole->id])->save();
        $this->post('/admin/shops/'.$shop->id.'/owner-password', $this->input())->assertSessionHasErrors('owner');
        $this->assertSame($before, $owner->fresh()->password);
        $this->assertSame($staffBefore, $staff->fresh()->password);
    }

    public function test_admin_must_finish_mfa_before_resetting_an_owner(): void
    {
        [$shop, $owner] = $this->accounts(); $before = $owner->password;
        $admin = $this->admin();
        $this->post('/admin/login', ['email' => $admin->email, 'password' => 'Admin-pass-12345'])->assertRedirect('/admin/mfa');
        $this->post('/admin/shops/'.$shop->id.'/owner-password', $this->input())->assertRedirect('/admin/mfa');
        $this->assertSame($before, $owner->fresh()->password);
    }

    public function test_owner_role_from_another_shop_does_not_make_this_user_an_owner(): void
    {
        [$shop, $owner, $staff] = $this->accounts(); $before = $owner->password;
        $foreign = self::userWithRole(self::createDhiranShop(['name' => 'Foreign owner role']), ['name' => 'Foreign owner', 'email' => 'foreign-role@reset.test', 'password' => 'Other-pass-12345']);
        $owner->forceFill(['role_id' => $foreign->role_id])->save();
        $this->signIn($this->admin());
        $this->post('/admin/shops/'.$shop->id.'/owner-password', $this->input())->assertSessionHasErrors('owner');
        $this->assertSame($before, $owner->fresh()->password);
        $this->assertTrue(Hash::check('Staff-pass-12345', $staff->fresh()->password));
    }

    public function test_admin_password_guesses_are_throttled(): void
    {
        [$shop, $owner] = $this->accounts(); $before = $owner->password;
        $this->signIn($this->admin());
        for ($attempt = 0; $attempt < 5; $attempt++) {
            $this->post('/admin/shops/'.$shop->id.'/owner-password', $this->input(['current_password' => 'Wrong-admin-pass-12345']))->assertSessionHasErrors('current_password');
        }
        $this->post('/admin/shops/'.$shop->id.'/owner-password', $this->input())->assertStatus(429);
        $this->assertSame($before, $owner->fresh()->password);
    }

    public function test_reset_requires_a_valid_csrf_token(): void
    {
        [$shop, $owner] = $this->accounts(); $before = $owner->password;
        $this->signIn($this->admin());
        // Exercise the real CSRF middleware; PHPUnit normally bypasses token checks.
        $this->app->instance(\Illuminate\Foundation\Http\Middleware\ValidateCsrfToken::class,
            new class($this->app, $this->app['encrypter']) extends \Illuminate\Foundation\Http\Middleware\ValidateCsrfToken {
                protected function runningUnitTests() { return false; }
            });
        $this->post('/admin/shops/'.$shop->id.'/owner-password', $this->input())->assertStatus(419);
        $this->assertSame($before, $owner->fresh()->password);
        $token = 'synthetic-owner-reset-csrf-token';
        $this->withSession(['_token' => $token])->post('/admin/shops/'.$shop->id.'/owner-password', $this->input(['_token' => $token]))->assertSessionHas('success');
        $this->assertTrue(Hash::check('Replacement-pass-12345', $owner->fresh()->password));
    }

    public function test_reset_does_not_reactivate_a_blocked_owner_or_verify_their_email(): void
    {
        [$shop, $owner] = $this->accounts();
        $shop->update(['status' => 'suspended']);
        $owner->forceFill(['is_active' => false, 'email_verified_at' => null])->save();
        $this->signIn($this->admin());
        $this->post('/admin/shops/'.$shop->id.'/owner-password', $this->input())->assertSessionHas('success');
        $this->assertFalse($owner->fresh()->is_active);
        $this->assertNull($owner->fresh()->email_verified_at);
        $this->assertSame('suspended', $shop->fresh()->status);
        Auth::shouldUse('web'); Auth::forgetGuards(); $this->flushSession();
        $this->post('/login', ['email' => $owner->email, 'password' => 'Replacement-pass-12345'])->assertSessionHasErrors('email');
        $this->assertGuest('web');
    }

    public function test_array_shaped_passwords_are_validation_errors_without_secret_retention(): void
    {
        [$shop, $owner] = $this->accounts(); $before = $owner->password;
        $this->signIn($this->admin());
        $this->post('/admin/shops/'.$shop->id.'/owner-password', $this->input([
            'current_password' => ['Admin-pass-12345'], 'password' => ['Replacement-pass-12345'],
        ]))->assertSessionHasErrors(['current_password', 'password']);
        $this->assertSame($before, $owner->fresh()->password);
        $this->assertArrayNotHasKey('current_password', session()->getOldInput());
        $this->assertArrayNotHasKey('password', session()->getOldInput());
    }

    public function test_owner_session_from_before_reset_is_rejected(): void
    {
        [$shop, $owner] = $this->accounts();
        $this->post('/login', ['email' => $owner->email, 'password' => 'Owner-pass-12345'])->assertRedirect('/');
        $this->get('/')->assertRedirect(); $oldSession = session()->all();
        $this->flushSession(); Auth::forgetGuards();
        $this->signIn($this->admin());
        $this->post('/admin/shops/'.$shop->id.'/owner-password', $this->input())->assertSessionHas('success');
        $this->flushSession(); Auth::forgetGuards(); Auth::shouldUse('web');
        $this->withSession($oldSession)->get('/')->assertRedirect('/login');
        $this->assertGuest('web');
    }

    public function test_audit_failure_rolls_back_the_password_and_reset_link(): void
    {
        [$shop, $owner] = $this->accounts(); $before = $owner->password;
        $token = Password::broker('users')->createToken($owner);
        $this->signIn($this->admin());
        $this->mock(PlatformAuditService::class)->shouldReceive('log')->once()->andThrow(new \RuntimeException('Synthetic audit failure'));
        $this->post('/admin/shops/'.$shop->id.'/owner-password', $this->input())->assertServerError();
        $this->assertSame($before, $owner->fresh()->password);
        $this->assertTrue(Password::broker('users')->tokenExists($owner->fresh(), $token));
    }
}
