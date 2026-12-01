<?php
namespace App\Http\Middleware\Mobile;

use App\Support\MobileApi;
use App\Support\ShopAccess;
use App\Support\TenantContext;
use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;

/** The API twin of UseShop: same ShopAccess rules, JSON codes instead of redirects, then the request runs inside the shop's tenant context. */
class UseShopApi
{
    public function handle(Request $request, Closure $next)
    {
        Auth::shouldUse('sanctum');
        $user = $request->user();
        if (! $user) { return MobileApi::error('unauthenticated', 'Please sign in.', 401); }
        $state = ShopAccess::state($user);
        if ($state !== 'ok') {
            return match ($state) {
                'pending' => MobileApi::error('shop_pending', 'Your shop is waiting for approval.', 403),
                'rejected' => MobileApi::error('shop_rejected', 'Your shop request was not approved.', 403),
                'expired' => MobileApi::error('access_expired', 'Your access has ended. Contact support to extend it.', 403),
                default => $user->is_active ? MobileApi::error('shop_suspended', 'This shop is suspended. Contact support.', 403)
                    : MobileApi::error('account_inactive', 'This account is switched off.', 403),
            };
        }
        return TenantContext::runFor((int) $user->shop_id, function () use ($request, $next, $user) {
            // The web's dhiran.enabled gate: Pledge Loans must have been set up for the shop (else the web dashboard offers activation).
            if (! \App\Models\Dhiran\DhiranSettings::getForShop((int) $user->shop_id)->is_enabled) {
                return MobileApi::error('module_disabled', 'Pledge Loans is not set up for this shop yet. Open the website to activate it.', 403);
            }
            return $next($request);
        });
    }
}
