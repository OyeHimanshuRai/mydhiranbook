<x-dhiran-layout title="Confirm Sale">
    @vite('resources/css/dhiran-detail.css')
    @php $rupee = fn ($n) => '₹' . \App\Support\IndianNumber::format($n, 2); @endphp
    <x-dhiran.page-header>
        <div class="min-w-0"><h1 class="page-title">Confirm sale of a forfeited item</h1></div>
    </x-dhiran.page-header>
    <div class="content-inner">
        <section class="dd-card">
            <p class="dd-takes is-danger">Check every line. Once recorded, a sale cannot be undone.</p>
            <dl class="dd-readback">
                <div><dt>Item</dt><dd>{{ $item->description }} ({{ number_format($item->gross_weight, 3) }}g)</dd></div>
                <div><dt>Loan</dt><dd>{{ $loan->loan_number }} · {{ $loan->customer?->name }}</dd></div>
                <div><dt>Dues not yet recovered</dt><dd><span class="dh-money">{{ $rupee($quote['dues']) }}</span></dd></div>
                <div class="is-total"><dt>Sale value</dt><dd><span class="dh-money">{{ $rupee($value) }}</span></dd></div>
                <div><dt>Surplus owed to the borrower</dt><dd><span class="dh-money">{{ $rupee($quote['surplus']) }}</span></dd></div>
                <div><dt>Still short after this sale</dt><dd><span class="dh-money">{{ $rupee($quote['shortfall']) }}</span></dd></div>
            </dl>
            <form method="POST" action="{{ route('dhiran.sale.store', [$loan, $item]) }}" data-turbo-frame="_top" class="dd-fields">
                @csrf <x-dhiran.once />
                <input type="hidden" name="sale_value" value="{{ $value }}">
                <x-dhiran.pay-method id="sale-method" label="Received by" />
                <label><input type="checkbox" name="confirm" value="1" required> I am selling this item for {{ $rupee($value) }}</label>
                <div>
                    <label for="sale-password">Your password <x-req /></label>
                    <input id="sale-password" type="password" name="password" required aria-required="true" autocomplete="current-password" class="dh-form-control dd-input">
                    @error('password')<p class="dd-reason">{{ $message }}</p>@enderror
                </div>
                <button type="submit" class="btn btn-danger btn-sm">Mark as sold</button>
                <a href="{{ route('dhiran.show', $loan) }}" class="btn btn-secondary btn-sm">Cancel</a>
            </form>
        </section>
    </div>
</x-dhiran-layout>
