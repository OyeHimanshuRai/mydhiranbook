{{-- Confirm dialog, levels 2 and 3 (never browser confirm()). The confirm button is labelled with the action, Cancel is first in focus order and the default.
     level 2: reason field. level 3 adds the "I have checked this" box; the button stays disabled until it is ticked and says why. --}}
@props(['id', 'title', 'action', 'confirm', 'level' => 2, 'method' => 'POST'])
<x-ui.sheet :id="$id" :title="$title" width="confirm" x-data="{ ok: {{ $level >= 3 ? 'false' : 'true' }} }">
    <form method="POST" action="{{ $action }}" id="{{ $id }}-form">
        @csrf
        @if(strtoupper($method) !== 'POST') @method($method) @endif
        <div class="kc-stack" style="--kc-gap: var(--sp-3)">
            {{ $slot }}
            <x-ui.field label="Reason" :for="$id.'-reason'" required>
                <x-ui.textarea name="reason" :id="$id.'-reason'" required />
            </x-ui.field>
            @if($level >= 3)
                <label class="kc-check"><input type="checkbox" x-model="ok"> I have checked this</label>
            @endif
        </div>
    </form>
    <x-slot:footer>
        <x-ui.button type="button" onclick="this.closest('dialog').close()" autofocus>Cancel</x-ui.button>
        <x-ui.button variant="danger" type="submit" form="{{ $id }}-form" x-bind:disabled="!ok">{{ $confirm }}</x-ui.button>
    </x-slot:footer>
</x-ui.sheet>
