<?php

namespace Tests\Feature\Mobile;

use App\Models\Customer;
use App\Models\Dhiran\DhiranLoan;
use App\Models\Dhiran\DhiranSettings;
use App\Models\IdempotencyKey;
use App\Models\Permission;
use App\Models\Role;
use App\Models\Shop;
use App\Models\User;
use App\Services\Dhiran\LoanPreview;
use App\Support\TenantContext;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/** Phone new-loan: preview = the web's numbers, one pending_evidence loan per key, other shops' customers refused, drafts never hold identity. */
class MobileNewLoanTest extends TestCase
{
    use RefreshDatabase;

    private const PASS = 'Synthetic-pass-12345';
    private Shop $shop;
    private User $owner;
    private string $token;

    protected function setUp(): void
    {
        parent::setUp();
        $this->shop = self::createDhiranShop(['name' => 'New Loan Co']);
        DhiranSettings::getForShop($this->shop->id)->update(['is_enabled' => true]);
        $this->owner = self::userWithRole($this->shop, ['name' => 'O', 'email' => 'n@x.test', 'password' => self::PASS, 'email_verified_at' => now()]);
        $this->token = $this->login('n@x.test');
    }

    private function login(string $email, string $device = 'device-nnnnnnnn'): string
    {
        return $this->postJson('/api/mobile/v1/auth/login', ['identity' => $email, 'password' => self::PASS, 'device_id' => $device, 'platform' => 'android'])->assertOk()->json('data.token');
    }

    private function customer(?Shop $shop = null, string $mobile = '9000001001'): Customer
    {
        $shop ??= $this->shop;
        return TenantContext::runFor($shop->id, fn () => Customer::create(['first_name' => 'Ravi', 'last_name' => 'Kumar', 'mobile' => $mobile]));
    }

    private function chain(array $over = []): array
    {
        return $over + ['description' => 'Chain', 'metal_type' => 'gold', 'purity' => 22, 'gross_weight' => 50, 'stone_weight' => 0, 'rate_per_gram_at_pledge' => 6000];
    }

    private function body(Customer $c, array $over = []): array
    {
        return $over + ['customer_id' => $c->id, 'items' => [$this->chain()], 'principal_amount' => 50000, 'gold_rate_on_date' => 6000,
            'interest_rate_monthly' => 2, 'interest_type' => 'flat', 'tenure_months' => 6, 'idempotency_key' => 'key-new-0001'];
    }

    private function act(string $method, string $path, array $body = [], ?string $token = null)
    {
        $this->app['auth']->forgetGuards();
        return $this->withHeaders(['Authorization' => 'Bearer ' . ($token ?? $this->token)])->json($method, "/api/mobile/v1$path", $body);
    }

    private function loans(?Shop $shop = null): int { return DhiranLoan::withoutGlobalScopes()->where('shop_id', ($shop ?? $this->shop)->id)->count(); }
    private function keys(): int { return IdempotencyKey::where('key', 'like', 'mobile:%')->count(); }

    private function viewer(): string
    {
        $role = new Role(); $role->forceFill(['name' => 'view_only_nl', 'display_name' => 'View', 'shop_id' => $this->shop->id])->save();
        $role->permissions()->sync(Permission::where('name', 'dhiran.view')->pluck('id'));
        User::create(['mobile_number' => '9000001010', 'email' => 'v@x.test', 'password' => self::PASS, 'realm' => 'dhiran', 'is_active' => true, 'email_verified_at' => now(), 'shop_id' => $this->shop->id, 'role_id' => $role->id]);
        return $this->login('v@x.test', 'device-vvvvvvvv');
    }

