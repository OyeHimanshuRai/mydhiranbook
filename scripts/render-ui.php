<?php
/**
 * Renders resources/views/dev/ui.blade.php to a static HTML file WITHOUT booting the app (no database, no RuntimeGuard), so the component
 * showcase can be compiled, linted and measured anywhere.
 *   php scripts/render-ui.php <out.html> [css-href ...]
 * The css hrefs (built files from public/build/assets) are linked in order. Used by tests/js/ui-size-audit.mjs and as a Blade compile check.
 */
use Illuminate\Container\Container;
use Illuminate\Events\Dispatcher;
use Illuminate\Filesystem\Filesystem;
use Illuminate\Foundation\Application;
use Illuminate\Http\Request;
use Illuminate\Session\ArraySessionHandler;
use Illuminate\Session\Store;
use Illuminate\Support\Facades\Blade;
use Illuminate\Support\Facades\Facade;
use Illuminate\Support\ViewErrorBag;
use Illuminate\View\ViewServiceProvider;

$root = dirname(__DIR__);
require $root.'/vendor/autoload.php';

$out = $argv[1] ?? null;
$css = array_slice($argv, 2);
if (! $out) { fwrite(STDERR, "usage: php scripts/render-ui.php <out.html> [css-href ...]\n"); exit(2); }

$compiled = sys_get_temp_dir().'/dhiran-ui-render-'.getmypid();
@mkdir($compiled, 0777, true);

$app = new Application($root);
Container::setInstance($app);
Facade::setFacadeApplication($app);
$app->instance('config', new Illuminate\Config\Repository(['view' => ['paths' => [$root.'/resources/views'], 'compiled' => $compiled], 'app' => ['debug' => true]]));
$app->instance('files', new Filesystem());
$app->instance('events', new Dispatcher($app));
$app->singleton('session', fn () => new Store('ui', new ArraySessionHandler(10)));
$app->instance('request', Request::create('/dev/ui'));
$app->register(new ViewServiceProvider($app));
(new App\Providers\IconServiceProvider($app))->register();
(new App\Providers\IconServiceProvider($app))->boot();
$app['view']->share('errors', new ViewErrorBag());

$html = $app['view']->make('dev.ui', ['staticCss' => $css])->render();
file_put_contents($out, $html);
echo strlen($html)." bytes -> $out\n";
