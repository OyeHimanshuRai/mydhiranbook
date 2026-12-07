<?php

namespace Tests\Feature\Mobile;

use App\Models\Customer;
use App\Models\Dhiran\DhiranLoan;
use App\Models\Role;
use App\Models\Shop;
use App\Models\User;
use App\Services\Dhiran\Notices;
use App\Services\DhiranService;
use App\Support\TenantContext;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Tests\TestCase;

/** GET /api/mobile/v1/notices and POST /notices/seen: the web card's lines as data, shop-scoped, loans_query that GET /loans accepts, seen once per user per day. */
class MobileNoticesTest extends TestCase
{
    use RefreshDatabase;

    private const PASS = 'Synthetic-pass-12345';
    private Shop $shop;
    private User $owner;

    protected function setUp(): void
    {
        parent::setUp();
        Carbon::setTestNow(Carbon::parse('2026-06-15 10:00', 'Asia/Kolkata'));
        $this->shop = self::createDhiranShop(['name' => 'Notice Co']);
        \App\Models\Dhiran\DhiranSettings::getForShop($this->shop->id)->update(['is_enabled' => true]);
        $this->owner = self::userWithRole($this->shop, ['name' => 'O', 'email' => 'n@x.test', 'password' => self::PASS, 'email_verified_at' => now()]);
        Notices::forget();
    }

    protected function tearDown(): void
    {
        Carbon::setTestNow();
        Notices::forget();
        parent::tearDown();
    }

    private function loan(Shop $shop, array $set = []): DhiranLoan
    {
        return TenantContext::runFor($shop->id, function () use ($shop, $set) {
            $c = Customer::create(['first_name' => 'Secret' . random_int(100, 999), 'last_name' => 'Name', 'mobile' => '9' . random_int(100000000, 999999999)]);
            $loan = app(DhiranService::class)->createLoan($shop, $c, [['description' => 'Chain', 'metal_type' => 'gold', 'purity' => 22, 'gross_weight' => 50, 'rate_per_gram_at_pledge' => 6000]],
                ['principal_amount' => 50000, 'gold_rate_on_date' => 6000, 'interest_rate_monthly' => 2, 'interest_type' => 'flat', 'tenure_months' => 12, 'loan_date' => '2026-06-01']);
            DhiranLoan::withoutGlobalScopes()->whereKey($loan->id)->update($set);
            Notices::forget();
            return $loan;
        });
    }

    private function pending(Shop $shop): DhiranLoan { return $this->loan($shop, ['status' => 'pending_evidence']); }

    /** Next installment 18 Jun = 3 days away: the first interest window. */
    private function installment(Shop $shop): DhiranLoan { return $this->loan($shop, ['advance_interest_months' => 1, 'interest_periods_paid' => 1, 'loan_date' => '2026-05-18']); }

    private function token(string $email = 'n@x.test', string $device = 'device-aaaaaaaa'): string
    {
        return $this->postJson('/api/mobile/v1/auth/login', ['identity' => $email, 'password' => self::PASS, 'device_id' => $device, 'platform' => 'android'])->assertOk()->json('data.token');
    }

    private function request(string $method, string $token, string $uri)
    {
        $this->app['auth']->forgetGuards();
        Notices::forget();
        return $this->withHeaders(['Authorization' => "Bearer $token"])->json($method, $uri);
    }

    public function test_lines_and_counts_match_what_notices_computes_and_other_shops_are_never_counted(): void
    {
        $this->pending($this->shop);
        $this->pending($this->shop);
        $this->installment($this->shop);
        $other = self::createDhiranShop(['name' => 'Other Co']);
        \App\Models\Dhiran\DhiranSettings::getForShop($other->id)->update(['is_enabled' => true]);
        $this->pending($other);
        $this->pending($other);
        $this->pending($other);

        $r = $this->request('GET', $this->token(), '/api/mobile/v1/notices')->assertOk()->assertJsonPath('errors', []);
        Notices::forget();
        $expected = Notices::forShop($this->shop->id);
        $lines = $r->json('data.lines');
        $this->assertSame(array_column($expected, 'key'), array_column($lines, 'key'));
        $this->assertSame(['pending' => 2, 'inst_w1' => 1], array_column($lines, 'count', 'key'));
        $this->assertSame(array_column($expected, 'title'), array_column($lines, 'label'));
        $this->assertSame(array_column($expected, 'tone'), array_column($lines, 'severity'));
        $this->assertSame(['Waiting for evidence', 'Interest due in 3 days'], array_column($lines, 'title'));
        $this->assertSame(2, $r->json('data.total'));
        $this->assertTrue($r->json('data.unseen'));
        $this->assertSame(['key', 'label', 'title', 'count', 'severity', 'hint', 'loans_query'], array_keys($lines[0]));
        $this->assertStringNotContainsString('Secret', $r->getContent()); // counts and wording only, no customer data
    }

