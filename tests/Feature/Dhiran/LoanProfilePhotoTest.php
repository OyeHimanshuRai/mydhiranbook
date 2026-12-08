<?php

namespace Tests\Feature\Dhiran;

use App\Models\Customer;
use App\Models\Dhiran\DhiranSettings;
use App\Services\CustomerProfilePhotoService;
use App\Services\DhiranService;
use App\Support\TenantContext;
use DOMDocument;
use DOMXPath;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

class LoanProfilePhotoTest extends TestCase
{
    use RefreshDatabase;

    public function test_loan_profile_shows_the_current_private_borrower_photo_even_when_receipt_photos_are_off(): void
    {
        Storage::fake('local');
        $shop = self::createDhiranShop(['name' => 'Synthetic Loan Photos']);
        $owner = self::userWithRole($shop, ['name' => 'Synthetic Owner', 'email' => 'loan-photos@example.test', 'password' => 'Synthetic-pass-12345', 'email_verified_at' => now()]);
        [$loan, $photo] = TenantContext::runFor($shop->id, function () use ($shop) {
            DhiranSettings::getForShop($shop->id)->update(['is_enabled' => true]);
            $customer = Customer::create(['first_name' => 'Synthetic', 'last_name' => 'Borrower', 'mobile' => '9000000096']);
            $loan = app(DhiranService::class)->createLoan($shop, $customer, [
                ['description' => 'Synthetic chain', 'metal_type' => 'gold', 'purity' => 22, 'gross_weight' => 20, 'rate_per_gram_at_pledge' => 6000],
            ], ['principal_amount' => 10000, 'gold_rate_on_date' => 6000]);
            $photo = app(CustomerProfilePhotoService::class)->save($customer, UploadedFile::fake()->image('synthetic.jpg', 180, 240), '');

            return [$loan, $photo];
        });

        $this->assertFalse(DhiranSettings::getForShop($shop->id)->receipt_customer_photo);
        $page = $this->actingAs($owner)->get('/dhiran/loans/'.$loan->id)->assertOk();
        $dom = $this->dom($page->getContent());
        $strip = $dom->query('//section[@aria-label="Borrower profile"]')->item(0);
        $this->assertNotNull($strip, 'Borrower identity and contact details share one profile strip.');
        $this->assertSame(1, $dom->query('.//a[@href="tel:+919000000096"]', $strip)->length);
        $this->assertStringContainsString('90000 00096', $strip->textContent);
        $this->assertStringContainsString('View customer profile', $strip->textContent);
        $this->assertStringContainsString('Loan status', $strip->textContent);
        $this->assertStringContainsString('Active', $strip->textContent);
        $this->assertSame(1, $dom->query('//a[@href="'.route('dhiran.customer-loans', $loan->customer_id).'"]//img[@src="'.$photo->url().'"]')->length, 'The borrower link shows the saved profile image.');
        $this->assertStringNotContainsString($photo->file_path, $page->getContent());
        $this->get($photo->url())->assertOk();

        // Replacing the borrower photo must update the loan, without keeping an old snapshot.
        $replacement = TenantContext::runFor($shop->id, fn () => app(CustomerProfilePhotoService::class)->save($loan->customer, UploadedFile::fake()->image('replacement.jpg'), $photo->version));
        $updated = $this->get('/dhiran/loans/'.$loan->id)->assertOk()->getContent();
        $this->assertStringContainsString($replacement->url(), $updated);
        $this->assertStringNotContainsString($photo->url(), $updated);

        $this->get($replacement->url())->assertOk();
        $otherShop = self::createDhiranShop(['name' => 'Synthetic Other Shop']);
        $otherOwner = self::userWithRole($otherShop, ['name' => 'Other Owner', 'email' => 'other-loan-photos@example.test', 'password' => 'Synthetic-pass-12345', 'email_verified_at' => now()]);
        $this->actingAs($otherOwner)->get('/dhiran/loans/'.$loan->id)->assertNotFound();
        $this->get($replacement->url())->assertNotFound();

        TenantContext::runFor($shop->id, fn () => app(CustomerProfilePhotoService::class)->save($loan->customer, null, $replacement->version));
        $fallback = $this->dom($this->actingAs($owner)->get('/dhiran/loans/'.$loan->id)->assertOk()->getContent());
        $this->assertSame(1, $fallback->query('//span[@data-customer-avatar]//span[@data-photo-initials and not(@hidden) and text()="SB"]')->length);
        $this->assertSame(0, $fallback->query('//span[@data-customer-avatar]//img[@src]')->length);

        TenantContext::runFor($shop->id, fn () => $loan->customer->update(['mobile' => '']));
        $missingMobile = $this->dom($this->get('/dhiran/loans/'.$loan->id)->assertOk()->getContent());
        $strip = $missingMobile->query('//section[@aria-label="Borrower profile"]')->item(0);
        $this->assertStringContainsString('Not provided', $strip->textContent);
        $this->assertSame(0, $missingMobile->query('.//a[starts-with(@href, "tel:")]', $strip)->length);
    }

    private function dom(string $html): DOMXPath
    {
        $document = new DOMDocument();
        @$document->loadHTML('<?xml encoding="UTF-8">'.$html);

        return new DOMXPath($document);
    }
}
