<?php

namespace Tests\Feature\Mobile;

use App\Models\Customer;
use App\Models\Dhiran\DhiranAttachment;
use App\Models\Dhiran\DhiranLoan;
use App\Models\Dhiran\DhiranSettings;
use App\Models\Permission;
use App\Models\Role;
use App\Models\Shop;
use App\Models\User;
use App\Services\DhiranService;
use App\Support\TenantContext;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

/** Phone evidence upload: the web's service rules, files private and shop-scoped, metadata lists without paths. */
class MobileAttachmentsTest extends TestCase
{
    use RefreshDatabase;

    private const PASS = 'Synthetic-pass-12345';
    private Shop $shop;
    private User $owner;
    private string $token;

    protected function setUp(): void
    {
        parent::setUp();
        Storage::fake('local');
        $this->shop = self::createDhiranShop(['name' => 'Evidence Co']);
        DhiranSettings::getForShop($this->shop->id)->update(['is_enabled' => true]);
        $this->owner = self::userWithRole($this->shop, ['name' => 'O', 'email' => 'e@x.test', 'password' => self::PASS, 'email_verified_at' => now()]);
        $this->token = $this->login('e@x.test');
    }

    private function login(string $email, string $device = 'device-eeeeeeee'): string
    {
        return $this->postJson('/api/mobile/v1/auth/login', ['identity' => $email, 'password' => self::PASS, 'device_id' => $device, 'platform' => 'android'])->assertOk()->json('data.token');
    }

    private function pendingLoan(?Shop $shop = null, string $mobile = '9000002001'): DhiranLoan
    {
        $shop ??= $this->shop;
        return TenantContext::runFor($shop->id, function () use ($shop, $mobile) {
            $c = Customer::create(['first_name' => 'Evi', 'last_name' => 'Dence', 'mobile' => $mobile]);
            return app(DhiranService::class)->createLoan($shop, $c, [['description' => 'Chain', 'metal_type' => 'gold', 'purity' => 22, 'gross_weight' => 50, 'rate_per_gram_at_pledge' => 6000]],
                ['principal_amount' => 50000, 'gold_rate_on_date' => 6000, 'interest_rate_monthly' => 2, 'interest_type' => 'flat', 'tenure_months' => 6, 'status' => 'pending_evidence']);
        });
    }

    private function act(string $method, string $path, array $body = [], ?string $token = null, array $files = [])
    {
        $this->app['auth']->forgetGuards();
        $headers = ['Authorization' => 'Bearer ' . ($token ?? $this->token), 'Accept' => 'application/json'];
        return $files ? $this->call($method, "/api/mobile/v1$path", $body, [], $files, ['HTTP_AUTHORIZATION' => $headers['Authorization'], 'HTTP_ACCEPT' => 'application/json']) : $this->withHeaders($headers)->json($method, "/api/mobile/v1$path", $body);
    }

    private function upload(DhiranLoan $loan, array $fields, ?UploadedFile $file = null, ?string $token = null)
    {
        return $this->act('POST', "/loans/{$loan->id}/attachments", $fields, $token, ['file' => $file ?? UploadedFile::fake()->image('photo.jpg', 800, 600)]);
    }

    private function itemId(DhiranLoan $loan): int { return (int) \App\Models\Dhiran\DhiranLoanItem::withoutGlobalScopes()->where('dhiran_loan_id', $loan->id)->value('id'); }

    private function viewer(): string
    {
        $role = new Role(); $role->forceFill(['name' => 'view_only_att', 'display_name' => 'View', 'shop_id' => $this->shop->id])->save();
        $role->permissions()->sync(Permission::where('name', 'dhiran.view')->pluck('id'));
        User::create(['mobile_number' => '9000002010', 'email' => 'v@x.test', 'password' => self::PASS, 'realm' => 'dhiran', 'is_active' => true, 'email_verified_at' => now(), 'shop_id' => $this->shop->id, 'role_id' => $role->id]);
        return $this->login('v@x.test', 'device-vvvvvvvv');
    }

    private function stored(?Shop $shop = null): int { return DhiranAttachment::withoutGlobalScopes()->where('shop_id', ($shop ?? $this->shop)->id)->count(); }

