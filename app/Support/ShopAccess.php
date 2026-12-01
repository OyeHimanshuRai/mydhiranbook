<?php
namespace App\Support;

use App\Models\User;

/** The one place that says whether a person may use the software right now: web (UseShop) and the mobile API (UseShopApi) both ask it. */
final class ShopAccess
{
    /** @return 'ok'|'pending'|'rejected'|'blocked'|'expired' */
    public static function state(User $user): string
    {
        $shop = $user->shop;
        if ($user->is_active && $shop?->awaitsApproval()) { return $shop->status === 'rejected' ? 'rejected' : 'pending'; }
        if (! $user->is_active || $shop?->status !== 'active') { return 'blocked'; }     // suspended shop or deactivated person
        if (! $shop->hasEdition('dhiran')) { return 'expired'; }                        // the year is over (or never granted)
        return 'ok';
    }
}
