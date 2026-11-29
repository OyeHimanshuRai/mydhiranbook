<?php

namespace Tests\Feature\Dhiran;

use App\Models\Dhiran\DhiranSettings;
use App\Models\Platform\Plan;
use App\Models\Platform\ShopSubscription;
use App\Models\Shop;
use App\Models\User;
use App\Support\TenantContext;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/** Access dates stay on the access page; the sidebar has no badge. Staff / pledged-item usage meters remain. */
class AccessChipTest extends TestCase
{
    use RefreshDatabase;

    private function owner(int $daysLeft): User
    {
        static $n = 0; $n++;
        $shop = self::createDhiranShop(['name' => "Chip shop $n"]);
        TenantContext::runFor($shop->id, fn () => DhiranSettings::getForShop($shop->id)->update(['is_enabled' => true]));
        $end = today()->addDays($daysLeft);
        ShopSubscription::where('shop_id', $shop->id)->update(['ends_at' => $end, 'grace_ends_at' => $end]);

        return self::userWithRole($shop, ['name' => 'O', 'email' => "chip$n@example.test", 'password' => 'Chip-pass-12345']);
    }

    public function test_sidebar_has_no_access_badge_and_the_access_page_still_shows_the_term(): void
    {
        $owner = $this->owner(312);
        $res = $this->actingAs($owner)->get('/dhiran/loans')->assertOk();
        $res->assertDontSee('Access until')->assertDontSee('312 days left')->assertDontSee('class="dh-access ', false);
        $this->get(route('subscription.status'))->assertOk()->assertSee('Access until')->assertSee(today()->addDays(312)->format('d M Y'));
    }

    public function test_sidebar_has_no_access_badge_even_when_the_term_is_ending(): void
    {
        foreach ([45, 30, 8, 7, 1, 0] as $days) {
            $this->actingAs($this->owner($days))->get('/dhiran/loans')->assertOk()
                ->assertDontSee('class="dh-access ', false)->assertDontSee('Access until')->assertDontSee('Ends today');
        }
    }

    public function test_no_term_renders_no_chip(): void
    {
        $shop = Shop::create(['name' => 'No term']);
        $u = self::userWithRole($shop, ['name' => 'O', 'email' => 'noterm@example.test', 'password' => 'Chip-pass-12345']);
        $this->actingAs($u);
        $this->assertSame('', trim(view('components.dhiran.access-chip')->render()));
    }

    public function test_staff_meter_is_a_labelled_meter_and_hidden_when_unlimited(): void
    {
        $owner = $this->owner(200);
        $this->actingAs($owner)->get(route('settings.edit', ['tab' => 'staff']))->assertOk()
            ->assertSee('role="meter"', false)->assertSee('aria-valuemax="7"', false)->assertSee('aria-valuenow="0"', false)
            ->assertSee('0 of 7 staff accounts used');

        $plan = Plan::where('code', 'dhiran_yearly')->firstOrFail();
        $plan->update(['features' => ['staff_limit' => -1] + $plan->features]);
        $this->actingAs($owner->fresh())->get(route('settings.edit', ['tab' => 'staff']))->assertOk()->assertDontSee('role="meter"', false);
    }

    /** A shop whose pledged-item count is stubbed, so the test needs no loan rows. */
    private function shopHolding(User $owner, int $items): void
    {
        $stub = new class extends Shop {
            protected $table = 'shops';
            public int $held = 0;
            public function getForeignKey() { return 'shop_id'; } // relations are keyed by class name otherwise
            public function pledgedItemCount(): int { return $this->held; }
        };
        $stub->setRawAttributes($owner->shop->getAttributes(), true);
        $stub->exists = true;
        $stub->held = $items;
        $owner->setRelation('shop', $stub);
    }

    public function test_item_hint_shows_from_80_percent_of_the_item_limit_only(): void
    {
        $owner = $this->owner(200);
        $plan = Plan::where('code', 'dhiran_yearly')->firstOrFail();
        $plan->update(['features' => ['max_items' => 100] + $plan->features]);

        $this->shopHolding($owner, 79);
        $this->actingAs($owner)->get('/dhiran/create')->assertOk()->assertDontSee('Pledged items: 79');
        $this->shopHolding($owner, 85);
        $this->actingAs($owner)->get('/dhiran/create')->assertOk()->assertSee('Pledged items: 85 of 100 (this access term)');

        $plan->update(['features' => ['max_items' => -1] + $plan->features]);
        $this->shopHolding($owner, 5000);
        $this->actingAs($owner)->get('/dhiran/create')->assertOk()->assertDontSee('Pledged items: 5000');
    }
}
