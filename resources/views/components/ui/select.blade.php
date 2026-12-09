{{-- Select with the standard arrow zone. Slot = <option>s. Same pass-through rules as x-ui.input (::id and x-model for Alpine). --}}
@props(['name' => null, 'size' => 'md', 'invalid' => null])
@php $invalid = $invalid ?? ($name && isset($errors) && $errors->has($name)); @endphp
<select {{ $attributes->class(['kc-select', 'kc-size-lg' => $size === 'lg'])->merge(array_filter(['name' => $name, 'id' => $name ? 'f-'.$name : null, 'aria-invalid' => $invalid ? 'true' : null], fn ($v) => $v !== null)) }}>{{ $slot }}</select>
