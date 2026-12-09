{{-- A money or confirm dialog: a centered dialog from 768px, a full-height sheet on phones (CSS: dhiran-detail.css, .dd-sheet). The native
     <dialog> gives the focus trap, Esc and the scrim. The form posts with a fresh idempotency key; Turbo disables the submit button while it
     sends and shows `busy` on it. Slot = the fields. Open with document.getElementById(id).showModal().
     <x-dhiran.sheet id="repayModal" title="Repay Loan" :sub="$ref" :action="route(...)" submit="Submit Payment"> ...fields... </x-dhiran.sheet> --}}
@props(['id', 'title', 'sub' => null, 'action', 'submit', 'cancel' => 'Cancel', 'variant' => 'dark', 'busy' => 'Saving…'])
@once
    @vite(['resources/css/dhiran-detail.css'])
@endonce
{{-- reopen: the server refused this dialog's form, so it opens again with the errors and what was typed. --}}
@php
    $reopen = old('_dialog') === $id && isset($errors) && $errors->any();
    $typed = $reopen ? collect(old())->except(['_token', '_dialog', 'idempotency_key', 'password'])->all() : [];
@endphp
<dialog id="{{ $id }}" class="dh-dialog dd-sheet" aria-labelledby="{{ $id }}-t">
    <form method="POST" action="{{ $action }}" data-turbo-frame="_top">
        @csrf <x-dhiran.once />
        <input type="hidden" name="_dialog" value="{{ $id }}">
        <div class="dd-sheet-head">
            <div class="min-w-0">
                <h3 id="{{ $id }}-t">{{ $title }}</h3>
                @if($sub)<p>{{ $sub }}</p>@endif
            </div>
            <button type="button" class="dd-sheet-x" aria-label="Close" onclick="this.closest('dialog').close()"><x-icon name="x" /></button>
        </div>
        <div class="dd-sheet-body">
            @if($reopen)
                <ul class="dd-errors" role="alert" data-dialog-errors>@foreach($errors->all() as $message)<li>{{ $message }}</li>@endforeach</ul>
            @endif
            {{ $slot }}
        </div>
        <div class="dd-sheet-foot">
            <button type="button" class="btn btn-secondary btn-sm" onclick="this.closest('dialog').close()">{{ $cancel }}</button>
            <button type="submit" class="btn btn-{{ $variant }} btn-sm" data-turbo-submits-with="{{ $busy }}">{{ $submit }}</button>
        </div>
    </form>
</dialog>
@if($reopen)
    <script>
        (() => {
            const dialog = document.getElementById(@json($id));
            const old = @json($typed);
            Object.entries(old).forEach(([name, value]) => {
                const field = dialog.querySelector('[name="' + CSS.escape(name) + '"]');
                if (!field || typeof value !== 'string') return;
                if (field.type === 'checkbox') field.checked = true; else field.value = value;
            });
            if (!dialog.open) dialog.showModal();
        })();
    </script>
@endif
