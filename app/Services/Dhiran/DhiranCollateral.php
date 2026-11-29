<?php

namespace App\Services\Dhiran;

use App\Services\MetalRegistry;

/**
 * The pledged items of a loan, checked the same way on New Loan and in Old Loans: every loan has at least one item
 * (no loan without collateral); gold and silver are valued from a supported purity, gross weight and a rate per gram;
 * other pieces (diamonds, platinum, watches) carry an appraised value. The service stays the final authority.
 */
final class DhiranCollateral
{
    /** The shop's gold-rate shortcut keeps any rate the clerk entered for an individual item. */
    public static function applyGoldRate(array $items, float $rate, float $previous): array
    {
        return array_map(function ($item) use ($rate, $previous) {
            $itemRate = (float) ($item['rate_per_gram_at_pledge'] ?? 0);
            if (($item['metal_type'] ?? 'gold') === 'gold' && ($itemRate === 0.0 || $itemRate === $previous)) {
                $item['rate_per_gram_at_pledge'] = $rate;
            }

            return $item;
        }, $items);
    }

    /** Shared by saving and read-only previews. Keep unrounded fine weight for the loan's original total. */
    public static function value(array $item, bool $strict = true): array
    {
        $gross = (float) ($item['gross_weight'] ?? 0);
        $stone = (float) ($item['stone_weight'] ?? 0);
        $metal = (string) ($item['metal_type'] ?? 'gold');
        $other = $metal === 'other';
        $mode = $other ? 'appraised' : (string) ($item['value_mode'] ?? 'metal');
        $net = max(0.0, $gross - $stone);
        $purity = $other ? 0.0 : (float) ($item['purity'] ?? 0);
        $multiplier = $other ? 0.0 : MetalRegistry::fineWeightMultiplier($metal, $purity);
        if ($strict && $mode !== 'appraised' && $multiplier === null) {
            throw new \LogicException("Cannot derive fine weight for '{$metal}' at purity {$purity}: purity must be above 0 and at most 24 karat (gold) or 1000 fineness (silver).");
        }
        $fine = $net * ($multiplier ?? 0.0);
        $market = $mode === 'appraised'
            ? round((float) ($item['market_value'] ?? 0), 2)
            : round($fine * (float) ($item['rate_per_gram_at_pledge'] ?? 0), 2);
        if ($strict && $mode === 'appraised' && $market <= 0) {
            throw new \LogicException('An appraised market value is required for manually-valued collateral.');
        }

        return ['fine' => $fine, 'item' => array_merge($item, [
            'metal_type' => $metal, 'purity' => $purity,
            'net_metal_weight' => round($net, 6), 'fine_weight' => round($fine, 6), 'market_value' => $market,
        ])];
    }

    public static function rules(): array
    {
        return [
            'items'                           => 'required|array|min:1',
            'items.*.description'             => 'required|string|max:255',
            // gold / silver = metal-valued (purity → fine weight). other = manually appraised.
            'items.*.metal_type'              => 'nullable|in:gold,silver,other',
            'items.*.value_mode'              => 'nullable|in:metal,appraised',
            'items.*.category'                => 'nullable|string|max:100',
            'items.*.quantity'                => 'nullable|integer|min:1|max:1000',
            'items.*.purity'                  => 'nullable|numeric|min:1|max:1000',
            'items.*.gross_weight'            => 'nullable|numeric|min:0|max:9999.999999',
            'items.*.stone_weight'            => 'nullable|numeric|min:0|max:9999.999999',
            'items.*.rate_per_gram_at_pledge' => 'nullable|numeric|min:0|max:999999.9999',
            'items.*.market_value'            => 'nullable|numeric|min:0|max:999999999.99',
            'items.*.huid'                    => 'nullable|string|max:50',
        ];
    }

    /** Whether any metal-valued item of $metal needs that metal's rate on the loan. */
    public static function needsRate(array $items, string $metal): bool
    {
        return collect($items)->contains(fn ($i) => ($i['metal_type'] ?? 'gold') === $metal && (($i['value_mode'] ?? 'metal') !== 'appraised'));
    }

    /** Per-item problems the rules cannot express, keyed like validation errors; empty when every item can be valued. */
    public static function errors(array $items): array
    {
        $errors = [];
        foreach ($items as $idx => $row) {
            $metal = $row['metal_type'] ?? 'gold';
            if (! in_array($metal, ['gold', 'silver', 'other'], true)) {
                $errors["items.{$idx}.metal_type"] = 'This collateral type is not supported. Choose gold, silver, or other.';
                continue;
            }
            $appraised = ($metal === 'other' ? 'appraised' : ($row['value_mode'] ?? 'metal')) === 'appraised';
            if ($appraised && (float) ($row['market_value'] ?? 0) <= 0) {
                $errors["items.{$idx}.market_value"] = 'Enter an appraised market value for this item.';
            }
            $gross = (float) ($row['gross_weight'] ?? 0);
            if ($appraised && $gross <= 0) {
                continue; // the value is typed, so weights are optional (the net and fine weight then stay 0)
            }
            // Net and fine weight come from gross, stone, purity and metal whether the value is melt or appraised.
            if ($metal !== 'other' && ! MetalRegistry::purityInRange($metal, (float) ($row['purity'] ?? 0))) {
                $errors["items.{$idx}.purity"] = 'Purity for ' . $metal . ' must be ' . ($metal === 'gold' ? '1 to 24 karat' : '100 to 999.99') . ', with at most 2 decimals.';
            }
            if ($gross <= 0) {
                $errors["items.{$idx}.gross_weight"] = 'Gross weight is required for a metal-valued item.';
            }
            if ($gross > 0 && MetalRegistry::netWeight($gross, (float) ($row['stone_weight'] ?? 0)) <= 0) {
                $errors["items.{$idx}.stone_weight"] = 'Stone weight must be less than the gross weight.';
            }
            if ($appraised) {
                continue;
            }
            if (! isset($row['rate_per_gram_at_pledge']) || $row['rate_per_gram_at_pledge'] === '') {
                $errors["items.{$idx}.rate_per_gram_at_pledge"] = 'Rate per gram is required for a metal-valued item.';
            }
        }

        return $errors;
    }

    /** Items as the service takes them: metal and value mode settled ('other' is always appraised). */
    public static function normalise(array $items): array
    {
        return array_map(fn ($i) => array_merge($i, [
            'metal_type' => $i['metal_type'] ?? 'gold',
            'value_mode' => (($i['metal_type'] ?? 'gold') === 'other') ? 'appraised' : ($i['value_mode'] ?? 'metal'),
        ]), array_values($items));
    }
}
