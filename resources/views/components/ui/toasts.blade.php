{{-- The always-present toast region: polite live region, errors use assertive inside their own toast role. --}}
<div class="kc-toasts" aria-live="polite" aria-atomic="false" {{ $attributes }}>{{ $slot }}</div>
