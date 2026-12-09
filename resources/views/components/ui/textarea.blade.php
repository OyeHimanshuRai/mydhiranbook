{{-- Same pass-through rules as x-ui.input (::id for Alpine, :old="false" to skip old()). --}}
@props(['name' => null, 'invalid' => null, 'rows' => 3, 'old' => true])
@php $invalid = $invalid ?? ($name && isset($errors) && $errors->has($name)); @endphp
<textarea {{ $attributes->class('kc-textarea')->merge(array_filter(['rows' => $rows, 'name' => $name, 'id' => $name ? 'f-'.$name : null, 'aria-invalid' => $invalid ? 'true' : null], fn ($v) => $v !== null)) }}>{{ $slot->isEmpty() && $old && $name ? old($name) : $slot }}</textarea>
