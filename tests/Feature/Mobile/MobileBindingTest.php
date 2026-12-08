<?php

namespace Tests\Feature\Mobile;

use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Route;
use Tests\TestCase;

/** Route-model binding must run inside the shop's tenant context: own records resolve, another shop's record is a 404 envelope. */
class MobileBindingTest extends TestCase
{
    use RefreshDatabase;

    public function test_bound_loans_resolve_inside_the_shop_and_never_across_shops(): void
    {
        Route::middleware(['api', \App\Http\Middleware\Mobile\ForceJson::class, 'auth:sanctum', \App\Http\Middleware\Mobile\MobileSession::class, \App\Http\Middleware\Mobile\UseShopApi::class])
            ->prefix('api/mobile/v1')->get('/_bind/{loan}', fn (\App\Models\Dhiran\DhiranLoan $loan) => \App\Support\MobileApi::ok(['id' => $loan->id]));
        $mine = self::createDhiranShop(['name' => 'Bind A']);
        $theirs = self::createDhiranShop(['name' => 'Bind B']);
        foreach ([$mine, $theirs] as $shop) { \App\Models\Dhiran\DhiranSettings::getForShop($shop->id)->update(['is_enabled' => true]); }
        self::userWithRole($mine, ['name' => 'O', 'email' => 'b@x.test', 'password' => 'Synthetic-pass-12345', 'email_verified_at' => now()]);
        $make = fn ($shop) => \App\Support\TenantContext::runFor($shop->id, fn () => app(\App\Services\DhiranService::class)->createLoan($shop,
            \App\Models\Customer::create(['first_name' => 'X', 'mobile' => '90000009' . random_int(10, 99)]),
            [['description' => 'C', 'metal_type' => 'gold', 'purity' => 22, 'gross_weight' => 50, 'rate_per_gram_at_pledge' => 6000]],
            ['principal_amount' => 50000, 'gold_rate_on_date' => 6000, 'interest_rate_monthly' => 2, 'interest_type' => 'flat', 'tenure_months' => 6]));
        $a = $make($mine); $b = $make($theirs);
        $token = $this->postJson('/api/mobile/v1/auth/login', ['identity' => 'b@x.test', 'password' => 'Synthetic-pass-12345', 'device_id' => 'device-aaaaaaaa', 'platform' => 'android'])->json('data.token');
        $this->app['auth']->forgetGuards();
        $h = ['Authorization' => "Bearer $token"];
        $this->withHeaders($h)->getJson("/api/mobile/v1/_bind/{$a->id}")->assertOk()->assertJsonPath('data.id', $a->id);
        $this->app['auth']->forgetGuards();
        $this->withHeaders($h)->getJson("/api/mobile/v1/_bind/{$b->id}")->assertStatus(404)->assertJsonPath('errors.0.code', 'not_found');
    }
}
