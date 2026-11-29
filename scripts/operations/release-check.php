<?php
// Root-owned deployment helper. Never print credentials or customer records.
$root = $argv[1] ?? '';
$action = $argv[2] ?? '';
require $root.'/vendor/autoload.php';
$app = require $root.'/bootstrap/app.php';
$app->make(Illuminate\Contracts\Console\Kernel::class)->bootstrap();
if ($action === 'pending') {
    $ran = $app['migration.repository']->getRan();
    foreach ($app['migrator']->getMigrationFiles([$root.'/database/migrations']) as $name => $file) {
        if (!in_array($name, $ran, true)) { echo hash_file('sha256', $file).'  '.$name.'.php'.PHP_EOL; }
    }
} elseif ($action === 'health') {
    if (class_exists(App\Support\OperationsHealth::class)) { $app->make(App\Support\OperationsHealth::class)->check(); }
    else { Illuminate\Support\Facades\DB::select('select 1'); }
    echo 'Dependencies available'.PHP_EOL;
} elseif ($action === 'identity') {
    $session = config('session');
    $session['files'] = realpath($session['files']) ?: $session['files'];
    echo hash('sha256', json_encode([
        config('app.key'), $session, config('database.connections.pgsql'), config('queue'),
    ], JSON_THROW_ON_ERROR)).PHP_EOL;
} else {
    throw new RuntimeException('Unknown release check.');
}
