<?php

namespace Tests\Feature\Mobile;

use App\Models\Customer;
use App\Models\Dhiran\DhiranLoan;
use App\Models\Dhiran\DhiranSettings;
use App\Models\Platform\PlatformAdmin;
use App\Models\Platform\ShopSubscription;
use App\Models\Shop;
use App\Models\User;
use App\Services\DhiranService;
use App\Support\TenantContext;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

class MobileSecurityHardeningTest extends TestCase
{
    use RefreshDatabase;

    private const PASS = 'Synthetic-pass-12345';

    public function test_shopless_registered_owner_can_login_read_me_and_delete_account_without_500(): void
    {
        $owner = User::create([
            'name' => 'No Shop Owner',
            'email' => 'noshop@x.test',
            'mobile_number' => '9000000991',
            'password' => self::PASS,
            'realm' => 'dhiran',
            'is_active' => true,
            'email_verified_at' => now(),
            'shop_id' => null,
        ]);

        $login = $this->postJson('/api/mobile/v1/auth/login', [
            'identity' => 'noshop@x.test',
            'password' => self::PASS,
            'device_id' => 'device-noshop-01',
            'platform' => 'android',
        ]);
        $login->assertOk()
            ->assertJsonPath('data.shop', null)
            ->assertJsonPath('data.access', 'blocked')
            ->assertJsonPath('data.permissions', []);

        $token = $login->json('data.token');
        $this->app['auth']->forgetGuards();
        $this->withHeaders(['Authorization' => "Bearer $token"])->getJson('/api/mobile/v1/me')->assertOk()->assertJsonPath('data.shop', null);

        $this->app['auth']->forgetGuards();
        $this->withHeaders(['Authorization' => "Bearer $token"])->getJson('/api/mobile/v1/ping')->assertStatus(403);

        $this->app['auth']->forgetGuards();
        $this->withHeaders(['Authorization' => "Bearer $token"])->postJson('/api/mobile/v1/account/delete', ['password' => self::PASS])
            ->assertOk()->assertJsonPath('data.deleted', true);

        $this->assertFalse($owner->fresh()->is_active);
        $this->assertNull($owner->fresh()->email);
    }

    public function test_mobile_api_blocks_nul_control_bytes_and_bad_utf8_with_422_while_allowing_uploads_and_newlines(): void
    {
        $shop = self::createDhiranShop(['name' => 'Guard API Co']);
        DhiranSettings::getForShop($shop->id)->update(['is_enabled' => true]);
        $owner = self::userWithRole($shop, ['name' => 'Owner', 'email' => 'g@x.test', 'password' => self::PASS, 'email_verified_at' => now()]);
        $token = $this->postJson('/api/mobile/v1/auth/login', ['identity' => 'g@x.test', 'password' => self::PASS, 'device_id' => 'device-guard-001', 'platform' => 'android'])->assertOk()->json('data.token');

        foreach (["Bad\0Name", "Esc\x1BSeq"] as $bad) {
            $this->app['auth']->forgetGuards();
            $this->postJson('/api/mobile/v1/auth/login', [
                'identity' => $bad, 'password' => self::PASS, 'device_id' => 'device-guard-002', 'platform' => 'android',
            ])->assertStatus(422)->assertJsonPath('errors.0.code', 'validation_failed')->assertJsonPath('errors.0.field', 'input');
        }
        // Invalid UTF-8 via form-encoded payload (JSON itself rejects raw non-UTF-8; form bodies pass raw bytes to PHP)
        $this->app['auth']->forgetGuards();
        $this->post('/api/mobile/v1/auth/login', [
            'identity' => "\xC3\x28", 'password' => self::PASS, 'device_id' => 'device-guard-002', 'platform' => 'android',
        ])->assertStatus(422)->assertJsonPath('errors.0.code', 'validation_failed')->assertJsonPath('errors.0.field', 'input');

        foreach (["Bad\0Name", "Esc\x1BSeq", "\xC3\x28"] as $bad) {
            $this->app['auth']->forgetGuards();
            $this->withHeaders(['Authorization' => "Bearer $token"])->getJson('/api/mobile/v1/loans?search=' . rawurlencode($bad))
                ->assertStatus(422)->assertJsonPath('errors.0.code', 'validation_failed')->assertJsonPath('errors.0.field', 'input');

            $this->app['auth']->forgetGuards();
            $this->withHeaders(['Authorization' => "Bearer $token"])->post('/api/mobile/v1/customers', [
                'idempotency_key' => 'idem-bad-' . substr(md5($bad), 0, 8),
                'first_name' => 'Ram', 'mobile' => '9000000992', 'notes' => $bad,
            ])->assertStatus(422)->assertJsonPath('errors.0.code', 'validation_failed')->assertJsonPath('errors.0.field', 'input');
        }

        // Valid multiline note with tab and newline passes RejectBadInput cleanly
        $this->app['auth']->forgetGuards();
        $custRes = $this->withHeaders(['Authorization' => "Bearer $token"])->postJson('/api/mobile/v1/customers', [
            'idempotency_key' => 'idem-good-note-01',
            'first_name' => 'Good', 'mobile' => '9000000993', 'notes' => "Line 1\n\tLine 2",
        ])->assertOk();
        $customerId = $custRes->json('data.customer.id');

        // Real image binary upload (contains arbitrary binary bytes) must NOT trigger RejectBadInput
        Storage::fake('local');
        $this->app['auth']->forgetGuards();
        $this->withHeaders(['Authorization' => "Bearer $token"])->post("/api/mobile/v1/customers/{$customerId}/photo", [
            'customer_photo' => UploadedFile::fake()->image('face.jpg', 120, 120),
        ], ['Accept' => 'application/json'])->assertOk()->assertJsonPath('data.has_photo', true);
    }

