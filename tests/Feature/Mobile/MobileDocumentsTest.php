<?php

namespace Tests\Feature\Mobile;

use App\Models\Customer;
use App\Models\Dhiran\DhiranAttachment;
use App\Models\Dhiran\DhiranLoan;
use App\Models\Dhiran\DhiranPayment;
use App\Models\Dhiran\LoanEvent;
use App\Models\Role;
use App\Models\Shop;
use App\Models\User;
use App\Services\CustomerProfilePhotoService;
use App\Services\Dhiran\DhiranAttachmentService;
use App\Services\DhiranService;
use App\Support\TenantContext;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

/** Receipts and certificates for the phone: the web's own printable pages, served as self-contained HTML (no print script, no form token, no web links needed). */
class MobileDocumentsTest extends TestCase
{
    use RefreshDatabase;

    private const PASS = 'Synthetic-pass-12345';
    private Shop $shop;
    private string $token;
    private User $owner;

    protected function setUp(): void
    {
        parent::setUp();
        Storage::fake('local');
        $this->shop = self::createDhiranShop(['name' => 'Doc Co']);
        \App\Models\Dhiran\DhiranSettings::getForShop($this->shop->id)->update(['is_enabled' => true]);
        $this->owner = self::userWithRole($this->shop, ['name' => 'O', 'email' => 'd@x.test', 'password' => self::PASS, 'email_verified_at' => now()]);
        $this->token = $this->login('d@x.test');
    }

    private function login(string $email, string $device = 'device-aaaaaaaa'): string
    {
        return $this->postJson('/api/mobile/v1/auth/login', ['identity' => $email, 'password' => self::PASS, 'device_id' => $device, 'platform' => 'android'])->assertOk()->json('data.token');
    }

    private function loan(?Shop $shop = null, string $mobile = '9000000801', array $over = []): DhiranLoan
    {
        $shop ??= $this->shop;
        return TenantContext::runFor($shop->id, function () use ($shop, $mobile, $over) {
            $c = Customer::create(['first_name' => 'Doc', 'last_name' => 'Test', 'mobile' => $mobile]);
            $loan = app(DhiranService::class)->createLoan($shop, $c, [['description' => 'Chain', 'metal_type' => 'gold', 'purity' => 22, 'gross_weight' => 50, 'rate_per_gram_at_pledge' => 6000]],
                ['principal_amount' => 50000, 'gold_rate_on_date' => 6000, 'interest_rate_monthly' => 2, 'interest_type' => 'flat', 'tenure_months' => 6, 'min_lock_months' => 0]);
            $loan->forceFill($over + ['status' => 'active', 'outstanding_interest' => 500, 'min_lock_months' => 0])->saveQuietly();
            return $loan->fresh();
        });
    }

    private function pay(DhiranLoan $loan): DhiranPayment
    {
        return TenantContext::runFor($loan->shop_id, fn () => app(DhiranService::class)->recordInterestPayment(DhiranLoan::findOrFail($loan->id), 200, 'cash'));
    }

    private function act(string $path, ?string $token = null)
    {
        $this->app['auth']->forgetGuards();
        return $this->withHeaders(['Authorization' => 'Bearer ' . ($token ?? $this->token)])->json('GET', "/api/mobile/v1$path");
    }

    private function printLines(DhiranLoan $loan): int
    {
        return LoanEvent::withoutGlobalScopes()->where('dhiran_loan_id', $loan->id)->where('event', 'document.printed')->count();
    }

    private function assertSelfContained($r): void
    {
        $r->assertOk()->assertHeader('Content-Type', 'text/html; charset=utf-8');
        $this->assertStringContainsString('no-store', (string) $r->headers->get('Cache-Control'));
        $this->assertStringContainsString('private', (string) $r->headers->get('Cache-Control'));
        $html = $r->getContent();
        $this->assertStringNotContainsString('<script', $html);
        $this->assertStringNotContainsString('window.print', $html);
        $this->assertStringNotContainsString('_token', $html);
        $this->assertStringNotContainsString('<link', $html);
        $this->assertStringNotContainsString($this->token, $html);
    }

