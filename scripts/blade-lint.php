<?php
/**
 * Compiles every Blade view (components included) and checks the PHP it produces parses. No database, no app boot.
 *   php scripts/blade-lint.php [path-filter]      exit 1 on the first broken view
 */
$app = require __DIR__.'/_view-app.php';
$compiler = $app['blade.compiler'];
$filter = $argv[1] ?? '';
$bad = 0; $n = 0;
$it = new RecursiveIteratorIterator(new RecursiveDirectoryIterator(dirname(__DIR__).'/resources/views', FilesystemIterator::SKIP_DOTS));
foreach ($it as $f) {
    if (! str_ends_with($f->getFilename(), '.blade.php') || ($filter && ! str_contains($f->getPathname(), $filter))) continue;
    $n++;
    try {
        $php = $compiler->compileString(file_get_contents($f->getPathname()));
        token_get_all($php, TOKEN_PARSE);
    } catch (Throwable $e) {
        $bad++;
        echo str_replace(dirname(__DIR__).'/', '', $f->getPathname()).': '.strtok($e->getMessage(), "\n")."\n";
    }
}
echo "$n views compiled, $bad broken\n";
exit($bad ? 1 : 0);