    public function test_an_item_photo_and_an_id_proof_are_stored_privately_and_complete_the_evidence(): void
    {
        $loan = $this->pendingLoan();
        $itemId = $this->itemId($loan);
        $photo = $this->upload($loan, ['document_type' => 'item_photo', 'item_id' => $itemId])->assertStatus(201);
        $this->assertSame($itemId, $photo->json('data.attachment.item_id'));
        $this->assertSame('image/jpeg', $photo->json('data.attachment.mime'));
        $id = $this->upload($loan, ['document_type' => 'id_proof_front'])->assertStatus(201);
        $this->assertSame(2, $this->stored());

        // the id proof is kept on the borrower, the photo on the item; both private-disk files with random names
        $row = DhiranAttachment::withoutGlobalScopes()->findOrFail($id->json('data.attachment.id'));
        $this->assertSame(DhiranAttachment::OWNER_CUSTOMER, $row->owner_type);
        $this->assertSame((int) $loan->customer_id, (int) $row->owner_id);
        Storage::disk('local')->assertExists($row->file_path);
        $this->assertSame($this->owner->id, (int) $row->uploaded_by);
        $this->assertNotNull(\App\Models\Dhiran\LoanEvent::withoutGlobalScopes()->where('dhiran_loan_id', $loan->id)->where('event', 'document.uploaded')->first(), 'the upload is a line in the loan log');

        $this->assertTrue($this->act('GET', "/loans/{$loan->id}")->json('data.evidence.ok'), 'the loan now has both pieces of evidence');
    }

    public function test_the_list_has_metadata_only_no_paths(): void
    {
        $loan = $this->pendingLoan();
        $this->upload($loan, ['document_type' => 'item_photo', 'item_id' => $this->itemId($loan)])->assertStatus(201);
        $r = $this->act('GET', "/loans/{$loan->id}/attachments")->assertOk();
        $this->assertCount(1, $r->json('data.attachments'));
        $this->assertEqualsCanonicalizing(['id', 'document_type', 'type_label', 'owner', 'item_id', 'is_image', 'mime', 'size_bytes', 'created_at', 'removable'], array_keys($r->json('data.attachments.0')));
        $this->assertStringNotContainsString('dhiran/', $r->getContent(), 'no storage path');
        $this->assertStringNotContainsString('file_path', $r->getContent());
        $this->assertSame('Item photo', $r->json('data.attachments.0.type_label'));
        $this->act('GET', "/loans/{$loan->id}/attachments", [], $this->viewer())->assertOk(); // the view permission may read the list
    }

    public function test_the_file_streams_privately_with_no_store_and_a_thumbnail_on_request(): void
    {
        $loan = $this->pendingLoan();
        $id = $this->upload($loan, ['document_type' => 'item_photo'])->json('data.attachment.id');
        $r = $this->act('GET', "/attachments/$id/file")->assertOk();
        $this->assertSame('image/jpeg', $r->headers->get('Content-Type'));
        $this->assertStringContainsString('no-store', $r->headers->get('Cache-Control'));
        $this->assertStringContainsString('private', $r->headers->get('Cache-Control'));
        $this->assertSame('nosniff', $r->headers->get('X-Content-Type-Options'));
        $this->assertSame('sandbox', $r->headers->get('Content-Security-Policy'));
        $this->assertNotSame('', $r->streamedContent());
        $this->act('GET', "/attachments/$id/file?thumb=1")->assertOk();
        $this->act('GET', "/attachments/$id/file", [], $this->viewer())->assertOk();
    }

    public function test_another_shops_loan_item_and_file_are_not_found(): void
    {
        $stranger = self::createDhiranShop(['name' => 'Other Ev Co']);
        $theirs = $this->pendingLoan($stranger, '9000002099');
        $theirAtt = TenantContext::runFor($stranger->id, fn () => DhiranAttachment::create(['owner_type' => DhiranAttachment::OWNER_LOAN, 'owner_id' => $theirs->id, 'document_type' => 'loan_document',
            'file_disk' => 'local', 'file_path' => 'dhiran/' . $stranger->id . '/zz/x.jpg', 'original_name' => 'x.jpg', 'mime_type' => 'image/jpeg', 'size_bytes' => 10]));
        Storage::disk('local')->put($theirAtt->file_path, 'secret');

        $this->act('GET', "/attachments/{$theirAtt->id}/file")->assertStatus(404);
        $this->act('GET', "/loans/{$theirs->id}/attachments")->assertStatus(404);
        $this->upload($theirs, ['document_type' => 'item_photo'])->assertStatus(404);
        $this->assertSame(1, $this->stored($stranger));

        // my loan, but an item of the other shop's loan (or of another loan of mine): 422
        $mine = $this->pendingLoan();
        $this->upload($mine, ['document_type' => 'item_photo', 'item_id' => $this->itemId($theirs)])->assertStatus(422)->assertJsonPath('errors.0.field', 'item_id');
        $this->assertSame(0, $this->stored());
    }

