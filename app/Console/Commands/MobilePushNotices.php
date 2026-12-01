<?php

namespace App\Console\Commands;

use App\Models\MobileDeviceSession;
use App\Services\Dhiran\Notices;
use App\Support\ShopAccess;
use App\Support\TenantContext;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;

/** One counts-only push per person per day: "N loan alerts need attention today". Never names, numbers, amounts or PAN; tokens are never logged. */
class MobilePushNotices extends Command
{
    protected $signature = 'dhiran:push-notices';
    protected $description = 'Send the daily notices summary push to signed-in phones';

    private const URL = 'https://exp.host/--/api/v2/push/send';

    public function handle(): int
    {
        // Shops that have a live phone with a push token and a live (unexpired) API token; each runs inside its own tenant context.
        $live = MobileDeviceSession::whereNotNull('push_token')->whereNull('ended_at')
            ->whereIn('token_id', DB::table('personal_access_tokens')->where('expires_at', '>', now())->select('id'));
        $messages = [];
        $keys = [];
        foreach ((clone $live)->distinct()->orderBy('shop_id')->pluck('shop_id') as $shopId) {
            TenantContext::runFor((int) $shopId, function () use ($live, $shopId, &$messages, &$keys) {
                Notices::forget();
                if (! \App\Models\Dhiran\DhiranSettings::getForShop((int) $shopId)->is_enabled) { return; } // the API refuses such a shop (module_disabled)
                if (! Notices::options((int) $shopId)['popup']) { return; } // the shop switched its notices off
                $n = (int) collect(Notices::forShop((int) $shopId))->where('key', '!=', 'plan_ending')->sum('count');
                if ($n === 0) { return; }
                $body = $n === 1 ? '1 loan alert needs attention today' : "$n loan alerts need attention today";
                foreach ((clone $live)->where('shop_id', $shopId)->with('user.shop', 'user.assignedRole')->get()->groupBy('user_id') as $userId => $sessions) {
                    $user = $sessions->first()->user;
                    if (! $user || ShopAccess::state($user) !== 'ok' || ! $user->hasPermission('dhiran.view')) { continue; }
                    $sessions = $sessions->filter(fn ($s) => hash_equals((string) $s->password_stamp, \App\Http\Middleware\Mobile\MobileSession::stamp((string) $user->password))); // a changed password silences old phones
                    if ($sessions->isEmpty()) { continue; }
                    $key = "mobile-push-notices:$userId:" . today()->toDateString();
                    if (! Cache::add($key, 1, now()->addDay())) { continue; } // already sent today
                    $keys[$key] = true;
                    foreach ($sessions->pluck('push_token')->unique() as $token) {
                        $messages[] = ['to' => $token, 'title' => 'MyDhiranBook', 'body' => $body, 'sound' => 'default', 'channelId' => 'default', 'data' => ['screen' => 'notices'], '_key' => $key];
                    }
                }
            });
        }

        $sent = 0;
        foreach (array_chunk($messages, 100) as $batch) {
            $sent += $this->send($batch);
        }
        $this->info("Push notices sent: $sent.");

        return self::SUCCESS;
    }

    /** @return int how many went out. A failed batch gives its people their daily slot back so a later run can retry. */
    private function send(array $batch): int
    {
        $payload = array_map(fn ($m) => array_diff_key($m, ['_key' => 1]), $batch);
        try {
            $res = Http::timeout(20)->acceptJson()->post(self::URL, $payload);
            $tickets = $res->successful() ? $res->json('data') : null;
        } catch (\Throwable $e) {
            $tickets = null;
        }
        if (! is_array($tickets)) {
            Log::warning('dhiran:push-notices: Expo push request failed', ['status' => isset($res) ? $res->status() : null]);
            foreach (array_unique(array_column($batch, '_key')) as $key) { Cache::forget($key); }

            return 0;
        }
        $ok = 0;
        foreach ($batch as $i => $m) {
            $t = $tickets[$i] ?? [];
            if (($t['status'] ?? '') === 'ok') { $ok++; }
            elseif (($t['details']['error'] ?? '') === 'DeviceNotRegistered') { MobileDeviceSession::where('push_token', $m['to'])->update(['push_token' => null]); }
        }

        return $ok;
    }
}
