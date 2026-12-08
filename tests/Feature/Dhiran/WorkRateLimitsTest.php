<?php

namespace Tests\Feature\Dhiran;

use App\Models\Dhiran\DhiranSettings;
use App\Support\TenantContext;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class WorkRateLimitsTest extends TestCase
{
    use RefreshDatabase;

    private function owner(string $suffix)
    {
        $shop = self::createDhiranShop(['name' => 'Rate limits '.$suffix]);
        TenantContext::runFor($shop->id, fn () => DhiranSettings::getForShop($shop->id)->update(['is_enabled' => true]));
        return self::userWithRole($shop, ['name' => 'Rate Owner', 'email' => $suffix.'@rate.test', 'password' => 'Synthetic-pass-12345', 'email_verified_at' => now()]);
    }

    public function test_repeated_writes_are_limited_and_recover_after_a_minute(): void
    {
        $this->actingAs($this->owner('writes'));
        for ($i = 0; $i < 60; $i++) {
            $this->patchJson('/dhiran/settings', [])->assertUnprocessable();
        }
        $blocked = $this->postJson('/dhiran/customers', [])->assertStatus(429);
        $this->assertGreaterThan(0, (int) $blocked->headers->get('Retry-After'));
        $this->travel(61)->seconds();
        $this->postJson('/dhiran/customers', [])->assertUnprocessable();
    }

    public function test_upload_limit_is_separate_from_writes(): void
    {
        $this->actingAs($this->owner('uploads'));
        for ($i = 0; $i < 20; $i++) {
            $this->postJson('/dhiran/attachments', [])->assertUnprocessable();
        }
        $this->postJson('/dhiran/attachments', [])->assertStatus(429);
        $this->patchJson('/dhiran/settings', [])->assertUnprocessable();
    }

    public function test_typing_in_a_form_does_not_consume_the_business_write_limit(): void
    {
        $this->actingAs($this->owner('previews'));
        for ($i = 0; $i < 65; $i++) {
            $this->postJson('/dhiran/preview', ['items' => [[]]])->assertOk();
        }
        $this->postJson('/dhiran/customers', [])->assertUnprocessable();
    }

    public function test_exports_are_limited_per_user_without_blocking_normal_lists_or_other_shops(): void
    {
        $owner = $this->owner('exports');
        $other = $this->owner('other');
        $this->actingAs($owner);
        for ($i = 0; $i < 10; $i++) {
            $this->get('/dhiran/loans?export=csv')->assertOk();
        }
        $this->get('/dhiran/borrowers?export=csv')->assertStatus(429);
        $this->get('/dhiran/loans')->assertOk();
        $this->actingAs($other)->get('/dhiran/loans?export=csv')->assertOk();
    }
}