    public function test_min_app_version_cannot_be_bypassed_by_omitting_header_or_malformed_version(): void
    {
        $shop = self::createDhiranShop(['name' => 'Ver Co']);
        DhiranSettings::getForShop($shop->id)->update(['is_enabled' => true]);
        self::userWithRole($shop, ['name' => 'Owner', 'email' => 'v@x.test', 'password' => self::PASS, 'email_verified_at' => now()]);

        $token = $this->postJson('/api/mobile/v1/auth/login', ['identity' => 'v@x.test', 'password' => self::PASS, 'device_id' => 'device-ver-0001', 'platform' => 'android', 'app_version' => '1.0.0'])->assertOk()->json('data.token');

        config(['mobile.min_app_version' => '2.0.0']);

        // Existing session without header or with empty/malformed/older version gets 426
        foreach ([
            [],
            ['X-App-Version' => ''],
            ['X-App-Version' => 'v2.0.0'],
            ['X-App-Version' => '1.9.9'],
        ] as $headers) {
            $this->app['auth']->forgetGuards();
            $this->withHeaders(['Authorization' => "Bearer $token"] + $headers)->getJson('/api/mobile/v1/me')
                ->assertStatus(426)->assertJsonPath('errors.0.code', 'app_update_required');
        }

        // Login with missing or outdated version also refused BEFORE issuing token
        $this->postJson('/api/mobile/v1/auth/login', ['identity' => 'v@x.test', 'password' => self::PASS, 'device_id' => 'device-ver-0002', 'platform' => 'android'])
            ->assertStatus(426)->assertJsonPath('errors.0.code', 'app_update_required');
        $this->postJson('/api/mobile/v1/auth/login', ['identity' => 'v@x.test', 'password' => self::PASS, 'device_id' => 'device-ver-0002', 'platform' => 'android', 'app_version' => '1.9.0'])
            ->assertStatus(426)->assertJsonPath('errors.0.code', 'app_update_required');

        // Valid version succeeds on both login and authenticated route
        $this->app['auth']->forgetGuards();
        $this->withHeaders(['Authorization' => "Bearer $token", 'X-App-Version' => '2.0.0'])->getJson('/api/mobile/v1/me')->assertOk();
        $this->postJson('/api/mobile/v1/auth/login', ['identity' => 'v@x.test', 'password' => self::PASS, 'device_id' => 'device-ver-0003', 'platform' => 'android', 'app_version' => '2.0.0'], ['X-App-Version' => '2.0.0'])->assertOk();
    }

