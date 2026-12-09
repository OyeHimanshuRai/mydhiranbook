{{-- ARIA tab list of buttons (the panels are the page's own). Put <x-ui.tab> inside. The indicator under the selected tab slides (motion.js watches .kc-tabs). --}}
@props(['label' => 'Sections'])
<div {{ $attributes->class('kc-tabs') }} role="tablist" aria-label="{{ $label }}">{{ $slot }}</div>
