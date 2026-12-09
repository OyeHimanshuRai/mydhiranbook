<?php
/** Minimal Laravel container with the view engine and icon compiler, no database, no RuntimeGuard. Returns the Application. */
use Illuminate\Container\Container;
use Illuminate\Events\Dispatcher;
use Illuminate\Filesystem\Filesystem;
use Illuminate\Foundation\Application;
use Illuminate\Http\Request;
use Illuminate\Session\ArraySessionHandler;
use Illuminate\Session\Store;
use Illuminate\Support\Facades\Facade;
use Illuminate\Support\ViewErrorBag;
use Illuminate\View\ViewServiceProvider;

$root = dirname(__DIR__);
require_once $root.'/vendor/autoload.php';
$compiled = sys_get_temp_dir().'/dhiran-view-app-'.getmypid();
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
(new App\Providers\IconServiceProvider($app))->boot();
$app['view']->share('errors', new ViewErrorBag());
return $app;
