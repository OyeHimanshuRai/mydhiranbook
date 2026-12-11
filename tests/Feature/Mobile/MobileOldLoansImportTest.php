<?php

namespace Tests\Feature\Mobile;

use App\Models\Customer;
use App\Models\Dhiran\DhiranLoan;
use App\Models\IdempotencyKey;
use App\Models\Permission;
use App\Models\Role;
use App\Models\Shop;
use App\Models\User;
use App\Services\Dhiran\DhiranOldLoans;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

/** Phone Old Loans CSV import (template, preview, confirm) and the PAN / Aadhaar the add form now sends: the web's rules, nothing leaked. */
class MobileOldLoansImportTest extends TestCase
{
    use RefreshDatabase;

    private const PASS = 'Synthetic-pass-12345';
    private Shop $shop;
    private string $token;
    private \App\Models\User $owner;

    protected function setUp(): void
    {
        parent::setUp();
        $this->shop = self::createDhiranShop(['name' => 'Import Co']);
        \App\Models\Dhiran\DhiranSettings::getForShop($this->shop->id)->update(['is_enabled' => true]);
        $this->owner = self::userWithRole($this->shop, ['name' => 'Olive', 'email' => 'o@x.test', 'password' => self::PASS, 'email_verified_at' => now()]);
        $this->token = $this->login('o@x.test');
        Storage::fake('local');
    }

    private function login(string $email, string $device = 'device-aaaaaaaa'): string
    {
        return $this->postJson('/api/mobile/v1/auth/login', ['identity' => $email, 'password' => self::PASS, 'device_id' => $device, 'platform' => 'android'])->assertOk()->json('data.token');
    }

    private function act(string $method, string $path, array $body = [], ?string $token = null, array $files = [])
    {
        $this->app['auth']->forgetGuards();
        $auth = 'Bearer ' . ($token ?? $this->token);
        return $files
            ? $this->call($method, "/api/mobile/v1$path", $body, [], $files, ['HTTP_AUTHORIZATION' => $auth, 'HTTP_ACCEPT' => 'application/json'])
            : $this->withHeaders(['Authorization' => $auth])->json($method, "/api/mobile/v1$path", $body);
    }

    /** One CSV row per item, in template column order. */
    private function csv(array $rows): string
    {
        $cols = array_keys(DhiranOldLoans::COLUMNS);
        $lines = [implode(',', $cols)];
        foreach ($rows as $r) { $lines[] = implode(',', array_map(fn ($c) => $r[$c] ?? '', $cols)); }
        return implode("\n", $lines) . "\n";
    }

    private function row(string $ticket, array $over = []): array
    {
        return $over + [
            'ticket_number' => $ticket, 'loan_date' => CarbonImmutable::today()->subMonths(10)->format('d-m-Y'), 'customer_name' => 'Asha Rao', 'mobile' => '9810000001',
            'address' => 'Market Road', 'pan' => 'QWERT9876Z', 'id_number' => '999988887777', 'amount_lent' => '100000', 'principal_owed' => '60000',
            'interest_rate_monthly' => '2', 'interest_type' => 'flat', 'tenure_months' => '12', 'interest_paid_up_to' => CarbonImmutable::today()->subDays(30)->format('d-m-Y'),
            'item_description' => 'Gold chain', 'metal' => 'gold', 'purity' => '22', 'gross_weight_g' => '40', 'stone_weight_g' => '0', 'rate_per_gram' => '6000',
        ];
    }

    private function preview(string $csv, ?string $token = null, string $name = 'loans.csv')
    {
        return $this->act('POST', '/old-loans/import', [], $token, ['file' => UploadedFile::fake()->createWithContent($name, $csv)]);
    }

    private function loans(Shop $shop): int { return DhiranLoan::withoutGlobalScopes()->where('shop_id', $shop->id)->count(); }
    private function keys(): int { return IdempotencyKey::where('key', 'like', 'mobile:%')->count(); }

    private function limitedToken(string $permission): string
    {
        $role = new Role(); $role->forceFill(['name' => 'limited_' . $permission, 'display_name' => 'Limited', 'shop_id' => $this->shop->id])->save();
        $role->permissions()->sync(Permission::where('name', $permission)->pluck('id'));
        User::create(['mobile_number' => '9000000931', 'email' => 'v@x.test', 'password' => self::PASS, 'realm' => 'dhiran', 'is_active' => true, 'email_verified_at' => now(), 'shop_id' => $this->shop->id, 'role_id' => $role->id]);
        return $this->login('v@x.test', 'device-bbbbbbbb');
    }

