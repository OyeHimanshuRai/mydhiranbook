<?php
/**
 * Renders every Blade view changed on this branch (git diff fix/ui-audit...HEAD) WITHOUT a database and checks the HTML.
 *   php scripts/render-all-views.php [--list] [--self-test] [--verbose] [--only] [--include-dirty] [--dump=<dir>] [--base=<ref>] [view-path-or-name ...]
 * Views with uncommitted edits (git status ' M') belong to another thread and are skipped unless --include-dirty;
 * resources/views/dhiran/old-loans/create.blade.php is always skipped.
 * Extra views can be named as paths or dot names; --only renders just those.
 * Pages get fixture data built from in-memory Eloquent models (no queries); any query that a view still runs throws
 * "database touched" and is reported. Each view renders in variants (rows, empty, optional vars missing, long text,
 * Hindi text, large money, guest / signed-in, permissions allowed / denied).
 * Checks: exceptions, libxml well-formedness, open/close tag counts, leftover <x- tags and Blade directives, duplicate ids,
 * <label for> without a target, <button> without type (FAIL inside a form, WARN outside), <img> without alt (FAIL),
 * unlabelled <input> (WARN). Exit code 1 on any FAIL.
 */

use Illuminate\Contracts\Auth\Access\Gate as GateContract;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Pagination\LengthAwarePaginator;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;

$args = array_slice($argv, 1);
$flags = array_filter($args, fn ($a) => str_starts_with($a, '--'));
$paths = array_values(array_diff($args, $flags));
$base = 'fix/ui-audit';
foreach ($flags as $f) { if (str_starts_with($f, '--base=')) { $base = substr($f, 7); } }
$verbose = in_array('--verbose', $flags, true);
$dump = null; // --dump=<dir>: keep every rendered page as <dir>/<view>.<variant>.html
foreach ($flags as $f) { if (str_starts_with($f, '--dump=')) { $dump = substr($f, 7); @mkdir($dump, 0777, true); } }
$root = dirname(__DIR__);

// ---------------------------------------------------------------- view list
$git = fn (string $cmd) => array_filter(explode("\n", (string) shell_exec('cd '.escapeshellarg($root).' && '.$cmd.' 2>/dev/null')));
$busy = []; // another thread's uncommitted edits: never rendered here, never edited
foreach ($git('git status --porcelain -- resources/views') as $line) {
    if (($line[1] ?? '') === 'M' && ! in_array('--include-dirty', $flags, true)) { $busy[trim(substr($line, 3))] = true; }
}
$busy['resources/views/dhiran/old-loans/create.blade.php'] = true;
$list = $git('git diff --diff-filter=d --name-only '.escapeshellarg($base).'...HEAD -- resources/views');
if (in_array('--only', $flags, true)) { $list = []; }
foreach ($paths as $p) {
    if (! str_contains($p, '/')) { $p = 'resources/views/'.str_replace('.', '/', $p).'.blade.php'; }
    $list[] = ltrim(str_replace($root.'/', '', $p), './');
}
$list = array_values(array_unique(array_filter($list, fn ($p) => str_ends_with($p, '.blade.php') && is_file($root.'/'.$p))));
sort($list);
if (in_array('--list', $flags, true)) {
    foreach ($list as $p) { echo $p.(isset($busy[$p]) ? '   (skipped: uncommitted elsewhere)' : '')."\n"; }
    exit(0);
}

// Undefined variables / keys must fail the render, as they do in the real app (HandleExceptions), not print a warning.
set_error_handler(function (int $no, string $msg, string $file = '', int $line = 0) { if (! (error_reporting() & $no) || ($no & (E_DEPRECATED | E_USER_DEPRECATED))) { return true; } throw new ErrorException($msg, 0, $no, $file, $line); });
// ---------------------------------------------------------------- app (no database, no RuntimeGuard)
$app = require __DIR__.'/_view-app.php';
$viewCfg = $app['config']['view'];
$cfg = [];
foreach (glob($root.'/config/*.php') as $f) { $cfg[basename($f, '.php')] = require $f; }
$cfg['view'] = $viewCfg;
$cfg['app'] = array_merge($cfg['app'] ?? [], ['debug' => true, 'env' => 'testing', 'url' => 'http://dhiran.test', 'key' => 'base64:'.base64_encode(str_repeat('k', 32)), 'cipher' => 'AES-256-CBC', 'locale' => 'en']);
$cfg['cache'] = array_merge($cfg['cache'] ?? [], ['default' => 'array', 'stores' => ['array' => ['driver' => 'array', 'serialize' => false]]]);
$cfg['database'] = array_merge($cfg['database'] ?? [], ['default' => 'pgsql']);
$cfg['session'] = array_merge($cfg['session'] ?? [], ['driver' => 'array']);
$app->instance('config', new Illuminate\Config\Repository($cfg));
$app['env'] = 'testing';
foreach ([Illuminate\Routing\RoutingServiceProvider::class, Illuminate\Translation\TranslationServiceProvider::class, Illuminate\Pagination\PaginationServiceProvider::class,
    Illuminate\Filesystem\FilesystemServiceProvider::class, Illuminate\Cookie\CookieServiceProvider::class, Illuminate\Encryption\EncryptionServiceProvider::class,
    Illuminate\Auth\AuthServiceProvider::class, Illuminate\Cache\CacheServiceProvider::class, Illuminate\Database\DatabaseServiceProvider::class,
    Illuminate\Hashing\HashServiceProvider::class] as $p) { $app->register($p); }
$app->boot();

// Database: a real Postgres connection object (grammar and date formats work) whose PDO throws on first use.
// Plain row reads of a few tables that views look up by themselves (DhiranSettings::getForShop, DhiranAttachment::ownerLabels)
// are answered from fixture rows (where clauses ignored); every other query, and any aggregate, throws DbTouched with its SQL.
final class DbTouched extends RuntimeException {}
final class FixtureConnection extends Illuminate\Database\PostgresConnection {
    public static array $tables = [];
    public function select($query, $bindings = [], $useReadPdo = true)
    {
        if (preg_match('/^select (?!count|exists|sum|max|min|avg)[^()]* from "(\w+)"/', $query, $m) && isset(self::$tables[$m[1]])) { return array_map(fn ($r) => (object) $r, self::$tables[$m[1]]); }
        throw new DbTouched('database touched: '.$query);
    }
}
$app['db']->extend('pgsql', fn () => new FixtureConnection(function () { throw new DbTouched('database touched'); }, 'dhiran', '', ['driver' => 'pgsql', 'name' => 'pgsql']));
Model::setConnectionResolver($app['db']);
Model::setEventDispatcher($app['events']);

// Request + session: old(), csrf_token(), route() and request()->is() work.
$request = Illuminate\Http\Request::create('http://dhiran.test/dhiran/loans');
$app->instance('session.store', $app['session']);
$app['session']->start();
$request->setLaravelSession($app['session']);
$app->instance('request', $request);
$request->setUserResolver(fn ($guard = null) => $app['auth']->guard($guard)->user());

// Routes: the real route files (controllers are only referenced, never run).
Illuminate\Support\Facades\Route::swap($app['router']);
require $root.'/routes/web.php';
$app['router']->getRoutes()->refreshNameLookups();
$app['router']->getRoutes()->refreshActionLookups();
$app['url']->setRequest($request);
$app->register(Illuminate\Validation\ValidationServiceProvider::class);
Illuminate\Http\Request::macro('validate', function (array $rules, ...$params) { return validator($this->all(), $rules, ...$params)->validate(); });

// Assets are not under test: @vite prints nothing.
$app->instance(Illuminate\Foundation\Vite::class, new class extends Illuminate\Foundation\Vite {
    public function __invoke($entrypoints, $buildDirectory = null) { return new Illuminate\Support\HtmlString(''); }
    public function asset($asset, $buildDirectory = null) { return '/build/'.$asset; }
});