    public function test_preview_returns_the_same_numbers_as_the_web_preview_service(): void
    {
        $input = ['items' => [$this->chain()], 'principal_amount' => 50000, 'interest_rate_monthly' => 2, 'tenure_months' => 6, 'advance_interest_months' => 0];
        $r = $this->act('POST', '/loans/preview', $input)->assertOk();
        $web = app(LoanPreview::class)->create(DhiranSettings::getForShop($this->shop->id), $input);
        foreach (['totalMarketValue', 'totalLoanValue', 'maxPrincipal', 'monthlyInterest', 'cashToHandOver', 'principalHint', 'termsDone'] as $k) {
            $this->assertEquals($web[$k], $r->json("data.$k"), $k);
        }
        $this->assertEquals($web['items'][0]['market_value'], $r->json('data.items.0.market_value'));
        $this->assertStringStartsWith('₹', $r->json('data.formatted.totalMarketValue'));
        $this->assertSame('₹50,000.00', $r->json('data.formatted.principal'));
        $this->assertStringStartsWith('₹', $r->json('data.items.0.loan_value_formatted'));
        $this->assertSame(0, $this->loans(), 'a preview saves nothing');
    }

    public function test_preview_validates_input_and_needs_permission_and_a_token(): void
    {
        $this->act('POST', '/loans/preview', ['principal_amount' => 'abc'])->assertStatus(422)->assertJsonPath('errors.0.code', 'validation_failed');
        $this->act('POST', '/loans/preview', ['items' => 'x'])->assertStatus(422);
        $this->act('POST', '/loans/preview', ['items' => [$this->chain()]], $this->viewer())->assertStatus(403);
        $this->app['auth']->forgetGuards();
        $this->withoutHeader('Authorization')->postJson('/api/mobile/v1/loans/preview', [])->assertStatus(401);
    }

    public function test_create_makes_one_pending_evidence_loan_and_returns_the_loan_detail(): void
    {
        $c = $this->customer();
        $r = $this->act('POST', '/loans', $this->body($c))->assertStatus(201)->assertJsonPath('data.replayed', false);
        $this->assertSame('pending_evidence', $r->json('data.loan.loan.status'));
        $this->assertSame($c->id, $r->json('data.loan.customer.id'));
        $this->assertSame('50000.00', $r->json('data.loan.money.principal'));
        $this->assertCount(1, $r->json('data.loan.items'));
        $this->assertSame(1, $this->loans());
        $this->assertSame(1, $this->keys());
        $loan = DhiranLoan::withoutGlobalScopes()->findOrFail($r->json('data.loan.loan.id'));
        $this->assertSame($this->owner->id, (int) $loan->created_by);
        $this->assertNotNull(\App\Models\Dhiran\LoanEvent::withoutGlobalScopes()->where('dhiran_loan_id', $loan->id)->first(), 'the loan has its activity line, as on the web');
    }

    /** Needs the one-line MobileSubmitOnce change (replay of a route with no {loan}): see the G2 report. */
    public function test_the_same_key_again_replays_the_loan_and_other_values_are_a_conflict(): void
    {
        $c = $this->customer();
        $first = $this->act('POST', '/loans', $this->body($c))->assertStatus(201);
        $again = $this->act('POST', '/loans', $this->body($c))->assertOk()->assertJsonPath('data.replayed', true);
        $this->assertSame($first->json('data.loan.loan.id'), $again->json('data.loan.loan.id'));
        $this->assertSame(1, $this->loans(), 'the retry made no second loan');
        $this->act('POST', '/loans', $this->body($c, ['principal_amount' => 60000]))->assertStatus(409)->assertJsonPath('errors.0.code', 'idempotency_conflict');
        $this->assertSame(1, $this->loans());
    }

    public function test_another_shops_customer_is_refused_and_nothing_is_created_or_burned(): void
    {
        $stranger = self::createDhiranShop(['name' => 'Other NL Co']);
        $theirs = $this->customer($stranger, '9000001099');
        $this->act('POST', '/loans', $this->body($theirs))->assertStatus(422)->assertJsonPath('errors.0.field', 'customer_id');
        $this->act('POST', '/loans', $this->body($theirs, ['customer_id' => 999999, 'idempotency_key' => 'key-new-0002']))->assertStatus(422);
        $this->assertSame(0, $this->loans());
        $this->assertSame(0, $this->loans($stranger));
        $this->assertSame(0, $this->keys());
    }