    public function test_document_html_responses_carry_strict_csp_and_nosniff(): void
    {
        Storage::fake('local');
        $shop = self::createDhiranShop(['name' => 'Doc CSP Co']);
        DhiranSettings::getForShop($shop->id)->update(['is_enabled' => true]);
        self::userWithRole($shop, ['name' => 'Owner', 'email' => 'csp@x.test', 'password' => self::PASS, 'email_verified_at' => now()]);
        $token = $this->postJson('/api/mobile/v1/auth/login', ['identity' => 'csp@x.test', 'password' => self::PASS, 'device_id' => 'device-csp-0001', 'platform' => 'android'])->assertOk()->json('data.token');

        $loan = TenantContext::runFor($shop->id, function () use ($shop) {
            $c = Customer::create(['first_name' => 'Csp', 'last_name' => 'Test', 'mobile' => '9000000994']);
            $l = app(DhiranService::class)->createLoan($shop, $c, [['description' => 'Ring', 'metal_type' => 'gold', 'purity' => 22, 'gross_weight' => 10, 'rate_per_gram_at_pledge' => 6000]],
                ['principal_amount' => 10000, 'gold_rate_on_date' => 6000, 'interest_rate_monthly' => 2, 'interest_type' => 'flat', 'tenure_months' => 6]);
            $l->forceFill(['status' => 'active'])->saveQuietly();
            return $l;
        });

        foreach (["/loans/{$loan->id}/documents/pledge_receipt", "/loans/{$loan->id}/documents/item_tag"] as $path) {
            $this->app['auth']->forgetGuards();
            $r = $this->withHeaders(['Authorization' => "Bearer $token"])->get("/api/mobile/v1$path")->assertOk();
            $r->assertHeader('X-Content-Type-Options', 'nosniff');
            $csp = (string) $r->headers->get('Content-Security-Policy');
            $this->assertStringContainsString("default-src 'none'", $csp);
            $this->assertStringContainsString("style-src 'unsafe-inline'", $csp);
            $this->assertStringContainsString('img-src data:', $csp);
        }
    }

    public function test_huge_page_number_never_triggers_postgres_bigint_overflow_500(): void
    {
        $shop = self::createDhiranShop(['name' => 'Page Co']);
        DhiranSettings::getForShop($shop->id)->update(['is_enabled' => true]);
        self::userWithRole($shop, ['name' => 'Owner', 'email' => 'pg@x.test', 'password' => self::PASS, 'email_verified_at' => now()]);
        TenantContext::runFor($shop->id, function () use ($shop) {
            $c = Customer::create(['first_name' => 'Pg', 'last_name' => 'One', 'mobile' => '9000000995']);
            $l = app(DhiranService::class)->createLoan($shop, $c, [['description' => 'Item', 'metal_type' => 'gold', 'purity' => 22, 'gross_weight' => 10, 'rate_per_gram_at_pledge' => 6000]],
                ['principal_amount' => 10000, 'gold_rate_on_date' => 6000, 'interest_rate_monthly' => 2, 'interest_type' => 'flat', 'tenure_months' => 6]);
            $l->forceFill(['brought_forward' => true])->saveQuietly();
        });
        $token = $this->postJson('/api/mobile/v1/auth/login', ['identity' => 'pg@x.test', 'password' => self::PASS, 'device_id' => 'device-pg-00001', 'platform' => 'android'])->assertOk()->json('data.token');

        foreach (['/loans?page=500000000000000000', '/loans?page=999999999999999999', '/customers?page=500000000000000000', '/old-loans?page=500000000000000000'] as $url) {
            $this->app['auth']->forgetGuards();
            $this->withHeaders(['Authorization' => "Bearer $token"])->getJson("/api/mobile/v1$url")->assertOk();
        }
    }