    private function keys(array $docs): array
    {
        return collect($docs)->mapWithKeys(fn ($d) => [$d['key'] . ($d['payment_id'] ?? '') => $d['available']])->all();
    }

    public function test_list_shows_what_the_web_buttons_show_and_why_the_rest_is_not_available(): void
    {
        $active = $this->loan();
        $docs = $this->act("/loans/{$active->id}/documents")->assertOk()->json('data.documents');
        // the opening payout is a payment too, so its receipt is listed (as on the web); only the loan-level documents are pinned here
        $this->assertSame(['pledge_receipt' => true, 'item_tag' => true, 'closure_certificate' => false, 'forfeiture_notice' => false], array_diff_key($this->keys($docs), array_flip(preg_grep('/^payment_receipt/', array_keys($this->keys($docs))))));
        $this->assertSame('Loan is not closed', collect($docs)->firstWhere('key', 'closure_certificate')['reason']);
        $this->assertArrayNotHasKey('reason', collect($docs)->firstWhere('key', 'pledge_receipt'));

        $payment = $this->pay($active);
        $withNotice = $this->loan(null, '9000000802', ['forfeiture_notice_sent_at' => now()]);
        $closed = $this->loan(null, '9000000803', ['status' => 'closed']);

        $docs = $this->act("/loans/{$active->id}/documents")->json('data.documents');
        $this->assertTrue($this->keys($docs)['payment_receipt' . $payment->id]);
        $this->assertContains($payment->id, collect($docs)->where('key', 'payment_receipt')->pluck('payment_id')->all());

        $this->assertTrue($this->keys($this->act("/loans/{$withNotice->id}/documents")->json('data.documents'))['forfeiture_notice']);
        $this->assertTrue($this->keys($this->act("/loans/{$closed->id}/documents")->json('data.documents'))['closure_certificate']);
    }

    public function test_pledge_receipt_is_the_web_page_as_self_contained_html_and_writes_the_print_line(): void
    {
        $loan = $this->loan();
        $before = $this->printLines($loan);
        $r = $this->act("/loans/{$loan->id}/documents/pledge_receipt");
        $this->assertSelfContained($r);
        $this->assertStringContainsString($loan->loan_number, $r->getContent());
        $this->assertStringContainsString('Doc Co', $r->getContent());
        $this->assertSame($before + 1, $this->printLines($loan));
    }

    public function test_payment_receipt_item_tag_closure_certificate_and_notice_render_and_log(): void
    {
        $loan = $this->loan();
        $payment = $this->pay($loan);
        $before = $this->printLines($loan);

        $r = $this->act("/loans/{$loan->id}/documents/payment_receipt/{$payment->id}");
        $this->assertSelfContained($r);
        $this->assertStringContainsString($loan->loan_number, $r->getContent());

        $tag = $this->act("/loans/{$loan->id}/documents/item_tag?w=80");
        $this->assertSelfContained($tag);
        $this->assertStringContainsString($loan->loan_number, $tag->getContent());
        $this->assertSame($before + 2, $this->printLines($loan));

        $closed = $this->loan(null, '9000000804', ['status' => 'closed']);
        $cert = $this->act("/loans/{$closed->id}/documents/closure_certificate");
        $this->assertSelfContained($cert);
        $this->assertStringContainsString('<style>', $cert->getContent()); // the stylesheet is inlined

        $noticed = $this->loan(null, '9000000805', ['forfeiture_notice_sent_at' => now()]);
        $notice = $this->act("/loans/{$noticed->id}/documents/forfeiture_notice");
        $this->assertSelfContained($notice);
        $this->assertStringNotContainsString('notice-editor', $notice->getContent()); // no edit form (and its token) in the app copy
        $this->assertSame(1, $this->printLines($noticed));
    }

