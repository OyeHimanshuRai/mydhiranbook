<?php

namespace Tests\Feature\Mobile;

use App\Models\Customer;
use App\Models\Dhiran\DhiranLoan;
use App\Models\Dhiran\LoanEvent;
use App\Models\IdempotencyKey;
use App\Models\Permission;
use App\Models\Role;
use App\Models\Shop;
use App\Models\User;
use App\Services\DhiranService;
use App\Support\TenantContext;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/** Phone Old Loans: the web's list and rules (DhiranOldLoans::rules / bringIn), recorded once, nothing leaked. */
class MobileOldLoansTest extends TestCase
{
    use RefreshDatabase;

    private const PASS = 'Synthetic-pass-12345';
    private Shop $shop;
    private User $owner;
    private string $token;

    protected function setUp(): void
    {
        parent::setUp();
        $this->shop = self::createDhiranShop(['name' => 'Old Co']);
        \App\Models\Dhiran\DhiranSettings::getForShop($this->shop->id)->update(['is_enabled' => true]);
        $this->owner = self::userWithRole($this->shop, ['name' => 'Olive', 'email' => 'o@x.test', 'password' => self::PASS, 'email_verified_at' => now()]);
        $this->token = $this->login('o@x.test');
    }

    private function login(string $email, string $device = 'device-aaaaaaaa'): string
    {
        return $this->postJson('/api/mobile/v1/auth/login', ['identity' => $email, 'password' => self::PASS, 'device_id' => $device, 'platform' => 'android'])->assertOk()->json('data.token');
    }

    private function act(string $method, string $path, array $body = [], ?string $token = null)
    {
        $this->app['auth']->forgetGuards();
        return $this->withHeaders(['Authorization' => 'Bearer ' . ($token ?? $this->token)])->json($method, "/api/mobile/v1$path", $body);
    }

    private function form(array $over = []): array
    {
        return $over + [
            'idempotency_key' => 'key-old-0001',
            'borrower' => ['first_name' => 'Paper', 'last_name' => 'Loan', 'mobile' => '9819990001', 'address' => 'Old Market', 'pan' => 'ABCDE1234F', 'id_number' => '999988887777'],
            'paper_loan_number' => 'P-778',
            'loan_date' => CarbonImmutable::today()->subMonths(10)->toDateString(),
            'principal_amount' => 100000, 'principal_owed' => 60000,
            'interest_rate_monthly' => 2, 'interest_type' => 'flat', 'tenure_months' => 12,
            'interest_paid_until' => CarbonImmutable::today()->subDays(30)->toDateString(),
            'gold_rate_on_date' => 6000,
            'items' => [['description' => 'Chain', 'metal_type' => 'gold', 'purity' => 22, 'gross_weight' => 50, 'rate_per_gram_at_pledge' => 6000]],
        ];
    }

    private function loans(Shop $shop): int { return DhiranLoan::withoutGlobalScopes()->where('shop_id', $shop->id)->count(); }
    private function keys(): int { return IdempotencyKey::where('key', 'like', 'mobile:%')->count(); }

    private function limitedToken(string $permission): string
    {
        $role = new Role(); $role->forceFill(['name' => 'limited_' . $permission, 'display_name' => 'Limited', 'shop_id' => $this->shop->id])->save();
        $role->permissions()->sync(Permission::where('name', $permission)->pluck('id'));
        User::create(['mobile_number' => '9000000930', 'email' => 'v@x.test', 'password' => self::PASS, 'realm' => 'dhiran', 'is_active' => true, 'email_verified_at' => now(), 'shop_id' => $this->shop->id, 'role_id' => $role->id]);
        return $this->login('v@x.test', 'device-bbbbbbbb');
    }

    public function test_it_needs_a_token_and_the_create_permission_and_a_refused_caller_burns_no_key(): void
    {
        $this->app['auth']->forgetGuards();
        $this->withoutHeader('Authorization')->getJson('/api/mobile/v1/old-loans')->assertStatus(401);
        $this->withoutHeader('Authorization')->postJson('/api/mobile/v1/old-loans', $this->form())->assertStatus(401);
        $viewer = $this->limitedToken('dhiran.view');
        $this->act('GET', '/old-loans', [], $viewer)->assertStatus(403)->assertJsonPath('errors.0.code', 'forbidden');
        $this->act('POST', '/old-loans', $this->form(), $viewer)->assertStatus(403);
        $this->assertSame(0, $this->keys());
        $this->assertSame(0, $this->loans($this->shop));
    }