    public function test_web_and_mobile_expose_suspension_rejection_and_expiry_reasons_accurately(): void
    {
        config(['business.email' => 'support@dhiran.test']);
        $shop = self::createDhiranShop(['name' => 'Reason Shop']);
        DhiranSettings::getForShop($shop->id)->update(['is_enabled' => true]);
        $owner = self::userWithRole($shop, ['name' => 'Owner', 'email' => 'r@x.test', 'password' => self::PASS, 'email_verified_at' => now()]);
        $staff = self::userWithRole($shop, ['name' => 'Staff', 'email' => 's@x.test', 'mobile_number' => '9000000996', 'password' => self::PASS, 'email_verified_at' => now()], 'staff');

        $token = $this->postJson('/api/mobile/v1/auth/login', ['identity' => 'r@x.test', 'password' => self::PASS, 'device_id' => 'device-rsn-001', 'platform' => 'android'])
            ->assertOk()->assertJsonPath('data.access_detail', null)->json('data.token');
        $staffToken = $this->postJson('/api/mobile/v1/auth/login', ['identity' => 's@x.test', 'password' => self::PASS, 'device_id' => 'device-rsn-002', 'platform' => 'android'])
            ->assertOk()->json('data.token');

        $admin = PlatformAdmin::create(['name' => 'Super', 'email' => 'super@dhiran.test', 'password' => 'Super-pass-12345', 'role' => 'super_admin', 'is_active' => true, 'two_factor_secret' => app(\App\Services\TotpService::class)->generateSecret(), 'two_factor_enabled' => true]);
        $this->post('/admin/login', ['email' => 'super@dhiran.test', 'password' => 'Super-pass-12345'])->assertRedirect('/admin/mfa');
        $this->post('/admin/mfa', ['code' => app(\App\Services\TotpService::class)->computeCode($admin->two_factor_secret, (int) floor(time() / 30))])->assertRedirect('/admin');

        // 1. Admin suspends shop with reason -> web blocked page & mobile /me + /auth/login show exact reason
        $this->patch("/admin/shops/{$shop->id}", ['status' => 'suspended', 'reason' => 'Unpaid overdue KYC check'])
            ->assertRedirect();

        $this->app['auth']->forgetGuards();
        \Illuminate\Support\Facades\Auth::shouldUse('web');
        $this->actingAs($owner->fresh(), 'web')->get(route('dhiran.blocked'))->assertOk()->assertSee('Unpaid overdue KYC check');

        $this->app['auth']->forgetGuards();
        $this->withHeaders(['Authorization' => "Bearer $token"])->getJson('/api/mobile/v1/me')->assertOk()
            ->assertJsonPath('data.access', 'blocked')
            ->assertJsonPath('data.access_detail.kind', 'shop_suspended')
            ->assertJsonPath('data.access_detail.reason', 'Unpaid overdue KYC check')
            ->assertJsonPath('data.access_detail.contact_email', 'support@dhiran.test');

        $this->app['auth']->forgetGuards();
        $this->postJson('/api/mobile/v1/auth/login', ['identity' => 'r@x.test', 'password' => self::PASS, 'device_id' => 'device-rsn-001b', 'platform' => 'android'])
            ->assertOk()->assertJsonPath('data.access_detail.reason', 'Unpaid overdue KYC check');

        // 2. Reactivating clears suspension_reason cleanly
        $this->app['auth']->forgetGuards();
        \Illuminate\Support\Facades\Auth::shouldUse('platform_admin');
        $this->patch("/admin/shops/{$shop->id}", ['status' => 'active', 'reason' => 'Verified'])
            ->assertRedirect();
        $this->assertNull($shop->fresh()->suspension_reason);
        $this->app['auth']->forgetGuards();
        $this->withHeaders(['Authorization' => "Bearer $token"])->getJson('/api/mobile/v1/me')->assertOk()
            ->assertJsonPath('data.access', 'ok')
            ->assertJsonPath('data.access_detail', null);

        // 3. Deactivated staff sees account_inactive (distinct from shop suspension)
        $staff->forceFill(['is_active' => false])->save();
        $this->app['auth']->forgetGuards();
        $this->withHeaders(['Authorization' => "Bearer $staffToken"])->getJson('/api/mobile/v1/me')->assertOk()
            ->assertJsonPath('data.access', 'blocked')
            ->assertJsonPath('data.access_detail.kind', 'account_inactive')
            ->assertJsonPath('data.access_detail.reason', null);

        // 4. Expired plan sends ended_on date
        $endDate = today()->subDay();
        ShopSubscription::where('shop_id', $shop->id)->update(['status' => 'expired', 'ends_at' => $endDate, 'grace_ends_at' => $endDate]);
        $this->app['auth']->forgetGuards();
        $this->withHeaders(['Authorization' => "Bearer $token"])->getJson('/api/mobile/v1/me')->assertOk()
            ->assertJsonPath('data.access', 'expired')
            ->assertJsonPath('data.access_detail.kind', 'access_expired')
            ->assertJsonPath('data.access_detail.ended_on', $endDate->toDateString());

        // 5. Rejected onboarding carries review_note
        $shop->forceFill(['status' => 'rejected', 'review_note' => 'Address proof blurry'])->save();
        $this->app['auth']->forgetGuards();
        $this->withHeaders(['Authorization' => "Bearer $token"])->getJson('/api/mobile/v1/me')->assertOk()
            ->assertJsonPath('data.access', 'rejected')
            ->assertJsonPath('data.access_detail.kind', 'shop_rejected')
            ->assertJsonPath('data.access_detail.reason', 'Address proof blurry');
    }
}
