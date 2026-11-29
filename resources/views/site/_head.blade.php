{{-- $title and $description are plain text: escaped here, at the sink. --}}
<meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1,viewport-fit=cover"><meta name="theme-color" content="#7a1a1d"><meta name="csrf-token" content="{{ csrf_token() }}">
<title>{{ $title }} · MyDhiranBook</title><meta name="description" content="{{ ($description ?? '') ?: 'MyDhiranBook is pledge-loan management software for Indian jewellers and pawn-lending shops.' }}"><link rel="icon" href="/mydhiranbook-favicon.svg">
<script>document.documentElement.classList.add('js')</script>@vite(['resources/css/site.css', 'resources/css/ux-forms.css', 'resources/js/ux/inline-validate.js'])
@stack('styles')
@vite('resources/css/public-pages.css')

@if(in_array(request()->path(), ['/', 'pricing', 'contact', 'terms', 'privacy'], true))
<link rel="canonical" href="{{ rtrim(config('app.url'), '/').(request()->path() === '/' ? '/' : '/'.request()->path()) }}">
@else
<meta name="robots" content="noindex,nofollow">
@endif