    public function test_bringing_one_in_books_it_active_works_out_blank_unpaid_interest_logs_it_and_leaks_no_id_numbers(): void
    {
        $r = $this->act('POST', '/old-loans', $this->form())->assertOk()->assertJsonPath('data.replayed', false)->assertJsonPath('data.loan.loan.number', 'P-778');
        $this->assertTrue($r->json('data.loan.loan.brought_forward'));
        $this->assertSame('active', $r->json('data.loan.loan.status'));
        $this->assertSame('60000.00', $r->json('data.loan.money.outstanding_principal'));
        $this->assertGreaterThan(0, (float) $r->json('data.loan.money.outstanding_interest'), 'blank unpaid interest is worked out at entry, not at the nightly run');
        foreach (['ABCDE1234F', '999988887777'] as $secret) { $this->assertStringNotContainsString($secret, $r->getContent()); }

        $loan = DhiranLoan::withoutGlobalScopes()->where('shop_id', $this->shop->id)->firstOrFail();
        $this->assertTrue((bool) $loan->brought_forward);
        $event = LoanEvent::withoutGlobalScopes()->where('dhiran_loan_id', $loan->id)->where('event', 'loan.created')->first();
        $this->assertNotNull($event, 'the loan activity log has its creation line');
        $this->assertSame('Olive', $event->actor_name);
        $this->assertSame(1, $this->keys());
    }

    public function test_the_shops_own_figure_for_unpaid_interest_is_kept_as_typed(): void
    {
        $r = $this->act('POST', '/old-loans', $this->form(['unpaid_interest' => 1234.5]))->assertOk();
        $this->assertSame('1234.50', $r->json('data.loan.money.outstanding_interest'));
    }

    public function test_the_same_key_with_other_values_is_a_conflict_and_a_retry_never_makes_a_second_loan(): void
    {
        $this->act('POST', '/old-loans', $this->form())->assertOk();
        $this->act('POST', '/old-loans', $this->form(['principal_owed' => 50000]))->assertStatus(409)->assertJsonPath('errors.0.code', 'idempotency_conflict');
        $this->act('POST', '/old-loans', $this->form()); // same request again: answered from the claimed key, whatever the answer, never recorded twice
        $this->assertSame(1, $this->loans($this->shop));
        $this->assertSame(1, $this->keys());
    }

    public function test_bad_input_is_a_validation_error_records_nothing_and_releases_the_key(): void
    {
        $this->act('POST', '/old-loans', $this->form())->assertOk(); // P-778 now exists
        $cases = [
            'paper_loan_number' => ['paper_loan_number' => 'P-778'],                         // duplicate ticket in this shop
            'principal_owed' => ['paper_loan_number' => 'P-1', 'principal_owed' => 150000],   // more than was lent
            'loan_date' => ['paper_loan_number' => 'P-2', 'loan_date' => CarbonImmutable::tomorrow()->toDateString()],
            'interest_type' => ['paper_loan_number' => 'P-3', 'interest_type' => 'weekly'],
            'interest_rate_monthly' => ['paper_loan_number' => 'P-4', 'interest_rate_monthly' => [2]],
            'principal_amount' => ['paper_loan_number' => 'P-5', 'principal_amount' => 'abc'],
            'tenure_months' => ['paper_loan_number' => 'P-6', 'tenure_months' => 61],
            'interest_paid_until' => ['paper_loan_number' => 'P-7', 'interest_paid_until' => CarbonImmutable::today()->subYears(5)->toDateString()],
            'items' => ['paper_loan_number' => 'P-8', 'items' => 'chain'],
            'items.0.description' => ['paper_loan_number' => 'P-9', 'items' => [['metal_type' => 'gold', 'purity' => 22, 'gross_weight' => 5]]],
            'items.0.purity' => ['paper_loan_number' => 'P-10', 'items' => [['description' => 'Ring', 'metal_type' => 'gold', 'purity' => 40, 'gross_weight' => 5, 'rate_per_gram_at_pledge' => 6000]]],
            'borrower.mobile' => ['paper_loan_number' => 'P-11', 'borrower' => ['first_name' => 'X', 'mobile' => '12345']],
            'borrower.pan' => ['paper_loan_number' => 'P-12', 'borrower' => ['first_name' => 'X', 'mobile' => '9819990002', 'pan' => 'not-a-pan']],
        ];
        foreach ($cases as $field => $over) {
            $this->act('POST', '/old-loans', $this->form(['idempotency_key' => 'key-bad-' . md5($field)] + $over))->assertStatus(422)->assertJsonPath('errors.0.code', 'validation_failed');
        }
        $this->act('POST', '/old-loans', array_diff_key($this->form(['paper_loan_number' => 'P-13']), ['idempotency_key' => 1]))->assertStatus(422)->assertJsonPath('errors.0.field', 'idempotency_key');
        $this->assertSame(1, $this->loans($this->shop));
        $this->assertSame(1, $this->keys(), 'refused requests keep no key');
        $this->act('POST', '/old-loans', $this->form(['idempotency_key' => 'key-bad-' . md5('principal_owed'), 'paper_loan_number' => 'P-1']))->assertOk(); // a corrected request reuses the released key
    }

