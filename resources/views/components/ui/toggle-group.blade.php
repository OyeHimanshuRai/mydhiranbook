{{-- Segmented choice of buttons: <x-ui.toggle-group label="View"><button type="button" aria-pressed="true">A</button>...</x-ui.toggle-group> --}}
@props(['label' => 'Choose'])
<div {{ $attributes->class('kc-seg') }} role="group" aria-label="{{ $label }}">{{ $slot }}</div>
