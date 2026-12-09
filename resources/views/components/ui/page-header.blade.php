{{-- Page header: one h1, optional subtitle, primary actions inline (slot), everything else in the More menu (slot "more"). Which actions stay visible is decided
     by the page putting them in one slot or the other, never by the button's words. --}}
@props(['title', 'subtitle' => null])
<header {{ $attributes->class('kc-page-header') }}>
    <div class="min-w-0"><h1>{{ $title }}</h1>@if($subtitle)<p>{{ $subtitle }}</p>@endif</div>
    @if(! $slot->isEmpty() || isset($more))
        <div class="kc-page-actions">
            {{ $slot }}
            @isset($more)
                <details class="kc-menu">
                    <summary class="kc-btn kc-btn--secondary" role="button" aria-haspopup="menu">More<x-icon name="chevron-down" size="16" /></summary>
                    <div class="kc-menu-panel" role="menu">{{ $more }}</div>
                </details>
            @endisset
        </div>
    @endif
</header>
