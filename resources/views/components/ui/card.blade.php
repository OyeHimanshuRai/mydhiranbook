{{-- Card: 12px radius, hairline shadow, fluid padding. title adds the section heading; href makes the whole card a link that lifts on hover. --}}
@props(['title' => null, 'href' => null, 'flush' => false])
@php $tag = $href ? 'a' : 'section'; @endphp
<{{ $tag }} {{ $attributes->class(['kc-card', 'kc-card--flush' => $flush, 'kc-card--link' => $href]) }} @if($href) href="{{ $href }}" @endif>
    @if($title)<h2 class="kc-card-title">{{ $title }}</h2>@endif
    {{ $slot }}
</{{ $tag }}>
