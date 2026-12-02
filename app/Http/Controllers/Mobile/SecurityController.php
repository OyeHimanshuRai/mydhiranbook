<?php
namespace App\Http\Controllers\Mobile;

use App\Http\Middleware\Mobile\MobileSession;
use App\Models\AuditLog;
use App\Models\Dhiran\DhiranLoan;
use App\Models\Dhiran\LoanEvent;
use App\Models\MobileDeviceSession;
use App\Support\LoginCap;
use App\Support\MobileApi;
use Illuminate\Http\Exceptions\ThrottleRequestsException;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\Str;
use Illuminate\Validation\Rules\Password;
use Illuminate\Validation\ValidationException;

/**
 * The signed-in person's own security pages for the phone: change password, edit name, and the full loan activity log.
 * Password and name are the person's own (no dhiran.* permission, like the devices list); the activity log needs dhiran.audit, as on the web.
 */
class SecurityController
{
    private const FAILS_MAX = 5;     // wrong current passwords, then 15 minutes out (same as the report unlock)
    private const FAILS_SECONDS = 900;

    /**
     * Same strength rule as the web's registration and password reset (12+ characters). The current password is re-checked first; five wrong
     * guesses lock this account's password changes for 15 minutes, so a stolen token cannot be used to guess the password. On success every OTHER
     * phone is signed out; this one stays signed in because its password stamp is moved to the new password.
     */
    public function changePassword(Request $request)
    {
        // body only: a password in the URL (query string) would end up in logs
        $data = \Illuminate\Support\Facades\Validator::make($request->json()->all(), [
            'current_password' => ['required', 'string', 'max:200'],
            'password' => ['required', 'string', 'max:200', 'confirmed', Password::min(12), 'different:current_password'],
        ], ['password.different' => 'Choose a new password that is different from the current one.'])->validate();

        $user = $request->user();
        $fails = 'pw-reverify:' . $user->id;
        if (RateLimiter::tooManyAttempts($fails, self::FAILS_MAX)) { throw new ThrottleRequestsException('Too many wrong passwords.'); }
        if (! Hash::check($data['current_password'], (string) $user->password)) {
            RateLimiter::hit($fails, self::FAILS_SECONDS);
            throw ValidationException::withMessages(['current_password' => 'This password is not correct.']);
        }
        RateLimiter::clear($fails);

        $current = $request->attributes->get('mobile_session');
        $ended = DB::transaction(function () use ($user, $current, $request, $data) {
            $user->forceFill(['password' => $data['password'], 'remember_token' => Str::random(60)])->save(); // cast 'hashed'
            $current->forceFill(['password_stamp' => MobileSession::stamp((string) $user->password)])->save();

            $others = MobileDeviceSession::where('user_id', $user->id)->whereNull('ended_at')->where('id', '!=', $current->id)->get();
            MobileDeviceSession::whereIn('id', $others->modelKeys())->update(['ended_at' => now(), 'ended_reason' => 'password_changed', 'push_token' => null]);
            $user->tokens()->where('id', '!=', $current->token_id)->delete();
            $others->each(fn ($s) => Cache::forget("report_unlock:{$s->id}"));
            if (config('session.driver') === 'database') { DB::table(config('session.table', 'sessions'))->where('user_id', $user->id)->delete(); } // open web sign-ins too

            AuditLog::create(['shop_id' => $user->shop_id, 'user_id' => $user->id, 'action' => 'password_changed', 'model_type' => 'User', 'model_id' => $user->id,
                'description' => "User #{$user->id} changed their own password from the phone app" . ($others->isNotEmpty() ? " and signed out {$others->count()} other device(s)" : ''), 'ip' => $request->ip()]);

            return $others->count();
        });

        return MobileApi::ok([
            'changed' => true, 'other_devices_signed_out' => $ended,
            'device_token' => LoginCap::mobileToken($user, (string) $current->device_id), // the old one stops working with the old password: the app must store this one
        ]);
    }

    /** Name only: email and mobile are the sign-in identities and the web gives users no way to change them either. */
    public function updateProfile(Request $request)
    {
        $data = $request->validate(['name' => ['required', 'string', 'min:2', 'max:120', 'not_regex:/[<>\x00-\x1F\x7F]/u']]);
        $user = $request->user();
        $name = trim(preg_replace('/\s+/u', ' ', $data['name']));
        if (mb_strlen($name) < 2) { throw ValidationException::withMessages(['name' => 'Enter your name.']); }

        if ($name !== $user->name) {
            $before = $user->name;
            $user->forceFill(['name' => $name])->save();
            AuditLog::create(['shop_id' => $user->shop_id, 'user_id' => $user->id, 'action' => 'profile_updated', 'model_type' => 'User', 'model_id' => $user->id,
                'description' => "User #{$user->id} changed their own name from the phone app", 'before' => ['name' => $before], 'after' => ['name' => $name], 'ip' => $request->ip()]);
        }

        return MobileApi::ok(['user' => ['id' => $user->id, 'name' => $user->name, 'email' => $user->email, 'mobile' => $user->mobile_number]]);
    }

    /** One loan's whole log, newest first, 25 a page: the same lines the loan page shows (summary, who, when) plus the daily system lines. Never details or IP. */
    public function activity(Request $request, DhiranLoan $loan)
    {
        abort_unless((int) $loan->shop_id === (int) $request->user()->shop_id, 404);
        $request->validate(['page' => ['nullable', 'integer', 'min:1', 'max:100000']]);
        $page = LoanEvent::where('shop_id', $request->user()->shop_id)->where('dhiran_loan_id', $loan->id)
            ->orderByDesc('occurred_at')->orderByDesc('id')->paginate(25);

        return MobileApi::ok([
            'events' => $page->getCollection()->map(fn (LoanEvent $e) => [
                'id' => $e->id, 'when' => $e->occurred_at?->toIso8601String(), 'who' => $e->actor_name, 'category' => $e->category,
                'category_label' => LoanEvent::CATEGORIES[$e->category] ?? null, 'summary' => $e->summary,
            ])->values(),
            'page' => ['current' => $page->currentPage(), 'last' => $page->lastPage(), 'per_page' => $page->perPage(), 'total' => $page->total()],
        ]);
    }
}
