{{-- Banner: the state of the page or account. tone info|ok|warn|err, title + one line, optional action slot. Pushes content, never overlays. --}}
@props(['tone' => 'info', 'title' => null])
@php
    $tone = in_array($tone, ['info', 'ok', 'warn', 'err'], true) ? $tone : 'info';
    $icon = ['info' => 'info', 'ok' => 'circle-check', 'warn' => 'triangle-alert', 'err' => 'circle-alert'][$tone];
@endphp
<div {{ $attributes->class(['kc-banner', "kc-banner--{$tone}"]) }} role="{{ $tone === 'err' ? 'alert' : 'status' }}">
    <x-icon :name="$icon" size="20" />
    <div class="kc-banner-text">@if($title)<p class="kc-banner-title">{{ $title }}</p>@endif<p class="kc-banner-body">{{ $slot }}</p></div>
    @isset($action){{ $action }}@endisset
</div>
