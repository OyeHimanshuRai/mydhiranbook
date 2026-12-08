<?php

namespace Tests\Feature\Admin;

use App\Notifications\PlatformAdminResetPassword;
use Illuminate\Support\Facades\{Hash, Notification};

class PasswordResetExpiryTest extends AdminTestCase
{
    public function test_emailed_admin_link_works_before_expiry_and_is_single_use(): void
    {
        Notification::fake();
        $admin = $this->admin();
        $this->post('/admin/forgot-password', ['email' => $admin->email])->assertSessionHas('success');
        $notification = Notification::sent($admin, PlatformAdminResetPassword::class)->sole();
        $url = $notification->toMail($admin)->actionUrl;
        $this->get($url)->assertOk();
        $this->travel(29)->minutes();
        $payload = ['email' => $admin->email, 'token' => $notification->token, 'password' => 'New-admin-pass-12345', 'password_confirmation' => 'New-admin-pass-12345'];
        $this->post('/admin/reset-password', $payload)->assertRedirect('/admin/login');
        $this->assertTrue(Hash::check($payload['password'], $admin->fresh()->password));
        $this->assertTrue($admin->fresh()->two_factor_enabled);
        $this->postJson('/admin/reset-password', $payload)->assertUnprocessable()->assertJsonValidationErrors('email');
    }

    public function test_emailed_admin_link_cannot_reset_password_after_thirty_minutes(): void
    {
        Notification::fake();
        $admin = $this->admin();
        $original = $admin->password;
        $this->post('/admin/forgot-password', ['email' => $admin->email])->assertSessionHas('success');
        $notification = Notification::sent($admin, PlatformAdminResetPassword::class)->sole();
        $this->travel(31)->minutes();
        $this->postJson('/admin/reset-password', ['email' => $admin->email, 'token' => $notification->token, 'password' => 'New-admin-pass-12345', 'password_confirmation' => 'New-admin-pass-12345'])
            ->assertUnprocessable()->assertJsonValidationErrors('email');
        $this->assertSame($original, $admin->fresh()->password);
    }
}
