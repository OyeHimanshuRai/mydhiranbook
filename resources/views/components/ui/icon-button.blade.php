{{-- Icon-only button: a square at its control size. A label is required: it names the button for screen readers. --}}
@props(['icon', 'label', 'size' => 'md', 'href' => null, 'bordered' => false, 'type' => 'button'])
@php
    $size = in_array($size, ['sm', 'md', 'lg'], true) ? $size : 'md';
    $classes = 'kc-icon-btn'.($size === 'md' ? '' : ' kc-size-'.$size).($bordered ? ' kc-icon-btn--bordered' : '');
    $tag = $href ? 'a' : 'button';
@endphp
<{{ $tag }} {{ $attributes->class($classes) }} @if($href) href="{{ $href }}" @else type="{{ $type }}" @endif aria-label="{{ $label }}" title="{{ $label }}">
    <x-icon :name="$icon" size="{{ ['sm' => 16, 'md' => 20, 'lg' => 24][$size] }}" />
</{{ $tag }}>
