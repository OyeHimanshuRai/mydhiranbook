<?php

namespace Tests\Feature\Dhiran;

use App\Models\Customer;
use App\Models\CustomerProfilePhoto;
use App\Models\Dhiran\DhiranAttachment;
use App\Models\Dhiran\DhiranLoan;
use App\Models\Dhiran\DhiranSettings;
use App\Models\Shop;
use App\Models\User;
use App\Services\CustomerProfilePhotoService;
use App\Services\Dhiran\DhiranAttachmentService;
use App\Services\DhiranService;
use App\Support\TenantContext;
use DOMDocument;
use DOMXPath;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

class PledgeReceiptPhotosTest extends TestCase
{
    use RefreshDatabase;

    private Shop $shop;
    private User $owner;
    private DhiranLoan $loan;
    private CustomerProfilePhoto $portrait;
    private DhiranAttachment $firstPhoto;
    private DhiranAttachment $secondPhoto;

    protected function setUp(): void
    {
        parent::setUp();
        Storage::fake('local');
        $this->shop = self::createDhiranShop(['name' => 'Synthetic Receipt Photos']);
        $this->owner = self::userWithRole($this->shop, ['name' => 'Synthetic Photo Owner', 'email' => 'photos@example.test', 'email_verified_at' => now(), 'password' => 'Synthetic-pass-12345']);
        $this->loan = $this->inShop(function () {
            DhiranSettings::getForShop($this->shop->id)->update(['is_enabled' => true]);
            $customer = Customer::create(['first_name' => 'Synthetic', 'last_name' => 'Photo Borrower', 'mobile' => '9000000087']);
            $loan = app(DhiranService::class)->createLoan($this->shop, $customer, [
                ['description' => 'Synthetic chain', 'metal_type' => 'gold', 'purity' => 22, 'gross_weight' => 20, 'rate_per_gram_at_pledge' => 6000],
                ['description' => 'Synthetic ring', 'metal_type' => 'gold', 'purity' => 22, 'gross_weight' => 5, 'rate_per_gram_at_pledge' => 6000],
            ], ['principal_amount' => 50000, 'gold_rate_on_date' => 6000, 'created_by' => $this->owner->id]);
            $this->portrait = app(CustomerProfilePhotoService::class)->save($customer, UploadedFile::fake()->image('synthetic-profile.jpg', 180, 240), '');
            $items = $loan->items;
            $this->firstPhoto = $this->photo(DhiranAttachment::OWNER_ITEM, $items[0]->id, 'chain.jpg');
            $this->secondPhoto = $this->photo(DhiranAttachment::OWNER_ITEM, $items[1]->id, 'ring.jpg');

            return $loan;
        });
    }

    private function inShop(callable $action)
    {
        return TenantContext::runFor($this->shop->id, $action);
    }

    private function photo(string $ownerType, int $ownerId, string $name, string $documentType = 'item_photo'): DhiranAttachment
    {
        return app(DhiranAttachmentService::class)->store(UploadedFile::fake()->image($name, 220, 160), $this->shop->id, $ownerType, $ownerId, $documentType, $this->owner->id);
    }

    private function savePhotos(array $photoKeys): void
    {
        // Keep every existing receipt field on; only these two additions are varied.
        $show = array_values(array_diff(DhiranSettings::receiptKeys(), ['pledge.customer_photo', 'pledge.item_photos']));
        $this->actingAs($this->owner)->patch('/dhiran/settings/receipt', ['show' => [...$show, ...$photoKeys]])->assertSessionHasNoErrors()->assertRedirect();
    }

    private function receipt(): string
    {
        return $this->actingAs($this->owner)->get('/dhiran/loans/'.$this->loan->id.'/receipt')->assertOk()->getContent();
    }

    private function dom(string $html): DOMXPath
    {
        $document = new DOMDocument();
        @$document->loadHTML('<?xml encoding="UTF-8">'.$html);

        return new DOMXPath($document);
    }

