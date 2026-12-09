{{-- Empty state: icon, one-line title, one-line help, one main action (slot). --}}
@props(['title', 'text' => null, 'icon' => 'info'])
<div {{ $attributes->class('kc-empty') }}>
    <x-icon :name="$icon" size="24" />
    <p class="kc-empty-title">{{ $title }}</p>
    @if($text)<p class="kc-empty-text">{{ $text }}</p>@endif
    {{ $slot }}
</div>
