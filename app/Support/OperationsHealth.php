<?php
namespace App\Support;

use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;

class OperationsHealth
{
    public function check(): void
    {
        $key = 'operations-health-'.bin2hex(random_bytes(12));
        try {
            DB::select('select 1');
            Cache::put($key, 'ok', 30);
            if (Cache::pull($key) !== 'ok' || !is_writable(storage_path('app/private')) || !is_writable(storage_path('logs'))) {
                throw new \RuntimeException('Unavailable dependency.');
            }
        } catch (\Throwable $e) {
            // Health responses and alert emails must not expose connection details.
            throw new \RuntimeException('Dependency health check failed.');
        }
    }
}
