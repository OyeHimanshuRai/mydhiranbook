{{-- Status badge: always a word plus a tone (ok|err|warn|info|neutral), never colour alone. Warning is an outline, never a fill. --}}
@props(['tone' => 'neutral'])
@php $tone = in_array($tone, ['ok', 'err', 'warn', 'info'], true) ? $tone : null; @endphp
<span {{ $attributes->class(['kc-badge', "kc-badge--{$tone}" => $tone]) }}>{{ $slot }}</span>
