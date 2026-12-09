{{-- Checkbox or radio with its words: <x-ui.check name="confirm" value="1" required>I have checked this</x-ui.check>. type="radio" for a radio.
     Attributes go to the <input> (name, value, required, x-model, data-*); label-class adds classes to the wrapping label. --}}
@props(['type' => 'checkbox', 'labelClass' => ''])
<label class="kc-check {{ $labelClass }}"><input type="{{ in_array($type, ['checkbox', 'radio'], true) ? $type : 'checkbox' }}" {{ $attributes }}> {{ $slot }}</label>
