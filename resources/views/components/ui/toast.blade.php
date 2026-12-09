{{-- A toast: the result of an action that already happened. Icon + word + tone. Put inside <x-ui.toasts> (the always-present live region). --}}
@props(['tone' => 'info'])
@php
    $tone = in_array($tone, ['info', 'ok', 'warn', 'err'], true) ? $tone : 'info';
    $icon = ['info' => 'info', 'ok' => 'circle-check', 'warn' => 'triangle-alert', 'err' => 'circle-alert'][$tone];
@endphp
<div {{ $attributes->class(['kc-toast', "kc-toast--{$tone}"]) }}>
    <x-icon :name="$icon" size="20" />
    <div class="kc-toast-body">{{ $slot }}</div>
</div>