// Auth + Gate: a fake signed-in user; the Gate answers every ability with Fx::$allow.
final class Fx { public static bool $allow = true; public static array $counts = []; public static array $t = []; }
class FakeUser extends App\Models\User {
    protected $table = 'users';
    public function hasPermission(string $permission): bool { return Fx::$allow; }
    public function may(string $permission): bool { return Fx::$allow; }
    public function isShopOwner(): bool { return Fx::$allow; }
    public function isOwner(): bool { return Fx::$allow; }
}
class FakeAdmin extends App\Models\Platform\PlatformAdmin {
    protected $table = 'platform_admins';
    public function hasPermission(string $permission): bool { return Fx::$allow; }
    public function isSuperAdmin(): bool { return Fx::$allow; }
}
// Shop helpers that count or look up rows: answered from fixture values instead of queries.
class FxShop extends App\Models\Shop {
    protected $table = 'shops';
    public ?App\Models\Platform\ShopSubscription $fxSub = null;
    public function currentSubscription(): ?App\Models\Platform\ShopSubscription { return $this->fxSub; }
    public function accessUntil(bool $startedOnly = false): ?Illuminate\Support\Carbon { return $this->fxSub?->ends_at; }
    public function approvedReferralCount(): int { return Fx::$counts['referrals'] ?? 2; }
    public function currentStaffCount(): int { return Fx::$counts['staff'] ?? 3; }
    public function pledgedItemCount(): int { return Fx::$counts['items'] ?? 12; }
}
$app->singleton(GateContract::class, fn ($app) => (new Illuminate\Auth\Access\Gate($app, fn () => $app['auth']->user()))
    ->before(fn (?Illuminate\Contracts\Auth\Authenticatable $u = null, $ability = null) => Fx::$allow));
// The loan page asks the loan service a few questions from inside the view; these answer from the fixture loan instead of queries.
class FxDhiranService extends App\Services\DhiranService {
    public function evidenceStatus(App\Models\Dhiran\DhiranLoan $loan): array { $ok = Fx::$counts['evidence'] ?? true; return ['item_photo' => $ok, 'id_proof' => $ok, 'ok' => $ok]; }
    public function reversiblePayment(App\Models\Dhiran\DhiranLoan $loan): ?App\Models\Dhiran\DhiranPayment { return $loan->status === 'active' ? $loan->payments->first() : null; }
    public function releaseMinimum(App\Models\Dhiran\DhiranLoan $loan, App\Models\Dhiran\DhiranLoanItem $item): float { return 12345.5; }
}
$app->singleton(App\Services\DhiranService::class, fn () => new FxDhiranService());
$noticeMemo = new ReflectionProperty(App\Services\Dhiran\Notices::class, 'memo');

$viewsSeen = [];
$app['events']->listen('composing: *', function ($event, $payload) use (&$viewsSeen) { $viewsSeen[$payload[0]->getPath()] = true; });

// ---------------------------------------------------------------- fixture builders (in-memory models, no queries)
$T = ['plain' => ['name' => 'Ramesh', 'last' => 'Patel', 'text' => 'Gold chain, 22K', 'money' => 45250.5],
      'long' => ['name' => str_repeat('Ramakrishnan ', 15), 'last' => str_repeat('Venkataraman', 5), 'text' => str_repeat('Long description of a gold necklace with stones ', 5), 'money' => 45250.5],
      'hindi' => ['name' => 'राम कुमार', 'last' => 'शर्मा', 'text' => 'सोने की चेन, २२ कैरेट', 'money' => 45250.5],
      'money' => ['name' => 'Ramesh', 'last' => 'Patel', 'text' => 'Gold chain, 22K', 'money' => 98765432.10]];
$mk = function (string $class, array $attrs, array $rels = []): Model {
    $m = new $class();
    $m->forceFill($attrs);
    $m->exists = true;
    $m->syncOriginal();
    foreach ($rels as $k => $v) { $m->setRelation($k, $v); }
    return $m;
};
$shop = function (int $id = 1) use ($mk) {
    $sub = $mk(App\Models\Platform\ShopSubscription::class, ['id' => $id, 'shop_id' => $id, 'status' => 'active', 'billing_cycle' => 'yearly', 'starts_at' => now()->subMonths(3), 'ends_at' => now()->addMonths(9), 'grace_ends_at' => now()->addMonths(9)->addDays(7)],
        ['plan' => $mk(App\Models\Platform\Plan::class, ['id' => 1, 'code' => 'dhiran-yearly', 'name' => 'Dhiran yearly', 'grace_days' => 7, 'features' => ['staff_limit' => 5, 'max_items' => 500]])]);
    $s = $mk(FxShop::class, ['id' => $id, 'name' => Fx::$t['name'].' Jewellers', 'phone' => '+91 98765 43210', 'address' => Fx::$t['text'].', MG Road, Pune', 'status' => 'active', 'submissions' => 1, 'created_at' => now()->subYear(), 'updated_at' => now(), 'reviewed_at' => now()->subMonths(11), 'referral_code' => 'RAM123']);
    $s->fxSub = $sub;
    return $s;
};
$user = fn (int $id = 1, ?Model $shopM = null) => $mk(FakeUser::class, ['id' => $id, 'shop_id' => $shopM?->id ?? 1, 'name' => Fx::$t['name'].' '.Fx::$t['last'], 'email' => "user$id@example.test", 'mobile_number' => '98765432'.str_pad((string) $id, 2, '0', STR_PAD_LEFT), 'is_active' => true, 'role_id' => $id, 'email_verified_at' => now()->subMonth(), 'created_at' => now()->subMonths(6), 'updated_at' => now()],
    ['shop' => $shopM ?? $shop(), 'assignedRole' => $mk(App\Models\Role::class, ['id' => $id, 'shop_id' => 1, 'name' => $id === 1 ? 'owner' : 'staff', 'display_name' => $id === 1 ? 'Owner' : 'Staff'])]);
$paginate = fn (Collection $rows, int $perPage = 25) => (new LengthAwarePaginator($rows, $rows->isEmpty() ? 0 : $rows->count() + 40, $perPage, 1, ['path' => 'http://dhiran.test/x']));

// ---------------------------------------------------------------- per-view data
// Each entry: fn(string $variant): array|string  (string = SKIP reason). Variants: rows, empty, minimal, long, hindi, money.
$fixtures = [];
$static = fn (array $data = []) => fn (string $v) => $data;
foreach ([401, 403, 404, 419, 422, 429, 500, 503] as $code) {
    $fixtures["errors.$code"] = ['variants' => ['rows'], 'guestToo' => true, 'data' => fn () => ['exception' => new Symfony\Component\HttpKernel\Exception\HttpException($code, $code === 403 ? 'Access ended' : '')]];
}
$fixtures['errors._layout'] = ['variants' => ['rows', 'long', 'hindi'], 'guestToo' => true, 'data' => fn () => ['code' => 404, 'title' => Fx::$t['text'], 'text' => Fx::$t['text']]];
foreach (['auth.login', 'auth.register', 'auth.forgot-password'] as $v) { $fixtures[$v] = ['auth' => 'guest', 'variants' => ['rows', 'errors'], 'data' => $static()]; }
$fixtures['auth.reset-password'] = ['auth' => 'guest', 'variants' => ['rows', 'errors', 'long'], 'data' => fn () => ['token' => 'tok123', 'email' => 'a@example.test']];
$fixtures['auth.base'] = ['auth' => 'guest', 'variants' => ['rows'], 'data' => $static()];
$rows = fn (string $v, callable $make, int $n = 3) => collect($v === 'empty' ? [] : range(1, $n))->map($make)->values();
$withShop = function (Model $s, int $i = 1) use ($shop) { $s->setRelation('referrer', $i === 2 ? $shop(9) : null); $s->setRelation('current', $s->fxSub); $s->referred_by_text = $i === 3 ? Fx::$t['text'] : null; return $s; };
$admin = fn (int $id) => (function () use ($mk, $id) { return $mk(FakeAdmin::class, ['id' => $id, 'name' => Fx::$t['name'].' '.Fx::$t['last'], 'email' => "admin$id@example.test", 'role' => $id === 1 ? 'super_admin' : 'admin', 'is_active' => $id !== 3, 'two_factor_enabled' => $id !== 2, 'permissions' => ['can_manage_shops']]); })();
$adminViews = ['variants' => ['rows', 'empty', 'long', 'hindi', 'errors'], 'auth' => 'admin'];
$fixtures['admin.accounts'] = $adminViews + ['data' => fn ($v) => ['admins' => $rows($v, $admin)]];
$fixtures['admin.audit'] = $adminViews + ['data' => fn ($v) => ['logs' => $paginate($rows($v, fn ($i) => $mk(App\Models\Platform\PlatformAuditLog::class, ['id' => $i, 'action' => 'shop.approve', 'ip' => '10.0.0.'.$i, 'target_type' => 'shop', 'target_id' => $i, 'reason' => $i === 2 ? '' : Fx::$t['text'], 'before' => $i === 1 ? ['status' => 'pending'] : null, 'after' => $i === 1 ? ['status' => 'active'] : null, 'created_at' => now()->subDays($i)], ['actor' => $i === 3 ? null : $admin($i)])))]];
$fixtures['admin.dashboard'] = $adminViews + ['data' => fn ($v) => ['stats' => $v === 'empty' ? ['shops' => 0, 'active' => 0, 'suspended' => 0, 'entitled' => 0, 'pending' => 0] : ['shops' => 120, 'active' => 100, 'suspended' => 4, 'entitled' => 98, 'pending' => 3], 'adminCount' => 2,
    'ending' => $rows($v, function ($i) use ($shop) { $s = $shop($i); $s->access_ends = [null, now()->subDays(3)->toDateString(), now()->addDays(10)->toDateString()][$i - 1]; return $s; })]];
