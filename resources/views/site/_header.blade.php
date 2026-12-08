<header class="site-head" data-public-nav>
    <div class="site-head-in">
        <a href="/" class="brand" aria-label="MyDhiranBook home">mydhiranbook<span>.</span></a>
        <button type="button" class="site-burger" data-menu aria-expanded="false" aria-controls="site-nav">
            <span>Menu</span><svg width="20" height="20" viewBox="0 0 20 20" fill="none" stroke="currentColor" stroke-width="1.5" aria-hidden="true"><path d="M3 6h14M3 14h14"/></svg>
        </button>
        <nav id="site-nav" class="site-nav" aria-label="Main">
            <div class="site-nav-pages">
                <a href="/" @if(request()->is('/')) aria-current="page" @endif>Home</a>
                <a href="/#workflow">How it works</a>
                <a href="/pricing" @if(request()->is('pricing')) aria-current="page" @endif>Pricing</a>
                <a href="/contact" @if(request()->is('contact')) aria-current="page" @endif>Contact</a>
            </div>
            <div class="site-nav-account">
                <a href="/login" @if(request()->is('login')) aria-current="page" @endif>Sign in</a>
                <a href="/register" class="ui-btn ui-btn--sm" @if(request()->is('register')) aria-current="page" @endif>Get started <x-icon name="arrow-right" size="16" /></a>
            </div>
        </nav>
    </div>
</header>
