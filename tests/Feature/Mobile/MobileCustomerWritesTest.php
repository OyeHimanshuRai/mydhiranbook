<?php

namespace Tests\Feature\Mobile;

use App\Models\AuditLog;
use App\Models\Customer;
use App\Models\CustomerProfilePhoto;
use App\Models\IdempotencyKey;
use App\Models\Permission;
use App\Models\Role;
use App\Models\Shop;
use App\Models\User;
use App\Support\TenantContext;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

/** Phone customer add / edit / photo: the web's rules and service, tenant-safe, KYC never echoed, writes recorded once. */
class MobileCustomerWritesTest extends TestCase
{
    use RefreshDatabase;

    private const PASS = 'Synthetic-pass-12345';
    private const PAN = 'ABCDE1234F';
    private const AADHAAR = '234123412346';
    private Shop $shop;
    private User $owner;
    private string $token;

    protected function setUp(): void
    {
        parent::setUp();
        $this->shop = self::createDhiranShop(['name' => 'Cust Co']);
        \App\Models\Dhiran\DhiranSettings::getForShop($this->shop->id)->update(['is_enabled' => true]);
        $this->owner = self::userWithRole($this->shop, ['name' => 'O', 'email' => 'c@x.test', 'password' => self::PASS, 'email_verified_at' => now()]);
        $this->token = $this->login('c@x.test');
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

    private function upload(string $path, UploadedFile $file, ?string $token = null)
    {
        $this->app['auth']->forgetGuards();
        return $this->withHeaders(['Authorization' => 'Bearer ' . ($token ?? $this->token), 'Accept' => 'application/json'])->post("/api/mobile/v1$path", ['customer_photo' => $file]);
    }

    private function customer(?Shop $shop = null, string $mobile = '9000000501', array $over = []): Customer
    {
        $shop ??= $this->shop;
        return TenantContext::runFor($shop->id, fn () => Customer::create($over + ['first_name' => 'Asha', 'last_name' => 'Patel', 'mobile' => $mobile, 'pan' => self::PAN, 'id_number' => self::AADHAAR]));
    }

    private function stored(int $id): Customer { return Customer::withoutGlobalScopes()->findOrFail($id); }
    private function keys(): int { return IdempotencyKey::where('key', 'like', 'mobile:%')->count(); }
    private function customers(): int { return Customer::withoutGlobalScopes()->where('shop_id', $this->shop->id)->count(); }

    private function viewer(): string
    {
        $role = new Role(); $role->forceFill(['name' => 'view_only_cust', 'display_name' => 'View', 'shop_id' => $this->shop->id])->save();
        $role->permissions()->sync(Permission::where('name', 'dhiran.view')->pluck('id'));
        User::create(['mobile_number' => '9000000510', 'email' => 'v@x.test', 'password' => self::PASS, 'realm' => 'dhiran', 'is_active' => true, 'email_verified_at' => now(), 'shop_id' => $this->shop->id, 'role_id' => $role->id]);
        return $this->login('v@x.test', 'device-bbbbbbbb');
    }

    public function test_create_saves_a_customer_in_this_shop_and_never_echoes_pan_or_id(): void
    {
        $r = $this->act('POST', '/customers', ['first_name' => 'Ravi', 'last_name' => 'Shah', 'mobile' => '9000000601', 'address' => 'Main road', 'state_code' => '24', 'pan' => 'abcde1234f', 'id_number' => self::AADHAAR, 'notes' => 'n', 'shop_id' => 999, 'idempotency_key' => 'key-cust-0001'])
            ->assertOk()->assertJsonPath('data.duplicate', false)->assertJsonPath('data.customer.name', 'Ravi Shah')->assertJsonPath('data.customer.kyc.has_pan', true)
            ->assertJsonPath('data.customer.kyc.pan_masked', '******234F');
        $c = $this->stored($r->json('data.customer.id'));
        $this->assertSame($this->shop->id, (int) $c->shop_id, 'shop comes from the session, never the request');
        $this->assertSame(self::PAN, $c->pan);
        $this->assertSame('24', $c->state_code);
        $this->assertStringNotContainsString(self::PAN, $r->getContent());
        $this->assertStringNotContainsString(self::AADHAAR, $r->getContent());
        $this->assertSame(1, $this->keys());
    }

    public function test_an_existing_mobile_returns_that_customer_and_creates_nothing(): void
    {
        $existing = $this->customer(null, '9000000602');
        $before = $this->customers();
        $this->act('POST', '/customers', ['first_name' => 'Other', 'mobile' => '+91 90000 00602', 'idempotency_key' => 'key-cust-0002'])
            ->assertOk()->assertJsonPath('data.duplicate', true)->assertJsonPath('data.customer.id', $existing->id)->assertJsonPath('data.customer.name', 'Asha Patel')
            ->assertJsonPath('data.warning', fn ($w) => str_contains((string) $w, 'Asha Patel'));
        $this->assertSame($before, $this->customers());
    }

    public function test_the_same_create_again_is_replayed_and_other_values_under_the_key_are_a_conflict(): void
    {
        $body = ['first_name' => 'Ravi', 'mobile' => '9000000603', 'idempotency_key' => 'key-cust-0003'];
        $first = $this->act('POST', '/customers', $body)->assertOk();
        $after = $this->customers();
        $again = $this->act('POST', '/customers', $body)->assertOk()->assertJsonPath('data.replayed', true);
        $this->assertSame($after, $this->customers(), 'a retry never creates a second customer');
        $this->assertSame($first->json('data.customer.id'), $again->json('data.customer.id'));
        $this->act('POST', '/customers', ['first_name' => 'Changed'] + $body)->assertStatus(409)->assertJsonPath('errors.0.code', 'idempotency_conflict');
        $this->assertSame($after, $this->customers());
    }

    public function test_bad_input_is_a_422_with_the_field_and_burns_no_key(): void
    {
        $ok = ['first_name' => 'Ravi', 'mobile' => '9000000604'];
        $bad = [
            ['first_name' => ''], ['first_name' => ['x']], ['first_name' => str_repeat('a', 256)], ['mobile' => '12345'], ['mobile' => ['9000000604']],
            ['pan' => 'NOTAPAN'], ['pan' => ['ABCDE1234F']], ['id_number' => ['1']], ['id_number' => str_repeat('1', 51)], ['address' => str_repeat('a', 501)], ['notes' => str_repeat('a', 1001)],
            ['state_code' => '380001'], // varchar(5): was a 500
        ];
        foreach ($bad as $i => $over) {
            $r = $this->act('POST', '/customers', $over + $ok + ['idempotency_key' => 'key-bad-' . str_pad((string) $i, 4, '0', STR_PAD_LEFT)])->assertStatus(422);
            $this->assertSame(array_key_first($over), $r->json('errors.0.field'));
        }
        $this->act('POST', '/customers', $ok)->assertStatus(422)->assertJsonPath('errors.0.field', 'idempotency_key');
        $this->assertSame(0, $this->keys());
        $this->assertSame(0, $this->customers());
    }

    public function test_update_changes_the_customer_and_writes_an_audit_row_without_secrets(): void
    {
        $c = $this->customer();
        $r = $this->act('PUT', "/customers/{$c->id}", ['first_name' => 'Asha', 'last_name' => 'Shah', 'mobile' => '9000000501', 'address' => 'New lane', 'state_code' => '27', 'pan' => 'ZZZZZ9999Z', 'idempotency_key' => 'key-upd-00001'])
            ->assertOk()->assertJsonPath('data.customer.name', 'Asha Shah')->assertJsonPath('data.customer.address', 'New lane');
        $this->assertEqualsCanonicalizing(['name', 'address', 'PAN', 'state'], $r->json('data.changed'));
        $this->assertSame('ZZZZZ9999Z', $this->stored($c->id)->pan);
        $this->assertSame('XXXX-XXXX-2346', $this->stored($c->id)->id_number, 'a blank ID number keeps the stored one');
        $audit = AuditLog::withoutGlobalScopes()->where('action', 'customer_updated')->where('model_id', $c->id)->firstOrFail();
        $this->assertSame($this->owner->id, (int) $audit->user_id);
        $this->assertSame($this->shop->id, (int) $audit->shop_id);
        $this->assertStringContainsString('PAN', $audit->description);
        $this->assertSame('Asha Patel', $audit->before['name']);
        $this->assertSame('Asha Shah', $audit->after['name']);
        $dump = json_encode($audit->getAttributes());
        foreach (['ZZZZZ9999Z', self::PAN, self::AADHAAR] as $secret) {
            $this->assertStringNotContainsString($secret, $dump);
            $this->assertStringNotContainsString($secret, $r->getContent());
        }
    }

    public function test_the_edit_form_data_has_first_and_last_name_masked_kyc_and_is_tenant_and_permission_checked(): void
    {
        $c = $this->customer(null, '9000000501', ['first_name' => 'Asha Kumari', 'last_name' => 'Patel']);
        $r = $this->act('GET', "/customers/{$c->id}/edit")->assertOk()->assertJsonPath('data.customer.first_name', 'Asha Kumari')->assertJsonPath('data.customer.last_name', 'Patel')
            ->assertJsonPath('data.customer.kyc.pan_masked', '******234F');
        $this->assertStringNotContainsString(self::PAN, $r->getContent());
        $this->assertStringNotContainsString(self::AADHAAR, $r->getContent());
        $this->act('GET', "/customers/{$c->id}/edit", [], $this->viewer())->assertStatus(403);
        $theirs = $this->customer(self::createDhiranShop(['name' => 'Other Edit Co']), '9000000997');
        $this->act('GET', "/customers/{$theirs->id}/edit")->assertStatus(404);
    }

    public function test_blank_pan_and_id_keep_the_stored_values_and_an_unchanged_save_says_so(): void
    {
        $c = $this->customer();
        $r = $this->act('PUT', "/customers/{$c->id}", ['first_name' => 'Asha', 'last_name' => 'Patel', 'mobile' => '9000000501', 'pan' => '', 'id_number' => '', 'idempotency_key' => 'key-upd-00002'])->assertOk();
        $this->assertSame([], $r->json('data.changed'));
        $fresh = $this->stored($c->id);
        $this->assertSame(self::PAN, $fresh->pan);
        $this->assertSame('XXXX-XXXX-2346', $fresh->id_number);
        $this->assertSame(0, AuditLog::withoutGlobalScopes()->where('action', 'customer_updated')->count());
    }

    public function test_a_mobile_held_by_another_customer_is_a_422_on_the_mobile_field_and_releases_the_key(): void
    {
        $this->customer(null, '9000000502');
        $c = $this->customer();
        $this->act('PUT', "/customers/{$c->id}", ['first_name' => 'Asha', 'mobile' => '+91 9000000502', 'idempotency_key' => 'key-upd-00003'])->assertStatus(422)->assertJsonPath('errors.0.field', 'mobile');
        $this->assertSame('9000000501', $this->stored($c->id)->mobile);
        $this->assertSame(0, $this->keys());
        $this->act('PUT', "/customers/{$c->id}", ['first_name' => 'Asha', 'mobile' => '9000000503', 'idempotency_key' => 'key-upd-00003'])->assertOk(); // the corrected request goes through
    }

    public function test_update_bad_input_is_a_422_not_a_500(): void
    {
        $c = $this->customer();
        $ok = ['first_name' => 'Asha', 'mobile' => '9000000501'];
        $this->act('PUT', "/customers/{$c->id}", ['state_code' => '380001'] + $ok + ['idempotency_key' => 'key-upd-00004'])->assertStatus(422)->assertJsonPath('errors.0.field', 'state_code');
        $this->act('PUT', "/customers/{$c->id}", ['first_name' => ['x']] + $ok + ['idempotency_key' => 'key-upd-00005'])->assertStatus(422);
        $this->act('PUT', "/customers/{$c->id}", ['pan' => 'bad'] + $ok + ['idempotency_key' => 'key-upd-00006'])->assertStatus(422)->assertJsonPath('errors.0.field', 'pan');
    }

    public function test_another_shops_customer_is_not_found_for_edit_and_photo(): void
    {
        $stranger = self::createDhiranShop(['name' => 'Other Cust Co']);
        $theirs = $this->customer($stranger, '9000000999');
        $this->act('PUT', "/customers/{$theirs->id}", ['first_name' => 'Hacked', 'mobile' => '9000000998', 'idempotency_key' => 'key-cross-001'])->assertStatus(404)->assertJsonPath('errors.0.code', 'not_found');
        $this->assertSame('Asha', $this->stored($theirs->id)->first_name);
        Storage::fake('local');
        $this->upload("/customers/{$theirs->id}/photo", UploadedFile::fake()->image('p.jpg', 80, 80))->assertStatus(404);
        $this->act('GET', "/customers/{$theirs->id}/photo")->assertStatus(404);
        $this->assertSame(0, $this->keys());
    }

    public function test_without_create_permission_it_is_forbidden_and_burns_no_key(): void
    {
        $c = $this->customer();
        $viewer = $this->viewer();
        $this->act('POST', '/customers', ['first_name' => 'No', 'mobile' => '9000000605', 'idempotency_key' => 'key-viewer-01'], $viewer)->assertStatus(403)->assertJsonPath('errors.0.code', 'forbidden');
        $this->act('PUT', "/customers/{$c->id}", ['first_name' => 'No', 'mobile' => '9000000501', 'idempotency_key' => 'key-viewer-02'], $viewer)->assertStatus(403);
        Storage::fake('local');
        $this->upload("/customers/{$c->id}/photo", UploadedFile::fake()->image('p.jpg', 80, 80), $viewer)->assertStatus(403);
        $this->assertSame(0, $this->keys());
        $this->assertSame('Asha', $this->stored($c->id)->first_name);
    }

    public function test_signed_out_requests_are_401(): void
    {
        $c = $this->customer();
        foreach ([['POST', '/customers'], ['PUT', "/customers/{$c->id}"], ['GET', "/customers/{$c->id}/photo"], ['POST', "/customers/{$c->id}/photo"]] as [$method, $path]) {
            $this->app['auth']->forgetGuards();
            $this->withoutHeader('Authorization')->json($method, "/api/mobile/v1$path", ['first_name' => 'X', 'mobile' => '9000000606', 'idempotency_key' => 'key-nobody-01'])->assertStatus(401);
        }
    }

    public function test_photo_upload_saves_a_private_image_that_only_a_signed_in_user_can_read(): void
    {
        Storage::fake('local');
        $c = $this->customer();
        $this->act('GET', "/customers/{$c->id}/photo")->assertStatus(404); // no photo yet
        $r = $this->upload("/customers/{$c->id}/photo", UploadedFile::fake()->image('p.jpg', 300, 200))->assertOk()->assertJsonPath('data.has_photo', true);
        $this->assertNotEmpty($r->json('data.photo_version'));
        $this->assertTrue(CustomerProfilePhoto::withoutGlobalScopes()->where('customer_id', $c->id)->where('shop_id', $this->shop->id)->exists());
        $this->act('GET', "/customers/{$c->id}")->assertJsonPath('data.customer.has_photo', true);

        $file = $this->act('GET', "/customers/{$c->id}/photo")->assertOk();
        $this->assertSame('image/webp', $file->headers->get('Content-Type'));
        $this->assertStringContainsString('no-store', (string) $file->headers->get('Cache-Control'));
        $this->assertStringContainsString('private', (string) $file->headers->get('Cache-Control'));
        // a second upload replaces the first (one photo per customer)
        $this->upload("/customers/{$c->id}/photo", UploadedFile::fake()->image('q.png', 100, 100))->assertOk();
        $this->assertSame(1, CustomerProfilePhoto::withoutGlobalScopes()->where('customer_id', $c->id)->count());
        // a user who may only view can still read it
        $this->act('GET', "/customers/{$c->id}/photo", [], $this->viewer())->assertOk();
    }

    public function test_photo_upload_rejects_the_wrong_type_missing_file_and_oversized_files_with_422(): void
    {
        Storage::fake('local');
        $c = $this->customer();
        $this->upload("/customers/{$c->id}/photo", UploadedFile::fake()->createWithContent('x.jpg', 'not an image at all'))->assertStatus(422)->assertJsonPath('errors.0.field', 'customer_photo');
        $this->upload("/customers/{$c->id}/photo", UploadedFile::fake()->create('doc.pdf', 20, 'application/pdf'))->assertStatus(422)->assertJsonPath('errors.0.field', 'customer_photo');
        $this->upload("/customers/{$c->id}/photo", UploadedFile::fake()->create('big.jpg', 6000, 'image/jpeg'))->assertStatus(422)->assertJsonPath('errors.0.field', 'customer_photo');
        $this->act('POST', "/customers/{$c->id}/photo", [])->assertStatus(422)->assertJsonPath('errors.0.field', 'customer_photo');
        $this->assertFalse(CustomerProfilePhoto::withoutGlobalScopes()->where('customer_id', $c->id)->exists());
    }
}
