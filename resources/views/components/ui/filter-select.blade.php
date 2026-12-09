{{-- A list filter as a dropdown beside the search box. options = [[value, label, count|null], ...]; the chosen value goes in the query as ?name=value.
     It sits inside the page's GET form, so changing it submits that form (the search text and other filters ride along, the page number restarts).
     Without JavaScript the Apply button shows. The label is real but visually hidden; the select is a native <select>, so keyboard and screen readers just work. --}}
@props(['name', 'label', 'options' => [], 'selected' => ''])
@php $id = 'fs-'.$name; $selected = (string) $selected; @endphp
<div {{ $attributes->class('kc-fsel') }}>
    <label for="{{ $id }}" class="kc-sr">{{ $label }}</label>
    <x-ui.select :name="$name" :id="$id" :invalid="false" onchange="this.form && this.form.requestSubmit()">
        @foreach($options as [$value, $text, $count])
            <option value="{{ $value }}" @selected((string) $value === $selected)>{{ $text }}@if($count !== null) ({{ $count }})@endif</option>
        @endforeach
    </x-ui.select>
    <noscript><button type="submit" class="kc-btn kc-btn--secondary">Apply</button></noscript>
</div>
