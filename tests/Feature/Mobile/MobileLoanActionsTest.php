<?php

namespace Tests\Feature\Mobile;

use App\Models\Customer;
use App\Models\Dhiran\DhiranAttachment;
use App\Models\Dhiran\DhiranCashEntry;
use App\Models\Dhiran\DhiranLoan;
use App\Models\Dhiran\DhiranPayment;
use App\Models\Dhiran\DhiranSettings;
use App\Models\IdempotencyKey;
use App\Models\Permission;
use App\Models\Role;
use App\Models\Shop;
use App\Models\User;
use App\Services\DhiranService;
use App\Support\TenantContext;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/** Phone loan actions (release item, renew, cancel, activate, notice, forfeit): same service rules as the web, once only, refusals release their key. */
class MobileLoanActionsTest extends TestCase
{
    use RefreshDatabase;

    private const PASS = 'Synthetic-pass-12345';
    private Shop $shop;
    private User $owner;
    private string $token;

    protected function setUp(): void
    {
        parent::setUp();
        $this->shop = self::createDhiranShop(['name' => 'Action Co']);
        DhiranSettings::getForShop($this->shop->id)->update(['is_enabled' => true]);
        $this->owner = self::userWithRole($this->shop, ['name' => 'O', 'email' => 'a@x.test', 'password' => self::PASS, 'email_verified_at' => now()]);
        $this->token = $this->login('a@x.test');
    }

    private function login(string $email, string $device = 'device-aaaaaaaa'): string
    {
        return $this->postJson('/api/mobile/v1/auth/login', ['identity' => $email, 'password' => self::PASS, 'device_id' => $device, 'platform' => 'android'])->assertOk()->json('data.token');
    }

    /** A loan with two equal items: 50,000 principal, 500 interest outstanding, no lock period. Status active unless told otherwise. */
    private function loan(?Shop $shop = null, string $mobile = '9000000801', array $over = []): DhiranLoan
    {
        $shop ??= $this->shop;
        return TenantContext::runFor($shop->id, function () use ($shop, $mobile, $over) {
            $c = Customer::create(['first_name' => 'Act', 'last_name' => 'Test', 'mobile' => $mobile]);
            $item = ['description' => 'Chain', 'metal_type' => 'gold', 'purity' => 22, 'gross_weight' => 50, 'rate_per_gram_at_pledge' => 6000];
            $loan = app(DhiranService::class)->createLoan($shop, $c, [$item, ['description' => 'Ring'] + $item],
                ['principal_amount' => 50000, 'gold_rate_on_date' => 6000, 'interest_rate_monthly' => 2, 'interest_type' => 'flat', 'tenure_months' => 6, 'min_lock_months' => 0]);
            $loan->forceFill($over + ['status' => 'active', 'outstanding_interest' => 500, 'min_lock_months' => 0])->saveQuietly();
            return $loan->fresh();
        });
    }

    private function act(string $method, string $path, array $body = [], ?string $token = null)
    {
        $this->app['auth']->forgetGuards();
        return $this->withHeaders(['Authorization' => 'Bearer ' . ($token ?? $this->token)])->json($method, "/api/mobile/v1$path", $body);
    }

    private function loanStatus(DhiranLoan $loan): string { return DhiranLoan::withoutGlobalScopes()->findOrFail($loan->id)->status; }
    private function payments(DhiranLoan $loan): int { return DhiranPayment::withoutGlobalScopes()->where('dhiran_loan_id', $loan->id)->count(); }
    private function keys(): int { return IdempotencyKey::where('key', 'like', 'mobile:%')->count(); }
    private function itemIds(DhiranLoan $loan): array { return $loan->items()->withoutGlobalScopes()->orderBy('id')->pluck('id')->all(); }

    /** A restricted user with only the named permissions. */
    private int $made = 10;

