<?php

namespace App\Services\Dhiran;

use App\Models\Dhiran\DhiranSettings;
use App\Services\DhiranService;
use App\Services\MetalRegistry;
use App\Support\IndianNumber;

final class LoanPreview
{
    public function create(DhiranSettings $settings, array $input): array
    {
        LoanRates::validatePrecision(['interest_rate_monthly' => $input['interest_rate_monthly'] ?? $settings->default_interest_rate_monthly]);
        if (! empty($input['apply_gold_rate'])) {
            $input['items'] = DhiranCollateral::applyGoldRate($input['items'] ?? [], (float) ($input['gold_rate_on_date'] ?? 0), (float) ($input['previous_gold_rate'] ?? 0));
        }
        $principal = (float) ($input['principal_amount'] ?? 0);
        $rate = (float) ($input['interest_rate_monthly'] ?? $settings->default_interest_rate_monthly);
        $tenure = (int) ($input['tenure_months'] ?? $settings->default_tenure_months);
        $ltv = $principal >= (float) $settings->high_value_threshold ? (float) $settings->high_value_ltv_ratio : (float) $settings->default_ltv_ratio;
        $items = [];
        foreach ($input['items'] ?? [] as $item) {
            $v = DhiranCollateral::value($item, false)['item'];
            $metal = $v['metal_type'];
            $purity = $v['purity'];
            $multiplier = $metal === 'other' ? 0 : MetalRegistry::fineWeightMultiplier($metal, $purity);
            $note = '';
            if ($metal !== 'other') {
                $note = ! $purity ? (($item['purityPick'] ?? '') === 'other' ? 'Enter the purity.' : '')
                    : (! MetalRegistry::purityInRange($metal, $purity)
                        ? ($metal === 'silver' ? 'Silver purity is 100 to 999.99.' : 'Gold purity is 1 to 24 karat.')
                        : ($metal === 'silver' ? $purity : $purity . 'K') . ' = ' . number_format($multiplier * 100, 2, '.', '') . ' % pure');
            }
            $items[] = [
                'rate_per_gram_at_pledge' => (float) ($item['rate_per_gram_at_pledge'] ?? 0),
                'net_metal_weight' => $v['net_metal_weight'], 'fine_weight' => $v['fine_weight'],
                'market_value' => $v['market_value'], 'loan_value' => round($v['market_value'] * $ltv / 100, 2),
                'purity_note' => $note,
                'stone_too_heavy' => (float) ($item['gross_weight'] ?? 0) > 0 && $v['net_metal_weight'] <= 0,
            ];
        }
        $market = array_sum(array_column($items, 'market_value'));
        $atLtv = fn (float $ratio) => array_sum(array_map(fn ($i) => round($i['market_value'] * $ratio / 100, 2), $items));
        $low = $atLtv((float) $settings->default_ltv_ratio);
        $high = $atLtv((float) $settings->high_value_ltv_ratio);
        $threshold = (float) $settings->high_value_threshold;
        $best = $threshold <= 0 ? $high : max($high >= $threshold ? $high : 0, min($low, $threshold - .01));
        $max = max(0, min($best, (float) $settings->max_loan_amount));
        $min = (float) $settings->min_loan_amount;
        $sym = '₹';
        $money = fn ($v) => $sym . IndianNumber::format($v, 2);
        $problem = $principal > 0 && $market > 0 && ($principal > $max + .001 || $principal < $min);
        $hint = $market <= 0 ? 'Add the pledged items to see how much can be lent.'
            : ($principal > 0 && $principal < $min ? 'The smallest loan is ' . $money($min) . '.'
                : ($principal > $max + .001 ? 'Too high: these items allow up to ' . $money($max) . '.'
                    : 'Up to ' . $money($max) . ' against these items.'));
        $months = $settings->advance_interest_enabled ? (int) ($input['advance_interest_months'] ?? 0) : 0;
        $from = today();
        $to = $from->copy()->addMonthsNoOverflow($months);
        $advance = round(app(DhiranService::class)->coverInterest($rate, $from, $to, $principal), 2);
        $fee = $settings->processing_fee_type === 'percent'
            ? round($principal * (float) $settings->processing_fee_value / 100, 2) : (float) $settings->processing_fee_value;
        $used = $max > 0 ? $principal / $max : 0;

        return [
            'goldRateApplied' => ! empty($input['apply_gold_rate']), 'goldRate' => (float) ($input['gold_rate_on_date'] ?? 0),
            'items' => $items, 'totalMarketValue' => $market, 'totalLoanValue' => array_sum(array_column($items, 'loan_value')),
            'maxPrincipal' => $max, 'principalProblem' => $problem, 'principalHint' => $hint,
            'monthlyInterest' => $principal * $rate / 100, 'processingFee' => $fee, 'advanceInterest' => $advance,
            'advanceDays' => (int) $from->diffInDays($to), 'nextInstallmentLabel' => $months ? $to->format('d M Y') : '',
            'cashToHandOver' => round($principal - $advance - $fee, 2),
            'overLimit' => $max > 0 && $principal > $max, 'limitDifference' => abs($max - $principal),
            'limitPercent' => min(100, round($used * 100)), 'limitRatio' => min(1, $used),
            'limitLabel' => $max > 0 ? round($used * 100) . '% of the maximum loan used' : 'No items added yet',
            'itemsDone' => count($items) > 0 && collect($input['items'])->every(fn ($i, $n) => trim($i['description'] ?? '') !== '' && $items[$n]['market_value'] > 0),
            'termsDone' => $principal > 0 && $rate > 0 && $tenure > 0 && ! $problem,
        ];
    }
}
