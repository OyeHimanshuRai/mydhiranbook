{{-- Icon-only on phones and tablets, icon + text on desktop (owner 2026-11-22). Only for universally understood, non-destructive
     actions (download, filter, print, back, add, edit, search...). The text stays in the DOM, so screen readers still read it.
     <x-dhiran.btn-collapse icon="download" label="Export CSV" :href="$url" /> or without href for a button; extra attributes pass through. --}}
@props(['icon', 'label', 'href' => null, 'variant' => 'secondary', 'back' => null])
@php
    // A back link is marked for the page header by data attribute (data-dh-mobile-back), not guessed from its words; the left arrow marks one unless `back` says otherwise.
    $isBack = $back ?? ($icon === 'arrow-left');
@endphp
@if($href)
<a href="{{ $href }}" {{ $attributes->class(['btn', "btn-{$variant}", 'btn-sm', 'btn-collapse'])->merge(['title' => $label] + ($isBack ? ['data-dh-mobile-back' => 'true'] : [])) }}>
@else
<button type="button" {{ $attributes->class(['btn', "btn-{$variant}", 'btn-sm', 'btn-collapse'])->merge(['title' => $label] + ($isBack ? ['data-dh-mobile-back' => 'true'] : [])) }}>
@endif
    <x-icon :name="$icon" size="16" /><span class="btn-text">{{ $label }}</span>
@if($href)</a>@else</button>@endif