    public function test_bad_type_mime_and_size_are_422_and_nothing_is_stored(): void
    {
        $loan = $this->pendingLoan();
        $this->upload($loan, ['document_type' => 'item_photo'], UploadedFile::fake()->create('run.exe', 10, 'application/x-msdownload'))->assertStatus(422)->assertJsonPath('errors.0.field', 'file');
        $this->upload($loan, ['document_type' => 'item_photo'], UploadedFile::fake()->create('big.pdf', 9000, 'application/pdf'))->assertStatus(422);
        $this->upload($loan, ['document_type' => 'item_photo'], UploadedFile::fake()->create('fake.jpg', 10, 'image/jpeg'))->assertStatus(422); // not really an image: the service rejects it
        $this->upload($loan, ['document_type' => 'virus'])->assertStatus(422)->assertJsonPath('errors.0.field', 'document_type');
        $this->upload($loan, [])->assertStatus(422);
        $this->upload($loan, ['document_type' => 'item_photo', 'item_id' => 'abc'])->assertStatus(422);
        $this->act('POST', "/loans/{$loan->id}/attachments", ['document_type' => 'item_photo'])->assertStatus(422)->assertJsonPath('errors.0.field', 'file');
        $this->assertSame(0, $this->stored());
    }

    public function test_upload_needs_the_create_permission_and_everything_needs_a_token(): void
    {
        $loan = $this->pendingLoan();
        $this->upload($loan, ['document_type' => 'item_photo'], null, $this->viewer())->assertStatus(403)->assertJsonPath('errors.0.code', 'forbidden');
        $this->assertSame(0, $this->stored());
        $this->app['auth']->forgetGuards();
        $this->withoutHeader('Authorization')->getJson("/api/mobile/v1/loans/{$loan->id}/attachments")->assertStatus(401);
        $this->app['auth']->forgetGuards();
        $this->withoutHeader('Authorization')->getJson('/api/mobile/v1/attachments/1/file')->assertStatus(401);
        $this->app['auth']->forgetGuards();
        $this->withoutHeader('Authorization')->postJson("/api/mobile/v1/loans/{$loan->id}/attachments", [])->assertStatus(401);
    }

    private function del(DhiranLoan $loan, int $id, ?string $token = null)
    {
        return $this->act('DELETE', "/loans/{$loan->id}/attachments/$id", [], $token);
    }

    private function listed(DhiranLoan $loan): array
    {
        return collect($this->act('GET', "/loans/{$loan->id}/attachments")->assertOk()->json('data.attachments'))->pluck('removable', 'id')->all();
    }

    private function approve(DhiranLoan $loan): void
    {
        TenantContext::runFor($this->shop->id, fn () => app(DhiranService::class)->activateLoan($loan->fresh()));
    }

    public function test_a_wrong_file_is_removed_before_approval_with_its_copies_and_a_log_line(): void
    {
        $loan = $this->pendingLoan();
        $item = $this->upload($loan, ['document_type' => 'item_photo', 'item_id' => $this->itemId($loan)])->json('data.attachment.id');
        $id = $this->upload($loan, ['document_type' => 'id_proof_front'])->json('data.attachment.id'); // kept on the borrower
        $path = DhiranAttachment::withoutGlobalScopes()->find($item)->file_path;
        $this->act('GET', "/attachments/$item/file?thumb=1")->assertOk();
        $this->assertSame([true, true], array_values($this->listed($loan)));

        $this->del($loan, $item)->assertOk()->assertJsonPath('data.removed', true);
        $this->del($loan, $id)->assertOk();
        $this->del($loan, $item)->assertStatus(404);

        $this->assertSame(0, $this->stored());
        Storage::disk('local')->assertMissing($path);
        Storage::disk('local')->assertMissing($path . '.thumb.jpg');
        $this->assertSame(2, \App\Models\Dhiran\LoanEvent::withoutGlobalScopes()->where('dhiran_loan_id', $loan->id)->where('event', 'document.removed')->count());
    }