$fixtures['admin.plans.index'] = $adminViews + ['data' => fn ($v) => ['plans' => $rows($v, fn ($i) => $mk(App\Models\Platform\Plan::class, ['id' => $i, 'code' => "plan-$i", 'name' => Fx::$t['name'].' plan', 'grace_days' => 7, 'features' => ['staff_limit' => 5, 'max_items' => 500]]))]];
$fixtures['admin.requests'] = $adminViews + ['data' => fn ($v) => (function () use ($v, $rows, $shop, $withShop, $user) {
    $shops = $rows($v, fn ($i) => $withShop(tap($shop($i), function ($s) use ($i) { $s->status = 'pending'; $s->submissions = $i; $s->previous_review_note = $i === 2 ? Fx::$t['text'] : null; $s->phone = $i === 3 ? null : $s->phone; }), $i));
    return ['shops' => $shops, 'owners' => $shops->mapWithKeys(fn ($s) => [$s->id => $s->id === 3 ? collect() : collect([$user($s->id, $s)])])->all(),
        'rejected' => $rows($v, fn ($i) => tap($shop($i + 10), function ($s) { $s->status = 'rejected'; $s->review_note = Fx::$t['text']; }))];
})()];
$fixtures['admin.shops.index'] = $adminViews + ['data' => fn ($v) => ['q' => $v === 'empty' ? Fx::$t['name'] : '', 'shops' => $paginate($rows($v, fn ($i) => $withShop($shop($i), $i)))]];
$fixtures['admin.shops.show'] = $adminViews + ['data' => fn ($v) => (function () use ($v, $shop, $withShop, $user, $rows, $mk) {
    $s = $withShop($shop(1), $v === 'long' ? 2 : 3);
    if ($v === 'empty') { $s->status = 'suspended'; $s->suspension_reason = 'Unpaid'; $s->suspended_at = now(); $s->fxSub = null; }
    $owner = $user(1, $s);
    return ['shop' => $s, 'current' => $s->fxSub, 'staff' => 3, 'owner' => $v === 'empty' ? null : $owner, 'resetOwner' => $v === 'empty' ? null : $owner,
        'events' => $rows($v, fn ($i) => $mk(App\Models\Platform\SubscriptionEvent::class, ['id' => $i, 'event_type' => 'granted', 'reason' => Fx::$t['text'], 'after' => ['ends_at' => '2027-01-01'], 'created_at' => now()->subDays($i)])),
        'plans' => $rows('rows', fn ($i) => $mk(App\Models\Platform\Plan::class, ['id' => $i, 'code' => "plan-$i"]))];
})()];
$fixtures['admin.layout'] = $adminViews + ['variants' => ['rows'], 'data' => $static()];
// ---- shop app (dhiran) models
$settingsRow = fn () => ['id' => 1, 'shop_id' => 1, 'is_enabled' => true, 'default_interest_rate_monthly' => '2.00', 'default_interest_type' => 'flat', 'default_penalty_rate_monthly' => '0.50',
    'default_ltv_ratio' => '75.00', 'high_value_ltv_ratio' => '75.00', 'high_value_threshold' => '250000.00', 'default_tenure_months' => 12, 'default_min_lock_months' => 0,
    'default_min_interest_months' => 1, 'min_loan_amount' => '1000.00', 'max_loan_amount' => '5000000.00', 'processing_fee_type' => 'flat', 'processing_fee_value' => '0.00',
    'grace_period_days' => 30, 'forfeiture_notice_days' => 30, 'loan_number_prefix' => 'DH-', 'loan_number_digits' => 5, 'kyc_mandatory' => true, 'sms_reminders_enabled' => false,
    'reminder_days_before_due' => 7, 'advance_interest_enabled' => true, 'advance_interest_default_months' => 1, 'notices_popup' => true, 'notices_off' => '[]',
    'notices_interest_days' => null, 'notices_forfeit_days' => 7, 'hidden_receipt_fields' => '[]', 'receipt_customer_photo' => true, 'receipt_item_photos' => true,
    'terms_text' => Fx::$t['text'], 'receipt_footer_text' => Fx::$t['text'], 'closure_footer_text' => Fx::$t['text'], 'created_at' => now()->subYear(), 'updated_at' => now()];
$settings = fn () => (new App\Models\Dhiran\DhiranSettings())->newFromBuilder($settingsRow());
$customer = fn (int $i = 1) => $mk(App\Models\Customer::class, ['id' => $i, 'shop_id' => 1, 'customer_code' => 'C-'.str_pad((string) $i, 4, '0', STR_PAD_LEFT), 'first_name' => Fx::$t['name'], 'last_name' => Fx::$t['last'],
    'mobile' => '98765432'.str_pad((string) $i, 2, '0', STR_PAD_LEFT), 'email' => "c$i@example.test", 'address' => Fx::$t['text'].', Pune', 'notes' => $i === 1 ? Fx::$t['text'] : null, 'is_active' => true,
    'created_at' => now()->subMonths(5), 'updated_at' => now(), 'loans_count' => 3, 'active_loans_count' => 1, 'pending_evidence_count' => 1, 'closed_loans_count' => 1, 'forfeited_loans_count' => 0], ['profilePhoto' => null]);
$item = fn (int $i = 1, string $status = 'pledged', int $loanId = 1) => $mk(App\Models\Dhiran\DhiranLoanItem::class, ['id' => $i, 'shop_id' => 1, 'dhiran_loan_id' => $loanId, 'description' => Fx::$t['text'], 'category' => 'chain', 'metal_type' => $i % 10 === 2 ? 'silver' : 'gold',
    'quantity' => 1, 'gross_weight' => '12.500000', 'stone_weight' => '0.500000', 'net_metal_weight' => '12.000000', 'purity' => '91.60', 'fine_weight' => '10.992000', 'rate_per_gram_at_pledge' => '6500.0000',
    'market_value' => (string) Fx::$t['money'], 'loan_value' => (string) Fx::$t['money'], 'huid' => 'AB12C'.$i, 'status' => $status, 'released_at' => $status === 'released' ? now()->subDay() : null, 'release_condition_note' => $status === 'released' ? Fx::$t['text'] : null,
    'forfeited_at' => $status === 'forfeited' ? now()->subDay() : null, 'created_at' => now()->subMonths(2), 'updated_at' => now()]);
$payment = fn (int $i = 1, ?Model $loan = null) => $mk(App\Models\Dhiran\DhiranPayment::class, ['id' => $i, 'shop_id' => 1, 'dhiran_loan_id' => $loan?->id ?? 1, 'payment_date' => now()->subDays($i * 10)->toDateString(),
    'type' => ['interest_payment', 'principal_repayment', 'disbursement'][($i - 1) % 3], 'direction' => $i % 3 === 0 ? 'out' : 'in', 'amount' => (string) Fx::$t['money'], 'interest_component' => '1200.00', 'penalty_component' => $i % 3 === 2 ? '50.00' : '0.00',
    'principal_component' => '1000.00', 'processing_fee_component' => '0.00', 'payment_method' => 'cash', 'receipt_number' => 'R-'.$i, 'notes' => Fx::$t['text'], 'outstanding_principal_after' => '1000.00', 'outstanding_interest_after' => '0.00',
    'outstanding_penalty_after' => '0.00', 'created_by' => 1, 'created_at' => now()->subDays($i * 10), 'updated_at' => now()], ['loan' => $loan, 'creator' => null]);
