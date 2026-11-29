<?php

namespace Tests\Feature\Adversarial;

use App\Models\{Customer, Shop, User};
use App\Models\Dhiran\DhiranSettings;
use App\Services\DhiranService;
use App\Support\TenantContext;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\{DB, Storage};
use Tests\TestCase;

class CrossShopAccessTest extends TestCase
{
    use RefreshDatabase;

    private function fixture(string $suffix): array
    {
        $shop = self::createDhiranShop(['name' => 'Isolation '.$suffix]);
        $owner = self::userWithRole($shop, ['name' => 'Owner '.$suffix, 'email' => $suffix.'@isolation.test', 'password' => 'Synthetic-pass-12345', 'email_verified_at' => now()]);
        $loan = TenantContext::runFor($shop->id, function () use ($shop) {
            DhiranSettings::getForShop($shop->id)->update(['is_enabled' => true]);
            $customer = Customer::create(['first_name' => 'Private '.$shop->id, 'mobile' => '900000000'.$shop->id]);
            return app(DhiranService::class)->createLoan($shop, $customer, [
                ['description' => 'Private ring', 'metal_type' => 'gold', 'purity' => 22, 'gross_weight' => 20, 'rate_per_gram_at_pledge' => 6000],
            ], ['principal_amount' => 10000, 'gold_rate_on_date' => 6000])->load(['customer', 'items', 'payments']);
        });
        return [$shop, $owner, $loan];
    }

    private function snapshot(): array
    {
        $state = [];
        foreach (['users', 'roles', 'role_permission', 'customers', 'dhiran_loans', 'dhiran_loan_items', 'dhiran_payments', 'dhiran_settings', 'dhiran_attachments'] as $table) {
            $rows = DB::table($table)->get()->map(fn ($row) => json_encode($row))->sort()->values();
            $state[$table] = hash('sha256', $rows->toJson());
        }
        return $state;
    }

    public function test_foreign_url_ids_cannot_read_or_modify_records_in_either_direction(): void
    {
        [$a, $ownerA, $loanA] = $this->fixture('a');
        [$b, $ownerB, $loanB] = $this->fixture('b');
        foreach ([[$ownerA, $loanA, $ownerB, $loanB], [$ownerB, $loanB, $ownerA, $loanA]] as [$actor, $ownLoan, $foreignOwner, $foreignLoan]) {
            $this->actingAs($actor)->get('/dhiran/loans/'.$ownLoan->id)->assertOk();
            $before = $this->snapshot();
            $base = '/dhiran/loans/'.$foreignLoan->id;
            foreach (['', '/receipt', '/tag', '/closure-certificate', '/forfeiture-notice', '/activity', '/activity/export'] as $path) {
                $this->getJson($base.$path)->assertNotFound();
            }
            foreach (['activate', 'pay-installment', 'pay-interest', 'repay', 'pre-close', 'close', 'cancel', 'release-item', 'renew', 'send-notice', 'forfeit'] as $action) {
                $this->postJson($base.'/'.$action, ['amount' => 100, 'item_id' => $foreignLoan->items->first()->id])->assertNotFound();
            }
            $this->patchJson($base.'/forfeiture-notice', [])->assertNotFound();
            foreach (['/dhiran/borrowers/', '/dhiran/customers/'] as $prefix) {
                $this->getJson($prefix.$foreignLoan->customer_id)->assertNotFound();
            }
            foreach (['kyc', 'photo'] as $action) {
                $this->getJson('/dhiran/borrowers/'.$foreignLoan->customer_id.'/'.$action)->assertNotFound();
            }
            $this->postJson('/dhiran/borrowers/'.$foreignLoan->customer_id.'/photo', [])->assertNotFound();
            $this->deleteJson('/dhiran/borrowers/'.$foreignLoan->customer_id.'/photo', [])->assertNotFound();
            $this->getJson('/dhiran/items/'.$foreignLoan->items->first()->id)->assertNotFound();
            $payment = TenantContext::runFor($foreignOwner->shop_id, fn () => $foreignLoan->payments()->firstOrFail());
            // Mix an owned parent with a foreign child, as well as foreign parent+child.
            foreach ([$ownLoan, $foreignLoan] as $parent) {
                $this->getJson('/dhiran/loans/'.$parent->id.'/payments/'.$payment->id.'/receipt')->assertNotFound();
            }
            $this->getJson('/staff/'.$foreignOwner->id.'/edit')->assertForbidden();
            $this->putJson('/staff/'.$foreignOwner->id, ['name' => 'Hijacked', 'password' => 'Hijacked-pass-12345'])->assertForbidden();
            $this->deleteJson('/staff/'.$foreignOwner->id)->assertForbidden();
            $this->patchJson('/staff/'.$foreignOwner->id.'/reactivate')->assertForbidden();
            $this->patchJson('/settings/roles/'.$foreignOwner->role_id, ['permissions' => []])->assertNotFound();
            $this->assertSame($before, $this->snapshot(), 'Blocked requests must not change business records.');
        }
    }