    private function tokenWith(array $permissions, string $email = 'r@x.test'): string
    {
        $role = new Role(); $role->forceFill(['name' => 'limited_' . $email, 'display_name' => 'Limited', 'shop_id' => $this->shop->id])->save();
        $role->permissions()->sync(Permission::whereIn('name', $permissions)->pluck('id'));
        User::create(['mobile_number' => '90000009' . $this->made++, 'email' => $email, 'password' => self::PASS, 'realm' => 'dhiran', 'is_active' => true, 'email_verified_at' => now(), 'shop_id' => $this->shop->id, 'role_id' => $role->id]);
        return $this->login($email, 'device-' . md5($email));
    }

    private function addEvidence(DhiranLoan $loan): void
    {
        TenantContext::runFor($this->shop->id, function () use ($loan) {
            foreach (['item_photo', 'id_proof_front'] as $doc) {
                DhiranAttachment::create(['shop_id' => $this->shop->id, 'owner_type' => DhiranAttachment::OWNER_LOAN, 'owner_id' => $loan->id, 'document_type' => $doc,
                    'file_disk' => 'local', 'file_path' => "dhiran/x/$doc.png", 'original_name' => "$doc.png", 'mime_type' => 'image/png', 'size_bytes' => 1]);
            }
        });
    }

    public function test_release_item_previews_the_minimum_records_once_and_replays_or_conflicts(): void
    {
        $loan = $this->loan();
        [$first, $second] = $this->itemIds($loan);
        $prev = $this->act('GET', "/loans/{$loan->id}/release-preview?item_id=$first")->assertOk();
        $min = $prev->json('data.minimum');
        $this->assertSame('25500.00', $min, '500 interest + half of the 50,000 principal');

        $body = ['item_id' => $first, 'payment_amount' => $min, 'payment_method' => 'upi', 'condition_note' => 'Good', 'idempotency_key' => 'key-rel-00001'];
        $before = $this->payments($loan);
        $r = $this->act('POST', "/loans/{$loan->id}/release-item", $body)->assertOk()->assertJsonPath('data.replayed', false);
        $this->assertSame($before + 1, $this->payments($loan));
        $this->assertSame('₹25,500.00', $r->json('data.payment.amount_formatted'));
        $this->assertSame('Item Release', $r->json('data.payment.type_label'));
        $this->assertSame('released', collect($r->json('data.loan.items'))->firstWhere('id', $first)['status']);
        $this->assertSame('pledged', collect($r->json('data.loan.items'))->firstWhere('id', $second)['status']);
        $event = \App\Models\Dhiran\LoanEvent::withoutGlobalScopes()->where('dhiran_loan_id', $loan->id)->where('event', 'like', 'payment.%')->latest('id')->first();
        $this->assertSame($this->owner->name, $event?->actor_name, 'activity line under the signed-in person');

        $again = $this->act('POST', "/loans/{$loan->id}/release-item", $body)->assertOk()->assertJsonPath('data.replayed', true);
        $this->assertSame($before + 1, $this->payments($loan), 'a retry never records a second release');
        $this->assertSame($r->json('data.payment.id'), $again->json('data.payment.id'));
        $this->act('POST', "/loans/{$loan->id}/release-item", ['payment_amount' => 27000] + $body)->assertStatus(409)->assertJsonPath('errors.0.code', 'idempotency_conflict');
        $this->assertSame(1, $this->keys());
    }