    public function test_a_custom_other_purity_is_kept_within_the_new_loan_range(): void
    {
        $items = [
            ['description' => 'Odd chain', 'metal_type' => 'gold', 'purity' => '21.6', 'gross_weight' => 10, 'rate_per_gram_at_pledge' => 6000],
            ['description' => 'Old anklet', 'metal_type' => 'silver', 'purity' => '870.5', 'gross_weight' => 100, 'rate_per_gram_at_pledge' => 80],
            ['description' => 'Low silver', 'metal_type' => 'silver', 'purity' => '750', 'gross_weight' => 20, 'rate_per_gram_at_pledge' => 80],
        ];
        $this->act('POST', '/old-loans', $this->form(['items' => $items, 'silver_rate_on_date' => 80]))->assertOk();
        $loan = DhiranLoan::withoutGlobalScopes()->where('shop_id', $this->shop->id)->sole();
        $this->assertSame([21.6, 750.0, 870.5], $loan->items()->withoutGlobalScopes()->pluck('purity')->map(fn ($p) => (float) $p)->sort()->values()->all());
    }

    public function test_a_custom_purity_outside_the_new_loan_range_is_refused(): void
    {
        $bad = [['gold', 25], ['gold', 0.5], ['gold', 22.555], ['gold', -5], ['gold', 'abc'], ['silver', 1000], ['silver', 99], ['silver', 'x9']];
        foreach ($bad as $i => [$metal, $purity]) {
            $r = $this->act('POST', '/old-loans', $this->form(['idempotency_key' => "key-purity-$i", 'paper_loan_number' => "P-BAD-$i", 'silver_rate_on_date' => 80,
                'items' => [['description' => 'Ring', 'metal_type' => $metal, 'purity' => $purity, 'gross_weight' => 5, 'rate_per_gram_at_pledge' => 6000]]]))
                ->assertStatus(422);
            $this->assertContains('items.0.purity', array_column($r->json('errors'), 'field'), "$metal $purity: ".json_encode($r->json('errors')));
        }
        $this->assertSame(0, $this->loans($this->shop));
        $this->assertSame(0, $this->keys(), 'refused requests keep no key');
    }

    public function test_another_shops_customer_cannot_be_picked(): void
    {
        $stranger = self::createDhiranShop(['name' => 'Far Co']);
        $theirs = TenantContext::runFor($stranger->id, fn () => Customer::create(['first_name' => 'Far', 'last_name' => 'Away', 'mobile' => '9000000777']));
        $r = $this->act('POST', '/old-loans', ['customer_id' => $theirs->id] + $this->form());
        $r->assertStatus(422)->assertJsonPath('errors.0.field', 'customer_id');
        $this->assertSame(0, $this->loans($this->shop));
    }

    public function test_a_known_mobile_reuses_that_customer_instead_of_making_a_second_one(): void
    {
        $mine = TenantContext::runFor($this->shop->id, fn () => Customer::create(['first_name' => 'Known', 'last_name' => 'Person', 'mobile' => '9819990001']));
        $r = $this->act('POST', '/old-loans', $this->form())->assertOk();
        $this->assertSame($mine->id, $r->json('data.loan.customer.id'));
        $this->assertStringContainsString('Known Person', (string) $r->json('data.warning')); // the form names someone else
        $this->assertSame(1, Customer::withoutGlobalScopes()->where('shop_id', $this->shop->id)->count());
    }

