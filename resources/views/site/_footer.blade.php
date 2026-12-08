@unless($siteCss ?? false)@once @vite('resources/css/site.css') @endonce @endunless
<footer class="site-footer">
@if($publicFooter ?? false)
    <div class="site-footer-in public-footer-grid">
        <div class="public-footer-brand"><a class="brand" href="/" aria-label="MyDhiranBook home">mydhiranbook<span>.</span></a><p>Your independent pledge book.<br>At your counter. On the go.</p></div>
        <nav aria-label="Explore"><h2>Explore</h2><a href="/">Home</a><a href="/#workflow">How it works</a><a href="/pricing">Pricing</a><a href="/contact">Contact</a></nav>
        <nav aria-label="Your account"><h2>Your account</h2><a href="/register">Get started</a><a href="/login">Sign in</a><a href="/forgot-password">Reset password</a></nav>
        <nav aria-label="Legal and help"><h2>The details</h2><a href="/terms">Terms of Service</a><a href="/privacy">Privacy Policy</a><a href="/contact">Support</a></nav>
        <div class="public-footer-bottom"><p>&copy; {{ date('Y') }} {{ config('business.legal_name') ?: config('business.name') }}</p><a href="#main">Back to top <x-icon name="arrow-up" size="16" /></a></div>
    </div>
@else
    <div class="site-footer-in"><nav aria-label="Legal and help"><a href="/pricing">Pricing</a><a href="/terms">Terms</a><a href="/privacy">Privacy</a><a href="/contact">Contact</a></nav><p>&copy; {{ date('Y') }} {{ config('business.legal_name') ?: config('business.name') }}</p></div>
@endif
</footer>