    public function test_release_refusals_are_business_rules_that_release_the_key_and_bad_input_is_422(): void
    {
        $loan = $this->loan();
        [$first] = $this->itemIds($loan);
        $before = $this->payments($loan);
        $this->act('POST', "/loans/{$loan->id}/release-item", ['item_id' => $first, 'payment_amount' => 100, 'idempotency_key' => 'key-rel-00002'])->assertStatus(422)->assertJsonPath('errors.0.code', 'business_rule');
        $this->assertSame(0, $this->keys(), 'a refused request must not keep its key');
        $this->act('POST', "/loans/{$loan->id}/release-item", ['item_id' => $first, 'payment_amount' => 26000, 'idempotency_key' => 'key-rel-00002'])->assertOk();
        // the same item cannot be released twice
        $this->act('POST', "/loans/{$loan->id}/release-item", ['item_id' => $first, 'payment_amount' => 26000, 'idempotency_key' => 'key-rel-00003'])->assertStatus(422)->assertJsonPath('errors.0.code', 'business_rule');
        $this->assertSame($before + 1, $this->payments($loan));

        $other = $this->loan(null, '9000000802');
        [$foreign] = $this->itemIds($other);
        $n = 0;
        foreach ([
            ['payment_amount' => 100, 'f' => 'item_id'], ['item_id' => [1], 'payment_amount' => 100, 'f' => 'item_id'], ['item_id' => $foreign, 'payment_amount' => 100, 'f' => 'item_id'], // another loan's item
            ['item_id' => $first, 'f' => 'payment_amount'], ['item_id' => $first, 'payment_amount' => -1, 'f' => 'payment_amount'], ['item_id' => $first, 'payment_amount' => 'x', 'f' => 'payment_amount'],
            ['item_id' => $first, 'payment_amount' => [5], 'f' => 'payment_amount'], ['item_id' => $first, 'payment_amount' => 1.234, 'f' => 'payment_amount'],
            ['item_id' => $first, 'payment_amount' => 100, 'payment_method' => 'crypto', 'f' => 'payment_method'],
            ['item_id' => $first, 'payment_amount' => 100, 'condition_note' => str_repeat('a', 501), 'f' => 'condition_note'],
            ['item_id' => $first, 'payment_amount' => 100, 'condition_note' => ['x'], 'f' => 'condition_note'],
        ] as $c) {
            $f = $c['f']; unset($c['f']);
            $this->act('POST', "/loans/{$loan->id}/release-item", $c + ['idempotency_key' => 'key-bad-rel-' . $n++])->assertStatus(422)->assertJsonPath('errors.0.field', $f);
        }
        $this->act('GET', "/loans/{$loan->id}/release-preview")->assertStatus(422);
        $this->assertSame($before + 1, $this->payments($loan));
        $this->assertSame(1, $this->keys());
    }

    public function test_renew_preview_is_exactly_what_renew_collects_and_the_response_opens_the_new_loan(): void
    {
        DhiranSettings::getForShop($this->shop->id)->update(['advance_interest_enabled' => true]);
        $loan = $this->dueForRenewal($this->loan(null, '9000000803', ['advance_interest_months' => 2]));
        $q = 'interest_rate_monthly=3&tenure_months=12';
        $prev = $this->act('GET', "/loans/{$loan->id}/renew-preview?$q")->assertOk();
        $this->assertTrue($prev->json('data.allowed'));
        $this->assertSame(2, $prev->json('data.advance_months'));
        $this->assertGreaterThan(0, (float) $prev->json('data.advance_amount'));
        $this->assertSame(number_format((float) $prev->json('data.renewal_due') + (float) $prev->json('data.advance_amount'), 2, '.', ''), $prev->json('data.collect_now'));
        $this->assertStringStartsWith('₹', $prev->json('data.collect_now_formatted'));

        $lastCash = (int) DhiranCashEntry::withoutGlobalScopes()->max('id');
        $body = ['tenure_months' => 12, 'interest_rate_monthly' => 3, 'payment_method' => 'upi', 'idempotency_key' => 'key-renew-0001'];
        $r = $this->act('POST', "/loans/{$loan->id}/renew", $body)->assertOk()->assertJsonPath('data.replayed', false);
        $newId = $r->json('data.loan.loan.id');
        $this->assertNotSame($loan->id, $newId);
        $this->assertSame($loan->id, $r->json('data.renewed_from_id'));
        $this->assertSame($newId, $r->json('data.payment.renewed_loan_id'));
        $this->assertSame('active', $r->json('data.loan.loan.status'));
        $this->assertSame('12', (string) $r->json('data.loan.loan.tenure_months'));
        $this->assertSame('renewed', $this->loanStatus($loan));
        $collected = DhiranCashEntry::withoutGlobalScopes()->where('id', '>', $lastCash)->where('type', 'in')->sum('amount');
        $this->assertSame($prev->json('data.collect_now'), number_format((float) $collected, 2, '.', ''), 'it charged exactly what the preview promised');

        $again = $this->act('POST', "/loans/{$loan->id}/renew", $body)->assertOk()->assertJsonPath('data.replayed', true);
        $this->assertSame($newId, $again->json('data.payment.renewed_loan_id'), 'a replay still tells the app which loan to open');
        $this->assertSame($loan->id, $again->json('data.renewed_from_id'), 'a replay keeps every field of the first answer');
        $this->assertSame($newId, $again->json('data.loan.loan.id'), 'a replay shows the NEW loan, not the one that was renewed');
        $this->assertSame('active', $again->json('data.loan.loan.status'));
        $this->assertSame($r->json('data.loan.loan.loan_number'), $again->json('data.loan.loan.loan_number'));
        $this->assertSame($r->json('data.payment.id'), $again->json('data.payment.id'));
        $this->assertEqualsCanonicalizing(array_keys($r->json('data')), array_keys($again->json('data')), 'same fields as the first answer');
        $this->assertSame(1, DhiranLoan::withoutGlobalScopes()->where('renewed_from_id', $loan->id)->count(), 'a retry never renews twice');
        $this->assertEquals($collected, DhiranCashEntry::withoutGlobalScopes()->where('id', '>', $lastCash)->where('type', 'in')->sum('amount'));
        $this->act('POST', "/loans/{$loan->id}/renew", ['tenure_months' => 6] + $body)->assertStatus(409)->assertJsonPath('errors.0.code', 'idempotency_conflict');
    }

