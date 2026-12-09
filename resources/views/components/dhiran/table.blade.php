{{-- The Dhiran list table shell: card, scroll region and the dh-stack table (stacks into cards by container width, hides data-low / data-priority="low"
     columns as the list narrows). Slot = <thead> and <tbody>. label names the region for screen readers; plain drops the legacy dh-table class. --}}
@props(['label', 'plain' => false, 'frame' => true])
<div class="dh-table-card"@if($frame) data-list-frame @endif>
    <div class="dh-table-wrap" data-list-scroll tabindex="0" role="region" aria-label="{{ $label }}">
        <table {{ $attributes->class([$plain ? null : 'dh-table', 'jf-table', 'dh-stack']) }}>{{ $slot }}</table>
    </div>
    {{ $footer ?? '' }}
</div>