    public function test_submitted_foreign_ids_and_shop_override_cannot_cross_the_boundary(): void
    {
        Storage::fake('local');
        [$a, $ownerA, $loanA] = $this->fixture('payload-a');
        [$b, $ownerB, $loanB] = $this->fixture('payload-b');
        $this->actingAs($ownerA);
        $before = $this->snapshot();
        foreach (['dhiran_loan' => $loanB->id, 'dhiran_loan_item' => $loanB->items->first()->id, 'customer' => $loanB->customer_id] as $type => $id) {
            $this->postJson('/dhiran/attachments', ['owner_type' => $type, 'owner_id' => $id, 'document_type' => 'item_photo', 'file' => UploadedFile::fake()->image('probe.jpg'), 'shop_id' => $b->id])->assertNotFound();
        }
        $this->postJson('/dhiran', ['customer_id' => $loanB->customer_id, 'shop_id' => $b->id, 'idempotency_key' => 'cross-shop-probe'])->assertUnprocessable()->assertJsonValidationErrors('customer_id');
        $this->postJson('/dhiran/loans/'.$loanA->id.'/release-item', ['item_id' => $loanB->items->first()->id, 'payment_amount' => 0, 'idempotency_key' => 'cross-shop-item-probe'])->assertUnprocessable()->assertJsonValidationErrors('item_id');
        $this->getJson('/dhiran/loans/'.$loanB->id.'?shop_id='.$b->id)->assertNotFound();
        $this->assertSame($before, $this->snapshot());
    }

    public function test_lists_searches_reports_and_import_tokens_do_not_escape_the_signed_in_shop(): void
    {
        Storage::fake('local');
        [$a, $ownerA, $loanA] = $this->fixture('lists-a');
        [$b, $ownerB, $loanB] = $this->fixture('lists-b');
        $foreignName = $loanB->customer->first_name;
        $this->actingAs($ownerA);
        $this->get('/dhiran/loans')->assertOk()->assertSee($loanA->customer->first_name)->assertDontSee($foreignName);
        foreach (['/dhiran/borrowers', '/dhiran/loans?export=csv', '/dhiran/borrowers?export=csv', '/dhiran/reports/active', '/dhiran/reports/overdue', '/dhiran/reports/interest', '/dhiran/reports/forfeiture', '/dhiran/reports/cashbook', '/dhiran/reports/profitability'] as $url) {
            $response = $this->get($url)->assertOk();
            $content = $response->baseResponse instanceof \Symfony\Component\HttpFoundation\StreamedResponse ? $response->streamedContent() : $response->getContent();
            $this->assertStringNotContainsString($foreignName, $content, $url);
        }
        $this->getJson('/dhiran/borrowers/search?q='.urlencode($foreignName))->assertOk()->assertExactJson([]);
        $this->getJson('/dhiran/palette?q='.urlencode($foreignName))->assertOk()->assertDontSee($foreignName);
        $token = (string) \Illuminate\Support\Str::uuid();
        Storage::disk('local')->put('dhiran-old-loans/'.$b->id.'/'.$token.'.csv', 'foreign-import-canary');
        $before = $this->snapshot();
        $this->getJson('/dhiran/old-loans/upload/'.$token)->assertNotFound();
        $this->postJson('/dhiran/old-loans/upload/'.$token, ['idempotency_key' => 'foreign-import-probe'])->assertNotFound();
        $this->assertSame('foreign-import-canary', Storage::disk('local')->get('dhiran-old-loans/'.$b->id.'/'.$token.'.csv'));
        $this->assertSame($before, $this->snapshot());
    }
}