$loan = function (int $i = 1, string $status = 'active', bool $deep = true) use ($mk, $customer, $item, $payment, $user) {
    $l = $mk(App\Models\Dhiran\DhiranLoan::class, ['id' => $i, 'shop_id' => 1, 'customer_id' => $i, 'loan_number' => 'DH-'.str_pad((string) $i, 5, '0', STR_PAD_LEFT), 'loan_date' => now()->subMonths(13)->toDateString(),
        'gold_rate_on_date' => '6500.0000', 'silver_rate_on_date' => '80.0000', 'principal_amount' => (string) Fx::$t['money'], 'processing_fee' => '100.00', 'processing_fee_type' => 'flat', 'interest_rate_monthly' => '2.00', 'interest_type' => 'flat',
        'penalty_rate_monthly' => '0.50', 'ltv_ratio_applied' => '75.00', 'total_collateral_value' => (string) (Fx::$t['money'] * 1.3), 'total_fine_weight' => '10.992000', 'outstanding_principal' => (string) Fx::$t['money'],
        'outstanding_interest' => '1200.00', 'outstanding_penalty' => '50.00', 'interest_accrued_through' => now()->toDateString(), 'total_interest_collected' => '2400.00', 'total_penalty_collected' => '0.00', 'total_principal_collected' => '0.00',
        'tenure_months' => 12, 'maturity_date' => now()->subMonth()->toDateString(), 'min_lock_months' => 0, 'grace_period_days' => 30, 'min_interest_months' => 1, 'advance_interest_months' => 0, 'interest_periods_paid' => 0, 'interest_prepaid' => '0.00',
        'forfeiture_notice_edit' => null, 'status' => $status, 'renewed_count' => 0, 'renewed_from_id' => null, 'kyc_aadhaar' => 'XXXX-XXXX-1234', 'terms_text' => Fx::$t['text'], 'notes' => Fx::$t['text'],
        'closed_at' => $status === 'closed' ? now()->subDay() : null, 'closure_notes' => $status === 'closed' ? Fx::$t['text'] : null, 'forfeited_at' => $status === 'forfeited' ? now()->subDay() : null,
        'forfeiture_notice_sent_at' => null, 'forfeiture_notice_text' => null, 'forfeiture_deadline' => null, 'brought_forward' => false, 'items_handed_over_at' => null, 'interest_capitalised' => '0.00', 'created_by' => 1,
        'created_at' => now()->subMonths(13), 'updated_at' => now(), 'items_count' => 3, 'evidence_ok' => $i !== 2,
        'disbursed' => (string) Fx::$t['money'], 'earned_interest' => '2400.00', 'earned_penalty' => '0.00', 'earned_fees' => '100.00', 'earned_total' => '2500.00'],
        ['customer' => $customer($i), 'creator' => $user(1), 'renewedFrom' => null, 'renewals' => collect()]);
    if ($deep) {
        $l->setRelation('items', collect([1, 2, 3])->map(fn ($n) => $item($i * 10 + $n, $status === 'closed' ? 'released' : ($status === 'forfeited' ? 'forfeited' : 'pledged'), $i)->setRelation('loan', $l)));
        $l->setRelation('payments', collect([1, 2, 3])->map(fn ($n) => $payment($i * 10 + $n, $l)));
    }
    return $l;
};
$attachment = fn (int $i, string $owner = 'dhiran_loan', string $type = 'item_photo', int $ownerId = 1) => $mk(App\Models\Dhiran\DhiranAttachment::class, ['id' => $i, 'shop_id' => 1, 'owner_type' => $owner, 'owner_id' => $ownerId,
    'document_type' => $type, 'file_disk' => 'local', 'file_path' => "dhiran/$i.jpg", 'original_name' => Fx::$t['name'].'.jpg', 'mime_type' => $i === 3 ? 'application/pdf' : 'image/jpeg', 'size_bytes' => 120000, 'uploaded_by' => 1,
    'created_at' => now()->subDays($i), 'updated_at' => now()], ['uploader' => null]);
$event = fn (int $i, int $loanId = 1) => $mk(App\Models\Dhiran\LoanEvent::class, ['id' => $i, 'shop_id' => 1, 'dhiran_loan_id' => $loanId, 'user_id' => 1, 'actor_name' => Fx::$t['name'], 'event' => 'payment.recorded',
    'category' => ['money', 'item', 'document'][$i % 3], 'summary' => Fx::$t['text'], 'details' => ['amount' => Fx::$t['money']], 'ip' => '10.0.0.1', 'occurred_at' => now()->subHours($i * 5)]);
$listFilters = fn (array $query = []) => App\Services\Dhiran\DhiranListFilters::fromRequest(Illuminate\Http\Request::create('/x', 'GET', $query));
$loanStatuses = ['active', 'pending_evidence', 'closed'];
$loansPage = fn (string $v) => $paginate($rows($v, fn ($i) => $loan($i, $loanStatuses[$i - 1], false)));
$withSettings = function (callable $data) use ($settingsRow) { return function (string $v) use ($data, $settingsRow) { FixtureConnection::$tables = ['dhiran_settings' => [$settingsRow()],
    'dhiran_loan_items' => [['id' => 11, 'dhiran_loan_id' => 1, 'description' => Fx::$t['text']]], 'dhiran_loans' => [['id' => 1, 'loan_number' => 'DH-00001']], 'dhiran_item_sales' => []]; Fx::$counts['evidence'] = $v !== 'empty'; return $data($v); }; };
$page = fn (callable $data, array $extra = []) => $extra + ['data' => $withSettings($data)];
$money = fn () => Fx::$t['money'];
$loanTotals = fn (string $v) => $v === 'empty' ? ['count' => 0, 'principal' => 0.0, 'outstanding' => 0.0, 'disbursed' => 0.0, 'interest' => 0.0, 'penalty' => 0.0, 'fees' => 0.0, 'items' => 0]
    : ['count' => 3, 'principal' => $money() * 3, 'outstanding' => $money() * 2, 'disbursed' => $money() * 3, 'interest' => 7200.0, 'penalty' => 150.0, 'fees' => 300.0, 'items' => 9];

$fixtures['dhiran.activate'] = $page(fn ($v) => ['settings' => $settings()], ['variants' => ['rows']]);
$fixtures['dhiran.loans'] = $page(fn ($v) => ['loans' => $loansPage($v), 'filters' => $listFilters($v === 'minimal' ? [] : ['search' => mb_substr(Fx::$t['name'], 0, 100), 'status' => 'active'])]);
$fixtures['dhiran.reports.index'] = $page(fn ($v) => [], ['variants' => ['rows']]);
$fixtures['dhiran.reports.active'] = $page(fn ($v) => ['loans' => $loansPage($v), 'totals' => $loanTotals($v), 'filters' => $listFilters()]);
$fixtures['dhiran.reports.overdue'] = $page(fn ($v) => ['loans' => $loansPage($v), 'totals' => $loanTotals($v), 'filters' => $listFilters()]);
$fixtures['dhiran.reports.forfeiture'] = $page(fn ($v) => ['loans' => $paginate($rows($v, fn ($i) => $loan($i, 'forfeited', false))), 'totals' => $loanTotals($v), 'filters' => $listFilters()]);
$fixtures['dhiran.reports.profitability'] = $page(fn ($v) => ['loans' => $loansPage($v), 'totals' => $loanTotals($v), 'filters' => $listFilters(['period' => 'this_month']), 'from' => now()->startOfMonth()->toDateString(), 'to' => now()->toDateString()]);
$fixtures['dhiran.reports.interest'] = $page(fn ($v) => ['payments' => $paginate($rows($v, fn ($i) => $payment($i, $loan($i, 'active', false)))), 'totalInterest' => $money(), 'totalPenalty' => 150.0,
    'footer' => ['amount' => $money(), 'interest' => 3600.0, 'penalty' => 150.0, 'principal' => 3000.0], 'filters' => $listFilters(), 'from' => now()->startOfMonth()->toDateString(), 'to' => now()->toDateString()]);
