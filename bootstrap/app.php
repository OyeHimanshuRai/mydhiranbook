<?php
use Illuminate\Foundation\Application;
use Illuminate\Foundation\Configuration\Middleware;
$app = Application::configure(basePath: dirname(__DIR__))
    ->withRouting(web: __DIR__.'/../routes/web.php', commands: __DIR__.'/../routes/console.php', health: '/up', then: function () {
        // Phone app API: stateless (tokens, no cookies, no CSRF), always JSON, and scrubbed for NUL / broken UTF-8 before controllers or Postgres.
        Illuminate\Support\Facades\Route::middleware(['api', App\Http\Middleware\Mobile\ForceJson::class, App\Http\Middleware\RejectBadInput::class])->prefix('api/mobile/v1')->group(base_path('routes/mobile_v1.php'));
    })
    ->withMiddleware(function (Middleware $middleware) {
        $middleware->replace(Illuminate\Http\Middleware\TrustProxies::class, App\Http\Middleware\TrustProxies::class); // TRUSTED_PROXIES via config('app.trusted_proxies')
        $middleware->append(App\Http\Middleware\SecurityHeaders::class);
        $middleware->web(append: [Illuminate\Session\Middleware\AuthenticateSession::class, App\Http\Middleware\RejectBadInput::class]);
        $middleware->web(prepend: [App\Http\Middleware\UseRouteScopedSessionCookie::class]);
        $middleware->prependToPriorityList(Illuminate\Routing\Middleware\SubstituteBindings::class, App\Http\Middleware\UseShop::class);
        $middleware->prependToPriorityList(App\Http\Middleware\UseShop::class, App\Http\Middleware\EnsureShopExists::class);
        $middleware->prependToPriorityList(App\Http\Middleware\EnsureShopExists::class, App\Http\Middleware\EnsureDhiranEmailVerified::class);
        // Phone API: tenant context (UseShopApi) must exist before route-model binding runs, exactly as for the web (UseShop above).
        $middleware->prependToPriorityList(Illuminate\Routing\Middleware\SubstituteBindings::class, App\Http\Middleware\Mobile\UseShopApi::class);
        $middleware->prependToPriorityList(App\Http\Middleware\Mobile\UseShopApi::class, App\Http\Middleware\Mobile\MobileSession::class);
        $middleware->alias(['shop' => App\Http\Middleware\UseShop::class, 'admin.session'=>App\Http\Middleware\AdminSession::class, 'dhiran.verified'=>App\Http\Middleware\EnsureDhiranEmailVerified::class,'shop.exists'=>App\Http\Middleware\EnsureShopExists::class,'dhiran.enabled'=>App\Http\Middleware\EnsureDhiranEnabled::class,'report.password'=>App\Http\Middleware\ConfirmReportPassword::class]);
    })->withExceptions(function (Illuminate\Foundation\Configuration\Exceptions $exceptions) {
        $exceptions->respond(function ($response, $exception, $request) {
            if ($exception instanceof \Illuminate\Validation\ValidationException && $response->isRedirection() && $request->hasSession()) {
                $old = $request->session()->getOldInput();
                foreach (array_keys($exception->errors()) as $field) {
                    // A rejected array cannot be redisplayed in a text/number control; keep the other fields and item rows.
                    if (is_array(\Illuminate\Support\Arr::get($old, $field))) {
                        \Illuminate\Support\Arr::forget($old, $field);
                    }
                }
                if (isset($exception->errors()['idempotency_key']) || isset($exception->errors()['input'])) {
                    $old = []; // These failures happen before the form's own fields have been validated.
                }
                $request->session()->flashInput($old);
            }
            return $response;
        });
        // Mobile API: every failure is an envelope error with a stable code (the app switches on the code, never on the text).
        $exceptions->render(function (Throwable $e, Illuminate\Http\Request $r) {
            if (! $r->is('api/mobile/*')) { return null; }
            $m = fn (string $code, string $text, int $status, ?string $field = null) => App\Support\MobileApi::error($code, $text, $status, $field);
            if ($e instanceof Illuminate\Validation\ValidationException) {
                $errors = [];
                foreach ($e->errors() as $field => $messages) { foreach ($messages as $text) { $errors[] = ['code' => 'validation_failed', 'field' => $field, 'message' => $text]; } }
                return App\Support\MobileApi::errors($errors, 422);
            }
            if ($e instanceof Illuminate\Auth\AuthenticationException) { return $m('unauthenticated', 'Please sign in.', 401); }
            if ($e instanceof Illuminate\Auth\Access\AuthorizationException) { return $m('forbidden', 'You do not have access.', 403); }
            if ($e instanceof Illuminate\Database\Eloquent\ModelNotFoundException) { return $m('not_found', 'Not found.', 404); }
            if ($e instanceof Illuminate\Http\Exceptions\ThrottleRequestsException) { return $m('rate_limited', 'Too many requests. Try again shortly.', 429); }
            if ($e instanceof App\Support\BusinessRule) { return $m('business_rule', $e->getMessage(), 422); } // only the loan engine's own rule sentences, wrapped by the controllers (never a framework LogicException or SQL text)
            if ($e instanceof Symfony\Component\HttpKernel\Exception\HttpExceptionInterface) {
                $status = $e->getStatusCode();
                return $m($status === 404 ? 'not_found' : ($status === 403 ? 'forbidden' : ($status === 405 ? 'method_not_allowed' : 'request_failed')), [403 => 'You do not have access.', 404 => 'Not found.', 405 => 'Method not allowed.'][$status] ?? 'Request failed.', $status);
            }
            // anything else is a real server error: still reported (logs, alerts) by the handler, but the app only ever sees this fixed sentence, never SQL, paths or class names
            return $m('server_error', 'Something went wrong on our side. Try again.', 500);
        });
        // JSON clients get a fixed sentence per status, never the text an abort() or exception carried (it can name SQL, hosts or paths).
        $generic = [401 => 'Please sign in.', 403 => 'You do not have access.', 404 => 'Not found.', 405 => 'Method not allowed.', 419 => 'This page expired. Refresh and try again.', 429 => 'Too many requests. Wait a minute and try again.', 500 => 'Something went wrong on our side.', 503 => 'We are updating. Try again in a few minutes.'];
        $exceptions->render(function (Illuminate\Database\Eloquent\ModelNotFoundException $e, Illuminate\Http\Request $r) use ($generic) {
            return $r->expectsJson() ? response()->json(['message' => $generic[404]], 404) : null;
        });
        $exceptions->render(function (Illuminate\Auth\Access\AuthorizationException $e, Illuminate\Http\Request $r) use ($generic) {
            return $r->expectsJson() ? response()->json(['message' => $generic[403]], 403) : null;
        });
        $exceptions->render(function (Symfony\Component\HttpKernel\Exception\HttpExceptionInterface $e, Illuminate\Http\Request $r) use ($generic) {
            return $r->expectsJson() ? response()->json(['message' => $generic[$e->getStatusCode()] ?? 'Request failed.'], $e->getStatusCode(), $e->getHeaders()) : null;
        });
    })->create();

if (getenv('APP_ENV') === 'testing' || ($_ENV['APP_ENV'] ?? '') === 'testing') {
    $app->useStoragePath(realpath(__DIR__.'/../.runtime/testing/storage'));
}
$app->dontMergeFrameworkConfiguration();
return $app;
