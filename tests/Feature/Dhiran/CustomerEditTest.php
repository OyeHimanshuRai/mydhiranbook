<?php

namespace Tests\Feature\Dhiran;

use App\Models\AuditLog;
use App\Models\Customer;
use App\Models\Dhiran\DhiranLoan;
use App\Models\Dhiran\DhiranSettings;
use App\Models\Permission;
use App\Models\Role;
use App\Models\Shop;
use App\Models\User;
use App\Services\DhiranService;
use App\Support\TenantContext;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/** Live test 2026-12-01: a shop could not correct a customer's wrong phone or name. Editing is tenant-scoped, audited and never shows or logs the ID number. */
class CustomerEditTest extends TestCase
{
    use RefreshDatabase;

    private Shop $shop;
    private User $owner;
    private Customer $customer;

    protected function setUp(): void
    {
        parent::setUp();
        $this->shop = self::createDhiranShop(['name' => 'Edit Co']);
        DhiranSettings::getForShop($this->shop->id)->update(['is_enabled' => true]);
        $this->owner = self::userWithRole($this->shop, ['name' => 'O', 'email' => 'edit@x.test', 'password' => 'Synthetic-pass-12345', 'email_verified_at' => now()]);
        $this->customer = TenantContext::runFor($this->shop->id, fn () => Customer::create([
            'first_name' => 'Wrong', 'last_name' => 'Name', 'mobile' => '9000000601', 'address' => 'Old lane', 'pan' => 'ABCDE1234F', 'id_number' => '123412349876', 'notes' => 'n',
        ]));
    }

    private function url(?Customer $c = null): string { return '/dhiran/borrowers/' . ($c ?? $this->customer)->id; }

    private function submitEdit(array $data, ?User $as = null, ?Customer $c = null)
    {
        return $this->actingAs($as ?? $this->owner)->from($this->url($c) . '/edit')->put($this->url($c), $data);
    }

    private function fresh(): Customer { return Customer::withoutGlobalScopes()->findOrFail($this->customer->id); }

    public function test_edit_page_opens_prefilled_but_never_prints_the_id_number_or_offers_a_new_customer_draft(): void
    {
        $html = $this->actingAs($this->owner)->get($this->url() . '/edit')->assertOk()->getContent();
        $this->assertStringContainsString('value="Wrong"', $html);
        $this->assertStringContainsString('value="9000000601"', $html);
        $this->assertStringContainsString('ABCDE1234F', $html, 'the profile shows the PAN, so the form may prefill it');
        $this->assertStringNotContainsString('123412349876', $html, 'a full ID number is never printed');
        $this->assertStringNotContainsString('data-autosave', $html, 'no new-customer draft on an edit');
        $this->assertStringContainsString('Save changes', $html);
    }

    public function test_an_edit_saves_cleans_input_keeps_a_blank_id_number_and_writes_an_audit_row_without_secrets(): void
    {
        $loan = $this->loanFor($this->customer);
        $this->submitEdit(['first_name' => 'Right', 'last_name' => 'Name', 'mobile' => '+91 98765-43210', 'address' => 'New lane', 'pan' => 'abcde9999z', 'id_number' => '', 'state_code' => '27', 'notes' => ''])
            ->assertSessionHasNoErrors()->assertRedirect($this->url());
        $c = $this->fresh();
        $this->assertSame(['Right', '9876543210', 'New lane', 'ABCDE9999Z', 'XXXX-XXXX-9876', '27', null], [$c->first_name, $c->mobile, $c->address, $c->pan, $c->id_number, $c->state_code, $c->notes]);

        $audit = AuditLog::withoutGlobalScopes()->where('action', 'customer_updated')->sole();
        $this->assertSame($this->shop->id, (int) $audit->shop_id);
        $this->assertSame($this->owner->id, (int) $audit->user_id);
        $this->assertSame($this->customer->id, (int) $audit->model_id);
        $json = json_encode($audit->getAttributes());
        foreach (['ABCDE1234F', 'ABCDE9999Z', '123412349876'] as $secret) { $this->assertStringNotContainsString($secret, $json, 'PAN and ID values are never logged'); }
        $this->assertStringContainsString('9000000601', $json, 'the old number is kept in the log, so a wrong edit can be undone');
        $this->assertStringContainsString('PAN', $json);

        $fresh = DhiranLoan::withoutGlobalScopes()->findOrFail($loan->id);
        $this->assertSame($loan->kyc_pan, $fresh->kyc_pan, 'a loan keeps the KYC it was pledged with');
        $this->assertSame($loan->customer_id, $fresh->customer_id);
    }

    public function test_a_number_saved_in_the_old_spelling_is_not_logged_as_changed_by_an_address_only_edit(): void
    {
        \Illuminate\Support\Facades\DB::table('customers')->where('id', $this->customer->id)->update(['mobile' => '+91 90000 00601']);
        $this->submitEdit(['first_name' => 'Wrong', 'last_name' => 'Name', 'mobile' => '+91 90000 00601', 'address' => 'Moved'])->assertSessionHasNoErrors();
        $audit = AuditLog::withoutGlobalScopes()->where('action', 'customer_updated')->sole();
        $this->assertStringContainsString('address', $audit->description);
        $this->assertStringNotContainsString('mobile', $audit->description);
    }