$fixtures['dhiran.reports.cashbook'] = $page(fn ($v) => ['entries' => $paginate($rows($v, fn ($i) => $mk(App\Models\Dhiran\DhiranCashEntry::class, ['id' => $i, 'shop_id' => 1, 'dhiran_loan_id' => $i, 'dhiran_payment_id' => $i, 'type' => $i === 2 ? 'out' : 'in',
    'source' => 'interest_payment', 'payment_method' => 'cash', 'amount' => (string) $money(), 'entry_date' => now()->subDays($i)->toDateString(), 'description' => Fx::$t['text'], 'created_at' => now()], ['loan' => $loan($i, 'active', false)]))),
    'totals' => ['opening' => $money(), 'in' => $money() * 2, 'out' => $money(), 'net' => $money(), 'closing' => $money() * 2], 'pageStartBalance' => $money(), 'filters' => $listFilters(), 'from' => now()->startOfMonth()->toDateString(), 'to' => now()->toDateString()]);
$fixtures['dhiran.reports.mobile-print'] = ['variants' => ['rows', 'empty', 'long', 'hindi', 'money'], 'data' => fn ($v) => ['shop' => Fx::$t['name'], 'title' => 'Active loans', 'period' => 'All dates', 'when' => now()->format('d M Y, h:i A'),
    'cols' => ['Loan', 'Customer', 'Principal', 'Outstanding'], 'table' => $rows($v, fn ($i) => ["DH-$i", Fx::$t['name'], number_format($money(), 2), number_format($money(), 2)])->all(), 'totals' => ['Loans' => 3, 'Principal' => number_format($money() * 3, 2)],
    'shown' => $v === 'empty' ? 0 : 3, 'total' => $v === 'empty' ? 0 : 43, 'right' => ['Principal', 'Outstanding']]];
$fixtures['dhiran.settings'] = $page(fn ($v) => ['settings' => $settings()], ['variants' => ['rows', 'errors', 'long', 'money']]);
$fixtures['dhiran.notice-settings'] = $page(fn ($v) => ['o' => $o = App\Services\Dhiran\Notices::options(1), 'toggles' => App\Services\Dhiran\Notices::toggles($o)], ['variants' => ['rows', 'errors']]);
$fixtures['dhiran.receipt-settings'] = $page(fn ($v) => ['settings' => $s = $settings(), 'hints' => (new ReflectionClassConstant(App\Http\Controllers\DhiranReceiptSettingsController::class, 'HINTS'))->getValue(), 'printed' => $v === 'empty' ? [] : $s->printedReceiptFields()], ['variants' => ['rows', 'empty', 'errors']]);
$fixtures['dhiran.referrals'] = $page(fn ($v) => ['code' => 'RAM123', 'link' => url('/register?ref=RAM123'), 'approved' => $v === 'empty' ? 0 : 2,
    'referred' => $rows($v, fn ($i) => $mk(App\Models\Shop::class, ['id' => $i + 10, 'name' => Fx::$t['name'].' Jewellers', 'status' => ['pending', 'active', 'rejected'][$i - 1], 'created_at' => now()->subDays($i)]))]);
$fixtures['dhiran.activity'] = $page(fn ($v) => ['loan' => $loan(1), 'events' => $paginate($rows($v, fn ($i) => $event($i)), 100), 'filters' => $v === 'minimal' ? [] : ['cat' => 'money', 'who' => Fx::$t['name'], 'from' => now()->subMonth()->toDateString(), 'to' => now()->toDateString()],
    'actors' => collect([Fx::$t['name'], 'Owner']), 'dayTotals' => [now()->toDateString() => 2, now()->subDay()->toDateString() => 1]]);
$fixtures['dhiran.sale-review'] = $page(fn ($v) => ['loan' => $l = $loan(1, 'forfeited'), 'item' => $l->items->first(), 'value' => $money(), 'quote' => ['dues' => 50000.0, 'recovered' => 50000.0, 'surplus' => $v === 'empty' ? 0.0 : $money() - 50000, 'shortfall' => $v === 'empty' ? 1200.0 : 0.0, 'principal' => 40000.0, 'interest' => 9000.0, 'penalty' => 1000.0]], ['variants' => ['rows', 'empty', 'long', 'hindi', 'money']]);
$fixtures['dhiran.old-loans.index'] = $page(fn ($v) => ['loans' => $paginate($rows($v, fn ($i) => tap($loan($i, $loanStatuses[$i - 1], false), fn ($l) => $l->brought_forward = true))),
    'filters' => ['evidence' => ['legend' => 'Photo and ID proof', 'any' => 'All', 'options' => ['missing' => ['Evidence missing', null], 'done' => ['Evidence complete', null]]]]]);
$fixtures['dhiran.old-loans.upload'] = $page(fn ($v) => ['columns' => App\Services\Dhiran\DhiranOldLoans::COLUMNS, 'maxRows' => App\Services\Dhiran\DhiranOldLoans::MAX_ROWS], ['variants' => ['rows', 'errors']]);
$fixtures['dhiran.old-loans.preview'] = $page(fn ($v) => ['token' => 'abc-123', 'loans' => $rows($v, fn ($i) => ['ticket' => "T-$i", 'rows' => [$i + 1, $i + 2], 'problems' => $i === 2 ? [Fx::$t['text'], 'Mobile number is missing'] : [],
    'data' => ['borrower' => ['first_name' => Fx::$t['name'], 'last_name' => Fx::$t['last'], 'mobile' => $i === 3 ? null : '9876543210'], 'principal_amount' => $money(), 'principal_owed' => $money(), 'items' => [['description' => Fx::$t['text']], ['description' => 'Ring']]]])->all()]);
$fixtures['dhiran.items.show'] = $page(fn ($v) => (function () use ($v, $loan, $attachment) {
    $l = $loan(1, $v === 'empty' ? 'closed' : 'active'); $it = $l->items->first();
    return ['item' => $it, 'loan' => $v === 'minimal' ? null : $l, 'attachments' => $v === 'empty' ? collect() : collect([$attachment(1, 'dhiran_loan_item', 'item_photo', $it->id), $attachment(2, 'dhiran_loan', 'valuation_proof'), $attachment(3, 'dhiran_loan', 'loan_document')])];
})());
$fixtures['dhiran.forfeiture-notice'] = $page(fn ($v) => ['loan' => tap($loan(1, 'active'), fn ($l) => $l->setRelation('shop', $shop(1)))] + ($v === 'empty' ? ['sample' => true] : []), ['variants' => ['rows', 'empty', 'long', 'hindi', 'money', 'errors']]);
$fixtures['dhiran.borrowers.create'] = $page(fn ($v) => $v === 'empty' ? [] : ['customer' => $customer(1)], ['variants' => ['rows', 'empty', 'errors', 'long', 'hindi']]);
$fixtures['dhiran.borrowers.index'] = $page(fn ($v) => ['borrowers' => $b = $paginate($rows($v, $customer)), 'outstanding' => $b->getCollection()->mapWithKeys(fn ($c) => [$c->id => $c->id === 3 ? 0.0 : $money()])->all(),
    'tabCounts' => $v === 'empty' ? ['all' => 0, 'active' => 0, 'paid' => 0, 'none' => 0] : ['all' => 43, 'active' => 20, 'paid' => 13, 'none' => 10], 'show' => $v === 'minimal' ? null : 'active']);