    public function test_bad_items_and_terms_are_422_and_release_the_key(): void
    {
        $c = $this->customer();
        $bad = [
            ['items' => []], ['items' => 'x'], ['items' => [['metal_type' => 'gold']]], // no description
            ['items' => [$this->chain(['metal_type' => 'platinum'])]],
            ['items' => [$this->chain(['gross_weight' => -1])]],
            ['items' => [$this->chain(['purity' => null])]], // the collateral rules the web store applies
            ['items' => [$this->chain(['stone_weight' => 60])]],
            ['items' => array_fill(0, 101, $this->chain())],
            ['principal_amount' => 0], ['principal_amount' => 'x'], ['interest_type' => 'weird'], ['tenure_months' => 0],
            ['advance_interest_months' => 9], ['payment_method' => 'barter'], ['interest_rate_monthly' => [1]], ['notes' => str_repeat('x', 1001)],
        ];
        foreach ($bad as $i => $over) {
            $this->act('POST', '/loans', $this->body($c, $over))->assertStatus(422, "case $i");
        }
        $this->assertSame(0, $this->loans());
        $this->assertSame(0, $this->keys());
        $this->act('POST', '/loans', $this->body($c))->assertStatus(201); // the corrected request still goes through on the same key
    }

    public function test_create_needs_the_create_permission_and_burns_no_key_and_a_token(): void
    {
        $c = $this->customer();
        $this->act('POST', '/loans', $this->body($c), $this->viewer())->assertStatus(403)->assertJsonPath('errors.0.code', 'forbidden');
        $this->assertSame(0, $this->keys());
        $this->assertSame(0, $this->loans());
        $this->app['auth']->forgetGuards();
        $this->withoutHeader('Authorization')->postJson('/api/mobile/v1/loans', $this->body($c))->assertStatus(401);
        $this->act('POST', '/loans', ['customer_id' => $c->id])->assertStatus(422); // no idempotency_key
    }

    public function test_form_options_are_the_webs_purity_list_and_the_shops_defaults(): void
    {
        DhiranSettings::getForShop($this->shop->id)->update(['default_interest_rate_monthly' => 1.75, 'default_interest_type' => 'daily', 'advance_interest_enabled' => false, 'grace_period_days' => 12]);
        $r = $this->act('GET', '/new-loan/options')->assertOk()
            ->assertJsonPath('data.defaults.interest_rate_monthly', '1.75')->assertJsonPath('data.defaults.interest_type', 'daily')
            ->assertJsonPath('data.advance.enabled', false)->assertJsonPath('data.defaults.grace_period_days', '12');
        foreach (\App\Services\MetalRegistry::purityPresetTable() as $metal => $rows) {
            $this->assertSame(array_column($rows, 'label'), array_column($r->json("data.purity.$metal"), 'label'), $metal);
        }
        $this->assertStringContainsString('no-store', (string) $r->headers->get('Cache-Control'));
        $this->act('GET', '/new-loan/options', [], $this->viewer())->assertStatus(403);
        DhiranSettings::getForShop($this->shop->id)->update(['is_enabled' => false]);
        $this->act('GET', '/new-loan/options')->assertStatus(403);
        $this->app['auth']->forgetGuards();
        $this->withoutHeader('Authorization')->getJson('/api/mobile/v1/new-loan/options')->assertStatus(401);
    }

    public function test_the_loan_keeps_the_borrowers_kyc_masked_and_never_returns_it(): void
    {
        $c = $this->customer();
        TenantContext::runFor($this->shop->id, fn () => $c->update(['pan' => 'abcde1234f', 'id_number' => '1234 1234 5678']));
        $r = $this->act('POST', '/loans', $this->body($c))->assertStatus(201);
        $loan = DhiranLoan::withoutGlobalScopes()->findOrFail($r->json('data.loan.loan.id'));
        $this->assertSame('ABCDE1234F', $loan->kyc_pan);
        $this->assertSame('XXXX-XXXX-5678', $loan->kyc_aadhaar);
        $this->assertStringNotContainsStringIgnoringCase('abcde1234f', (string) $r->getContent());
        $this->assertStringNotContainsString('1234 1234 5678', (string) $r->getContent());
    }