    public function test_nothing_is_removable_after_approval_and_proof_that_approved_a_loan_stays(): void
    {
        $first = $this->pendingLoan();
        $photo = $this->upload($first, ['document_type' => 'item_photo'])->json('data.attachment.id');
        $proof = $this->upload($first, ['document_type' => 'id_proof_front'])->json('data.attachment.id');
        $second = TenantContext::runFor($this->shop->id, fn () => app(DhiranService::class)->createLoan($this->shop, Customer::findOrFail($first->customer_id),
            [['description' => 'Ring', 'metal_type' => 'gold', 'purity' => 22, 'gross_weight' => 10, 'rate_per_gram_at_pledge' => 6000]],
            ['principal_amount' => 5000, 'gold_rate_on_date' => 6000, 'interest_rate_monthly' => 2, 'interest_type' => 'flat', 'tenure_months' => 6, 'status' => 'pending_evidence']));
        $this->assertFalse($this->listed($second)[$proof]); // added for another loan
        $this->del($second, $proof)->assertStatus(422);

        $this->approve($first);

        $this->assertSame([false, false], array_values($this->listed($first)));
        $this->del($first, $photo)->assertStatus(422);
        $this->del($first, $proof)->assertStatus(422);
        $this->del($second, $proof)->assertStatus(422);
        $this->assertSame(2, $this->stored());
    }

    public function test_proof_uploaded_here_stays_once_another_loan_was_approved_with_it(): void
    {
        \Illuminate\Support\Facades\DB::statement("SET TIME ZONE 'UTC'"); // the live server's session zone
        $first = $this->pendingLoan();
        $proof = $this->upload($first, ['document_type' => 'id_proof_front'])->json('data.attachment.id');
        $second = TenantContext::runFor($this->shop->id, fn () => app(DhiranService::class)->createLoan($this->shop, Customer::findOrFail($first->customer_id),
            [['description' => 'Ring', 'metal_type' => 'gold', 'purity' => 22, 'gross_weight' => 10, 'rate_per_gram_at_pledge' => 6000]],
            ['principal_amount' => 5000, 'gold_rate_on_date' => 6000, 'interest_rate_monthly' => 2, 'interest_type' => 'flat', 'tenure_months' => 6, 'status' => 'pending_evidence']));
        $this->upload($second, ['document_type' => 'item_photo'])->assertCreated();
        $this->travel(2)->minutes();
        $this->approve($second); // passes on the proof added for the first loan

        $this->assertFalse($this->listed($first)[$proof]);
        $this->del($first, $proof)->assertStatus(422);
        $this->assertSame(2, $this->stored());
    }

    public function test_delete_refuses_strangers_viewers_other_loans_and_other_shops(): void
    {
        $loan = $this->pendingLoan();
        $id = $this->upload($loan, ['document_type' => 'item_photo'])->json('data.attachment.id');
        $other = $this->pendingLoan(null, '9000002002');
        $this->del($other, $id)->assertStatus(404);
        $this->del($loan, $id, $this->viewer())->assertStatus(403);

        $shop = self::createDhiranShop(['name' => 'Other Co']);
        DhiranSettings::getForShop($shop->id)->update(['is_enabled' => true]);
        self::userWithRole($shop, ['name' => 'P', 'email' => 'p@x.test', 'password' => self::PASS, 'email_verified_at' => now()]);
        $this->del($loan, $id, $this->login('p@x.test', 'device-pppppppp'))->assertStatus(404);

        $this->app['auth']->forgetGuards();
        $this->withoutHeader('Authorization')->deleteJson("/api/mobile/v1/loans/{$loan->id}/attachments/$id")->assertStatus(401);
        $this->assertSame(1, $this->stored());
    }

    public function test_the_web_page_offers_remove_only_before_approval(): void
    {
        $loan = $this->pendingLoan();
        $photo = $this->upload($loan, ['document_type' => 'item_photo'])->json('data.attachment.id');
        $this->upload($loan, ['document_type' => 'id_proof_front']);
        $url = route('dhiran.attachments.destroy', [$loan->id, $photo]);
        $this->app['auth']->forgetGuards();
        $this->actingAs($this->owner->fresh(), 'web')->get(route('dhiran.show', $loan->id))->assertOk()->assertSee($url, false);

        $this->actingAs($this->owner->fresh(), 'web')->delete($url)->assertRedirect(route('dhiran.show', $loan->id))->assertSessionHas('success');
        $this->assertSame(1, $this->stored());

        $again = $this->upload($loan, ['document_type' => 'item_photo'])->json('data.attachment.id');
        $this->approve($loan);
        $this->app['auth']->forgetGuards();
        $url = route('dhiran.attachments.destroy', [$loan->id, $again]);
        $this->actingAs($this->owner->fresh(), 'web')->get(route('dhiran.show', $loan->id))->assertOk()->assertDontSee($url, false);
        $this->actingAs($this->owner->fresh(), 'web')->delete($url)->assertSessionHas('error');
        $this->assertSame(2, $this->stored());
    }
}