    public function test_every_import_route_needs_a_token_and_the_create_permission(): void
    {
        $this->app['auth']->forgetGuards();
        $this->withoutHeader('Authorization')->getJson('/api/mobile/v1/old-loans/import/template')->assertStatus(401);
        $this->withoutHeader('Authorization')->postJson('/api/mobile/v1/old-loans/import')->assertStatus(401);
        $this->withoutHeader('Authorization')->postJson('/api/mobile/v1/old-loans/import/' . \Illuminate\Support\Str::uuid(), ['idempotency_key' => 'key-imp-0001'])->assertStatus(401);
        $viewer = $this->limitedToken('dhiran.view');
        $this->act('GET', '/old-loans/import/template', [], $viewer)->assertStatus(403)->assertJsonPath('errors.0.code', 'forbidden');
        $this->preview($this->csv([$this->row('T-1')]), $viewer)->assertStatus(403);
        $this->act('POST', '/old-loans/import/' . \Illuminate\Support\Str::uuid(), ['idempotency_key' => 'key-imp-0002'], $viewer)->assertStatus(403);
        $this->assertSame(0, $this->keys());
    }

    public function test_the_template_is_the_webs_template(): void
    {
        $r = $this->act('GET', '/old-loans/import/template')->assertOk();
        $this->assertSame(DhiranOldLoans::template(), $r->json('data.csv'));
        $this->assertSame(array_keys(DhiranOldLoans::COLUMNS), array_column($r->json('data.columns'), 'key'));
        $this->assertStringContainsString('no-store', (string) $r->headers->get('Cache-Control'));
    }

    public function test_preview_shows_each_loan_and_its_problems_books_nothing_and_never_shows_pan_or_aadhaar(): void
    {
        $csv = $this->csv([
            $this->row('T-1'),
            $this->row('T-2', ['mobile' => '9810000002', 'pan' => 'not-a-pan']),
            $this->row('T-3', ['mobile' => '9810000003', 'principal_owed' => '999999']),
        ]);
        $r = $this->preview($csv)->assertOk();
        $this->assertSame(3, $r->json('data.total'));
        $this->assertSame(1, $r->json('data.ready'));
        $this->assertSame(2, $r->json('data.with_problems'));
        $byTicket = collect($r->json('data.loans'))->keyBy('ticket');
        $this->assertSame(0, $byTicket['T-1']['problem_count']);
        $this->assertGreaterThan(0, $byTicket['T-2']['problem_count']);
        $this->assertStringContainsString('PAN', implode(' ', $byTicket['T-2']['problems']));
        $this->assertGreaterThan(0, $byTicket['T-3']['problem_count']);
        foreach (['QWERT9876Z', '999988887777', 'not-a-pan'] as $secret) { $this->assertStringNotContainsString($secret, $r->getContent(), 'leaked: ' . $secret . ' in ...' . (($pos = strpos($r->getContent(), $secret)) === false ? '' : substr($r->getContent(), max(0, $pos - 160), 330))); }
        $this->assertSame(0, $this->loans($this->shop), 'a preview books nothing');
        $this->assertCount(1, Storage::disk('local')->files('dhiran-old-loans/' . $this->shop->id . '/' . $this->owner->id));
    }

    public function test_bad_files_are_refused(): void
    {
        $this->preview('x', null, 'loans.exe')->assertStatus(422)->assertJsonPath('errors.0.field', 'file');
        $this->preview("a,b\n\0\0\0binary", null, 'loans.csv')->assertStatus(422)->assertJsonPath('errors.0.field', 'file');
        $this->preview(str_repeat('a,b,c' . "\n", 200000))->assertStatus(422)->assertJsonPath('errors.0.field', 'file'); // over the size limit
        $this->preview("name,mobile\nAsha,9810000001\n")->assertStatus(422)->assertJsonPath('errors.0.field', 'file'); // not the template
        $this->act('POST', '/old-loans/import')->assertStatus(422)->assertJsonPath('errors.0.field', 'file');
        $this->act('POST', '/old-loans/import', ['file' => ['x']])->assertStatus(422);
        $this->assertSame([], Storage::disk('local')->files('dhiran-old-loans/' . $this->shop->id . '/' . $this->owner->id), 'a refused file is not kept');
    }