    public function test_renew_without_options_uses_the_loans_own_terms_and_refusals_release_the_key(): void
    {
        $loan = $this->dueForRenewal($this->loan(null, '9000000804'));
        $prev = $this->act('GET', "/loans/{$loan->id}/renew-preview")->assertOk();
        $this->assertGreaterThanOrEqual(500.0, (float) $prev->json('data.renewal_due'), 'the interest due, topped up to the minimum interest');
        $this->assertSame('0.00', $prev->json('data.advance_amount'));
        $this->assertSame($prev->json('data.renewal_due'), $prev->json('data.collect_now'));
        $r = $this->act('POST', "/loans/{$loan->id}/renew", ['idempotency_key' => 'key-renew-0002'])->assertOk();
        $this->assertSame('6', (string) $r->json('data.loan.loan.tenure_months'));
        $this->assertSame('2.00', $r->json('data.loan.loan.interest_rate_monthly'));

        $closed = $this->loan(null, '9000000805', ['status' => 'closed']);
        $this->act('POST', "/loans/{$closed->id}/renew", ['idempotency_key' => 'key-renew-0003'])->assertStatus(422)->assertJsonPath('errors.0.code', 'business_rule');
        $this->assertFalse($this->act('GET', "/loans/{$closed->id}/renew-preview")->assertOk()->json('data.allowed'));
        $this->assertSame(1, $this->keys());
        foreach ([['tenure_months' => 0], ['tenure_months' => 61], ['tenure_months' => 'x'], ['tenure_months' => [3]], ['interest_rate_monthly' => 11], ['interest_rate_monthly' => -1], ['interest_rate_monthly' => 'x'], ['payment_method' => 'crypto']] as $i => $bad) {
            $this->act('POST', "/loans/{$loan->id}/renew", $bad + ['idempotency_key' => 'key-renew-bad-' . $i])->assertStatus(422)->assertJsonPath('errors.0.field', array_key_first($bad));
        }
        $this->act('GET', "/loans/{$loan->id}/renew-preview?tenure_months=0")->assertStatus(422);
        $this->assertSame(1, $this->keys());
    }

