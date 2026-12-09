<?php

namespace Tests\Feature\Dhiran;

use App\Models\Dhiran\DhiranLoan;
use App\Services\Dhiran\Notices;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Tests\Support\AuditFixtures;
use Tests\TestCase;

class AuditStagesTest extends TestCase
{
    use AuditFixtures, RefreshDatabase;

    protected function tearDown(): void
    {
        Carbon::setTestNow();
        Notices::forget();
        parent::tearDown();
    }

    /** One loan per place on the road to forfeiture, dates counted from the shop's today. */
    private function road(): array
    {
        $d = today();
        $at = fn (int $days) => $d->copy()->addDays($days)->toDateString();
        $cases = [
            'before maturity'      => ['maturity_date' => $at(5)],
            'on the maturity day'  => ['maturity_date' => $at(0)],
            'in grace'             => ['maturity_date' => $at(-3), 'grace_period_days' => 5],
            'last day of grace'    => ['maturity_date' => $at(-5), 'grace_period_days' => 5],
            'day after grace'      => ['maturity_date' => $at(-6), 'grace_period_days' => 5],
            'long after grace'     => ['maturity_date' => $at(-30), 'grace_period_days' => 5],
            'notice, waiting'      => ['maturity_date' => $at(-30), 'grace_period_days' => 5, 'forfeiture_notice_sent_at' => $at(-2) . ' 12:00:00', 'forfeiture_deadline' => $at(3)],
            'deadline today'       => ['maturity_date' => $at(-30), 'grace_period_days' => 5, 'forfeiture_notice_sent_at' => $at(-12) . ' 12:00:00', 'forfeiture_deadline' => $at(0)],
            'notice, no deadline'  => ['maturity_date' => $at(-30), 'grace_period_days' => 5, 'forfeiture_notice_sent_at' => $at(-10) . ' 23:30:00'],
        ];
        $ids = [];
        foreach ($cases as $name => $columns) {
            $ids[$name] = $this->loan()->id;
            DB::table('dhiran_loans')->where('id', $ids[$name])->update($columns);
        }

        return $ids;
    }

    public function test_the_page_the_lists_and_the_risk_scope_agree_on_every_stage(): void
    {
        // 01:30 on the 11th in India, still the 10th in UTC: the day the shop sees is the one that counts
        Carbon::setTestNow(Carbon::parse('2026-12-10 20:00:00', 'UTC'));
        $this->auditShop(['forfeiture_notice_days' => 10]);
        $ids = $this->road();
        $in = fn (callable $scope) => $this->in(fn () => $scope(DhiranLoan::query())->pluck('id')->all());
        $notice = $in(fn ($q) => Notices::forfeitWhere($q, 'notice', $this->shop->id));
        $waiting = $in(fn ($q) => Notices::forfeitWhere($q, 'waiting', $this->shop->id));
        $ready = $in(fn ($q) => Notices::forfeitWhere($q, 'ready', $this->shop->id));
        $risk = $in(fn ($q) => $q->defaultRisk());

        foreach ($ids as $name => $id) {
            $stage = $this->in(fn () => DhiranLoan::findOrFail($id)->forfeitureStage());
            $this->assertSame($stage === 'notice_due', in_array($id, $notice, true), "$name: notice list vs $stage");
            $this->assertSame($stage === 'notice_sent', in_array($id, $waiting, true), "$name: waiting list vs $stage");
            $this->assertSame($stage === 'ready', in_array($id, $ready, true), "$name: ready list vs $stage");
            $this->assertSame(in_array($stage, ['notice_due', 'notice_sent', 'ready'], true), in_array($id, $risk, true), "$name: default risk vs $stage");
        }
    }

    public function test_the_notices_say_when_a_notice_is_out_and_when_interest_has_not_been_paid(): void
    {
        $this->auditShop(['forfeiture_notice_days' => 10, 'advance_interest_enabled' => true]);
        $waiting = $this->loan();
        DB::table('dhiran_loans')->where('id', $waiting->id)->update(['maturity_date' => today()->subDays(30)->toDateString(), 'forfeiture_notice_sent_at' => today()->subDay()->toDateTimeString(), 'forfeiture_deadline' => today()->addDays(9)->toDateString()]);
        $behind = $this->loan();
        DB::table('dhiran_loans')->where('id', $behind->id)->update(['outstanding_interest' => 2000]); // a full month at 2% on 100000
        $advance = $this->loan(['advance_interest_months' => 1]);
        DB::table('dhiran_loans')->where('id', $advance->id)->update(['outstanding_interest' => 5000]);
        Notices::forget();

        $rows = collect(Notices::forShop($this->shop->id))->keyBy('key');

        $this->assertSame(1, $rows['forfeit_waiting']['count'] ?? 0);
        $this->assertSame(1, $rows['interest_unpaid']['count'] ?? 0, 'a paid-in-advance loan has its own installment notices');
        $this->assertSame([$behind->id], $this->in(fn () => \App\Services\Dhiran\DhiranListFilters::fromRequest(request()->merge(['interest' => 'unpaid']))->applyToLoans(DhiranLoan::query())->pluck('id')->all()));
    }
}
