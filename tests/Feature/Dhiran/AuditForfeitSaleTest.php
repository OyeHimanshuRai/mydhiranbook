<?php

namespace Tests\Feature\Dhiran;

use App\Models\Dhiran\DhiranCashEntry;
use App\Models\Dhiran\DhiranItemSale;
use App\Models\Dhiran\DhiranLoan;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\Support\AuditFixtures;
use Tests\TestCase;

/** Owner 2026-12-08: selling a forfeited item needs the owner's explicit confirmation, so nothing is marked sold by mistake. */
class AuditForfeitSaleTest extends TestCase
{
    use AuditFixtures, RefreshDatabase;

    private const HOST = 'http://localhost';

    protected function setUp(): void
    {
        parent::setUp();
        $this->auditShop();
        $this->owner->forceFill(['password' => bcrypt('Owner-pass-1')])->save();
    }

    /** A forfeited loan owing 100,000 principal plus the interest of one month and ten days. */
    private function forfeited(): DhiranLoan
    {
        $loan = $this->loan(['tenure_months' => 1]);
        $this->travelTo($loan->maturity_date->copy()->addDays(10));
        $this->in(fn ($s) => $s->sendForfeitureNotice($this->reload($loan)));
        $this->in(fn ($s) => $s->executeForfeit($this->reload($loan)));

        return $this->reload($loan);
    }

    private function item(DhiranLoan $loan)
    {
        return $loan->items()->withoutGlobalScopes()->firstOrFail();
    }

    private function url(DhiranLoan $loan): string
    {
        return self::HOST . "/dhiran/loans/{$loan->id}/items/{$this->item($loan)->id}/sell";
    }

    private function cash(DhiranLoan $loan, string $source): float
    {
        return (float) DhiranCashEntry::withoutGlobalScopes()->where('dhiran_loan_id', $loan->id)->where('source_type', $source)->sum('amount');
    }

    public function test_a_sale_without_the_confirmation_and_password_is_refused(): void
    {
        $loan = $this->forfeited();

        $this->in(fn () => $this->post($this->url($loan), ['sale_value' => 150000]))->assertSessionHasErrors(['confirm', 'password']);
        $this->in(fn () => $this->post($this->url($loan), ['sale_value' => 150000, 'confirm' => 1, 'password' => 'wrong']))->assertSessionHasErrors('password');
        $this->assertSame(0, DhiranItemSale::withoutGlobalScopes()->count());
    }

    public function test_only_the_owner_may_sell(): void
    {
        $loan = $this->forfeited();

        $this->in(fn () => $this->post($this->url($loan), ['sale_value' => 150000, 'confirm' => 1, 'password' => 'x']), $this->manager)->assertForbidden();
        $this->assertSame(0, DhiranItemSale::withoutGlobalScopes()->count());
    }

    public function test_the_review_screen_shows_item_dues_sale_value_and_surplus(): void
    {
        $loan = $this->forfeited();
        $dues = $this->in(fn ($s) => $s->saleQuote($this->item($loan), 150000));

        $this->in(fn () => $this->get($this->url($loan) . '?sale_value=150000'))->assertOk()
            ->assertSee('Chain')->assertSee($loan->loan_number)
            ->assertSee(\App\Support\IndianNumber::format($dues['dues'], 2))
            ->assertSee('1,50,000.00')
            ->assertSee(\App\Support\IndianNumber::format($dues['surplus'], 2));
        $this->assertSame(0, DhiranItemSale::withoutGlobalScopes()->count());
    }

    public function test_a_confirmed_sale_books_the_money_and_the_surplus_is_paid_out_once(): void
    {
        $loan = $this->forfeited();

        $this->in(fn () => $this->post($this->url($loan), ['sale_value' => 150000, 'confirm' => 1, 'password' => 'Owner-pass-1', 'payment_method' => 'cash']))->assertSessionHas('success');

        $sale = DhiranItemSale::withoutGlobalScopes()->firstOrFail();
        $this->assertGreaterThan(100000, (float) $sale->dues_recovered);
        $this->assertEquals(150000 - (float) $sale->dues_recovered, (float) $sale->surplus);
        $this->assertEquals(150000, $this->cash($loan, 'forfeiture_sale'));
        $this->assertEquals(0, $this->cash($loan, 'surplus_refund'), 'owed, not yet paid');
        $this->refused(fn ($s) => $s->sellForfeitedItem($this->item($loan), 1), 'already sold');

        $pay = self::HOST . "/dhiran/loans/{$loan->id}/sales/{$sale->id}/surplus";
        $this->in(fn () => $this->post($pay, ['confirm' => 1, 'payment_method' => 'cash']))->assertSessionHas('success');
        $this->in(fn () => $this->post($pay, ['confirm' => 1, 'payment_method' => 'cash']))->assertSessionHas('error');
        $this->assertEquals((float) $sale->surplus, $this->cash($loan, 'surplus_refund'));
    }

    public function test_a_sale_below_the_dues_records_the_shortfall(): void
    {
        $loan = $this->forfeited();
        $dues = $this->in(fn ($s) => $s->saleQuote($this->item($loan), 60000))['dues'];

        $sale = $this->in(fn ($s) => $s->sellForfeitedItem($this->item($loan), 60000));

        $this->assertEquals(60000, (float) $sale->dues_recovered);
        $this->assertEquals(0, (float) $sale->surplus);
        $this->assertEquals(round($dues - 60000, 2), (float) $sale->shortfall_after);
    }

    public function test_an_item_that_is_not_forfeited_cannot_be_sold(): void
    {
        $loan = $this->loan();

        $this->refused(fn ($s) => $s->sellForfeitedItem($this->item($loan), 1000), 'forfeited');
    }
}
