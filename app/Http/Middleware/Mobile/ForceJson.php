<?php
namespace App\Http\Middleware\Mobile;

use Closure;
use Illuminate\Http\Request;

/** Every mobile API answer is JSON, whatever Accept header the client sent; also stamps a request id the app can quote to support. */
class ForceJson
{
    public function handle(Request $request, Closure $next)
    {
        $request->headers->set('Accept', 'application/json');
        $request->attributes->set('mobile_request_id', (string) \Illuminate\Support\Str::uuid());
        $response = $next($request);
        $response->headers->set('X-Request-Id', $request->attributes->get('mobile_request_id'));
        return $response;
    }
}