// ---- staff, access, print partials
$perm = fn (int $i, string $group) => $mk(App\Models\Permission::class, ['id' => $i, 'name' => ['dhiran.view', 'dhiran.create', 'dhiran.reports', 'staff.manage', 'settings.edit', 'dhiran.audit'][$i - 1] ?? "p.$i", 'display_name' => Fx::$t['name'].' permission '.$i, 'group' => $group]);
$perms = fn () => collect([1, 2, 3, 4, 5, 6])->map(fn ($i) => $perm($i, $i <= 3 ? 'Loans' : 'Staff'));
$role = fn (int $i, bool $withPerms = true) => $mk(App\Models\Role::class, ['id' => $i, 'shop_id' => 1, 'name' => ['owner', 'manager', 'cashier', 'viewer'][$i - 1] ?? "role$i", 'display_name' => Fx::$t['name'].' role '.$i, 'description' => Fx::$t['text']], $withPerms ? ['permissions' => $perms()->take($i + 1)] : []);
$staffUser = function (int $i) use ($user, $role) { $u = $user($i); $u->setRelation('assignedRole', $role($i <= 4 ? $i : 2, false)); $u->employment_status = $i === 3 ? 'terminated' : 'active'; $u->terminated_at = $i === 3 ? now()->subDay() : null; $u->is_active = $i !== 3; $u->role_id = $i; return $u; };
$fixtures['staff.settings'] = $page(fn ($v) => ['activeTab' => $v === 'minimal' ? 'roles' : 'staff', 'roles' => collect([1, 2, 3])->map(fn ($i) => $role($i)), 'permissionGroups' => $perms()->groupBy('group'),
    'staff' => $v === 'empty' ? collect([$staffUser(1)]) : collect([1, 2, 3, 4])->map($staffUser), 'staffLimit' => $v === 'empty' ? -1 : 5, 'staffCount' => $v === 'empty' ? 0 : 3], ['variants' => ['rows', 'empty', 'minimal', 'long', 'hindi', 'errors']]);
$fixtures['staff.create'] = $page(fn ($v) => ['shop' => $shop(1), 'roles' => $rows($v, fn ($i) => $role($i + 1, false))], ['variants' => ['rows', 'empty', 'long', 'hindi', 'errors']]);
$fixtures['staff.edit'] = $page(fn ($v) => ['staff' => $staffUser(2), 'roles' => $rows($v, fn ($i) => $role($i + 1, false))], ['variants' => ['rows', 'empty', 'long', 'hindi', 'errors']]);
$fixtures['subscription.status'] = $page(fn ($v) => ['subscription' => $v === 'empty' ? null : $shop(1)->fxSub, 'hasShop' => $v !== 'minimal'], ['variants' => ['rows', 'empty', 'minimal']]);
foreach (['dhiran._print-tokens', 'dhiran._receipt-css', 'dhiran._tag-styles'] as $v) { $fixtures[$v] = ['variants' => ['rows'], 'data' => $static(['w' => 58])]; }
// ---- the three large pages
$fixtures['dhiran.borrowers.show'] = $page(fn ($v) => (function () use ($v, $customer, $loan, $payment, $attachment, $paginate, $rows, $money) {
    $c = $customer(1);
    $loans = $rows($v, fn ($i) => $loan($i, ['active', 'pending_evidence', 'closed'][$i - 1]));
    $types = (new ReflectionClassConstant(App\Http\Controllers\DhiranController::class, 'PROFILE_PAYMENT_TYPES'))->getValue();
    $counts = array_map(fn () => $v === 'empty' ? 0 : 2, $types);
    return ['customer' => $c, 'loans' => $loans,
        'summary' => ['active' => $v === 'empty' ? 0 : 1, 'pending_evidence' => $v === 'empty' ? 0 : 1, 'closed' => $v === 'empty' ? 0 : 1, 'renewed' => 0, 'forfeited' => 0,
            'principal_outstanding' => $v === 'empty' ? 0.0 : $money() * 2, 'interest_outstanding' => $v === 'empty' ? 0.0 : 2400.0, 'total_collected' => $v === 'empty' ? 0.0 : $money()],
        'payments' => $paginate($rows($v, fn ($i) => $payment($i, $loan($i, 'active', false))), 10),
        'attachments' => $v === 'empty' ? collect() : collect([$attachment(1, 'customer', 'id_proof_front', 1), $attachment(2, 'dhiran_loan_item', 'item_photo', 11), $attachment(3, 'dhiran_loan', 'loan_document', 1)]),
        'itemsWithPhoto' => $v === 'empty' ? [] : [11], 'kycAadhaar' => $v === 'minimal' ? null : 'XXXX-XXXX-1234', 'kycPan' => $v === 'minimal' ? null : 'ABCDE1234F',
        'loanList' => $paginate($loans, 10), 'loanStatus' => $v === 'minimal' ? null : 'active', 'paymentTypes' => $types, 'paymentTypeCounts' => $counts,
        'paymentType' => $v === 'minimal' ? null : 'interest', 'paymentLoan' => $v === 'minimal' ? null : 1,
        'paymentSummary' => ['received' => $money(), 'interest' => 3600.0, 'penalty' => 50.0], 'hasPayments' => $v !== 'empty'];
})(), ['variants' => ['rows', 'empty', 'minimal', 'long', 'hindi', 'money']]);
// The loan page, once per loan state; 'empty' = a pending-evidence loan with no documents, no log and no payments.
$fixtures['dhiran.show'] = $page(fn ($v) => (function () use ($v, $loan, $attachment, $event, $rows) {
    $status = ['rows' => 'active', 'empty' => 'pending_evidence', 'minimal' => 'closed', 'long' => 'forfeited', 'hindi' => 'active', 'money' => 'active', 'errors' => 'active'][$v];
    $l = $loan(1, $status);
    if ($v === 'empty') { $l->setRelation('payments', collect()); }
    if ($v === 'hindi') { $l->advance_interest_months = 1; $l->interest_periods_paid = 2; $l->setRelation('renewedFrom', $loan(9, 'renewed', false)); $l->setRelation('renewals', collect([$loan(8, 'active', false)])); }
    $att = $v === 'empty' ? collect() : collect([$attachment(1, 'dhiran_loan_item', 'item_photo', 11), $attachment(2, 'customer', 'id_proof_front', 1), $attachment(3, 'dhiran_loan', 'loan_document', 1)]);
    return ['loan' => $l, 'attachments' => $att, 'removable' => $att->pluck('id')->take(2)->all(),
        'evidence' => ['item_photo' => $v !== 'empty', 'id_proof' => $v !== 'empty', 'ok' => $v !== 'empty'],
        'installment' => $v === 'hindi' ? ['due' => now()->addDays(5), 'amount' => 1200.0, 'days' => 5] : null,
        'activity' => $v === 'empty' ? collect() : ($v === 'minimal' ? null : $rows('rows', fn ($i) => $event($i)))];
})(), ['variants' => ['rows', 'empty', 'minimal', 'long', 'hindi', 'money', 'errors']]);
// New Loan: 'rows' = borrower preselected, 'empty' = no borrower, 'errors' = the form came back refused.
$fixtures['dhiran.create'] = $page(fn ($v) => (function () use ($v, $settings, $customer) {
    $s = $settings(); $c = $customer(1);
    $pre = $v === 'empty' || $v === 'minimal' ? null : ['id' => $c->id, 'name' => trim($c->first_name.' '.$c->last_name), 'mobile' => $c->mobile, 'address' => $c->address, 'state_code' => '27', 'photo_url' => null];
    $data = ['settings' => $s, 'preselected' => $pre, 'preselectedCustomerId' => $pre['id'] ?? null];
    if ($v !== 'minimal') {
        $data['defaults'] = ['interest_rate_monthly' => 2.0, 'interest_type' => 'flat', 'tenure_months' => 12, 'penalty_rate_monthly' => 0.5, 'processing_fee_percent' => 0, 'processing_fee_flat' => 100.0,
            'ltv_percent' => 75.0, 'high_value_ltv' => 75.0, 'high_value_threshold' => 250000.0, 'min_loan' => 1000.0, 'max_loan' => $v === 'money' ? 98765432.10 : 5000000.0];
    }
    return $data;
})(), ['variants' => ['rows', 'empty', 'minimal', 'long', 'hindi', 'money', 'errors']]);
$fixtures['dev.ui'] = ['variants' => ['rows'], 'data' => $static(['staticCss' => []])];

