<?php

namespace Tests\Feature\Dhiran;

use App\Models\Dhiran\DhiranSettings;
use App\Support\TenantContext;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class ServerDraftTest extends TestCase
{
    use RefreshDatabase;

    private function owner(string $name)
    {
        $shop = self::createDhiranShop(['name' => $name]);
        TenantContext::runFor($shop->id, fn () => DhiranSettings::getForShop($shop->id)->update(['is_enabled' => true]));

        return self::userWithRole($shop, ['name' => $name, 'email' => $name . '@draft.test', 'password' => 'Synthetic-pass-12345', 'email_verified_at' => now()]);
    }

    private function writeDraft(string $form, array $fields)
    {
        $generation = $this->getJson('/dhiran/drafts/' . $form)->json('generation');

        return $this->putJson('/dhiran/drafts/' . $form, ['generation' => $generation, 'fields' => $fields]);
    }

    public function test_drafts_live_on_server_and_are_isolated_and_expire(): void
    {
        $owner = $this->owner('one');
        $other = $this->owner('two');
        $this->actingAs($owner);
        $this->writeDraft('new-loan', [['n' => 'principal_amount', 'v' => '5000']])->assertOk();
        $this->actingAs($other)->getJson('/dhiran/drafts/new-loan')->assertOk()->assertJsonPath('draft', null);
        $this->actingAs($owner)->getJson('/dhiran/drafts/new-loan')->assertOk()->assertJsonPath('draft.fields.0.v', '5000');
        $sameShop = self::userWithRole($owner->shop, ['name' => 'Colleague', 'email' => 'colleague@draft.test', 'password' => 'Synthetic-pass-12345', 'email_verified_at' => now()]);
        $this->actingAs($sameShop)->getJson('/dhiran/drafts/new-loan')->assertOk()->assertJsonPath('draft', null);
        $this->travel(25)->hours();
        $this->actingAs($owner)->getJson('/dhiran/drafts/new-loan')->assertOk()->assertJsonPath('draft', null);
    }

    public function test_server_excludes_identity_tokens_and_calculated_fields_even_in_crafted_requests(): void
    {
        $this->actingAs($this->owner('privacy'));
        $this->writeDraft('new-loan', array_map(
            fn ($n) => ['n' => $n, 'v' => 'secret'],
            ['pan', 'aadhaar', '_token', 'customer_id', 'items[0][loan_value]', 'items[0][market_value]', 'processing_fee', '#it-purity-custom-0', 'principal_amount']
        ))->assertOk();
        $this->getJson('/dhiran/drafts/new-loan')->assertOk()->assertJsonCount(3, 'draft.fields')
            ->assertJsonPath('draft.fields.0.n', 'items[0][market_value]')
            ->assertJsonPath('draft.fields.1.n', '#it-purity-custom-0')
            ->assertJsonPath('draft.fields.2.n', 'principal_amount');
    }

    public function test_discard_and_failed_submit_recovery(): void
    {
        $this->actingAs($this->owner('recovery'));
        $this->writeDraft('new-borrower', [['n' => 'first_name', 'v' => 'Draft']])->assertOk();
        $this->postJson('/dhiran/customers', [])->assertUnprocessable();
        $this->getJson('/dhiran/drafts/new-borrower')->assertJsonPath('draft.fields.0.v', 'Draft');
        $generation = $this->getJson('/dhiran/drafts/new-borrower')->json('generation');
        $this->deleteJson('/dhiran/drafts/new-borrower', ['generation' => $generation])->assertOk();
        $this->getJson('/dhiran/drafts/new-borrower')->assertJsonPath('draft', null);
    }

    public function test_successful_borrower_save_clears_its_draft(): void
    {
        $this->actingAs($this->owner('saved'));
        $this->writeDraft('new-borrower', [['n' => 'first_name', 'v' => 'Saved']])->assertOk();
        $this->post('/dhiran/customers', ['first_name' => 'Saved', 'mobile' => '9815590099'])->assertSessionHasNoErrors();
        $this->getJson('/dhiran/drafts/new-borrower')->assertOk()->assertJsonPath('draft', null);
    }

    public function test_late_draft_write_cannot_resurrect_a_successfully_saved_form(): void
    {
        $this->actingAs($this->owner('late'));
        $generation = $this->getJson('/dhiran/drafts/new-borrower')->json('generation');
        $pending = ['generation' => $generation, 'fields' => [['n' => 'first_name', 'v' => 'Late']]];
        $this->putJson('/dhiran/drafts/new-borrower', $pending)->assertOk();
        $this->post('/dhiran/customers', ['first_name' => 'Late', 'mobile' => '9815590098'])->assertSessionHasNoErrors();
        $this->putJson('/dhiran/drafts/new-borrower', $pending)->assertConflict();
        $this->getJson('/dhiran/drafts/new-borrower')->assertJsonPath('draft', null);
    }

    public function test_discard_rejects_late_writes_and_old_tabs_cannot_delete_a_new_draft(): void
    {
        $this->actingAs($this->owner('discarded'));
        $url = '/dhiran/drafts/new-borrower';
        $generation = $this->getJson($url)->json('generation');
        $old = ['generation' => $generation, 'fields' => [['n' => 'first_name', 'v' => 'Old']]];
        $this->putJson($url, $old)->assertOk();
        $next = $this->deleteJson($url, ['generation' => $generation])->assertOk()->json('generation');
        $this->putJson($url, $old)->assertConflict();
        $this->getJson($url)->assertJsonPath('draft', null);
        $this->putJson($url, ['generation' => $next, 'fields' => [['n' => 'first_name', 'v' => 'New']]])->assertOk();
        $this->deleteJson($url, ['generation' => $generation])->assertConflict();
        $this->getJson($url)->assertJsonPath('draft.fields.0.v', 'New');
    }

    public function test_bad_draft_shapes_and_unknown_keys_are_refused(): void
    {
        $this->actingAs($this->owner('bad'))->putJson('/dhiran/drafts/new-loan', ['fields' => [['n' => [], 'v' => []]]])->assertUnprocessable();
        $this->putJson('/dhiran/drafts/unknown', ['fields' => []])->assertNotFound();
    }
}
