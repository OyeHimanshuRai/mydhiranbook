{{-- A labelled rupee amount field: ₹ prefix, decimal keypad on phones, 16px text. The submit values are unchanged (a plain number). Always required, so it always carries the star. --}}
@props(['id', 'name', 'label', 'min' => null, 'autofocus' => false])
<div>
    <label for="{{ $id }}">{{ $label }} <x-req /></label>
    <div class="dd-money">
        <span aria-hidden="true">₹</span>
        {{-- attrs carries the caller's own attributes (x-model, x-ref, ::placeholder); type stays first in the tag (DetailPagesTest matches it there). --}}
        <x-ui.input :attrs="['type' => 'number'] + $attributes->getAttributes()" type="number" step="0.01" :min="$min" inputmode="decimal" autocomplete="off" :id="$id" :name="$name" :old="false" :invalid="false" required aria-required="true" placeholder="0.00"
                    class="dh-form-control dd-input" :autofocus="$autofocus ? true : null" />
    </div>
</div>
