{{-- The always-present toast region: a polite live region and a manual popover (top layer, above open dialogs). Rendered once by the layout and kept across Turbo
     visits; resources/js/toast.js fills it (window.toast.show / window.showToast). A toast marked as an error uses role="alert". --}}
<div class="kc-toasts" popover="manual" data-turbo-permanent aria-live="polite" aria-atomic="false" {{ $attributes }}>{{ $slot }}</div>
