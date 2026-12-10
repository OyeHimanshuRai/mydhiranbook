<?php
namespace App\Http\Controllers\Mobile;

use App\Http\Middleware\Mobile\MobileSession;
use App\Models\MobileDeviceSession;
use App\Models\User;
use App\Support\LoginCap;
use App\Support\Mobile;
use App\Support\MobileApi;
use App\Support\ShopAccess;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Validation\ValidationException;

/** Mobile sign-in. Same identity rules, throttles and failed-sign-in cap as the web; the result is a device-bound token instead of a cookie. */
class AuthController
{
    private const PERMISSIONS = ['dhiran.view', 'dhiran.create', 'dhiran.pay', 'dhiran.release', 'dhiran.renew', 'dhiran.reports', 'dhiran.settings', 'dhiran.forfeit', 'dhiran.audit', 'dhiran.cancel', 'dhiran.import', 'dhiran.reverse_payment', 'dhiran.backdate', 'dhiran.sell', 'staff.view', 'staff.manage', 'settings.edit'];

    public function login(Request $r)
    {
        $in = $r->validate([
            'identity' => 'required|string|max:190', 'password' => 'required|string|max:200',
            'device_id' => 'required|string|min:8|max:64', 'device_name' => 'nullable|string|max:120',
            'platform' => 'required|in:android,ios', 'app_version' => 'nullable|string|max:20', 'device_token' => 'nullable|string|max:80',
        ]);
        if ($blocked = MobileSession::versionResponse($r->header('X-App-Version') ?: ($in['app_version'] ?? null))) {
            return $blocked;
        }
        $identity = trim($in['identity']);
        $column = filter_var($identity, FILTER_VALIDATE_EMAIL) ? 'email' : 'mobile_number';
        $identity = $column === 'email' ? strtolower($identity) : Mobile::normalize($identity);
        if (! $identity) { throw ValidationException::withMessages(['identity' => 'Enter your email address or mobile number.']); }

        $key = 'mobile-login:' . $identity . '|' . $r->ip(); // per account+IP: one attacker cannot lock a known account out for everyone
        if (RateLimiter::tooManyAttempts($key, 5)) { throw ValidationException::withMessages(['identity' => 'Too many sign-in attempts. Try again in a minute.']); }
        $provider = Auth::guard('web')->getProvider();
        LoginCap::checkMobile('shop', $identity, fn () => $provider->retrieveByCredentials([$column => $identity]), $in['device_id'], $in['device_token'] ?? null);

        $user = $provider->retrieveByCredentials([$column => $identity, 'is_active' => true]);
        if (! $user) {
            Hash::make($in['password']); // same hashing cost as a real check, so response time does not reveal which accounts exist
        }
        if (! $user || ! $provider->validateCredentials($user, ['password' => $in['password']])) {
            RateLimiter::hit($key, 60);
            LoginCap::failed('shop', $identity);
            throw ValidationException::withMessages(['identity' => 'These credentials could not be verified.']);
        }
        RateLimiter::clear($key);

        // one live session per phone: signing in again replaces the old one
        MobileDeviceSession::where('user_id', $user->id)->where('device_id', $in['device_id'])->whereNull('ended_at')->get()->each(function ($old) {
            $user = $old->user; $user?->tokens()->whereKey($old->token_id)->delete();
            $old->forceFill(['ended_at' => now(), 'ended_reason' => 'replaced'])->save();
        });
        $token = $user->createToken('mobile', ['*'], now()->addDays(config('mobile.token_days')));
        MobileDeviceSession::create([
            'shop_id' => $user->shop_id, 'user_id' => $user->id, 'token_id' => $token->accessToken->id, 'device_id' => $in['device_id'],
            'device_name' => $in['device_name'] ?? null, 'platform' => $in['platform'], 'app_version' => $in['app_version'] ?? null,
            'last_seen_at' => now(), 'password_stamp' => MobileSession::stamp($user->password),
        ]);

        return MobileApi::ok([
            'token' => $token->plainTextToken, 'expires_at' => $token->accessToken->expires_at?->toIso8601String(),
            'device_token' => LoginCap::mobileToken($user, $in['device_id']), // keep in secure storage; lets this phone sign in even while the account's failed-attempt cap is full
        ] + $this->profile($user));
    }

    public function me(Request $r)
    {
        return MobileApi::ok($this->profile($r->user()));
    }

    public function logout(Request $r)
    {
        $token = $r->user()->currentAccessToken();
        if ($sid = $r->attributes->get('mobile_session')?->id) { \Illuminate\Support\Facades\Cache::forget('report_unlock:' . $sid); } // a report unlock never outlives the sign-in
        $r->attributes->get('mobile_session')?->forceFill(['ended_at' => now(), 'ended_reason' => 'logout', 'push_token' => null])->save();
        $token?->delete();
        return MobileApi::ok(['signed_out' => true]);
    }

    /** What the app needs after sign-in and on every start: who, which shop, whether it may be used, and what this person may do. */
    private function profile(User $user): array
    {
        $shop = $user->shop;
        return [
            'user' => ['id' => $user->id, 'name' => $user->name, 'email' => $user->email, 'mobile' => $user->mobile_number],
            'shop' => $shop ? ['id' => $shop->id, 'name' => $shop->name, 'status' => $shop->status] : null,
            'access' => ShopAccess::state($user),   // ok | pending | rejected | blocked | expired
            'access_detail' => ShopAccess::detail($user),
            // roles are tenant-scoped, and sign-in and /me run before any shop context exists: read them inside the user's own shop
            'permissions' => $user->shop_id ? \App\Support\TenantContext::runFor((int) $user->shop_id, fn () => array_values(array_filter(self::PERMISSIONS, fn ($p) => $user->fresh()->hasPermission($p)))) : [],
        ];
    }
}