// ---------------------------------------------------------------- render + checks
const VOID = ['area', 'base', 'br', 'col', 'embed', 'hr', 'img', 'input', 'link', 'meta', 'param', 'source', 'track', 'wbr'];
$check = function (string $html, bool $fullPage): array {
    $fail = []; $warn = [];
    // leftovers that mean a component or directive did not compile
    $bare = preg_replace(['/<!--.*?-->/s', '/<script\b[^>]*>.*?<\/script>/is', '/<style\b[^>]*>.*?<\/style>/is'], '', $html);
    if (preg_match_all('/<x-[a-z][\w.:-]*/i', $bare, $m)) { foreach (array_unique($m[0]) as $t) { $fail[] = "uncompiled component tag $t"; } }
    if (preg_match_all('/(?<![\w@.])@(endif|endforeach|endforelse|csrf|endphp|props|endcan|endsection|endpush|endauth|endonce|include|yield)\b/', $bare, $m)) { foreach (array_unique($m[0]) as $t) { $fail[] = "literal Blade directive $t in output"; } }
    // open/close counts per non-void tag (quoted attributes may contain '>')
    $counts = [];
    if (preg_match_all('#<(/?)([a-zA-Z][a-zA-Z0-9-]*)((?:[^>"\']|"[^"]*"|\'[^\']*\')*?)(/?)>#', $bare, $m, PREG_SET_ORDER)) {
        foreach ($m as [$all, $close, $tag, $attrs, $self]) {
            $tag = strtolower($tag);
            if (in_array($tag, VOID, true) || $self === '/') { continue; }
            $counts[$tag] = ($counts[$tag] ?? 0) + ($close ? -1 : 1);
        }
    }
    foreach ($counts as $tag => $n) { if ($n !== 0) { $fail[] = "<$tag> ".($n > 0 ? "opened $n more time(s) than closed" : 'closed '.(-$n).' more time(s) than opened'); } }
    // libxml
    $dom = new DOMDocument();
    libxml_use_internal_errors(true); libxml_clear_errors();
    $forXml = preg_replace('/(\s)@([a-zA-Z][\w.:-]*)(?=[=\s>])/', '$1data-on-$2', $html); // Alpine @click etc. are not attribute names libxml accepts
    $dom->loadHTML(preg_match('/^\s*<!doctype/i', $forXml) ? $forXml : '<!DOCTYPE html><html><head><meta charset="utf-8"></head><body>'.$forXml.'</body></html>', LIBXML_NONET | LIBXML_COMPACT);
    foreach (libxml_get_errors() as $e) {
        $msg = trim($e->message);
        if (getenv('RAV_LIBXML')) { fwrite(STDERR, "libxml: $msg\n"); }
        if (preg_match('/^ID .+ already defined$/', $msg)) { continue; }        // reported by the template-aware duplicate-id check below
        if (preg_match('/^Tag [\w-]+ invalid$/', $msg)) { continue; }              // HTML5 / custom elements (svg, dialog, template, turbo-frame ...)
        if (str_starts_with($msg, 'htmlParseEntityRef')) { continue; }           // && inside Alpine / JS attribute values
        if (str_contains($msg, 'Unexpected end tag : p') === false && preg_match('/^(Unexpected end tag : (path|circle|rect|line|polyline|polygon|g|svg|use)|htmlParseStartTag: misplaced <(html|head|body)> tag)/', $msg)) { continue; }
        if (preg_match('/^(Element (script|style) embeds close tag|Invalid char in CDATA)/', $msg)) { continue; } // JS/CSS bodies
        if (preg_match('/^Attribute [^ ]+ redefined$/', $msg)) { $fail[] = "libxml line {$e->line}: $msg"; continue; }
        $fail[] = "libxml line {$e->line}: $msg";
    }
    libxml_clear_errors();
    $xp = new DOMXPath($dom);
    $sig = function (DOMElement $el): string {
        $s = '<'.$el->tagName;
        foreach (['id', 'name', 'class', 'aria-label', 'data-confirm-message', 'href', 'action', 'x-ref', 'data-on-click', 'x-on:click'] as $a) {
            if ($el->hasAttribute($a)) { $s .= ' '.$a.'="'.mb_strimwidth($el->getAttribute($a), 0, 60, '…').'"'; }
        }
        $txt = trim(preg_replace('/\s+/', ' ', $el->textContent));
        return $s.'>'.($txt !== '' ? mb_strimwidth($txt, 0, 40, '…') : '');
    };
    $inTemplate = fn (DOMNode $n) => (bool) $xp->query('ancestor::template', $n)->length;
    $ids = []; $allIds = [];
    foreach ($xp->query('//*[@id]') as $el) {
        $allIds[$el->getAttribute('id')] = true;
        if ($inTemplate($el)) { continue; }
        $ids[$el->getAttribute('id')][] = $el;
    }
    foreach ($xp->query('//template[@x-for]//*[@id]') as $el) { $fail[] = 'static id="'.$el->getAttribute('id').'" inside an x-for template (repeats on every row): '.$sig($el); }
    foreach ($ids as $id => $els) { if (count($els) > 1) { $fail[] = 'duplicate id="'.$id.'" x'.count($els).' first '.$sig($els[0]); } }
    foreach ($xp->query('//label[@for]') as $el) {
        if (! $fullPage && ! $xp->query('ancestor::form', $el)->length) { continue; }
        $for = $el->getAttribute('for');
        if ($for === '' || ! isset($allIds[$for])) { $fail[] = 'label for="'.$for.'" has no matching id: '.$sig($el); }
    }
    foreach ($xp->query('//button') as $el) {
        if ($el->hasAttribute('type') || $el->hasAttribute(':type') || $el->hasAttribute('x-bind:type')) { continue; }
        $inForm = $el->hasAttribute('form') || $xp->query('ancestor::form', $el)->length;
        if ($inForm) { $fail[] = 'button without type inside a form (defaults to submit): '.$sig($el); } else { $warn[] = 'button without type (outside a form): '.$sig($el); }
    }
    foreach ($xp->query('//img') as $el) {
        if (! $el->hasAttribute('alt') && ! $el->hasAttribute(':alt') && ! $el->hasAttribute('x-bind:alt')) { $fail[] = 'img without alt: '.$sig($el); }
    }
    foreach ($xp->query('//input[not(@type="hidden")] | //select | //textarea') as $el) {
        foreach (['id', ':id', 'x-bind:id', 'aria-label', ':aria-label', 'aria-labelledby', 'title', 'hidden'] as $a) { if ($el->hasAttribute($a)) { continue 2; } }
        if ($xp->query('ancestor::label', $el)->length) { continue; }
        $warn[] = 'unlabelled control: '.$sig($el);
    }
    return [$fail, $warn];
};

// --self-test: the checks must catch known-bad markup (and pass known-good), or the PASS lines mean nothing.
if (in_array('--self-test', $flags, true)) {
    $cases = [
        ['<div><span>ok</span></div><label for="a">A</label><input id="a"><button type="button">x</button><img src="x" alt="">', false, 0],
        ['<div id="a"></div><p id="a"></p>', false, 1, 'duplicate id'],
        ['<form><label for="nope">A</label><input id="b"></form>', false, 1, 'label for="nope"'],
        ['<form><button>Go</button></form>', false, 1, 'inside a form'],
        ['<button form="f">Go</button><form id="f"></form>', false, 1, 'inside a form'],
        ['<img src="x">', false, 1, 'img without alt'],
        ['<div><span>x</div>', false, 1, '<span>'],
        ['<x-ui.button>Go</x-ui.button>', false, 1, 'uncompiled'],
        ['<div>@endif</div>', false, 1, 'literal Blade'],
        ['<template x-for="r in rows"><input id="row"></template>', false, 1, 'x-for template'],
        ['<div @click="a && b" :class="{ x: a > b }"><button type="button" @click.prevent="go()">x</button></div>', false, 0],
    ];
    $bad = 0;
    foreach ($cases as $i => [$html, $full, $want]) {
        [$f] = $check($html, $full);
        $ok = $want ? ($f && str_contains(implode("\n", $f), $cases[$i][3])) : ! $f;
        if (! $ok) { $bad++; echo "self-test case $i FAILED: ".json_encode($f)."\n"; }
    }
    echo $bad ? "$bad self-test case(s) failed\n" : count($cases)." self-test cases ok\n";
    exit($bad ? 1 : 0);
}

