<?php

namespace Tests\Feature\Adversarial;

use App\Models\Customer;
use App\Models\Dhiran\{DhiranLoan, DhiranSettings};
use App\Models\{Shop, User};
use App\Services\DhiranService;
use App\Support\TenantContext;
use Illuminate\Support\Facades\DB;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\Feature\Admin\AdminTestCase;

/** Attack the real PostgreSQL-backed routes; all fixtures live in the guarded test database. */
class SqlInjectionTest extends AdminTestCase
{
    private Shop $shop;
    private User $owner;
    private Customer $customer;
    private DhiranLoan $loan;

    protected function setUp(): void
    {
        parent::setUp();
        $this->shop = self::createDhiranShop(['name' => 'Synthetic SQL Shop']);
        $this->owner = self::userWithRole($this->shop, [
            'name' => 'Synthetic SQL Owner', 'email' => 'sql-owner@example.test',
            'mobile_number' => '9400099001', 'password' => 'Sql-owner-password-1', 'email_verified_at' => now(),
        ]);
        [$this->customer, $this->loan] = TenantContext::runFor($this->shop->id, function () {
            DhiranSettings::getForShop($this->shop->id)->update(['is_enabled' => true]);
            $customer = Customer::create(['first_name' => 'Synthetic', 'last_name' => "O'Neil%_", 'mobile' => '9400099002']);
            $loan = app(DhiranService::class)->createLoan($this->shop, $customer, [[
                'description' => 'Synthetic chain', 'metal_type' => 'gold', 'purity' => 22,
                'gross_weight' => 50, 'rate_per_gram_at_pledge' => 6000,
            ]], ['principal_amount' => 10000, 'gold_rate_on_date' => 6000, 'status' => 'active']);
            return [$customer, $loan];
        });
        $other = self::createDhiranShop(['name' => 'Foreign SQL Shop']);
        TenantContext::runFor($other->id, fn () => Customer::create(['first_name' => 'ForeignSqlCanary', 'mobile' => '9400099003']));
    }

    public static function payloads(): array
    {
        return array_map(fn ($value) => [$value], [
            "' OR 1=1 --", "') OR ('1'='1", "' UNION SELECT NULL --", '" OR "1"="1',
            "'; SELECT pg_sleep(0.02); --", "'; DROP TABLE sql_probe_canary; --", '$$ OR TRUE --', "\\' OR TRUE /*",
        ]);
    }

    private function fingerprint(): array
    {
        $out = [];
        foreach (['users', 'platform_admins', 'customers', 'dhiran_loans', 'dhiran_loan_items', 'dhiran_payments', 'shops'] as $table) {
            $out[$table] = hash('sha256', DB::table($table)->orderBy('id')->get()->toJson());
        }
        return $out;
    }

    #[DataProvider('payloads')]
    public function test_search_payloads_are_data_not_sql_and_cannot_escape_the_shop(string $payload): void
    {
        $before = $this->fingerprint();
        $this->actingAs($this->owner);
        $queries = [];
        DB::listen(function ($query) use (&$queries) { $queries[] = $query->sql; });
        foreach (['/dhiran/loans', '/dhiran/borrowers', '/dhiran/reports/active'] as $url) {
            $response = $this->getJson($url . '?' . http_build_query(['search' => $payload]));
            $response->assertOk()->assertDontSee('ForeignSqlCanary');
            $rows = $response->viewData($url === '/dhiran/borrowers' ? 'borrowers' : 'loans');
            $this->assertSame(0, $rows->total(), $url);
        }
        foreach (['/dhiran/palette', '/dhiran/borrowers/search'] as $url) {
            $this->getJson($url . '?' . http_build_query(['q' => $payload]))->assertOk()->assertExactJson([]);
        }
        $this->getJson('/dhiran/loans/' . $this->loan->id . '/activity?' . http_build_query(['who' => $payload]))->assertOk()->assertDontSee('ForeignSqlCanary');
        foreach ($queries as $sql) { $this->assertStringNotContainsString($payload, $sql); }
        $this->assertSame($before, $this->fingerprint());
    }

    #[DataProvider('payloads')]
    public function test_login_and_reset_payloads_cannot_authenticate_or_change_accounts(string $payload): void
    {
        $this->admin();
        $before = $this->fingerprint();
        $this->postJson('/login', ['email' => $this->owner->email, 'password' => $payload])->assertUnprocessable();
        $this->postJson('/admin/login', ['email' => 'admin@example.test', 'password' => $payload])->assertUnprocessable();
        $this->postJson('/login', ['email' => $payload, 'password' => 'Sql-owner-password-1'])->assertUnprocessable();
        $this->postJson('/admin/login', ['email' => $payload, 'password' => 'Admin-pass-12345'])->assertUnprocessable();
        $this->postJson('/reset-password', ['email' => $this->owner->email, 'token' => $payload,
            'password' => 'Replacement-password-1', 'password_confirmation' => 'Replacement-password-1'])->assertUnprocessable();
        $this->assertGuest('web');
        $this->assertGuest('platform_admin');
        $this->assertSame($before, $this->fingerprint());
    }

    #[DataProvider('payloads')]
    public function test_admin_search_and_filter_values_cannot_change_query_structure(string $payload): void
    {
        $this->signIn($this->admin());
        $before = $this->fingerprint();
        $this->get('/admin/shops?' . http_build_query(['q' => $payload, 'sort' => $payload, 'direction' => $payload]))->assertOk()->assertDontSee('Synthetic SQL Shop');
        $this->assertSame($before, $this->fingerprint());
    }

    public static function malformedQueries(): array
    {
        return [
            'borrower search array' => ['/dhiran/borrowers/search', ['q' => ["' OR 1=1 --"]]],
            'old loan evidence array' => ['/dhiran/old-loans', ['evidence' => ['missing']]],
            'activity category array' => ['activity', ['cat' => ['loan']]],
            'activity actor array' => ['activity', ['who' => ['x']]],
            'activity date array' => ['activity', ['from' => ['2026-01-01']]],
            'activity impossible date' => ['activity', ['from' => '2026-99-99']],
            'activity invalid calendar date' => ['activity', ['to' => '2026-02-31']],
            'activity export array' => ['activity/export', ['to' => ['2026-01-01']]],
        ];
    }

    #[DataProvider('malformedQueries')]
    public function test_malformed_search_filters_are_validation_errors_not_server_errors(string $path, array $query): void
    {
        $this->actingAs($this->owner);
        $before = $this->fingerprint();
        $url = str_starts_with($path, '/') ? $path : '/dhiran/loans/' . $this->loan->id . '/' . $path;
        $this->getJson($url . '?' . http_build_query($query))->assertUnprocessable();
        $this->assertSame($before, $this->fingerprint());
    }

    public static function filterPayloads(): array
    {
        return array_map(fn ($field) => [$field], ['status', 'metal', 'amount_min', 'amount_max', 'period', 'from', 'to', 'overdue', 'maturing', 'cash']);
    }

    #[DataProvider('filterPayloads')]
    public function test_typed_filter_injection_is_rejected_without_writes(string $field): void
    {
        $this->actingAs($this->owner);
        $before = $this->fingerprint();
        $this->getJson('/dhiran/loans?' . http_build_query([$field => "' OR 1=1 --"]))->assertUnprocessable();
        $this->assertSame($before, $this->fingerprint());
    }

    public function test_oversized_record_ids_fail_without_a_database_error(): void
    {
        $this->actingAs($this->owner);
        $this->getJson('/dhiran/loans/999999999999999999999999999999')->assertNotFound();
    }
}
