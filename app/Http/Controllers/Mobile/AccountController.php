<?php
namespace App\Http\Controllers\Mobile;

use App\Models\MobileDeviceSession;
use App\Models\Shop;
use App\Support\MobileApi;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;

/** The More > Account pages for the phone: referral link, "Your access" (read-only, no payment data) and the signed-in person's own devices. */
class AccountController
{
    /** Same data as the web "Refer a jeweller" page: the shop's own code and link, and referred shops by name, date and state only. */
    public function referral(Request $request)
    {
        $shop = Shop::findOrFail((int) $request->user()->shop_id);
        $referred = $shop->referrals()->orderByDesc('id')->get(['id', 'name', 'status', 'created_at']); // a referred shop's phone, address and owner are never read

        return MobileApi::ok([
            'code' => $shop->referral_code,
            'link' => url('/register?ref=' . $shop->referral_code),
            'approved' => $shop->approvedReferralCount(),
            'referred' => $referred->map(fn (Shop $s) => ['name' => $s->name, 'status' => $s->status, 'date' => $s->created_at?->toDateString()])->values(),
        ]);
    }

    /** What the web "Your access" page shows: plan, state, from / until, days left. No amounts or payment references. */
    public function access(Request $request)
    {
        $shop = Shop::findOrFail((int) $request->user()->shop_id);
        $sub = $shop->currentSubscription();
        $days = $sub?->daysRemaining();
        $active = (bool) $sub?->grantsAccessToday();
        $state = match (true) {
            ! $sub => null,
            ! $active => 'ended',
            $days !== null && $days < 0 => 'grace',
            $days !== null && $days <= 30 => 'ending',
            default => 'active',
        };
        $until = $shop->accessUntil();

        return MobileApi::ok([
            'plan' => $sub?->plan?->name,
            'state' => $state,
            'state_label' => ['ended' => 'Ended', 'grace' => 'Ended, grace period', 'ending' => 'Ends in ' . $days . ' ' . ($days === 1 ? 'day' : 'days'), 'active' => 'Active'][$state] ?? null,
            'from' => $sub?->starts_at?->toDateString(),
            'until' => $sub?->ends_at?->toDateString(),
            'access_until' => $until?->toDateString(),
            'days_left' => $days === null ? null : max($days, 0),
            'contact' => ['email' => config('business.email'), 'phone' => config('business.phone')],
        ]);
    }

    /** The signed-in person's own live devices. Never another person's, never a push token or the raw device id. */
    public function sessions(Request $request)
    {
        $current = $request->attributes->get('mobile_session');
        $rows = $this->own($request)->orderByDesc('last_seen_at')->orderByDesc('id')->get()->map(fn (MobileDeviceSession $s) => [
            'id' => $s->id, 'device_name' => $s->device_name, 'platform' => $s->platform, 'app_version' => $s->app_version,
            'last_seen_at' => $s->last_seen_at?->toIso8601String(), 'current' => $current && $s->id === $current->id,
        ]);

        return MobileApi::ok(['sessions' => $rows->values()]);
    }

    /** Signs one of the person's own devices out (the current one too): the session ends and its token stops working at once. */
    public function revoke(Request $request, int $id)
    {
        $session = $this->own($request)->findOrFail($id); // another person's or another shop's id: 404
        $session->forceFill(['ended_at' => now(), 'ended_reason' => 'revoked', 'push_token' => null])->save();
        $request->user()->tokens()->whereKey($session->token_id)->delete();
        Cache::forget("report_unlock:{$session->id}");

        return MobileApi::ok(['revoked' => true, 'current' => (bool) ($request->attributes->get('mobile_session')?->id === $session->id)]);
    }

    private function own(Request $request)
    {
        $u = $request->user();
        return MobileDeviceSession::where('user_id', $u->id)->where('shop_id', $u->shop_id)->whereNull('ended_at');
    }
}
