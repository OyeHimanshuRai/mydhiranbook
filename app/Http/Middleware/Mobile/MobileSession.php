<?php
namespace App\Http\Middleware\Mobile;

use App\Models\MobileDeviceSession;
use App\Support\MobileApi;
use Closure;
use Illuminate\Http\Request;

/**
 * After auth:sanctum: the token must belong to a live device session (ended or revoked sessions are refused at once), the password must be
 * the one the session was opened with, and the app must be new enough. Slides the token's expiry forward once a day.
 */
class MobileSession
{
    public function handle(Request $request, Closure $next)
    {
        $user = $request->user();
        $token = $user?->currentAccessToken();
        $version = (string) $request->header('X-App-Version', '');
        if ($blocked = self::versionResponse($version)) {
            return $blocked;
        }
        $session = $token ? MobileDeviceSession::where('token_id', $token->id)->first() : null;
        if (! $session || ! $session->isLive()) {
            return MobileApi::error('session_revoked', 'This device was signed out. Please sign in again.', 401);
        }
        if (! hash_equals($session->password_stamp, self::stamp($user->password))) {
            $session->forceFill(['ended_at' => now(), 'ended_reason' => 'password_changed'])->save();
            $token->delete();
            return MobileApi::error('session_revoked', 'Your password changed. Please sign in again.', 401);
        }
        if (! $session->last_seen_at || $session->last_seen_at->lt(now()->subMinute())) {
            $session->forceFill(['last_seen_at' => now(), 'app_version' => $version ?: $session->app_version])->save();
        }
        if (! $token->expires_at || $token->expires_at->lt(now()->addDays(config('mobile.token_days') - 1))) {
            $token->forceFill(['expires_at' => now()->addDays(config('mobile.token_days'))])->save();
        }
        $request->attributes->set('mobile_session', $session);
        return $next($request);
    }

    public static function versionResponse(?string $version): ?\Illuminate\Http\JsonResponse
    {
        $min = trim((string) config('mobile.min_app_version', '0.0.0'));
        if ($min === '' || version_compare($min, '0.0.0', '<=')) {
            return null;
        }
        $v = trim((string) $version);
        if ($v === '' || ! preg_match('/^\d+(?:\.\d+){0,3}$/', $v) || version_compare($v, $min, '<')) {
            return MobileApi::error('app_update_required', 'Please update the MyDhiranBook app.', 426);
        }

        return null;
    }

    public static function stamp(string $passwordHash): string
    {
        return substr(hash_hmac('sha256', $passwordHash, (string) config('app.key')), 0, 16);
    }
}
