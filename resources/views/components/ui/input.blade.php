{{-- Text input at control size md (44 phone, 40 desktop); size="lg" only for one main field on auth and onboarding. Old value and invalid state come from name. --}}
@props(['name' => null, 'type' => 'text', 'size' => 'md', 'value' => null, 'invalid' => null])
@php
    $invalid = $invalid ?? ($name && isset($errors) && $errors->has($name));
    $val = $value ?? ($name && $type !== 'password' ? old($name) : null);
@endphp
<input {{ $attributes->class(['kc-input', 'kc-size-lg' => $size === 'lg'])->merge(array_filter(['type' => $type, 'name' => $name, 'id' => $name ? 'f-'.$name : null, 'value' => $val, 'aria-invalid' => $invalid ? 'true' : null], fn ($v) => $v !== null)) }}>