    public function test_new_photo_switches_start_off_and_do_not_change_existing_receipts(): void
    {
        $html = $this->actingAs($this->owner)->get('/dhiran/settings/receipt')->assertOk()->getContent();
        $dom = $this->dom($html);
        foreach (['pledge.customer_photo', 'pledge.item_photos'] as $key) {
            $switch = $dom->query('//input[@name="show[]" and @value="'.$key.'"]')->item(0);
            $this->assertNotNull($switch, 'A named receipt photo switch must be available.');
            $this->assertFalse($switch->hasAttribute('checked'), 'Existing shops must opt in to printing photos.');
        }
        $this->assertSame(0, $this->dom($this->receipt())->query('//img')->length);
    }

    public function test_customer_and_item_photos_can_be_saved_and_switched_off_independently(): void
    {
        $this->savePhotos(['pledge.customer_photo']);
        $html = $this->receipt();
        $dom = $this->dom($html);
        $this->assertSame(1, $dom->query('//header//img[@src="'.$this->portrait->url().'"]')->length, 'Customer profile photo belongs at the top.');
        $this->assertSame(0, $dom->query('//section[@aria-label="Pledged item photos"]')->length);

        $this->savePhotos(['pledge.item_photos']);
        $dom = $this->dom($this->receipt());
        $this->assertSame(0, $dom->query('//header//img')->length);
        $this->assertSame(2, $dom->query('//section[@aria-label="Pledged item photos"]//img')->length);

        $this->savePhotos([]);
        $html = $this->receipt();
        $this->assertSame(0, $this->dom($html)->query('//img')->length);
        $this->assertStringContainsString('50,000.00', $html);
        $this->assertStringContainsString($this->loan->loan_number, $html);
        $settings = $this->actingAs($this->owner)->get('/dhiran/settings/receipt')->assertOk()->getContent();
        $this->assertSame(0, $this->dom($settings)->query('//input[(@value="pledge.customer_photo" or @value="pledge.item_photos") and @checked]')->length);
    }

