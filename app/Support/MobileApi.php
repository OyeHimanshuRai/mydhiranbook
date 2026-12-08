<?php
namespace App\Support;

use Illuminate\Http\JsonResponse;

/** The mobile API response envelope: {data, meta{request_id, server_time, api_version, min_app_version}, errors[{code, field, message}]}. */
final class MobileApi
{
    public static function ok(mixed $data = null, int $status = 200): JsonResponse
    {
        return response()->json(['data' => $data, 'meta' => self::meta(), 'errors' => []], $status)->header('Cache-Control', 'no-store');
    }

    /** @param list<array{code:string,field?:?string,message:string}> $errors */
    public static function errors(array $errors, int $status): JsonResponse
    {
        return response()->json(['data' => null, 'meta' => self::meta(), 'errors' => array_map(fn ($e) => ['code' => $e['code'], 'field' => $e['field'] ?? null, 'message' => $e['message']], $errors)], $status)
            ->header('Cache-Control', 'no-store');
    }

    public static function error(string $code, string $message, int $status, ?string $field = null): JsonResponse
    {
        return self::errors([['code' => $code, 'field' => $field, 'message' => $message]], $status);
    }

    private static function meta(): array
    {
        return ['request_id' => request()->attributes->get('mobile_request_id') ?? (string) \Illuminate\Support\Str::uuid(), 'server_time' => now()->toIso8601String(),
            'api_version' => config('mobile.api_version'), 'min_app_version' => config('mobile.min_app_version')];
    }
}
