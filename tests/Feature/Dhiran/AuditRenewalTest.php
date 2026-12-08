<?php

namespace Tests\Feature\Dhiran;

use App\Models\Dhiran\DhiranAttachment;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\Support\AuditFixtures;
use Tests\TestCase;

/** Logic audit 2026-12-08, P1-1..3: when a loan may be renewed and what the renewed loan carries over. */
class AuditRenewalTest extends TestCase
{
    use AuditFixtures, RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->auditShop();
    }

    public function test_a_healthy_loan_cannot_be_renewed(): void
    {
        $loan = $this->loan();

        $this->refused(fn ($s) => $s->renewLoan($this->reload($loan)), 'Renewal opens on');
        $this->assertSame('active', $this->reload($loan)->status);
    }

    public function test_renewal_opens_seven_days_before_maturity_and_stays_open_after_it(): void
    {
        $loan = $this->loan(['tenure_months' => 1]);
        $maturity = $loan->maturity_date->copy();

        $this->travelTo($maturity->copy()->subDays(8));
        $this->refused(fn ($s) => $s->renewLoan($this->reload($loan)), 'Renewal opens on');

        $this->travelTo($maturity->copy()->subDays(7));
        $this->assertNull($this->reload($loan)->renewBlockedReason());

        $this->travelTo($maturity->copy()->addDays(40));
        $new = $this->in(fn ($s) => $s->renewLoan($this->reload($loan)));
        $this->assertSame('active', $new->status);
    }

    public function test_the_renewed_loan_does_not_charge_minimum_interest_or_lock_a_second_time(): void
    {
        $loan = $this->loan(['tenure_months' => 1, 'min_interest_months' => 2, 'min_lock_months' => 1]);
        $this->travelTo($loan->maturity_date->copy());
        $new = $this->in(fn ($s) => $s->renewLoan($this->reload($loan)));

        $this->assertSame(0, (int) $new->min_interest_months);
        $this->assertSame(0, (int) $new->min_lock_months);
        $paid = $this->in(fn ($s) => $s->preCloseLoan($this->reload($new)));
        $this->assertEquals(100000.00, (float) $paid->amount); // same day: principal only
    }

    public function test_loan_owned_evidence_moves_to_the_renewed_loan(): void
    {
        $loan = $this->loan(['tenure_months' => 1]);
        $photo = $this->attach($loan, 'item_photo');
        $proof = $this->attach($loan, 'id_proof_front');
        $this->travelTo($loan->maturity_date->copy());

        $new = $this->in(fn ($s) => $s->renewLoan($this->reload($loan)));

        foreach ([$photo, $proof] as $a) {
            $this->assertSame($new->id, (int) DhiranAttachment::withoutGlobalScopes()->findOrFail($a->id)->owner_id);
        }
        $this->assertTrue($this->in(fn ($s) => $s->evidenceStatus($this->reload($new)))['ok']);
    }

    /** Owner 2026-12-08: a defaulted loan's items are never blocked; paying in full still releases them, notice or not. */
    public function test_a_defaulted_loan_can_still_be_paid_off_and_its_items_released(): void
    {
        $penalty = ['tenure_months' => 1, 'penalty_rate_monthly' => 1];
        foreach (['preClose', 'repay', 'release'] as $way) {
            $this->travelBack();
            $loan = $this->loan($penalty);
            $this->travelTo($loan->maturity_date->copy()->addDays(10));
            $this->in(fn ($s) => $s->sendForfeitureNotice($this->reload($loan)));
            $this->assertSame('ready', $this->reload($loan)->forfeitureStage(), $way);

            $this->in(function ($s) use ($loan, $way) {
                $s->accrueInterest($l = $this->reload($loan));
                $due = $l->totalOutstanding();
                $this->assertGreaterThan(0, (float) $l->outstanding_penalty);
                match ($way) {
                    'preClose' => $s->preCloseLoan($l),
                    'repay' => $s->recordPayment($l, $due),
                    'release' => $s->releaseItem($l, $l->items()->first(), $due, 'cash', ''),
                };
            });

            $done = $this->reload($loan);
            $this->assertSame('closed', $done->status, $way);
            $this->assertSame('released', $done->items()->withoutGlobalScopes()->first()->status, $way);
        }
    }
}