    public function test_every_loans_query_is_accepted_by_the_loans_list_and_lists_exactly_the_counted_loans(): void
    {
        $this->pending($this->shop);
        $this->pending($this->shop);
        $this->installment($this->shop);
        $this->loan($this->shop, ['maturity_date' => '2026-06-18', 'grace_period_days' => 90]);          // mat_w1
        $this->loan($this->shop, ['maturity_date' => '2026-06-01', 'grace_period_days' => 5]);           // forfeit_notice
        $this->loan($this->shop, ['maturity_date' => '2026-06-30', 'grace_period_days' => 5]);           // forfeit_soon (+ mat_w3)
        $t = $this->token();
        $lines = $this->request('GET', $t, '/api/mobile/v1/notices')->assertOk()->json('data.lines');
        $this->assertGreaterThanOrEqual(5, count($lines));
        foreach ($lines as $line) {
            $this->assertIsArray($line['loans_query'], $line['key']);
            $list = $this->request('GET', $t, '/api/mobile/v1/loans?' . http_build_query($line['loans_query']))->assertOk();
            $this->assertSame($line['count'], $list->json('data.page.total'), $line['key']);
        }
    }

    public function test_seen_flips_unseen_touches_only_this_user_and_repeating_is_harmless(): void
    {
        $second = self::userWithRole($this->shop, ['name' => 'S', 'email' => 's@x.test', 'password' => self::PASS, 'email_verified_at' => now()], 'owner');
        $t = $this->token();
        $this->request('GET', $t, '/api/mobile/v1/notices')->assertJsonPath('data.unseen', true);
        $this->request('POST', $t, '/api/mobile/v1/notices/seen')->assertOk()->assertJsonPath('data', ['seen' => true]);
        $this->request('POST', $t, '/api/mobile/v1/notices/seen')->assertOk()->assertJsonPath('data', ['seen' => true]); // again: harmless
        $this->request('GET', $t, '/api/mobile/v1/notices')->assertJsonPath('data.unseen', false);
        $this->assertSame('2026-06-15', $this->owner->fresh()->notices_seen_on->toDateString());
        $this->assertNull($second->fresh()->notices_seen_on);
        $this->assertTrue($this->request('GET', $this->token('s@x.test', 'device-bbbbbbbb'), '/api/mobile/v1/notices')->json('data.unseen'));

        Carbon::setTestNow(Carbon::parse('2026-06-16 09:00', 'Asia/Kolkata')); // a new day: the card is new again
        $this->request('GET', $t, '/api/mobile/v1/notices')->assertJsonPath('data.unseen', true);
    }

    public function test_forbidden_without_view_permission_and_unauthenticated_without_a_token(): void
    {
        $role = new Role(); $role->forceFill(['name' => 'no_view_test', 'display_name' => 'None', 'shop_id' => $this->shop->id])->save();
        $nv = User::create(['mobile_number' => '9000000811', 'email' => 'nv@x.test', 'password' => self::PASS, 'realm' => 'dhiran', 'is_active' => true,
            'email_verified_at' => now(), 'shop_id' => $this->shop->id, 'role_id' => $role->id]);
        $t = $this->token('nv@x.test', 'device-cccccccc');
        $this->request('GET', $t, '/api/mobile/v1/notices')->assertStatus(403)->assertJsonPath('errors.0.code', 'forbidden');
        $this->request('POST', $t, '/api/mobile/v1/notices/seen')->assertStatus(403)->assertJsonPath('errors.0.code', 'forbidden');
        $this->assertNull($nv->fresh()->notices_seen_on);

        $this->app['auth']->forgetGuards();
        $this->withoutHeader('Authorization')->getJson('/api/mobile/v1/notices')->assertStatus(401)->assertJsonPath('errors.0.code', 'unauthenticated');
        $this->app['auth']->forgetGuards();
        $this->withoutHeader('Authorization')->postJson('/api/mobile/v1/notices/seen')->assertStatus(401)->assertJsonPath('errors.0.code', 'unauthenticated');
        $this->assertNull($this->owner->fresh()->notices_seen_on);
    }

    public function test_the_seen_post_works_with_a_token_and_no_csrf_or_session(): void
    {
        $t = $this->token();
        $this->app['auth']->forgetGuards();
        $this->withHeaders(['Authorization' => "Bearer $t", 'Accept' => 'application/json'])->post('/api/mobile/v1/notices/seen')->assertOk()->assertJsonPath('data.seen', true);
    }
}