    public function test_confirm_brings_in_the_good_loans_once_with_pan_and_aadhaar_encrypted_and_skips_the_bad(): void
    {
        $csv = $this->csv([
            $this->row('T-1'),
            $this->row('T-1', ['item_description' => 'Gold ring', 'gross_weight_g' => '10', 'ticket_number' => 'T-1', 'loan_date' => '', 'customer_name' => '', 'mobile' => '']),
            $this->row('T-2', ['mobile' => '9810000002', 'pan' => 'not-a-pan']),
        ]);
        $token = $this->preview($csv)->assertOk()->json('data.token');

        $r = $this->act('POST', "/old-loans/import/{$token}", ['idempotency_key' => 'key-imp-1111'])->assertOk();
        $this->assertSame(1, $r->json('data.imported'));
        $this->assertSame(1, $r->json('data.skipped'));
        $this->assertSame(['T-2'], $r->json('data.skipped_tickets'));
        $this->assertSame(1, $this->loans($this->shop));
        $loan = DhiranLoan::withoutGlobalScopes()->where('shop_id', $this->shop->id)->firstOrFail();
        $this->assertTrue((bool) $loan->brought_forward);
        $this->assertSame(2, \App\Models\Dhiran\DhiranLoanItem::withoutGlobalScopes()->where('dhiran_loan_id', $loan->id)->count());
        $customer = Customer::withoutGlobalScopes()->findOrFail($loan->customer_id);
        $this->assertSame('QWERT9876Z', $customer->pan);
        $this->assertSame('XXXX-XXXX-7777', $customer->id_number);
        $raw = DB::table('customers')->where('id', $customer->id)->first();
        $this->assertStringNotContainsString('QWERT9876Z', (string) $raw->pan, 'PAN is encrypted at rest');
        $this->assertStringNotContainsString('999988887777', (string) $raw->id_number, 'Aadhaar is encrypted at rest');
        $this->assertStringNotContainsString('QWERT9876Z', $r->getContent());
        $this->assertSame([], Storage::disk('local')->files('dhiran-old-loans/' . $this->shop->id . '/' . $this->owner->id), 'the file is used once');

        // the same key again: answered from the claim, nothing booked twice; the same file with a new key is gone (404)
        $again = $this->act('POST', "/old-loans/import/{$token}", ['idempotency_key' => 'key-imp-1111'])->assertOk();
        $this->assertTrue($again->json('data.replayed'));
        $this->assertSame(1, $again->json('data.imported'));
        $this->act('POST', "/old-loans/import/{$token}", ['idempotency_key' => 'key-imp-2222'])->assertStatus(404);
        $this->assertSame(1, $this->loans($this->shop));
        $this->assertSame(1, $this->keys());
    }

    public function test_confirm_needs_a_key_and_a_real_token_and_a_missing_key_keeps_the_file(): void
    {
        $token = $this->preview($this->csv([$this->row('T-1')]))->json('data.token');
        $this->act('POST', "/old-loans/import/{$token}")->assertStatus(422)->assertJsonPath('errors.0.field', 'idempotency_key');
        $this->act('POST', '/old-loans/import/not-a-uuid', ['idempotency_key' => 'key-imp-3333'])->assertStatus(404);
        $this->act('POST', '/old-loans/import/' . \Illuminate\Support\Str::uuid(), ['idempotency_key' => 'key-imp-4444'])->assertStatus(404);
        $this->assertCount(1, Storage::disk('local')->files('dhiran-old-loans/' . $this->shop->id . '/' . $this->owner->id));
        $this->assertSame(0, $this->keys());
        $this->assertSame(0, $this->loans($this->shop));
    }

    public function test_another_shops_upload_cannot_be_confirmed(): void
    {
        $token = $this->preview($this->csv([$this->row('T-1')]))->json('data.token');
        $far = self::createDhiranShop(['name' => 'Far Co']);
        \App\Models\Dhiran\DhiranSettings::getForShop($far->id)->update(['is_enabled' => true]);
        self::userWithRole($far, ['name' => 'Far', 'email' => 'f@x.test', 'password' => self::PASS, 'email_verified_at' => now(), 'mobile_number' => '9000000940']);
        $farToken = $this->login('f@x.test', 'device-cccccccc');
        $this->act('POST', "/old-loans/import/{$token}", ['idempotency_key' => 'key-imp-5555'], $farToken)->assertStatus(404);
        $this->assertSame(0, $this->loans($far));
        $this->assertSame(0, $this->loans($this->shop));
    }