    public function test_borrower_search_returns_only_the_pickers_fields_for_this_shop(): void
    {
        $mine = $this->customer(null, '9000001002');
        $stranger = self::createDhiranShop(['name' => 'Other NL Co']);
        $this->customer($stranger, '9000001003');
        $rows = $this->act('GET', '/borrowers/search?q=ravi')->assertOk()->json('data.borrowers');
        $this->assertCount(1, $rows);
        $this->assertEqualsCanonicalizing(['id', 'name', 'mobile', 'code', 'has_photo'], array_keys($rows[0]));
        $this->assertSame($mine->id, $rows[0]['id']);
        $this->assertSame([], $this->act('GET', '/borrowers/search?q=r')->json('data.borrowers'), 'under 2 characters finds nothing');
        $this->assertSame([], $this->act('GET', '/borrowers/search?q=%25')->json('data.borrowers'), '% is not a wildcard');
        $this->act('GET', '/borrowers/search?q=' . str_repeat('a', 101))->assertStatus(422);
        $this->act('GET', '/borrowers/search?q=ravi', [], $this->viewer())->assertStatus(403);
    }

    public function test_drafts_keep_only_whitelisted_form_fields_never_identity(): void
    {
        $g = $this->act('GET', '/drafts/new-loan')->assertOk()->json('data.generation');
        $this->assertNull($this->act('GET', '/drafts/new-loan')->json('data.draft'));
        $fields = [['n' => 'principal_amount', 'v' => '50000'], ['n' => 'items[0][description]', 'v' => 'Chain'], ['n' => '#it-purity-0', 'v' => '22'],
            ['n' => 'pan', 'v' => 'ABCDE1234F'], ['n' => 'aadhaar', 'v' => '123412341234'], ['n' => 'customer_id', 'v' => '5'], ['n' => 'id_proof_front', 'v' => 'x'], ['n' => 'items[0][photo]', 'v' => 'x']];
        $saved = $this->act('PUT', '/drafts/new-loan', ['generation' => $g, 'fields' => $fields])->assertOk()->json('data.draft.fields');
        $this->assertEqualsCanonicalizing(['principal_amount', 'items[0][description]', '#it-purity-0'], array_column($saved, 'n'));
        $this->assertStringNotContainsString('ABCDE1234F', json_encode($this->act('GET', '/drafts/new-loan')->json()));
        $this->act('PUT', '/drafts/new-loan', ['generation' => 'not-a-uuid', 'fields' => []])->assertStatus(422);
        $this->act('PUT', '/drafts/new-loan', ['generation' => $g, 'fields' => 'x'])->assertStatus(422);
        $this->act('PUT', '/drafts/other-form', ['generation' => $g, 'fields' => []])->assertStatus(404);
        $this->act('DELETE', '/drafts/new-loan', ['generation' => $g])->assertOk();
        $this->assertNull($this->act('GET', '/drafts/new-loan')->json('data.draft'));
        $this->act('GET', '/drafts/new-loan', [], $this->viewer())->assertStatus(403);
    }

    public function test_creating_the_loan_clears_the_saved_draft(): void
    {
        $g = $this->act('GET', '/drafts/new-loan')->json('data.generation');
        $this->act('PUT', '/drafts/new-loan', ['generation' => $g, 'fields' => [['n' => 'principal_amount', 'v' => '50000']]])->assertOk();
        $this->act('POST', '/loans', $this->body($this->customer()))->assertStatus(201);
        $this->assertNull($this->act('GET', '/drafts/new-loan')->json('data.draft'));
    }
}
