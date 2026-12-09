{{-- High-level confirm (client side only): the submit stays off until the box is ticked and the loan number typed. Nothing here is posted
     (no name attributes) and the server's own rules for the dialog are unchanged; confirm-gate.js does the gating. --}}
@props(['number', 'id'])
<div data-gate="{{ $number }}" class="kc-stack" style="--kc-gap: var(--sp-2)">
    <label class="kc-check"><input type="checkbox" data-gate-check> I have checked the amounts above</label>
    <div>
        <label for="{{ $id }}">Type the loan number <strong>{{ $number }}</strong> to confirm</label>
        <input id="{{ $id }}" type="text" data-gate-number autocomplete="off" autocapitalize="characters" spellcheck="false" class="dh-form-control dd-input">
    </div>
</div>