    public function test_a_typed_id_number_replaces_the_stored_one(): void
    {
        $this->submitEdit(['first_name' => 'Wrong', 'mobile' => '9000000601', 'id_number' => '5555 6666 7777'])->assertSessionHasNoErrors();
        $this->assertSame('XXXX-XXXX-7777', $this->fresh()->id_number);
    }

    public function test_a_mobile_that_belongs_to_another_customer_is_refused_and_nothing_changes(): void
    {
        TenantContext::runFor($this->shop->id, fn () => Customer::create(['first_name' => 'Other', 'mobile' => '9000000602']));
        $this->submitEdit(['first_name' => 'Changed', 'mobile' => '90000 00602'])->assertSessionHasErrors('mobile');
        $this->assertSame(['Wrong', '9000000601'], [$this->fresh()->first_name, $this->fresh()->mobile]);
        $this->assertSame(0, AuditLog::withoutGlobalScopes()->where('action', 'customer_updated')->count());
        $this->submitEdit(['first_name' => 'Same', 'mobile' => '9000000601'])->assertSessionHasNoErrors();
        $this->assertSame('Same', $this->fresh()->first_name, 'keeping the own number is not a collision');
    }

    // Live logs: customers.state_code is varchar(5); a 6-digit PIN code typed into "State code" was an error 500 on add and would be on edit.
    public function test_a_state_code_longer_than_the_column_is_a_field_error_not_a_server_error(): void
    {
        $this->submitEdit(['first_name' => 'Wrong', 'mobile' => '9000000601', 'state_code' => '400001'])->assertSessionHasErrors('state_code');
        $this->actingAs($this->owner)->post('/dhiran/customers', ['first_name' => 'N', 'mobile' => '9000000603', 'state_code' => '400001'])->assertSessionHasErrors('state_code');
        $this->submitEdit(['first_name' => 'Wrong', 'mobile' => '9000000601', 'state_code' => '27'])->assertSessionHasNoErrors();
    }

    public function test_validation_matches_the_add_customer_form(): void
    {
        $this->submitEdit(['first_name' => '', 'mobile' => '123'])->assertSessionHasErrors(['first_name', 'mobile']);
        $this->submitEdit(['first_name' => 'A', 'mobile' => '9000000601', 'pan' => 'BAD'])->assertSessionHasErrors('pan');
        $this->assertSame('Wrong', $this->fresh()->first_name);
    }

    public function test_another_shops_customer_is_not_found_and_a_view_only_user_is_refused(): void
    {
        $other = self::createDhiranShop(['name' => 'Other Co']);
        DhiranSettings::getForShop($other->id)->update(['is_enabled' => true]);
        $stranger = self::userWithRole($other, ['name' => 'S', 'email' => 'stranger@x.test', 'password' => 'Synthetic-pass-12345', 'email_verified_at' => now()]);
        $this->actingAs($stranger)->get($this->url() . '/edit')->assertNotFound();
        $this->submitEdit(['first_name' => 'Hacked', 'mobile' => '9000000699'], $stranger)->assertNotFound();
        $this->assertSame('Wrong', $this->fresh()->first_name);

        $role = new Role(); $role->forceFill(['name' => 'view_only_test', 'display_name' => 'View only', 'shop_id' => $this->shop->id])->save();
        $role->permissions()->sync(Permission::where('name', 'dhiran.view')->pluck('id'));
        $viewer = User::create(['mobile_number' => '9000000610', 'password' => bcrypt('x'), 'realm' => 'dhiran', 'email' => 'v@x.test', 'is_active' => true,
            'email_verified_at' => now(), 'shop_id' => $this->shop->id, 'role_id' => $role->id]);
        $this->actingAs($viewer)->get($this->url() . '/edit')->assertForbidden();
        $this->submitEdit(['first_name' => 'Nope', 'mobile' => '9000000601'], $viewer)->assertForbidden();
        $this->assertSame('Wrong', $this->fresh()->first_name);
    }

    public function test_the_profile_offers_edit_to_people_who_can_create_customers(): void
    {
        $this->actingAs($this->owner)->get($this->url())->assertOk()->assertSee('/dhiran/borrowers/' . $this->customer->id . '/edit', false)->assertSee('Edit');
    }

    private function loanFor(Customer $c): DhiranLoan
    {
        return TenantContext::runFor($this->shop->id, function () use ($c) {
            $loan = app(DhiranService::class)->createLoan($this->shop, $c, [[
                'description' => 'Chain', 'metal_type' => 'gold', 'purity' => 22, 'gross_weight' => 50, 'rate_per_gram_at_pledge' => 6000,
            ]], ['principal_amount' => 100000, 'gold_rate_on_date' => 6000, 'interest_rate_monthly' => 2, 'interest_type' => 'flat', 'tenure_months' => 6]);
            $loan->forceFill(['kyc_pan' => 'ABCDE1234F'])->saveQuietly();
            return $loan->fresh();
        });
    }
}
