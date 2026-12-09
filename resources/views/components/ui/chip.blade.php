{{-- Filter chip / toggle chip: sm look (32) with a 44px hit area. href makes it a link, pressed marks it on. --}}
@props(['href' => null, 'pressed' => null])
@php $tag = $href ? 'a' : 'button'; @endphp
<{{ $tag }} {{ $attributes->class('kc-chip') }} @if($href) href="{{ $href }}" @else type="button" @endif @if($pressed !== null) aria-pressed="{{ $pressed ? 'true' : 'false' }}" @endif>{{ $slot }}</{{ $tag }}>
