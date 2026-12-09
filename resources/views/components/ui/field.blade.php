{{-- Label + control + hint + error: the one wrapper every form uses. Slot = the control (x-ui.input, x-ui.select, x-ui.textarea ...).
     The error is read from the validation bag by name unless one is passed; it is announced and tied to the control by aria-describedby. --}}
@props(['label', 'name' => null, 'for' => null, 'hint' => null, 'error' => null, 'required' => false])
@php
    $for = $for ?: ($name ? 'f-'.$name : null);
    $error = $error ?? ($name && isset($errors) ? $errors->first($name) : null);
@endphp
<div {{ $attributes->class('kc-field') }}>
    <label @if($for) for="{{ $for }}" @endif>{{ $label }}@if($required)<span class="ui-req" aria-hidden="true">*</span>@endif</label>
    {{ $slot }}
    @if($hint)<p class="kc-hint" @if($for) id="{{ $for }}-hint" @endif>{{ $hint }}</p>@endif
    @if($error)<p class="kc-error" role="alert" @if($for) id="{{ $for }}-err" @endif><x-icon name="info" size="16" />{{ $error }}</p>@endif
</div>
