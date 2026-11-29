<!doctype html><html lang="en"><head>@include('site._head', ['title' => $__env->yieldContent('title'), 'description' => $__env->yieldContent('description')])</head><body class="site @unless($__env->hasSection('shell')) site-public @endunless @yield('bodyclass')">
<a class="skip" href="#main">Skip to content</a>
@hasSection('shell')@yield('shell')@else
@include('site._header')
<main id="main" class="site-main">@yield('content')</main>
@include('site._footer', ['siteCss' => true, 'publicFooter' => true])
@endif
@include('site._js')@stack('scripts')
</body></html>