    /** Give the loan a profile photo for its customer and $count loan-level item photos, and switch both photo options on in the shop's receipt settings. */
    private function withPhotos(DhiranLoan $loan, int $count = 2): void
    {
        TenantContext::runFor($this->shop->id, function () use ($loan, $count) {
            app(CustomerProfilePhotoService::class)->save(Customer::findOrFail($loan->customer_id), UploadedFile::fake()->image('profile.jpg', 600, 800), '');
            for ($i = 0; $i < $count; $i++) {
                app(DhiranAttachmentService::class)->store(UploadedFile::fake()->image("item$i.jpg", 1200, 900), $this->shop->id, DhiranAttachment::OWNER_LOAN, $loan->id, 'item_photo', $this->owner->id);
            }
        });
        $this->showPhotos(true);
    }

    private function showPhotos(bool $on): void
    {
        \App\Models\Dhiran\DhiranSettings::getForShop($this->shop->id)->update(['receipt_customer_photo' => $on, 'receipt_item_photos' => $on]); // both start off
    }

    public function test_pledge_receipt_carries_the_photos_the_web_receipt_shows_as_small_inline_images(): void
    {
        $loan = $this->loan();
        $this->withPhotos($loan, 2);
        $this->showPhotos(false);
        $this->assertStringNotContainsString('<img', $this->act("/loans/{$loan->id}/documents/pledge_receipt")->getContent(), 'photos off in the settings: none on the phone either');

        $this->showPhotos(true);
        $r = $this->act("/loans/{$loan->id}/documents/pledge_receipt");
        $this->assertSelfContained($r);
        $html = $r->getContent();
        $this->assertSame(3, substr_count($html, 'src="data:image/jpeg;base64,'), 'the customer photo and both item photos');
        $this->assertStringNotContainsString('src="http', $html);
        $this->assertStringNotContainsString('dhiran/attachments', $html, 'no link back to the web app');
        $this->assertStringNotContainsString('/borrowers/', $html);
        preg_match_all('#src="data:image/jpeg;base64,([^"]+)"#', $html, $m);
        foreach ($m[1] as $b64) {
            $size = getimagesizefromstring(base64_decode($b64, true));
            $this->assertLessThanOrEqual(300, max($size[0], $size[1]), 'downscaled');
        }
        $this->assertLessThan(150_000, strlen($html), 'the page stays small');
    }

    public function test_pledge_receipt_inlines_at_most_twelve_item_photos(): void
    {
        $loan = $this->loan();
        $this->withPhotos($loan, 15);
        $html = $this->act("/loans/{$loan->id}/documents/pledge_receipt")->assertOk()->getContent();
        $this->assertSame(13, substr_count($html, 'src="data:image/jpeg;base64,'), '12 item photos and the customer photo');
    }

    public function test_pledge_receipt_skips_a_photo_whose_file_is_gone(): void
    {
        $loan = $this->loan();
        $this->withPhotos($loan, 1);
        Storage::disk('local')->delete(Storage::disk('local')->allFiles()); // every stored file vanishes; the rows stay
        $r = $this->act("/loans/{$loan->id}/documents/pledge_receipt");
        $this->assertSelfContained($r);
        $this->assertStringNotContainsString('<img', $r->getContent());
    }

    public function test_item_tag_height_hint_grows_with_the_content(): void
    {
        $few = $this->loan();
        $many = TenantContext::runFor($this->shop->id, function () {
            $c = Customer::create(['first_name' => 'Many', 'last_name' => 'Items', 'mobile' => '9000000890']);
            $items = array_map(fn ($n) => ['description' => "Heavy bridal necklace set with many stones number $n", 'metal_type' => 'gold', 'purity' => 22, 'gross_weight' => 10, 'rate_per_gram_at_pledge' => 6000], range(1, 8));
            return app(DhiranService::class)->createLoan($this->shop, $c, $items, ['principal_amount' => 50000, 'gold_rate_on_date' => 6000, 'interest_rate_monthly' => 2, 'interest_type' => 'flat', 'tenure_months' => 6, 'min_lock_months' => 0]);
        });
        $hint = fn ($loan) => collect($this->act("/loans/{$loan->id}/documents")->assertOk()->json('data.documents'))->firstWhere('key', 'item_tag')['height_pt'];
        $this->assertIsInt($hint($few));
        $this->assertGreaterThanOrEqual(220, $hint($few));
        $this->assertGreaterThan($hint($few) + 150, $hint($many), 'eight long items need a much taller page than one');
        $this->assertLessThanOrEqual(1600, $hint($many));
    }

