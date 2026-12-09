{{-- Empty state: what is missing, why, and the next step (the slot is the action, a link or button). Same markup as x-ui.empty. --}}
@props(['title', 'text' => null, 'icon' => 'info'])
<x-ui.empty :title="$title" :text="$text" :icon="$icon" {{ $attributes->class('dh-empty') }}>{{ $slot }}</x-ui.empty>
