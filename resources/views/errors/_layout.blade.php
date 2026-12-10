{{-- Shared error page. Needs no database, session or auth: every lookup is guarded, and a page passed `static` (500, 503) skips the auth lookup altogether.
     Expects $code, $title, $text. Wording and markup that ErrorPagesTest asserts (titles, "Sign in", "Go to my dashboard", the two button classes) stays as it is. --}}
@php
    $static = $static ?? false;
    $signedIn = false;
    if (! $static) { try { $signedIn = auth()->check(); } catch (\Throwable) { $signedIn = false; } }
    $admin = request()->is('admin', 'admin/*');
    // Signed-in shop users land on the Loans page; the admin goes to /admin. The Loans route sends a guest to the sign-in page by itself.
    try { $home = $admin ? url('/admin') : route('dhiran.loans'); } catch (\Throwable) { $home = url('/'); }
    $fallback = $signedIn ? $home : ($static ? $home : url('/login'));
    // "Go back": the page the person came from, but only when it is on this site and is not this page. The Referer header is read directly: no session needed.
    $back = $fallback;
    try {
        $from = (string) request()->headers->get('referer');
        $parts = $from !== '' ? parse_url($from) : false;
        if ($parts && in_array($parts['scheme'] ?? '', ['http', 'https'], true) && strcasecmp($parts['host'] ?? '', request()->getHost()) === 0 && $from !== request()->fullUrl()) { $back = $from; }
    } catch (\Throwable) { $back = $fallback; }
    $contactEmail = config('business.email');
    $contactPhone = config('business.phone');
@endphp
<!doctype html><html lang="en"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1"><meta name="theme-color" content="#7a1a1d"><meta name="robots" content="noindex,nofollow">
<title>{{ $title }} · MyDhiranBook</title><link rel="icon" href="/mydhiranbook-favicon.svg">
@php try { echo app(\Illuminate\Foundation\Vite::class)('resources/css/site.css'); } catch (\Throwable) {} @endphp
</head><body class="site err-page">
<a class="skip" href="#main">Skip to content</a>
<header class="site-head site-head--mini"><div class="site-head-in"><a href="/" class="brand" aria-label="MyDhiranBook home">mydhiranbook<span>.</span></a></div></header>
<main id="main" class="err-main">
    <x-ui.card class="err-card" aria-labelledby="err-title">
        <p class="err-code" aria-hidden="true">{{ $code }}</p>
        <h1 id="err-title">{{ $title }}</h1>
        <p class="err-text">{{ $text }}</p>
        <p class="err-actions">
            @if($signedIn)<a href="{{ $home }}" class="ui-btn">Go to my dashboard</a>@elseif($static)<a href="{{ $home }}" class="ui-btn">Open MyDhiranBook</a>@else<a href="{{ url('/login') }}" class="ui-btn">Sign in</a>@endif
            <a href="{{ $back }}" class="ui-btn ui-btn--ghost">Go back</a>
        </p>
        @if($contactEmail || $contactPhone)
            <p class="err-help">Need help? @if($contactEmail)Write to <a href="mailto:{{ $contactEmail }}">{{ $contactEmail }}</a>@endif @if($contactEmail && $contactPhone) or @endif @if($contactPhone)call <a href="tel:{{ preg_replace('/[^+\d]/', '', $contactPhone) }}">{{ $contactPhone }}</a>@endif.</p>
        @endif
    </x-ui.card>
</main></body></html>