    public function test_documents_that_are_not_available_yet_are_refused_with_the_envelope(): void
    {
        $active = $this->loan();
        $this->act("/loans/{$active->id}/documents/closure_certificate")->assertStatus(422);
        $this->act("/loans/{$active->id}/documents/forfeiture_notice")->assertStatus(422)->assertJsonPath('errors.0.code', 'business_rule');
    }

    public function test_bad_input_is_422_and_unknown_document_is_404(): void
    {
        $loan = $this->loan();
        $this->act("/loans/{$loan->id}/documents/item_tag?w=99")->assertStatus(422);
        $this->act("/loans/{$loan->id}/documents/item_tag?w[]=1")->assertStatus(422);
        $this->act("/loans/{$loan->id}/documents/nonsense")->assertStatus(404);
        $this->act("/loans/{$loan->id}/documents/payment_receipt/abc")->assertStatus(404);
    }

    public function test_another_loans_payment_and_another_shops_loan_are_not_found(): void
    {
        $a = $this->loan();
        $b = $this->loan(null, '9000000806');
        $paymentOfB = $this->pay($b);
        $before = $this->printLines($a);
        $this->act("/loans/{$a->id}/documents/payment_receipt/{$paymentOfB->id}")->assertStatus(404)->assertJsonPath('errors.0.code', 'not_found');

        $stranger = self::createDhiranShop(['name' => 'Other Doc Co']);
        $theirs = $this->loan($stranger, '9000000899');
        $theirPayment = $this->pay($theirs);
        $this->act("/loans/{$theirs->id}/documents")->assertStatus(404);
        $this->act("/loans/{$theirs->id}/documents/pledge_receipt")->assertStatus(404);
        $this->act("/loans/{$theirs->id}/documents/payment_receipt/{$theirPayment->id}")->assertStatus(404);
        $this->act("/loans/{$a->id}/documents/payment_receipt/{$theirPayment->id}")->assertStatus(404);
        $this->assertSame($before, $this->printLines($a));
        $this->assertSame(0, $this->printLines($theirs));
    }

    public function test_no_token_is_401_and_no_view_permission_is_403_without_a_log_line(): void
    {
        $loan = $this->loan();
        $payment = $this->pay($loan);
        $before = $this->printLines($loan);

        $role = new Role(); $role->forceFill(['name' => 'no_perms_test', 'display_name' => 'None', 'shop_id' => $this->shop->id])->save();
        User::create(['mobile_number' => '9000000811', 'email' => 'n@x.test', 'password' => self::PASS, 'realm' => 'dhiran', 'is_active' => true, 'email_verified_at' => now(), 'shop_id' => $this->shop->id, 'role_id' => $role->id]);
        $none = $this->login('n@x.test', 'device-bbbbbbbb');
        foreach (["/loans/{$loan->id}/documents", "/loans/{$loan->id}/documents/pledge_receipt", "/loans/{$loan->id}/documents/item_tag", "/loans/{$loan->id}/documents/payment_receipt/{$payment->id}"] as $path) {
            $this->act($path, $none)->assertStatus(403)->assertJsonPath('errors.0.code', 'forbidden');
        }
        $this->assertSame($before, $this->printLines($loan));

        $this->app['auth']->forgetGuards();
        $this->withoutHeader('Authorization')->json('GET', "/api/mobile/v1/loans/{$loan->id}/documents/pledge_receipt")->assertStatus(401);
        $this->app['auth']->forgetGuards();
        $this->withoutHeader('Authorization')->json('GET', "/api/mobile/v1/loans/{$loan->id}/documents")->assertStatus(401);
    }
}