    public function test_all_linked_item_photos_print_at_bottom_but_kyc_other_loans_and_foreign_shops_do_not(): void
    {
        $loanPhoto = $this->inShop(fn () => $this->photo(DhiranAttachment::OWNER_LOAN, $this->loan->id, 'whole-pledge.jpg'));
        $idPhoto = $this->inShop(fn () => $this->photo(DhiranAttachment::OWNER_LOAN, $this->loan->id, 'identity.jpg', 'id_proof_front'));
        $borrowerPhoto = $this->inShop(fn () => $this->photo(DhiranAttachment::OWNER_CUSTOMER, $this->loan->customer_id, 'borrower-document.jpg', 'borrower_photo'));
        $otherLoan = $this->inShop(fn () => app(DhiranService::class)->createLoan($this->shop, $this->loan->customer, [
            ['description'=>'Other loan item','metal_type'=>'gold','purity'=>22,'gross_weight'=>20,'rate_per_gram_at_pledge'=>6000],
        ], ['principal_amount'=>10000,'gold_rate_on_date'=>6000]));
        $otherPhoto = $this->inShop(fn () => $this->photo(DhiranAttachment::OWNER_ITEM, $otherLoan->items->first()->id, 'other-loan.jpg'));
        $otherShop = self::createDhiranShop(['name'=>'Synthetic Other Shop']);
        $foreignOwner = self::userWithRole($otherShop, ['name'=>'Other Owner','email'=>'other-photos@example.test','email_verified_at'=>now(),'password'=>'Synthetic-pass-12345']);
        $foreignPhoto = TenantContext::runFor($otherShop->id, fn () => app(DhiranAttachmentService::class)->store(UploadedFile::fake()->image('foreign.jpg'), $otherShop->id, DhiranAttachment::OWNER_ITEM, $this->loan->items->first()->id, 'item_photo', $foreignOwner->id));
        $pdf = $this->inShop(fn () => app(DhiranAttachmentService::class)->store(UploadedFile::fake()->createWithContent('not-a-photo.pdf', "%PDF-1.4\n%%EOF"), $this->shop->id, DhiranAttachment::OWNER_LOAN, $this->loan->id, 'item_photo', $this->owner->id));

        $this->savePhotos(['pledge.customer_photo', 'pledge.item_photos']);
        $html = $this->receipt();
        $dom = $this->dom($html);
        $gallery = '//section[@aria-label="Pledged item photos"]';
        $this->assertSame(3, $dom->query($gallery.'//img')->length);
        $this->assertSame(1, $dom->query($gallery.'/preceding-sibling::div[@class="rc-sigs"]')->length, 'Product images follow the signatures near the bottom.');
        foreach ([$this->firstPhoto, $this->secondPhoto, $loanPhoto] as $photo) {
            $url = route('dhiran.attachments.show', $photo);
            $this->assertSame(1, $dom->query($gallery.'//img[@src="'.$url.'"]')->length);
            $this->actingAs($this->owner)->get($url)->assertOk();
        }
        foreach ([$idPhoto,$borrowerPhoto,$otherPhoto,$foreignPhoto,$pdf] as $photo) {
            $this->assertStringNotContainsString(route('dhiran.attachments.show', $photo), $html);
        }
        $this->assertStringNotContainsString($this->portrait->file_path, $html, 'Private storage paths must not be printed.');
        $this->assertStringNotContainsString($this->firstPhoto->file_path, $html);
        $this->actingAs($this->owner)->get($this->portrait->url())->assertOk();
        $this->actingAs($foreignOwner)->get('/dhiran/loans/'.$this->loan->id.'/receipt')->assertNotFound();
        $this->get($this->portrait->url())->assertNotFound();
        $this->get(route('dhiran.attachments.show', $this->firstPhoto))->assertNotFound();
        $this->assertFalse((bool) DhiranSettings::getForShop($otherShop->id)->receipt_customer_photo);
        $this->assertFalse((bool) DhiranSettings::getForShop($otherShop->id)->receipt_item_photos);
    }

    public function test_missing_images_leave_no_broken_image_or_empty_gallery(): void
    {
        $this->savePhotos(['pledge.customer_photo', 'pledge.item_photos']);
        Storage::disk('local')->delete([$this->portrait->file_path, $this->firstPhoto->file_path, $this->secondPhoto->file_path]);
        $dom = $this->dom($this->receipt());
        $this->assertSame(0, $dom->query('//img')->length);
        $this->assertSame(0, $dom->query('//section[@aria-label="Pledged item photos"]')->length);
    }

    public function test_sample_photos_follow_the_switches_without_using_real_customer_files_or_writing_records(): void
    {
        $this->savePhotos(['pledge.customer_photo','pledge.item_photos']);
        $before = \Illuminate\Support\Facades\DB::table('dhiran_loan_events')->count();
        $html = $this->actingAs($this->owner)->get('/dhiran/settings/receipt/sample/pledge')->assertOk()->getContent();
        $dom = $this->dom($html);
        $this->assertSame(1, $dom->query('//header//img')->length);
        $this->assertSame(2, $dom->query('//section[@aria-label="Pledged item photos"]//img')->length);
        $this->assertSame(3, $dom->query('//img[starts-with(@src,"data:image/svg+xml;base64,")]')->length, 'Samples use only built-in illustrations.');
        $this->assertSame($before, \Illuminate\Support\Facades\DB::table('dhiran_loan_events')->count());
        $this->assertStringNotContainsString($this->portrait->url(), $html);
        $this->savePhotos([]);
        $sample = $this->actingAs($this->owner)->get('/dhiran/settings/receipt/sample/pledge')->assertOk()->getContent();
        $this->assertSame(0, $this->dom($sample)->query('//img')->length);
    }
}
