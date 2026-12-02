<?php

namespace Tests\Feature\Mobile;

use App\Models\Dhiran\DhiranSettings;
use App\Models\Permission;
use App\Models\Role;
use App\Models\Shop;
use App\Models\User;
use App\Services\Dhiran\Notices;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/** Phone settings: loan defaults, receipt options and notification settings, all read and saved with the web's rules. */
class MobileSettingsTest extends TestCase
{
    use RefreshDatabase;

    private const PASS = 'Synthetic-pass-12345';
    private Shop $shop;
    private string $token;

    protected function setUp(): void
    {
        parent::setUp();
        $this->shop = self::createDhiranShop(['name' => 'Set Co']);
        DhiranSettings::getForShop($this->shop->id)->update(['is_enabled' => true, 'default_interest_rate_monthly' => 2.5, 'max_loan_amount' => 1000000]);
        self::userWithRole($this->shop, ['name' => 'O', 'email' => 's@x.test', 'password' => self::PASS, 'email_verified_at' => now()]);
        $this->token = $this->login('s@x.test');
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

    private function good(array $over = []): array
    {
        return $over + ['popup' => false, 'days' => [2, 5, 20], 'forfeit_days' => 15, 'show' => ['pending', 'inst_late']];
    }

    private function loanBody(array $over = []): array
    {
        return $over + [
            'default_interest_rate_monthly' => 3.5, 'default_interest_type' => 'daily', 'default_penalty_rate_monthly' => 1, 'default_min_interest_months' => 2,
            'default_ltv_ratio' => 70, 'high_value_threshold' => 300000, 'high_value_ltv_ratio' => 60, 'min_loan_amount' => 2000, 'max_loan_amount' => 900000,
            'processing_fee_type' => 'percent', 'processing_fee_value' => 1.5, 'default_tenure_months' => 6, 'default_min_lock_months' => 1,
            'grace_period_days' => 10, 'forfeiture_notice_days' => 20, 'loan_number_prefix' => 'ab-', 'loan_number_digits' => 4,
            'advance_interest_enabled' => true, 'advance_interest_default_months' => 2,
        ];
    }

    private function viewerToken(): string
    {
        $role = new Role(); $role->forceFill(['name' => 'view_only_set', 'display_name' => 'View', 'shop_id' => $this->shop->id])->save();
        $role->permissions()->sync(Permission::where('name', 'dhiran.view')->pluck('id'));
        User::create(['mobile_number' => '9000000950', 'email' => 'v@x.test', 'password' => self::PASS, 'realm' => 'dhiran', 'is_active' => true, 'email_verified_at' => now(), 'shop_id' => $this->shop->id, 'role_id' => $role->id]);
        return $this->login('v@x.test', 'device-bbbbbbbb');
    }

    public function test_it_needs_a_token_and_the_settings_permission(): void
    {
        $this->app['auth']->forgetGuards();
        $this->withoutHeader('Authorization')->getJson('/api/mobile/v1/settings')->assertStatus(401);
        $this->withoutHeader('Authorization')->putJson('/api/mobile/v1/settings/notifications', $this->good())->assertStatus(401);
        $viewer = $this->viewerToken();
        $this->act('GET', '/settings', [], $viewer)->assertStatus(403)->assertJsonPath('errors.0.code', 'forbidden');
        $this->act('PUT', '/settings/notifications', $this->good(), $viewer)->assertStatus(403);
        $this->act('PUT', '/settings/loan', $this->loanBody(), $viewer)->assertStatus(403)->assertJsonPath('errors.0.code', 'forbidden');
        $this->act('PUT', '/settings/receipt', ['show' => []], $viewer)->assertStatus(403);
        $this->app['auth']->forgetGuards();
        $this->withoutHeader('Authorization')->putJson('/api/mobile/v1/settings/loan', $this->loanBody())->assertStatus(401);
        $this->app['auth']->forgetGuards();
        $this->withoutHeader('Authorization')->putJson('/api/mobile/v1/settings/receipt', ['show' => []])->assertStatus(401);
        $row = DhiranSettings::getForShop($this->shop->id)->fresh();
        $this->assertSame('2.50', (string) $row->default_interest_rate_monthly);
        $this->assertSame([], (array) $row->hidden_receipt_fields);
        $this->assertNotSame(15, (int) DhiranSettings::getForShop($this->shop->id)->fresh()->notices_forfeit_days);
    }

    public function test_the_values_are_this_shops_own_and_formatted_by_the_server(): void
    {
        $far = self::createDhiranShop(['name' => 'Far Co']);
        DhiranSettings::getForShop($far->id)->update(['default_interest_rate_monthly' => 9]);
        $d = $this->act('GET', '/settings')->assertOk()->json('data');
        $this->assertSame('2.50', $d['loan']['interest_rate_monthly']);
        $this->assertSame('₹10,00,000.00', $d['loan']['max_loan_amount_formatted']);
        $this->assertSame(['header_text', 'footer_text', 'terms_text', 'closure_text', 'customer_photo', 'item_photos', 'hidden_fields', 'documents'], array_keys($d['receipt']));
        $this->assertSame(['pledge', 'payment', 'closure', 'notice'], array_column($d['receipt']['documents'], 'key'));
        $this->assertSame('2.50', $d['loan']['interest_rate_monthly']);
        $this->assertSame('1000000.00', $d['loan']['max_loan_amount']);
        $this->assertSame([3, 7, 30], $d['notifications']['days']);
        $this->assertCount(count(Notices::toggles(Notices::options($this->shop->id))), $d['notifications']['toggles']);
        $this->assertTrue($d['notifications']['toggles'][0]['on']);
    }

    public function test_notifications_save_with_the_web_rules_and_show_in_the_notices(): void
    {
        $r = $this->act('PUT', '/settings/notifications', $this->good())->assertOk();
        $this->assertFalse($r->json('data.notifications.popup'));
        $this->assertSame([2, 5, 20], $r->json('data.notifications.days'));
        $this->assertSame(15, $r->json('data.notifications.forfeit_days'));
        $on = array_column(array_filter($r->json('data.notifications.toggles'), fn ($t) => $t['on']), 'key');
        $this->assertEqualsCanonicalizing(['pending', 'inst_late'], $on);
        $row = DhiranSettings::getForShop($this->shop->id)->fresh();
        $this->assertFalse($row->notices_popup);
        $this->assertSame(15, (int) $row->notices_forfeit_days);
        $this->act('GET', '/notices')->assertOk()->assertJsonPath('data.popup', false);
    }

    public function test_bad_notification_input_is_refused_and_changes_nothing(): void
    {
        $before = DhiranSettings::getForShop($this->shop->id)->fresh()->only(['notices_popup', 'notices_forfeit_days', 'notices_interest_days']);
        foreach ([
            $this->good(['popup' => 'maybe']), $this->good(['days' => [5, 5, 30]]), $this->good(['days' => [1, 2]]), $this->good(['days' => [1, 'x', 30]]),
            $this->good(['forfeit_days' => 91]), $this->good(['forfeit_days' => [5]]), $this->good(['show' => ['bogus']]), $this->good(['show' => 'pending']),
        ] as $body) {
            $this->act('PUT', '/settings/notifications', $body)->assertStatus(422)->assertJsonPath('errors.0.code', 'validation_failed');
        }
        $this->act('PUT', '/settings/notifications', array_diff_key($this->good(), ['popup' => 1]))->assertStatus(422)->assertJsonPath('errors.0.field', 'popup');
        $this->assertSame($before, DhiranSettings::getForShop($this->shop->id)->fresh()->only(['notices_popup', 'notices_forfeit_days', 'notices_interest_days']));
    }

    public function test_it_changes_only_this_shop(): void
    {
        $far = self::createDhiranShop(['name' => 'Far Co']);
        DhiranSettings::getForShop($far->id);
        $this->act('PUT', '/settings/notifications', $this->good())->assertOk();
        $this->assertNotSame(15, (int) DhiranSettings::getForShop($far->id)->fresh()->notices_forfeit_days);
    }

    public function test_loan_defaults_save_with_the_web_rules_and_return_the_new_values(): void
    {
        DhiranSettings::getForShop($this->shop->id)->update(['sms_reminders_enabled' => true]);
        $r = $this->act('PUT', '/settings/loan', $this->loanBody())->assertOk();
        $this->assertSame('3.50', $r->json('data.loan.interest_rate_monthly'));
        $this->assertSame('daily', $r->json('data.loan.interest_type'));
        $this->assertSame('₹9,00,000.00', $r->json('data.loan.max_loan_amount_formatted'));
        $this->assertSame('1.50%', $r->json('data.loan.processing_fee_formatted'));
        $this->assertSame('AB-', $r->json('data.loan.loan_number_prefix'));
        $row = DhiranSettings::getForShop($this->shop->id)->fresh();
        $this->assertSame('AB-', $row->loan_number_prefix);
        $this->assertSame(4, (int) $row->loan_number_digits);
        $this->assertTrue($row->advance_interest_enabled);
        $this->assertSame(2, (int) $row->advance_interest_default_months);
        $this->assertSame(6, (int) $row->default_tenure_months);
        $this->assertTrue($row->sms_reminders_enabled); // the phone has no SMS switch, so a save must not turn it off
        $this->act('GET', '/settings')->assertOk()->assertJsonPath('data.loan.interest_rate_monthly', '3.50');
    }

    public function test_bad_loan_input_is_refused_with_the_field_named_and_changes_nothing(): void
    {
        $before = DhiranSettings::getForShop($this->shop->id)->fresh()->getAttributes();
        $bad = [
            'default_interest_rate_monthly' => [11, 'default_interest_rate_monthly'], 'default_interest_type' => ['weekly', 'default_interest_type'],
            'default_ltv_ratio' => [[70], 'default_ltv_ratio'], 'default_penalty_rate_monthly' => ['abc', 'default_penalty_rate_monthly'],
            'default_tenure_months' => [0, 'default_tenure_months'], 'grace_period_days' => [91, 'grace_period_days'], 'forfeiture_notice_days' => [366, 'forfeiture_notice_days'],
            'default_min_interest_months' => [13, 'default_min_interest_months'], 'loan_number_prefix' => ['a b', 'loan_number_prefix'], 'loan_number_digits' => [9, 'loan_number_digits'],
            'advance_interest_enabled' => ['maybe', 'advance_interest_enabled'], 'advance_interest_default_months' => [4, 'advance_interest_default_months'],
            'high_value_ltv_ratio' => [0, 'high_value_ltv_ratio'], 'max_loan_amount' => [1000, 'max_loan_amount'], // below the 2000 minimum
        ];
        foreach ($bad as $key => [$value, $field]) {
            $this->act('PUT', '/settings/loan', $this->loanBody([$key => $value]))->assertStatus(422)->assertJsonPath('errors.0.code', 'validation_failed')->assertJsonPath('errors.0.field', $field);
        }
        $this->act('PUT', '/settings/loan', $this->loanBody(['processing_fee_value' => 101]))->assertStatus(422)->assertJsonPath('errors.0.field', 'processing_fee_value'); // a percentage is at most 100
        $this->act('PUT', '/settings/loan', $this->loanBody(['processing_fee_type' => ['percent']]))->assertStatus(422);
        $this->act('PUT', '/settings/loan', array_diff_key($this->loanBody(), ['advance_interest_enabled' => 1]))->assertStatus(422)->assertJsonPath('errors.0.field', 'advance_interest_enabled');
        $this->act('PUT', '/settings/loan', [])->assertStatus(422);
        $this->assertSame($before, DhiranSettings::getForShop($this->shop->id)->fresh()->getAttributes());
    }

    public function test_loan_defaults_cannot_write_other_columns_or_other_shops(): void
    {
        $far = self::createDhiranShop(['name' => 'Far Co']);
        DhiranSettings::getForShop($far->id)->update(['default_tenure_months' => 12]);
        $kyc = (bool) DhiranSettings::getForShop($this->shop->id)->kyc_mandatory;
        $this->act('PUT', '/settings/loan', $this->loanBody(['shop_id' => $far->id, 'is_enabled' => false, 'kyc_mandatory' => false, 'hidden_receipt_fields' => ['pledge.title']]))->assertOk();
        $mine = DhiranSettings::getForShop($this->shop->id)->fresh();
        $this->assertSame($this->shop->id, (int) $mine->shop_id);
        $this->assertTrue($mine->is_enabled);
        $this->assertSame($kyc, (bool) $mine->kyc_mandatory);
        $this->assertSame([], (array) $mine->hidden_receipt_fields);
        $this->assertSame(12, (int) DhiranSettings::getForShop($far->id)->fresh()->default_tenure_months);
    }

    public function test_receipt_options_save_like_the_web_form(): void
    {
        $r = $this->act('PUT', '/settings/receipt', ['show' => ['pledge.title', 'pledge.customer_photo', 'payment.amount_paid'], 'receipt_terms_text' => 'Pay on time.', 'closure_certificate_text' => null])->assertOk();
        $row = DhiranSettings::getForShop($this->shop->id)->fresh();
        $this->assertTrue($row->receipt_customer_photo);
        $this->assertFalse($row->receipt_item_photos);
        $this->assertSame('Pay on time.', $row->receipt_terms_text);
        $this->assertSame(count(DhiranSettings::receiptKeys()) - 3, count($row->hidden_receipt_fields));
        $this->assertNotContains('pledge.title', $row->hidden_receipt_fields);
        $this->assertSame('Pay on time.', $r->json('data.receipt.terms_text'));
        $on = [];
        foreach ($r->json('data.receipt.documents') as $doc) { foreach ($doc['groups'] as $g) { foreach ($g['fields'] as $f) { if ($f['on']) { $on[] = $f['key']; } } } }
        $this->assertEqualsCanonicalizing(['pledge.title', 'pledge.customer_photo', 'payment.amount_paid'], $on);
        $this->act('PUT', '/settings/receipt', ['show' => []])->assertOk();
        $this->assertSame('Pay on time.', DhiranSettings::getForShop($this->shop->id)->fresh()->receipt_terms_text); // texts untouched when not sent
    }

    public function test_bad_receipt_input_is_refused_and_changes_nothing(): void
    {
        $before = DhiranSettings::getForShop($this->shop->id)->fresh()->getAttributes();
        foreach ([
            [], ['show' => 'pledge.title'], ['show' => ['bogus.key']], ['show' => [['x']]], ['show' => [], 'receipt_terms_text' => str_repeat('a', 5001)],
            ['show' => [], 'closure_certificate_text' => str_repeat('a', 5001)], ['show' => [], 'receipt_terms_text' => ['x']],
        ] as $body) {
            $this->act('PUT', '/settings/receipt', $body)->assertStatus(422)->assertJsonPath('errors.0.code', 'validation_failed');
        }
        $this->assertSame($before, DhiranSettings::getForShop($this->shop->id)->fresh()->getAttributes());
    }

    public function test_receipt_options_change_only_this_shop(): void
    {
        $far = self::createDhiranShop(['name' => 'Far Co']);
        DhiranSettings::getForShop($far->id);
        $this->act('PUT', '/settings/receipt', ['show' => [], 'receipt_terms_text' => 'Mine'])->assertOk();
        $this->assertNotSame('Mine', DhiranSettings::getForShop($far->id)->fresh()->receipt_terms_text);
        $this->assertSame([], (array) DhiranSettings::getForShop($far->id)->fresh()->hidden_receipt_fields);
    }

    private function audits(string $action)
    {
        return \App\Models\AuditLog::withoutGlobalScopes()->where('shop_id', $this->shop->id)->where('action', $action)->get();
    }

    public function test_a_loan_defaults_save_writes_one_audit_line_with_only_the_changed_keys(): void
    {
        $this->act('PUT', '/settings/loan', $this->loanBody())->assertOk();
        $rows = $this->audits('settings_loan_updated');
        $this->assertCount(1, $rows);
        $row = $rows->first();
        $this->assertSame('daily', $row->after['default_interest_type']);
        $this->assertSame('AB-', $row->after['loan_number_prefix']);
        $this->assertEqualsCanonicalizing(array_keys($row->after), array_keys($row->before));
        $this->assertArrayNotHasKey('sms_reminders_enabled', $row->after); // not changed: not listed
        $this->assertArrayNotHasKey('updated_at', $row->after);
        $this->assertSame($this->shop->id, (int) $row->shop_id);

        $this->act('PUT', '/settings/loan', $this->loanBody())->assertOk(); // the same values again change nothing, so no new line
        $this->assertCount(1, $this->audits('settings_loan_updated'));
    }

    public function test_a_receipt_save_writes_an_audit_line_and_a_refused_save_writes_none(): void
    {
        $this->act('PUT', '/settings/receipt', ['show' => [], 'receipt_terms_text' => 'Mine'])->assertOk();
        $rows = $this->audits('settings_receipt_updated');
        $this->assertCount(1, $rows);
        $this->assertSame('Mine', $rows->first()->after['receipt_terms_text']);
        $this->assertArrayHasKey('receipt_terms_text', $rows->first()->before);
        $this->act('PUT', '/settings/receipt', ['show' => ['bogus']])->assertStatus(422);
        $this->act('PUT', '/settings/loan', $this->loanBody(['default_interest_type' => 'weekly']))->assertStatus(422);
        $this->assertCount(1, $this->audits('settings_receipt_updated'));
        $this->assertCount(0, $this->audits('settings_loan_updated'));
    }
}
