<?php

namespace App\Models\Dhiran;

use App\Models\Concerns\BelongsToShop;
use Illuminate\Database\Eloquent\Model;

/** The sale of one forfeited item: what it fetched, how much of the dues it recovered and what the borrower is owed. */
class DhiranItemSale extends Model
{
    use BelongsToShop;

    protected $guarded = ['id'];

    protected $casts = [
        'sale_date' => 'date', 'surplus_paid_at' => 'datetime', 'sale_value' => 'decimal:2',
        'dues_recovered' => 'decimal:2', 'surplus' => 'decimal:2', 'shortfall_after' => 'decimal:2',
    ];
}
