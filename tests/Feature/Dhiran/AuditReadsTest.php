<?php

namespace Tests\Feature\Dhiran;

use App\Models\Dhiran\DhiranLedgerEntry;
use App\Services\DhiranService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Tests\Support\AuditFixtures;
use Tests\TestCase;

class AuditReadsTest extends TestCase
{
    use AuditFixtures, RefreshDatabase;

    protected function tearDown(): void
    {
        Carbon::setTestNow();
        parent::tearDown();
    }

    public function test_looking_at_an_advance_loan_changes_nothing(): void
    {
        $this->auditShop(['advance_interest_enabled' => true]);
        $loan = $this->loan(['advance_interest_months' => 1]);
        Carbon::setTestNow(now()->addDays(10));

        $before = [$this->reload($loan)->getAttributes(), $this->in(fn () => DhiranLedgerEntry::count())];
        $amount = $this->in(fn (DhiranService $s) => $s->installmentAmount($this->reload($loan)));
        $this->get('http://127.0.0.1:8787/dhiran/' . $loan->id); // the web page
        $after = [$this->reload($loan)->getAttributes(), $this->in(fn () => DhiranLedgerEntry::count())];
        $this->assertSame($before, $after);

        // and the figure is the one the booked-then-read way gives
        $this->in(fn (DhiranService $s) => $s->accrueInterest($this->reload($loan)));
        $this->assertSame($amount, $this->in(fn (DhiranService $s) => $s->installmentAmount($this->reload($loan))));
    }
}
