<?php

namespace App\Services\Dhiran;

use Illuminate\Support\Facades\Validator;

/** Rates are stored to two decimal places. Refuse extra precision before calculating or recording money. */
final class LoanRates
{
    private const PRECISION = 'decimal:0,2';
    public const RULES = ['numeric', self::PRECISION, 'min:0', 'max:10'];

    public static function validatePrecision(array $rates): void
    {
        Validator::make($rates, array_fill_keys(array_keys($rates), ['nullable', self::PRECISION]))->validate();
    }
}
