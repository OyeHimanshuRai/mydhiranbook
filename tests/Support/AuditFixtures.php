<?php

namespace Tests\Support;

use App\Models\Customer;
use App\Models\Dhiran\DhiranAttachment;
use App\Models\Dhiran\DhiranLoan;
use App\Models\Dhiran\DhiranSettings;
use App\Models\Shop;
use App\Models\User;
use App\Services\DhiranService;
use App\Support\TenantContext;

/** One shop, owner, manager and staff on their real default roles, and plain loans to act on. */
trait AuditFixtures
{
    protected Shop $shop;
    protected User $owner;
    protected User $manager;
    protected User $staff;
    protected Customer $customer;

    protected function auditShop(array $settings = []): void
    {
        $this->shop = self::createDhiranShop(['name' => 'Audit Co']);
        DhiranSettings::getForShop($this->shop->id)->update($settings + [
            'is_enabled' => true, 'processing_fee_value' => 0, 'default_min_lock_months' => 0, 'default_min_interest_months' => 0,
            'default_penalty_rate_monthly' => 0, 'forfeiture_notice_days' => 0, 'grace_period_days' => 0, 'min_loan_amount' => 1,
        ]);
        foreach (['owner', 'manager', 'staff'] as $i => $role) {
            $this->{$role} = self::userWithRole($this->shop, ['name' => ucfirst($role), 'email' => "$role@audit.test", 'password' => 'x',
                'mobile_number' => "939002000$i", 'realm' => 'dhiran', 'is_active' => true, 'email_verified_at' => now()], $role);
        }
        $this->customer = $this->in(fn () => Customer::create(['first_name' => 'Asha', 'last_name' => 'Audit', 'mobile' => '9817770002']));
    }

    /** Runs $fn in the shop's tenant context, signed in as $as (the owner unless told). */
    protected function in(callable $fn, ?User $as = null)
    {
        return TenantContext::runFor($this->shop->id, function () use ($fn, $as) {
            if ($user = $as ?? ($this->owner ?? null)) {
                $this->actingAs($user);
            }

            return $fn(app(DhiranService::class));
        });
    }

    /** 100,000 at 2% a month on one 100 g chain, 12 months unless told. */
    protected function loan(array $params = [], array $item = []): DhiranLoan
    {
        return $this->in(fn (DhiranService $s) => $s->createLoan($this->shop, $this->customer, [$item + [
            'description' => 'Chain', 'metal_type' => 'gold', 'purity' => 22, 'gross_weight' => 100, 'rate_per_gram_at_pledge' => 7000,
        ]], $params + ['principal_amount' => 100000, 'gold_rate_on_date' => 7000, 'interest_rate_monthly' => 2, 'interest_type' => 'flat',
            'tenure_months' => 12, 'created_by' => $this->owner->id]));
    }

    protected function reload(DhiranLoan $loan): DhiranLoan
    {
        return DhiranLoan::withoutGlobalScopes()->findOrFail($loan->id);
    }

    protected function attach(DhiranLoan $loan, string $type): DhiranAttachment
    {
        return $this->in(fn () => DhiranAttachment::create(['shop_id' => $this->shop->id, 'owner_type' => DhiranAttachment::OWNER_LOAN, 'owner_id' => $loan->id,
            'document_type' => $type, 'file_disk' => 'local', 'file_path' => "dhiran/x/{$loan->id}-$type.png", 'original_name' => "$type.png", 'mime_type' => 'image/png', 'size_bytes' => 1]));
    }

    protected function refused(callable $fn, string $needle): void
    {
        try {
            $this->in($fn);
        } catch (\LogicException $e) {
            $this->assertStringContainsString($needle, $e->getMessage());

            return;
        }
        $this->fail("Expected a refusal containing \"$needle\"");
    }
}
