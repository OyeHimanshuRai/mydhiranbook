<?php

namespace App\Services\Dhiran;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\DB;

/**
 * What loans paid out and earned, read from the payment rows (the money that moved) and signed by direction,
 * so a reversal or a refund takes it back. A renewed or paper-book loan has no payout row, so nothing counts twice.
 */
class LoanEarnings
{
    private const SIGN = "(case when direction = 'out' then -1 else 1 end)";

    private const SUMS = [
        'disbursed' => "case when type = 'disbursement' then amount when type = 'cancellation' then -amount else 0 end",
        'earned_interest' => 'interest_component * ' . self::SIGN,
        'earned_penalty' => 'penalty_component * ' . self::SIGN,
        'earned_fees' => 'processing_fee_component * ' . self::SIGN,
    ];

    /** @return array{disbursed: float, interest: float, penalty: float, fees: float} over every loan the query matches */
    public static function totals(Builder $loans): array
    {
        $ids = (clone $loans)->reorder()->toBase()->select('dhiran_loans.id');
        $select = collect(self::SUMS)->map(fn ($sql, $as) => "coalesce(sum($sql), 0) as $as")->implode(', ');
        $row = DB::table('dhiran_payments')->whereIn('dhiran_loan_id', $ids)->selectRaw($select)->first();

        return ['disbursed' => (float) $row->disbursed, 'interest' => (float) $row->earned_interest,
            'penalty' => (float) $row->earned_penalty, 'fees' => (float) $row->earned_fees];
    }

    /** Adds disbursed / earned_interest / earned_penalty / earned_fees to each loan row. */
    public static function select(Builder $loans): Builder
    {
        if ($loans->getQuery()->columns === null) {
            $loans->select('dhiran_loans.*');
        }
        foreach (self::SUMS as $as => $sql) {
            $loans->selectRaw("(select coalesce(sum($sql), 0) from dhiran_payments p where p.dhiran_loan_id = dhiran_loans.id) as $as");
        }

        return $loans;
    }
}
