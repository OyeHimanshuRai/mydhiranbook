{{-- File picker: the native input (it shows the chosen file name itself) with a Choose button at the control height. name, accept, capture, required,
     multiple and every data-* hook pass straight through. --}}
@props(['name' => null])
<input type="file" {{ $attributes->class('kc-file')->merge(array_filter(['name' => $name], fn ($v) => $v !== null)) }}>
