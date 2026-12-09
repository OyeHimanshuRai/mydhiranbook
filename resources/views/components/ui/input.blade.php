{{-- Text input at control size md (44 phone, 40 desktop); size="lg" only for one main field on auth and onboarding. Old value and invalid state come from name.
     Every other attribute passes through (id, data-*, x-model, @input). Alpine bindings need a double colon (::id="..."): a single colon is a PHP expression.
     :old="false" turns off the old() lookup (a field that fills its own value). An explicit id wins over the generated f-<name>. attrs=[...] passes a computed array of extra attributes (a tag cannot spread an array). --}}
@props(['name' => null, 'type' => 'text', 'size' => 'md', 'value' => null, 'invalid' => null, 'old' => true, 'attrs' => []])
@php
    $invalid = $invalid ?? ($name && isset($errors) && $errors->has($name));
    $val = $value ?? ($old && $name && $type !== 'password' ? old($name) : null);
@endphp
<input {{ $attributes->class(['kc-input', 'kc-size-lg' => $size === 'lg'])->merge(array_filter($attrs + ['type' => $type, 'name' => $name, 'id' => $name ? 'f-'.$name : null, 'value' => $val, 'aria-invalid' => $invalid ? 'true' : null], fn ($v) => $v !== null)) }}>