    public function test_the_list_holds_only_this_shops_paper_loans_and_filters_by_evidence(): void
    {
        $this->act('POST', '/old-loans', $this->form())->assertOk();
        $this->act('POST', '/old-loans', $this->form(['idempotency_key' => 'key-old-0002', 'paper_loan_number' => 'P-900', 'borrower' => ['first_name' => 'B', 'mobile' => '9819990002']]))->assertOk();
        // a normal loan of this shop and an old loan of another shop must never show
        $this->plainLoan($this->shop, '9000000501', 'DH-NORMAL');
        $stranger = self::createDhiranShop(['name' => 'Far Co']);
        $far = $this->plainLoan($stranger, '9000000502', 'FAR-OLD');
        $far->forceFill(['brought_forward' => true])->saveQuietly();

        $r = $this->act('GET', '/old-loans')->assertOk();
        $numbers = array_column($r->json('data.loans'), 'number');
        $this->assertEqualsCanonicalizing(['P-778', 'P-900'], $numbers);
        $this->assertSame(2, $r->json('data.page.total'));
        $this->assertFalse($r->json('data.loans.0.evidence_ok'), 'no photo or ID proof yet');
        $this->assertStringNotContainsString('ABCDE1234F', $r->getContent());
        $this->assertCount(2, $this->act('GET', '/old-loans?evidence=missing')->json('data.loans'));
        $this->assertCount(0, $this->act('GET', '/old-loans?evidence=done')->json('data.loans'));
        $this->act('GET', '/old-loans?evidence=bogus')->assertStatus(422);
        $this->act('GET', '/old-loans?evidence[]=x')->assertStatus(422);
    }

    private function plainLoan(Shop $shop, string $mobile, string $number): DhiranLoan
    {
        return TenantContext::runFor($shop->id, function () use ($shop, $mobile, $number) {
            $c = Customer::create(['first_name' => 'Plain', 'last_name' => 'Loan', 'mobile' => $mobile]);
            return app(DhiranService::class)->createLoan($shop, $c, [['description' => 'Chain', 'metal_type' => 'gold', 'purity' => 22, 'gross_weight' => 50, 'rate_per_gram_at_pledge' => 6000]],
                ['principal_amount' => 50000, 'gold_rate_on_date' => 6000, 'interest_rate_monthly' => 2, 'interest_type' => 'flat', 'tenure_months' => 6, 'loan_number' => $number]);
        });
    }

    public function test_the_write_is_throttled(): void
    {
        for ($i = 0; $i < 20; $i++) {
            $this->act('POST', '/old-loans', ['idempotency_key' => "key-thr-{$i}-aaaa"])->assertStatus(422);
        }
        $this->act('POST', '/old-loans', $this->form())->assertStatus(429)->assertJsonPath('errors.0.code', 'rate_limited');
    }

    public function test_an_import_only_role_gets_the_form_numbers_and_borrower_picker_but_not_the_new_loan_routes(): void
    {
        $importer = $this->limitedToken('dhiran.import');
        $this->act('GET', '/old-loans/options', [], $importer)->assertOk();
        $this->act('GET', '/old-loans/borrowers?q=Pa', [], $importer)->assertOk()->assertJsonStructure(['data' => ['borrowers']]);
        $this->act('GET', '/new-loan/options', [], $importer)->assertStatus(403);
        $this->act('GET', '/borrowers/search?q=Pa', [], $importer)->assertStatus(403);

        $viewer = $this->limitedToken2('dhiran.view');
        $this->act('GET', '/old-loans/options', [], $viewer)->assertStatus(403);
        $this->act('GET', '/old-loans/borrowers?q=Pa', [], $viewer)->assertStatus(403);
    }

    private function limitedToken2(string $permission): string
    {
        $role = new Role(); $role->forceFill(['name' => 'limited2_' . $permission, 'display_name' => 'Limited 2', 'shop_id' => $this->shop->id])->save();
        $role->permissions()->sync(Permission::where('name', $permission)->pluck('id'));
        User::create(['mobile_number' => '9000000931', 'email' => 'w@x.test', 'password' => self::PASS, 'realm' => 'dhiran', 'is_active' => true, 'email_verified_at' => now(), 'shop_id' => $this->shop->id, 'role_id' => $role->id]);
        return $this->login('w@x.test', 'device-cccccccc');
    }
}
