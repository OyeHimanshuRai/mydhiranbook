<?php

namespace Tests\Feature\Dhiran;

use App\Services\Dhiran\LoanActions;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\Support\AuditFixtures;
use Tests\TestCase;

/** Logic audit 2026-12-08, P2-1/P2-2: the server says which actions work now and why the others do not; small amounts can be paid. */
class AuditActionsTest extends TestCase
{
    use AuditFixtures, RefreshDatabase;

    private const HOST = 'http://localhost';

    protected function setUp(): void
    {
        parent::setUp();
        $this->auditShop();
    }

    public function test_a_healthy_new_loan_says_why_renew_and_pay_interest_are_off(): void
    {
        $loan = $this->loan();
        $states = $this->in(fn () => LoanActions::for($this->reload($loan), $this->owner));

        $this->assertStringContainsString('Renewal opens on', $states['renew']);
        $this->assertSame('No interest or penalty is due today.', $states['pay_interest']);
        $this->assertNull($states['repay']);
        $this->assertNull($states['pre_close']);
        $this->assertArrayNotHasKey('send_notice', $states);
    }

    public function test_a_locked_loan_says_when_it_can_be_pre_closed(): void
    {
        $loan = $this->loan(['min_lock_months' => 3]);
        $states = $this->in(fn () => LoanActions::for($this->reload($loan), $this->owner));

        $this->assertStringContainsString('lock period', $states['pre_close']);
    }

    public function test_the_web_page_disables_renew_and_shows_the_reason(): void
    {
        $loan = $this->loan();

        $this->in(fn () => $this->get(self::HOST . "/dhiran/loans/{$loan->id}"))->assertOk()
            ->assertSee('Renewal opens on')
            ->assertDontSee("getElementById('renewModal').showModal()", false);
    }

    public function test_less_than_one_rupee_can_be_paid(): void
    {
        $loan = $this->loan(['principal_amount' => 100]);

        $this->in(fn () => $this->post(self::HOST . "/dhiran/loans/{$loan->id}/repay", ['amount' => '0.50', 'payment_method' => 'cash', 'idempotency_key' => 'audit-half-rupee-1']))
            ->assertSessionHasNoErrors()->assertSessionHas('success');
        $this->assertEquals(99.50, (float) $this->reload($loan)->outstanding_principal);
    }
}