    public function test_cancel_and_activate_follow_the_evidence_rules(): void
    {
        $pending = $this->loan(null, '9000000806', ['status' => 'pending_evidence']);
        $this->assertContains('cancel', $this->act('GET', "/loans/{$pending->id}")->json('data.actions'));
        $this->assertNotContains('activate', $this->act('GET', "/loans/{$pending->id}")->json('data.actions'), 'no evidence yet');
        $this->act('POST', "/loans/{$pending->id}/activate", ['idempotency_key' => 'key-act-00001'])->assertStatus(422)->assertJsonPath('errors.0.code', 'business_rule');
        $this->assertSame(0, $this->keys());
        $this->addEvidence($pending);
        $this->act('POST', "/loans/{$pending->id}/activate", ['idempotency_key' => 'key-act-00001'])->assertOk()->assertJsonPath('data.loan.loan.status', 'active')->assertJsonPath('data.payment', null);
        $this->act('POST', "/loans/{$pending->id}/activate", ['idempotency_key' => 'key-act-00001'])->assertOk()->assertJsonPath('data.replayed', true);
        $this->act('POST', "/loans/{$pending->id}/activate", ['idempotency_key' => 'key-act-00002'])->assertStatus(422)->assertJsonPath('errors.0.code', 'business_rule'); // no longer awaiting evidence

        $cancel = $this->loan(null, '9000000807', ['status' => 'pending_evidence']);
        $this->act('POST', "/loans/{$cancel->id}/cancel", ['reason' => str_repeat('a', 256), 'idempotency_key' => 'key-can-00001'])->assertStatus(422)->assertJsonPath('errors.0.field', 'reason');
        $this->act('POST', "/loans/{$cancel->id}/cancel", ['reason' => 'Changed mind', 'idempotency_key' => 'key-can-00002'])->assertOk()->assertJsonPath('data.loan.loan.status', 'cancelled');
        $this->act('POST', "/loans/{$cancel->id}/cancel", ['reason' => 'Changed mind', 'idempotency_key' => 'key-can-00002'])->assertOk()->assertJsonPath('data.replayed', true);
        $this->act('POST', "/loans/{$cancel->id}/cancel", ['idempotency_key' => 'key-can-00003'])->assertStatus(422)->assertJsonPath('errors.0.code', 'business_rule'); // already cancelled

        $active = $this->loan(null, '9000000808');
        $this->act('POST', "/loans/{$active->id}/cancel", ['idempotency_key' => 'key-can-00004'])->assertStatus(422)->assertJsonPath('errors.0.code', 'business_rule');
        $this->assertSame('active', $this->loanStatus($active));
    }

    public function test_forfeiture_notice_then_forfeit_follow_the_stages(): void
    {
        $loan = $this->loan(null, '9000000809', ['maturity_date' => today()->subDays(60)->toDateString(), 'grace_period_days' => 5]);
        $detail = $this->act('GET', "/loans/{$loan->id}")->json('data.actions');
        $this->assertContains('send_notice', $detail);
        $this->assertNotContains('forfeit', $detail);
        $this->act('POST', "/loans/{$loan->id}/forfeit", ['idempotency_key' => 'key-forf-0001'])->assertStatus(422)->assertJsonPath('errors.0.code', 'business_rule'); // notice first
        $this->assertSame(0, $this->keys());

        $this->act('POST', "/loans/{$loan->id}/send-notice", ['idempotency_key' => 'key-note-0001'])->assertOk()->assertJsonPath('data.payment', null);
        $this->assertNotNull(DhiranLoan::withoutGlobalScopes()->findOrFail($loan->id)->forfeiture_notice_sent_at);
        $this->act('POST', "/loans/{$loan->id}/send-notice", ['idempotency_key' => 'key-note-0001'])->assertOk()->assertJsonPath('data.replayed', true);
        $this->act('POST', "/loans/{$loan->id}/send-notice", ['idempotency_key' => 'key-note-0002'])->assertStatus(422)->assertJsonPath('errors.0.code', 'business_rule'); // already sent
        $this->act('POST', "/loans/{$loan->id}/forfeit", ['idempotency_key' => 'key-forf-0002'])->assertStatus(422)->assertJsonPath('errors.0.code', 'business_rule'); // deadline not reached

        DhiranLoan::withoutGlobalScopes()->whereKey($loan->id)->update(['forfeiture_deadline' => today()->subDay()->toDateString()]);
        $this->assertContains('forfeit', $this->act('GET', "/loans/{$loan->id}")->json('data.actions'));
        $this->act('POST', "/loans/{$loan->id}/forfeit", ['idempotency_key' => 'key-forf-0003'])->assertOk()->assertJsonPath('data.loan.loan.status', 'forfeited');
        $this->act('POST', "/loans/{$loan->id}/forfeit", ['idempotency_key' => 'key-forf-0003'])->assertOk()->assertJsonPath('data.replayed', true);
        $this->act('POST', "/loans/{$loan->id}/forfeit", ['idempotency_key' => 'key-forf-0004'])->assertStatus(422)->assertJsonPath('errors.0.code', 'business_rule');
        $this->assertSame('forfeited', $this->loanStatus($loan));
    }

