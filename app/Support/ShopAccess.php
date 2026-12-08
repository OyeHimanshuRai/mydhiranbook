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

    /** Reason and support details behind a non-'ok' access state for login/me and UI gates. */
    public static function detail(User $user): ?array
    {
        $state = self::state($user);
        if ($state === 'ok') { return null; }

        $shop = $user->shop;
        [$kind, $reason, $endedOn] = match ($state) {
            'pending' => ['shop_pending', null, null],
            'rejected' => ['shop_rejected', $shop?->review_note ?: null, null],
            'blocked' => ! $user->is_active
                ? ['account_inactive', null, null]
                : ['shop_suspended', $shop?->suspension_reason ?: null, null],
            'expired' => ['access_expired', null, $shop?->accessUntil(true)?->toDateString()],
        };

        return [
            'kind' => $kind,
            'reason' => $reason,
            'ended_on' => $endedOn,
            'contact_email' => config('business.email') ?: null,
            'contact_phone' => config('business.phone') ?: null,
        ];
    }
}