    public function test_the_add_form_pan_and_aadhaar_are_stored_encrypted_and_never_returned(): void
    {
        $body = ['idempotency_key' => 'key-form-0001', 'borrower' => ['first_name' => 'Paper', 'last_name' => 'Loan', 'mobile' => '9819990001', 'pan' => 'QWERT9876Z', 'id_number' => '999988887777'],
            'paper_loan_number' => 'P-778', 'loan_date' => CarbonImmutable::today()->subMonths(10)->toDateString(), 'principal_amount' => 100000, 'principal_owed' => 60000,
            'interest_rate_monthly' => 2, 'interest_type' => 'flat', 'tenure_months' => 12, 'interest_paid_until' => CarbonImmutable::today()->subDays(30)->toDateString(), 'gold_rate_on_date' => 6000,
            'items' => [['description' => 'Chain', 'metal_type' => 'gold', 'purity' => 22, 'gross_weight' => 50, 'rate_per_gram_at_pledge' => 6000]]];
        $r = $this->act('POST', '/old-loans', $body)->assertOk();
        foreach (['QWERT9876Z', '999988887777'] as $secret) { $this->assertStringNotContainsString($secret, $r->getContent()); }
        $customer = Customer::withoutGlobalScopes()->where('shop_id', $this->shop->id)->firstOrFail();
        $this->assertSame('QWERT9876Z', $customer->pan);
        $raw = DB::table('customers')->where('id', $customer->id)->first();
        $this->assertStringNotContainsString('QWERT9876Z', (string) $raw->pan);
        $this->assertStringNotContainsString('999988887777', (string) $raw->id_number);
        // lower-case PAN is the web's rule too: refused unless PanFormatRule accepts it; an array injection is always a 422
        $this->act('POST', '/old-loans', ['idempotency_key' => 'key-form-0002', 'paper_loan_number' => 'P-779', 'borrower' => ['pan' => ['x']] + $body['borrower']] + $body)->assertStatus(422);
        $this->act('POST', '/old-loans', ['idempotency_key' => 'key-form-0003', 'paper_loan_number' => 'P-780', 'borrower' => ['id_number' => str_repeat('9', 51)] + $body['borrower']] + $body)->assertStatus(422);
    }

    public function test_the_import_routes_are_throttled(): void
    {
        for ($i = 0; $i < 10; $i++) {
            $this->act('POST', '/old-loans/import')->assertStatus(422);
        }
        $this->act('POST', '/old-loans/import')->assertStatus(429)->assertJsonPath('errors.0.code', 'rate_limited');
    }

    private function stored(): array
    {
        return Storage::disk('local')->files('dhiran-old-loans/' . $this->shop->id . '/' . $this->owner->id);
    }

    public function test_only_the_five_newest_previews_are_kept(): void
    {
        $csv = $this->csv([$this->row('T-1')]);
        $tokens = [];
        for ($i = 0; $i < 5; $i++) {
            $tokens[] = $this->preview($csv)->assertOk()->json('data.token');
            touch(Storage::disk('local')->path('dhiran-old-loans/' . $this->shop->id . '/' . $this->owner->id . "/{$tokens[$i]}.csv"), time() - 1000 + $i * 10); // distinct, increasing ages
        }
        $this->assertCount(5, $this->stored());

        $sixth = $this->preview($csv)->assertOk()->json('data.token');
        $files = array_map('basename', $this->stored());
        $this->assertCount(5, $files);
        $this->assertNotContains("{$tokens[0]}.csv", $files, 'the oldest preview is dropped');
        $this->assertContains("{$sixth}.csv", $files);
        foreach (array_slice($tokens, 1) as $t) { $this->assertContains("{$t}.csv", $files); }
    }

    public function test_a_file_that_fails_to_parse_leaves_nothing_behind(): void
    {
        $this->preview("garbage line one\n\"unclosed,quote\nfoo")->assertStatus(422);
        $this->assertSame([], $this->stored());
    }
}
