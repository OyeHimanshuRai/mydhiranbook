{{-- Sheet: bottom sheet on phones, centred dialog from 640px (native <dialog>: focus trap, Esc, scrim). Open with document.getElementById(id).showModal().
     width = default|confirm|review. Slot = body, slot "footer" = buttons (stacked full width on phone, right-aligned on desktop). --}}
@props(['id', 'title', 'width' => 'default'])
<dialog id="{{ $id }}" {{ $attributes->class(['kc-sheet', 'kc-sheet--confirm' => $width === 'confirm', 'kc-sheet--review' => $width === 'review']) }} aria-labelledby="{{ $id }}-t">
    <div class="kc-sheet-head">
        <h2 id="{{ $id }}-t">{{ $title }}</h2>
        <x-ui.icon-button icon="x" label="Close" size="sm" onclick="this.closest('dialog').close()" />
    </div>
    <div class="kc-sheet-body">{{ $slot }}</div>
    @isset($footer)<div class="kc-sheet-foot">{{ $footer }}</div>@endisset
</dialog>
