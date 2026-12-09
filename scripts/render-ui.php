<?php
/**
 * Renders resources/views/dev/ui.blade.php to a static HTML file WITHOUT booting the app (no database, no RuntimeGuard), so the component
 * showcase can be compiled, linted and measured anywhere.
 *   php scripts/render-ui.php <out.html> [css-href ...]
 * The css hrefs (built files from public/build/assets) are linked in order. Used by tests/js/ui-size-audit.mjs and as a Blade compile check.
 */
$out = $argv[1] ?? null;
$css = array_slice($argv, 2);
if (! $out) { fwrite(STDERR, "usage: php scripts/render-ui.php <out.html> [css-href ...]\n"); exit(2); }
$app = require __DIR__.'/_view-app.php';
$html = $app['view']->make('dev.ui', ['staticCss' => $css])->render();
file_put_contents($out, $html);
echo strlen($html)." bytes -> $out\n";
