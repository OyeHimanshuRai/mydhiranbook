<?php

namespace App\Services\Dhiran;

use App\Models\Dhiran\DhiranLoan;
use App\Models\User;
use App\Services\DhiranService;

/**
 * Which actions a loan offers this user, and why the ones that would fail are off. The web page and the phone both
 * read this, so a button can never promise what DhiranService will refuse.
 */
class LoanActions
{
    /**
     * @return array<string, ?string> action => null when it works now, or the sentence saying why not.
     *                                An action the user may not do, or that has no meaning in this state, is absent.
     */
    public static function for(DhiranLoan $loan, User $user): array
    {
        $out = [];
        if ($loan->status === 'pending_evidence') {
            if ($user->can('dhiran.create')) {
                $out['activate'] = app(DhiranService::class)->evidenceStatus($loan)['ok'] ? null : 'Upload the pledged-item photo and the borrower ID proof first.';
            }
            if ($user->can('dhiran.cancel')) {
                $out['cancel'] = null;
            }

            return $out;
        }
        if ($loan->status !== 'active') {
            return $out;
        }

        if ($user->can('dhiran.pay')) {
            $accrued = $loan->interest_accrued_through?->gte(today()); // an older date may hide interest not yet booked
            $interestDue = (float) $loan->outstanding_interest + (float) $loan->outstanding_penalty;
            $out['pay_interest'] = $accrued && $interestDue < 0.01 ? 'No interest or penalty is due today.' : null;
            $out['repay'] = $accrued && $loan->totalOutstanding() < 0.01 ? 'Nothing is owed on this loan.' : null;
            if ($due = $loan->nextInstallmentDue()) {
                $out['pay_installment'] = $due->lte(today()->addDays(7)) ? null : "The next installment is not due yet (due {$due->format('d M Y')}).";
            }
            $out['pre_close'] = $loan->canPreClose() ? null
                : 'This loan is in its lock period until ' . $loan->loan_date->copy()->addMonthsNoOverflow($loan->min_lock_months)->format('d M Y') . '.';
        }
        if ($user->can('dhiran.release')) {
            $out['release_item'] = null;
        }
        if ($user->can('dhiran.renew')) {
            $out['renew'] = $loan->renewBlockedReason();
        }
        if ($user->can('dhiran.forfeit')) {
            if ($loan->forfeitureNoticeDue()) {
                $out['send_notice'] = null;
            }
            if ($loan->canExecuteForfeit()) {
                $out['forfeit'] = null;
            }
        }
        if ($loan->brought_forward && $user->can('dhiran.cancel') && ! $loan->payments()->exists()) {
            $out['cancel'] = null;
        }

        return $out;
    }
}
