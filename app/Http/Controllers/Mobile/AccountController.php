<?php
namespace App\Http\Controllers\Mobile;

use App\Models\AuditLog;
use App\Models\MobileDeviceSession;
use App\Models\Role;
use App\Models\Shop;
use App\Models\User;
use App\Support\BusinessRule;
use App\Support\MobileApi;
use App\Support\TenantContext;
use Illuminate\Http\Exceptions\ThrottleRequestsException;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\Facades\Validator;
use Illuminate\Support\Str;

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

    /**
     * "Delete my account" (store requirement). Password re-entry (JSON body only, never the URL), same 5-wrong-then-15-minutes lockout as the report unlock.
     * Same soft removal the web uses for staff (is_active off, terminated), plus the login name, email, mobile and password are wiped so nothing personal stays and nobody can
     * recover the login. The shop keeps its loans and records; the last active owner is refused so a shop is never orphaned. Every device session and token ends.
     */
    public function destroy(Request $request)
    {
        $data = Validator::make($request->json()->all(), ['password' => ['required', 'string', 'max:200']])->validate();
        $user = $request->user();
        $fails = 'pw-reverify:' . $user->id; // per person, so signing in on a fresh device does not reset the guesses
        if (RateLimiter::tooManyAttempts($fails, 5)) { throw new ThrottleRequestsException('Too many wrong passwords.'); }
        if (! Hash::check($data['password'], (string) $user->password)) {
            RateLimiter::hit($fails, 900);
            throw \Illuminate\Validation\ValidationException::withMessages(['password' => 'This password is not correct.']);
        }
        RateLimiter::clear($fails);

        $delete = function () use ($user, $request): void {
            DB::transaction(function () use ($user, $request) {
                if ($user->shop_id !== null) {
                    $roleId = Role::withoutTenant()->where('shop_id', $user->shop_id)->where('name', 'owner')->value('id');
                    $owners = User::where('shop_id', $user->shop_id)->where('role_id', $roleId)->lockForUpdate()->get(); // two owners deleting at once must not both pass
                    if ($owners->contains('id', $user->id) && $owners->where('is_active', true)->where('id', '!=', $user->id)->isEmpty()) {
                        throw new BusinessRule('You are the only owner of this shop, so the account cannot be deleted here. Please contact support.');
                    }
                }

                $user->forceFill([
                    'name' => 'Deleted user', 'first_name' => null, 'last_name' => null, 'email' => null, 'mobile_number' => null,
                    'password' => Str::random(64), 'remember_token' => null, 'is_active' => false,
                    'employment_status' => 'terminated', 'terminated_at' => now(), 'terminated_by_user_id' => $user->id, 'terminated_with_role_name' => $user->assignedRole?->name,
                ])->save();

                $live = MobileDeviceSession::where('user_id', $user->id)->whereNull('ended_at')->pluck('id');
                $live->each(fn ($id) => Cache::forget("report_unlock:{$id}"));
                MobileDeviceSession::where('user_id', $user->id)->update(['push_token' => null]);
                MobileDeviceSession::whereIn('id', $live)->update(['ended_at' => now(), 'ended_reason' => 'account_deleted']);
                $user->tokens()->delete();
                if (config('session.driver') === 'database') { DB::table(config('session.table', 'sessions'))->where('user_id', $user->id)->delete(); } // any open web sign-in too

                if ($user->shop_id !== null) {
                    AuditLog::create(['user_id' => $user->id, 'action' => 'account_deleted', 'model_type' => 'User', 'model_id' => $user->id,
                        'description' => "User #{$user->id} deleted their own account from the phone app", 'ip' => $request->ip()]);
                }
            });
        };
        if ($user->shop_id !== null) {
            TenantContext::runFor((int) $user->shop_id, $delete);
        } else {
            $delete();
        }
        Log::info('mobile.account_deleted', ['user_id' => $user->id, 'shop_id' => $user->shop_id]);

        return MobileApi::ok(['deleted' => true]);
    }

    private function own(Request $request)
    {
        $u = $request->user();
        return MobileDeviceSession::where('user_id', $u->id)->where('shop_id', $u->shop_id)->whereNull('ended_at');
    }
}
