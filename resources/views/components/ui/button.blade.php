{{-- The one button. size sm|md|lg (default md), variant primary|secondary|danger|ghost (colour only), href renders a link, loading shows the spinner,
     disabled + reason shows why beside it. Sizes and colours live in components.css; pages never add size classes. --}}
{{-- legacy: also write the old hook classes (btn btn-<variant>) so context rules (.page-actions .btn, .dh-empty .btn) and header pinning still match. Unlike a bare <button>, the default type is button: say type="submit" on a submit. --}}
@props(['variant' => 'secondary', 'size' => 'md', 'href' => null, 'type' => 'button', 'icon' => null, 'loading' => false, 'disabled' => false, 'reason' => null, 'block' => false, 'legacy' => false])
@php
    $variant = in_array($variant, ['primary', 'secondary', 'danger', 'ghost', 'dark', 'success'], true) ? $variant : 'secondary';
    $look = in_array($variant, ['dark', 'success'], true) ? 'primary' : $variant; // dark and success look like primary (navy); the name stays as the legacy hook class
    $size = in_array($size, ['sm', 'md', 'lg'], true) ? $size : 'md';
    $classes = 'kc-btn kc-btn--'.$look.($size === 'md' ? '' : ' kc-btn--'.$size).($block ? ' kc-btn--block' : '').($legacy ? ' btn btn-'.($variant === 'ghost' ? 'secondary' : $variant) : '');
    $tag = $href && ! $disabled ? 'a' : 'button';
    $iconSize = ['sm' => 16, 'md' => 20, 'lg' => 24][$size];
    $why = ($attributes->get('id') ?? 'kc-btn-'.\Illuminate\Support\Str::lower(\Illuminate\Support\Str::random(6))).'-why'; // unique even when two buttons with a reason have no id
@endphp
@if($reason && $disabled)<span class="kc-cluster">@endif
<{{ $tag }} {{ $attributes->class($classes) }}
    @if($tag === 'a') href="{{ $href }}" @else type="{{ $type }}" @disabled($disabled) @endif
    @if($loading) aria-busy="true" @endif @if($disabled && $tag === 'a') aria-disabled="true" @endif
    @if($reason && $disabled) aria-describedby="{{ $why }}" @endif
    >@if($icon)<x-icon :name="$icon" :size="$iconSize" />@endif{{ $slot }}</{{ $tag }}>
@if($reason && $disabled)<span class="kc-reason" id="{{ $why }}">{{ $reason }}</span></span>@endif
