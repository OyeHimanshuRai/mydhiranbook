<?php

namespace Tests\Feature\Adversarial;

use Tests\Feature\Admin\AdminTestCase;
use Tests\Support\OnboardingFixtures;
use App\Models\Dhiran\DhiranSettings;
use App\Support\TenantContext;

class InputBoundaryAuditTest extends AdminTestCase
{
    use OnboardingFixtures;

    public function test_validation_keeps_good_input_and_nested_rows_but_never_passwords_or_bad_array_fields(): void
    {
        \Illuminate\Support\Facades\Route::post('/_audit/old-input', function (\Illuminate\Http\Request $request) {
            $request->validate(['email' => 'required|string', 'items' => 'required|array', 'items.*.description' => 'required|string']);
        })->middleware('web');
        $this->post('/_audit/old-input', ['email' => ['bad'], 'name' => "O'Neil <text>", 'password' => 'secret',
            'items' => [['description' => ['bad'], 'gross_weight' => '20'], ['description' => 'Good ring']]])->assertSessionHasErrors(['email', 'items.0.description']);
        $old = session()->getOldInput();
        $this->assertArrayNotHasKey('email', $old);
        $this->assertArrayNotHasKey('password', $old);
        $this->assertSame("O'Neil <text>", $old['name']);
        $this->assertSame('20', $old['items'][0]['gross_weight']);
        $this->assertArrayNotHasKey('description', $old['items'][0]);
        $this->assertSame('Good ring', $old['items'][1]['description']);
    }

    public function test_invalid_array_values_can_be_redisplayed_after_validation(): void
    {
        $results = [];
        foreach ([['/login', '/login', 'email'], ['/register', '/register', 'name'], ['/register', '/register', 'email'], ['/forgot-password', '/forgot-password', 'email'], ['/reset-password', '/reset-password/demo', 'email'], ['/admin/login', '/admin/login', 'email'], ['/admin/forgot-password', '/admin/forgot-password', 'email'], ['/admin/reset-password', '/admin/reset-password/demo', 'email']] as [$post, $form, $field]) {
            $this->flushSession();
            $this->from($form)->post($post, [$field => ['probe']])->assertRedirect();
            $results[$post.' invalid '.$field.' then GET form'] = $this->get($form)->status();
        }
        $this->assertSame([], array_filter($results, fn ($status) => $status >= 500), json_encode($results, JSON_PRETTY_PRINT));
    }

    public function test_shop_forms_can_redisplay_invalid_array_values(): void
    {
        $shop = self::createDhiranShop(['name' => 'Form input audit']);
        TenantContext::runFor($shop->id, fn () => DhiranSettings::getForShop($shop->id)->update(['is_enabled' => true]));
        $owner = self::userWithRole($shop, ['name' => 'Form audit owner', 'email' => 'forms@example.test', 'password' => 'Synthetic-pass-12345', 'email_verified_at' => now()]);
        $results = [];
        foreach ([
            ['POST', '/dhiran/customers', '/dhiran/borrowers/create', ['first_name' => ['probe']]],
            ['POST', '/dhiran', '/dhiran/create', ['notes' => ['probe'], 'idempotency_key' => 'audit-new-loan']],
            ['POST', '/dhiran/old-loans', '/dhiran/old-loans/create', ['borrower' => ['first_name' => ['probe']], 'idempotency_key' => 'audit-old-loan']],
            ['POST', '/staff', '/staff/create', ['name' => ['probe']]],
            ['PATCH', '/dhiran/settings/receipt', '/dhiran/settings/receipt', ['receipt_terms_text' => ['probe']]],
            ['PATCH', '/dhiran/settings', '/dhiran/settings', ['default_interest_rate_monthly' => ['probe']]],
        ] as [$method, $post, $form, $payload]) {
            $this->flushSession();
            $this->actingAs($owner)->get($form)->assertOk();
            $response = $this->from($form)->call($method, $post, $payload);
            $results[$post.' invalid value then GET '.$form] = $response->isRedirect() ? $this->get($form)->status() : $response->status();
        }
        $this->assertSame([], array_filter($results, fn ($status) => $status >= 500), json_encode($results, JSON_PRETTY_PRINT));
    }

    public function test_malformed_query_and_route_values_never_cause_server_errors(): void
    {
        $results = [];
        foreach (['/reset-password/demo?email[]=probe', '/admin/reset-password/demo?email[]=probe'] as $url) {
            $results['GET '.$url] = $this->getJson($url)->status();
        }
        $shop = self::createDhiranShop(['name' => 'Input boundary audit']);
        TenantContext::runFor($shop->id, fn () => DhiranSettings::getForShop($shop->id)->update(['is_enabled' => true]));
        $owner = self::userWithRole($shop, ['name' => 'Audit owner', 'email' => 'audit-owner@example.test', 'password' => 'Synthetic-pass-12345', 'email_verified_at' => now()]);
        $this->actingAs($owner);
        foreach (['/dhiran/loans/not-a-number', '/dhiran/borrowers/not-a-number', '/dhiran/items/not-a-number', '/dhiran/attachments/not-a-number', '/staff/not-a-number/edit', '/dhiran/loans/999999999999999999999999999999999', '/dhiran/create?customer_id[]=probe', '/dhiran/loans?per_page[]=probe', '/dhiran/borrowers?show[]=probe'] as $url) {
            $results['GET '.$url] = $this->getJson($url)->status();
        }
        $results['PATCH /settings/roles/not-a-number'] = $this->patchJson('/settings/roles/not-a-number', ['permissions' => []])->status();
        $this->signIn($this->admin());
        foreach ([['GET', '/admin/shops/not-a-number'], ['PATCH', '/admin/shops/not-a-number'], ['POST', '/admin/requests/not-a-number/approve'], ['POST', '/admin/requests/not-a-number/reject'], ['POST', '/admin/shops/not-a-number/extend'], ['POST', '/admin/shops/not-a-number/subscription'], ['POST', '/admin/shops/not-a-number/subscription/terminate'], ['PATCH', '/admin/plans/not-a-number'], ['PATCH', '/admin/accounts/not-a-number']] as [$method, $url]) {
            $results[$method.' '.$url] = $this->json($method, $url, [])->status();
        }
        $failures = array_filter($results, fn ($status) => $status >= 500);
        $this->assertSame([], $failures, json_encode($results, JSON_PRETTY_PRINT));
    }
}
