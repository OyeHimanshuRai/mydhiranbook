{{-- One tab: <x-ui.tab selected id="tab-a" aria-controls="pane-a">Staff</x-ui.tab>. Extra classes (st-tab ...) and data-* hooks pass through. --}}
@props(['selected' => false])
<button type="button" role="tab" {{ $attributes->class(['kc-tab', 'is-on' => $selected]) }} aria-selected="{{ $selected ? 'true' : 'false' }}" tabindex="{{ $selected ? 0 : -1 }}">{{ $slot }}</button>
