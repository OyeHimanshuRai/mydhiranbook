<?php

namespace App\Services\Dhiran;

use App\Models\User;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Str;

final class FormDrafts
{
    public static function key(User $user, string $form): string
    {
        return 'form-draft:' . $user->shop_id . ':' . $user->id . ':' . $form;
    }

    private static function generation(string $key): string
    {
        $generation = Cache::get($key . ':generation') ?? (string) Str::uuid();
        Cache::put($key . ':generation', $generation, now()->addDay());

        return $generation;
    }

    public static function read(User $user, string $form): array
    {
        $key = self::key($user, $form);

        return Cache::lock($key . ':lock', 10)->block(5, fn () => [
            'generation' => self::generation($key), 'draft' => Cache::get($key),
        ]);
    }

    public static function save(User $user, string $form, string $generation, array $fields): array
    {
        $key = self::key($user, $form);

        return Cache::lock($key . ':lock', 10)->block(5, function () use ($key, $generation, $fields) {
            abort_unless(hash_equals(self::generation($key), $generation), 409, 'This draft was cleared. Reload the form before saving a new draft.');
            $draft = ['savedAt' => now()->getTimestampMs(), 'fields' => $fields];
            Cache::put($key, $draft, now()->addDay());

            return $draft;
        });
    }

    public static function forget(User $user, string $form, ?string $generation = null): string
    {
        $key = self::key($user, $form);

        return Cache::lock($key . ':lock', 10)->block(5, function () use ($key, $generation) {
            if ($generation !== null) {
                abort_unless(hash_equals(self::generation($key), $generation), 409, 'This draft was cleared. Reload the form.');
            }
            Cache::forget($key);
            $next = (string) Str::uuid();
            Cache::put($key . ':generation', $next, now()->addDay());

            return $next;
        });
    }

    /** Only raw form input is retained. Identity, hidden IDs and calculated amounts never become drafts. */
    public static function allows(string $form, string $name): bool
    {
        if ($form === 'new-borrower') {
            return in_array($name, ['first_name', 'last_name', 'mobile', 'address', 'state_code', 'notes'], true);
        }

        return in_array($name, ['principal_amount', 'gold_rate_on_date', 'silver_rate_on_date', 'interest_rate_monthly',
            'interest_type', 'tenure_months', 'penalty_rate_monthly', 'advance_interest_months', 'notes', '#advance_on'], true)
            || preg_match('/^items\[(\d{1,2})\]\[(description|metal_type|value_mode|gross_weight|stone_weight|rate_per_gram_at_pledge|market_value|huid)\]$/D', $name)
            || preg_match('/^#it-purity-(?:custom-)?\d{1,2}$/D', $name);
    }
}
