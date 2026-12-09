{{-- A payment amount with a "pay everything due" button and a live line showing where the money goes. The split is the one the service applies
     (penalty first, then interest, then principal; mode "interest" stops before principal), worked out here from the figures the dialog shows,
     so the clerk sees it before submitting. Interest for days since the page loaded is added by the server when it saves.
     <x-dhiran.amount-assist id="rp-amount" name="amount" mode="repay" :penalty="$p" :interest="$i" :principal="$pr" autofocus /> --}}
@props(['id', 'name', 'mode' => 'repay', 'penalty' => 0, 'interest' => 0, 'principal' => 0, 'autofocus' => false])
<div x-data="{
        mode: '{{ $mode }}', pen: {{ round((float) $penalty, 2) }}, int: {{ round((float) $interest, 2) }}, prin: {{ round((float) $principal, 2) }}, a: '',
        get due() { return Math.round((this.pen + this.int + (this.mode === 'repay' ? this.prin : 0)) * 100) / 100; },
        get v() { return Math.max(0, Math.round((parseFloat(this.a) || 0) * 100) / 100); },
        get toPen() { return Math.min(this.v, this.pen); },
        get toInt() { return Math.min(this.v - this.toPen, this.int); },
        get toPrin() { return this.mode === 'repay' ? Math.min(this.v - this.toPen - this.toInt, this.prin) : 0; },
        get over() { return Math.round((this.v - this.due) * 100) / 100; },
        fmt(n) { return '₹' + n.toLocaleString('en-IN', { minimumFractionDigits: 2, maximumFractionDigits: 2 }); },
        fill() { this.a = this.due.toFixed(2); this.$nextTick(() => this.$refs.box.querySelector('input').focus()); }
    }" class="dd-fields">
    <div x-ref="box">
        <x-dhiran.amount :id="$id" :name="$name" label="Amount" :autofocus="$autofocus" x-model="a" />
    </div>
    <button type="button" class="btn btn-secondary btn-sm" @click="fill()" :disabled="due <= 0">
        {{ $mode === 'repay' ? 'Pay full outstanding' : 'Pay all interest due' }} <span x-text="fmt(due)"></span>
    </button>
    <p class="dd-reason" aria-live="polite" x-show="v > 0" x-cloak>
        <span x-show="over <= 0">
            Goes to: penalty <strong x-text="fmt(toPen)"></strong>, interest <strong x-text="fmt(toInt)"></strong>@if($mode === 'repay'), principal <strong x-text="fmt(toPrin)"></strong>@endif.
            @if($mode === 'repay')<strong x-show="over === 0">This closes the loan.</strong>@endif
        </span>
        <span x-show="over > 0" class="dd-error">That is <span x-text="fmt(over)"></span> more than is due now.</span>
    </p>
</div>