    public function test_every_action_needs_its_own_permission_without_burning_a_key_and_another_shop_is_404(): void
    {
        $loan = $this->loan(null, '9000000810');
        [$item] = $this->itemIds($loan);
        $viewer = $this->tokenWith(['dhiran.view']);
        $k = 0;
        foreach ([
            ['POST', 'release-item', ['item_id' => $item, 'payment_amount' => 26000]], ['POST', 'renew', []], ['POST', 'cancel', []], ['POST', 'activate', []],
            ['POST', 'send-notice', []], ['POST', 'forfeit', []],
        ] as [$m, $path, $body]) {
            $this->act($m, "/loans/{$loan->id}/$path", $body + ['idempotency_key' => 'key-viewer-' . $k++], $viewer)->assertStatus(403)->assertJsonPath('errors.0.code', 'forbidden');
        }
        $this->act('GET', "/loans/{$loan->id}/renew-preview", [], $viewer)->assertStatus(403);
        $this->act('GET', "/loans/{$loan->id}/release-preview?item_id=$item", [], $viewer)->assertStatus(403);
        // a user who may renew still cannot release or forfeit
        $renewer = $this->tokenWith(['dhiran.view', 'dhiran.renew'], 'rn@x.test');
        $this->act('POST', "/loans/{$loan->id}/release-item", ['item_id' => $item, 'payment_amount' => 26000, 'idempotency_key' => 'key-viewer-90'], $renewer)->assertStatus(403);
        $this->act('POST', "/loans/{$loan->id}/forfeit", ['idempotency_key' => 'key-viewer-91'], $renewer)->assertStatus(403);
        $this->assertSame(0, $this->keys());
        $this->assertSame('active', $this->loanStatus($loan));

        $stranger = self::createDhiranShop(['name' => 'Other Action Co']);
        $theirs = $this->loan($stranger, '9000000899', ['status' => 'pending_evidence', 'maturity_date' => today()->subDays(60)->toDateString()]);
        [$theirItem] = $this->itemIds($theirs);
        foreach ([['release-item', ['item_id' => $theirItem, 'payment_amount' => 26000]], ['renew', []], ['cancel', []], ['activate', []], ['send-notice', []], ['forfeit', []]] as $i => [$path, $body]) {
            $this->act('POST', "/loans/{$theirs->id}/$path", $body + ['idempotency_key' => 'key-cross-' . $i . '00'])->assertStatus(404)->assertJsonPath('errors.0.code', 'not_found');
        }
        $this->act('GET', "/loans/{$theirs->id}/renew-preview")->assertStatus(404);
        $this->act('GET', "/loans/{$theirs->id}/release-preview?item_id=$theirItem")->assertStatus(404);
        $this->assertSame('pending_evidence', $this->loanStatus($theirs));
        $this->assertSame(0, $this->keys());

        $this->app['auth']->forgetGuards();
        $this->withoutHeader('Authorization')->postJson("/api/mobile/v1/loans/{$loan->id}/renew", ['idempotency_key' => 'key-notoken-01'])->assertStatus(401);
        $this->withoutHeader('Authorization')->getJson("/api/mobile/v1/loans/{$loan->id}/renew-preview")->assertStatus(401);
    }
}