$render = function (string $name, array $data) use ($app, &$viewsSeen): string {
    $viewsSeen = [];
    $app['view']->flushState();
    try {
        return $app['view']->make($name, $data)->render();
    } finally {
        $app['view']->flushState();
    }
};
$unwrap = function (Throwable $e) use ($root): string {
    $chain = [];
    for ($x = $e; $x; $x = $x->getPrevious()) { $chain[] = $x; }
    $inner = end($chain);
    $db = null;
    foreach ($chain as $x) { if ($x instanceof Illuminate\Database\QueryException) { $db = $x; } }
    $where = '';
    foreach ($inner->getTrace() as $f) {
        if (isset($f['file']) && (str_contains($f['file'], '/resources/views/') || str_contains($f['file'], '/app/'))) { $where = str_replace($root.'/', '', $f['file']).':'.($f['line'] ?? '?'); break; }
    }
    $msg = $db ? 'database touched: '.mb_strimwidth($db->getSql(), 0, 160, '…') : ($inner instanceof DbTouched ? mb_strimwidth($inner->getMessage(), 0, 200, '…') : get_class($inner).': '.mb_strimwidth($inner->getMessage(), 0, 300, '…'));
    // the view that was rendering
    foreach ($chain as $x) { if ($x instanceof Illuminate\View\ViewException && preg_match('/\(View: ([^)]+)\)/', $x->getMessage(), $m)) { $where .= ' (view '.str_replace($root.'/', '', $m[1]).')'; break; } }
    return $msg.($where ? " at $where" : '');
};

// ---------------------------------------------------------------- run
$results = ['PASS' => 0, 'FAIL' => 0, 'SKIP' => 0, 'WARN' => 0, 'COVERED' => 0];
$defects = []; // signature => [views]
$warnings = [];
// The bell and the daily card (layout): one notice per urgency group, or none for the 'empty' variant.
$notices = fn (string $v) => $v === 'empty' ? [] : [
    ['key' => 'plan_ending', 'tone' => 'danger', 'count' => 1, 'title' => 'Your access ends in 5 days', 'short' => 'Your access ends in 5 days', 'hint' => Fx::$t['text'], 'url' => route('subscription.status')],
    ['key' => 'overdue', 'tone' => 'danger', 'count' => 3, 'title' => '3 loans '.Fx::$t['text'], 'short' => Fx::$t['text'], 'hint' => '', 'url' => route('dhiran.loans')],
    ['key' => 'interest_due', 'tone' => 'warn', 'count' => 1, 'title' => '1 loan interest due', 'short' => 'Interest due this week', 'hint' => '', 'url' => route('dhiran.show', 1)],
    ['key' => 'maturing', 'tone' => 'info', 'count' => 2, 'title' => '2 loans mature soon', 'short' => 'Maturing this month', 'hint' => '', 'url' => route('dhiran.loans')],
];
$setUser = function (?Model $u, ?Model $admin = null, string $variant = 'rows') use ($app, $noticeMemo, $notices) {
    $app['auth']->forgetGuards();
    if ($u) { $app['auth']->guard('web')->setUser($u); }
    if ($admin) { $app['auth']->guard('platform_admin')->setUser($admin); }
    $noticeMemo->setValue(null, $u ? [(int) $u->shop_id => $notices($variant)] : []);
};
$coverage = []; // view file => pages it was rendered inside
usort($list, fn ($a, $b) => [str_contains($a, '/components/'), $a] <=> [str_contains($b, '/components/'), $b]);
foreach ($list as $path) {
    $name = str_replace('/', '.', substr($path, strlen('resources/views/'), -strlen('.blade.php')));
    if (str_starts_with($name, 'components.') && ! isset($fixtures[$name]) && isset($coverage[$root.'/'.$path])) {
        $in = array_keys($coverage[$root.'/'.$path]);
        echo "COVERED $name: checked inside ".count($in).' page(s): '.implode(', ', array_slice($in, 0, 4)).(count($in) > 4 ? ' …' : '')."\n"; $results['COVERED']++; continue;
    }
    if (isset($busy[$path])) { echo "SKIP $name: uncommitted edits by another thread\n"; $results['SKIP']++; continue; }
    $spec = $fixtures[$name] ?? null;
    if ($spec === null) { echo "SKIP $name: no fixture and not rendered inside any page this run\n"; $results['SKIP']++; continue; }
    if (is_string($spec)) { echo "SKIP $name: $spec\n"; $results['SKIP']++; continue; }
    $variants = $spec['variants'] ?? ['rows', 'empty', 'minimal', 'long', 'hindi', 'money'];
    $runs = [];
    if (! in_array('minimal', $variants, true)) { $variants[] = 'minimal'; }
    foreach ($variants as $v) { $runs[] = [$v, $spec['auth'] ?? 'user', true]; }
    if (($spec['auth'] ?? 'user') !== 'guest') { $runs[] = ['rows', $spec['auth'] ?? 'user', false]; }
    if (! empty($spec['guestToo'])) { $runs[] = ['rows', 'guest', true]; }
    foreach ($runs as [$variant, $who, $allow]) {
        $label = $variant.($allow ? '' : '+denied').($who === 'guest' ? '+guest' : '');
        Fx::$t = $T[$variant] ?? $T['plain'];
        Fx::$allow = $allow; Fx::$counts = [];
        try {
            $u = $who === 'guest' ? null : $user();
            $setUser($who === 'user' ? $u : null, $who === 'admin' ? $mk(FakeAdmin::class, ['id' => 1, 'name' => Fx::$t['name'], 'email' => 'admin@example.test', 'role' => 'super_admin', 'is_active' => true, 'two_factor_enabled' => true]) : null, $variant);
            $bag = new Illuminate\Support\ViewErrorBag();
            if ($variant === 'errors') {
                $fields = $spec['errorFields'] ?? ['email', 'password', 'name', 'mobile', 'terms', 'reason', 'amount', 'principal_amount', 'first_name', 'notes'];
                $bag->put('default', new Illuminate\Support\MessageBag(array_fill_keys($fields, ['This field needs fixing.'])));
            }
            $app['view']->share('errors', $bag);
            $data = ($spec['data'])($variant);
            if (is_string($data)) { echo "SKIP $name [$label]: $data\n"; $results['SKIP']++; continue; }
            if ($variant === 'minimal') {
                // Only the variables the view cannot do without: drop each one that renders fine when missing, then render
                // with all of those missing at once (a throw there is a real FAIL: the ?? guards do not hold together).
                $required = [];
                foreach (array_keys($data) as $k) {
                    try { $render($spec['view'] ?? $name, array_diff_key($data, [$k => true])); } catch (Throwable) { $required[$k] = true; }
                }
                $label .= ' (needs: '.(implode(', ', array_keys($required)) ?: 'nothing').')';
                $data = array_intersect_key($data, $required);
            }
            $html = $render($spec['view'] ?? $name, $data);
        } catch (Throwable $e) {
            $msg = $unwrap($e);
            echo "FAIL $name [$label]: exception: $msg\n"; $results['FAIL']++;
            $defects['exception: '.$msg][$name] = true;
            continue;
        }
        if ($dump) { file_put_contents("$dump/$name.$label.html", $html); }
        foreach (array_keys($viewsSeen) as $seen) { $coverage[$seen][$name] = true; }
        [$fail, $warn] = $check($html, (bool) preg_match('/^\s*<!doctype/i', $html));
        foreach ($warn as $w) { $warnings[$w][$name] = true; }
        $results['WARN'] += count($warn);
        if ($fail) {
            echo "FAIL $name [$label]:\n"; foreach ($fail as $f) { echo "     - $f\n"; $defects[$f][$name] = true; }
            $results['FAIL']++;
        } else {
            echo "PASS $name [$label]".($warn && $verbose ? ' ('.count($warn).' warnings)' : '')."\n"; $results['PASS']++;
        }
    }
}
if ($defects) {
    echo "\nDistinct defects (each listed once, with the views that show it):\n";
    foreach ($defects as $d => $vs) { echo "  * $d\n      in: ".implode(', ', array_keys($vs))."\n"; }
}
if ($warnings) {
    echo "\nWarnings (".count($warnings)." distinct):\n";
    foreach ($warnings as $w => $vs) { echo "  - $w\n      in: ".implode(', ', array_slice(array_keys($vs), 0, 6)).(count($vs) > 6 ? ' …' : '')."\n"; }
}
printf("\n%d pass, %d fail, %d skip, %d components covered by pages, %d warnings (%d views)\n", $results['PASS'], $results['FAIL'], $results['SKIP'], $results['COVERED'], $results['WARN'], count($list));
exit($results['FAIL'] ? 1 : 0);
