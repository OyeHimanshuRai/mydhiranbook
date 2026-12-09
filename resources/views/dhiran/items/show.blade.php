<x-dhiran-layout title="Pledged Item">
    @php
        $borrower = $loan?->customer;
    @endphp

    {{-- 1. Header --}}
    <x-dhiran.page-header>
        <div>
            <h1 class="page-title">{{ $item->description }}</h1>
            <p class="text-sm text-gray-500 mt-1">
                @if($loan)Loan {{ $loan->loan_number }}@endif
                @if($borrower) · {{ $borrower->name }}@endif
                @if($item->created_at) · Pledged {{ $item->created_at->format('d M Y') }}@endif
            </p>
            <x-dhiran.status :value="$item->status ?? 'pledged'" class="mt-2" />
        </div>
        <div class="page-actions">
            @if($loan)
                <a href="{{ route('dhiran.show', $loan) }}" class="btn btn-dark btn-sm">
                    <x-icon name="arrow-left" size="14" class="mr-1" />
                    Back to Loan
                </a>
            @endif
            @if($borrower)
                <a href="{{ route('dhiran.borrowers.show', $borrower) }}" class="btn btn-secondary btn-sm">Back to Customer</a>
            @endif
        </div>
    </x-dhiran.page-header>

    <div class="content-inner">

        {{-- Status banners --}}
        @if($item->status === 'released')
            <div class="rounded-2xl border border-emerald-200 bg-emerald-50 px-5 py-3 mb-6 text-sm text-emerald-800">
                This pledged item has been released{{ $item->released_at ? ' on ' . $item->released_at->format('d M Y') : '' }}.
            </div>
        @elseif($item->status === 'forfeited')
            <div class="rounded-2xl border border-red-200 bg-red-50 px-5 py-3 mb-6 text-sm text-red-800">
                This pledged item has been forfeited{{ $item->forfeited_at ? ' on ' . $item->forfeited_at->format('d M Y') : '' }}.
            </div>
        @endif

        <div class="grid grid-cols-1 lg:grid-cols-3 gap-6">
            {{-- 2. Item details --}}
            <div class="lg:col-span-2">
                <div class="rounded-2xl border border-slate-200 bg-white shadow-sm p-6 mb-6">
                    <h2 class="text-base font-semibold text-slate-900 mb-4">Item details</h2>
                    <dl class="grid grid-cols-2 md:grid-cols-3 gap-x-6 gap-y-4 text-sm">
                        <div><dt class="text-xs uppercase tracking-[0.16em] text-[var(--dh-muted)]">Description</dt><dd class="text-slate-800 font-medium mt-0.5">{{ $item->description }}</dd></div>
                        @if($item->category)<div><dt class="text-xs uppercase tracking-[0.16em] text-[var(--dh-muted)]">Category</dt><dd class="text-slate-800 mt-0.5">{{ $item->category }}</dd></div>@endif
                        <div><dt class="text-xs uppercase tracking-[0.16em] text-[var(--dh-muted)]">Metal</dt><dd class="text-slate-800 mt-0.5 capitalize">{{ $item->metal_type ?? 'gold' }}</dd></div>
                        <div><dt class="text-xs uppercase tracking-[0.16em] text-[var(--dh-muted)]">Quantity</dt><dd class="text-slate-800 mt-0.5">{{ $item->quantity ?? 1 }}</dd></div>
                        <div><dt class="text-xs uppercase tracking-[0.16em] text-[var(--dh-muted)]">Purity</dt><dd class="text-slate-800 mt-0.5">@if(($item->metal_type ?? "gold") === "other")—@else{{ rtrim(rtrim((string) $item->purity, "0"), ".") }}{{ ($item->metal_type ?? "gold") === "silver" ? "" : "K" }}@endif</dd></div>
                        @if($item->huid)<div><dt class="text-xs uppercase tracking-[0.16em] text-[var(--dh-muted)]">HUID</dt><dd class="text-slate-800 font-mono mt-0.5">{{ $item->huid }}</dd></div>@endif
                        <div><dt class="text-xs uppercase tracking-[0.16em] text-[var(--dh-muted)]">Gross weight</dt><dd class="text-slate-800 mt-0.5">{{ number_format($item->gross_weight, 3) }} g</dd></div>
                        <div><dt class="text-xs uppercase tracking-[0.16em] text-[var(--dh-muted)]">Stone weight</dt><dd class="text-slate-800 mt-0.5">{{ number_format($item->stone_weight, 3) }} g</dd></div>
                        <div><dt class="text-xs uppercase tracking-[0.16em] text-[var(--dh-muted)]">Net metal weight</dt><dd class="text-slate-800 mt-0.5">{{ number_format($item->net_metal_weight, 3) }} g</dd></div>
                        <div><dt class="text-xs uppercase tracking-[0.16em] text-[var(--dh-muted)]">Fine weight</dt><dd class="text-slate-800 mt-0.5">{{ number_format($item->fine_weight, 3) }} g</dd></div>
                        <div><dt class="text-xs uppercase tracking-[0.16em] text-[var(--dh-muted)]">Rate at pledge</dt><dd class="text-slate-800 mt-0.5">₹{{ number_format($item->rate_per_gram_at_pledge, 2) }}/g</dd></div>
                        <div><dt class="text-xs uppercase tracking-[0.16em] text-[var(--dh-muted)]">Market value</dt><dd class="text-slate-800 mt-0.5">₹{{ number_format($item->market_value, 2) }}</dd></div>
                        <div><dt class="text-xs uppercase tracking-[0.16em] text-[var(--dh-muted)]">Loan value</dt><dd class="text-slate-800 font-semibold mt-0.5">₹{{ number_format($item->loan_value, 2) }}</dd></div>
                        <div><dt class="text-xs uppercase tracking-[0.16em] text-[var(--dh-muted)]">Status</dt><dd class="text-slate-800 mt-0.5 capitalize">{{ $item->status ?? 'pledged' }}</dd></div>
                        @if($item->released_at)<div><dt class="text-xs uppercase tracking-[0.16em] text-[var(--dh-muted)]">Released at</dt><dd class="text-slate-800 mt-0.5">{{ $item->released_at->format('d M Y') }}</dd></div>@endif
                        @if($item->forfeited_at)<div><dt class="text-xs uppercase tracking-[0.16em] text-[var(--dh-muted)]">Forfeited at</dt><dd class="text-slate-800 mt-0.5">{{ $item->forfeited_at->format('d M Y') }}</dd></div>@endif
                        @if($item->release_condition_note)<div class="col-span-2 md:col-span-3"><dt class="text-xs uppercase tracking-[0.16em] text-[var(--dh-muted)]">Release note</dt><dd class="text-slate-700 mt-0.5">{{ $item->release_condition_note }}</dd></div>@endif
                    </dl>
                </div>

                {{-- 3. Evidence / photos --}}
                <div class="rounded-2xl border border-slate-200 bg-white shadow-sm p-6 mb-6">
                    <h2 class="text-base font-semibold text-slate-900 mb-1">Evidence &amp; documents</h2>
                    <p class="text-xs text-slate-500 mb-4">Item photos, valuation proof, and loan documents. Files are private to your shop.</p>
                    <x-dhiran.evidence-gallery :attachments="$attachments" empty="No item evidence uploaded yet." />

                    @can('dhiran.create')
                        <form method="POST" action="{{ route('dhiran.attachments.store') }}" enctype="multipart/form-data" data-turbo-frame="_top" class="dh-upload-form mt-5 pt-5 border-t border-slate-100">
                            @csrf
                            <input type="hidden" name="owner_type" value="dhiran_loan_item">
                            <input type="hidden" name="owner_id" value="{{ $item->id }}">
                            <div>
                                <label class="block text-xs uppercase tracking-[0.16em] text-[var(--dh-muted)] mb-1">Document type</label>
                                <select name="document_type" class="dh-form-control dh-native-select">
                                    <option value="item_photo">Item photo</option>
                                    <option value="valuation_proof">Valuation proof</option>
                                    <option value="loan_document">Loan document</option>
                                </select>
                            </div>
                            <div>
                                <label class="block text-xs uppercase tracking-[0.16em] text-[var(--dh-muted)] mb-1">File <span class="text-[var(--dh-muted)] normal-case tracking-normal">(JPG/PNG/PDF, max 8 MB)</span></label>
                                <input type="file" name="file" accept=".jpg,.jpeg,.png,.pdf" class="dh-file-input">
                            </div>
                            <button type="submit" class="btn btn-dark btn-sm">Upload</button>
                        </form>
                    @endcan
                </div>
            </div>

            {{-- Right column: borrower + loan cards + history --}}
            <div class="space-y-6">
                {{-- 4. Linked borrower --}}
                @if($borrower)
                <div class="rounded-2xl border border-slate-200 bg-white shadow-sm p-5">
                    <h3 class="text-xs uppercase tracking-[0.16em] text-[var(--dh-muted)] mb-2">Customer</h3>
                    <p class="text-sm font-semibold text-slate-800">{{ $borrower->name }}</p>
                    <p class="text-sm text-slate-500">{{ \App\Support\Mobile::forDisplay($borrower->mobile) ?: '—' }}</p>
                    <p class="text-xs text-[var(--dh-muted)] font-mono mt-0.5">{{ $borrower->customer_code }}</p>
                    <a href="{{ route('dhiran.borrowers.show', $borrower) }}" class="inline-flex items-center mt-3 text-sm font-semibold text-[var(--kh-ink)] hover:text-[var(--kh-ink-2)]">View customer profile →</a>
                </div>
                @endif

                {{-- 5. Linked loan --}}
                @if($loan)
                <div class="rounded-2xl border border-slate-200 bg-white shadow-sm p-5">
                    <h3 class="text-xs uppercase tracking-[0.16em] text-[var(--dh-muted)] mb-2">Loan</h3>
                    <p class="text-sm font-mono font-semibold text-slate-800">{{ $loan->loan_number }}</p>
                    <x-dhiran.status :value="$loan->status" class="mt-1" />
                    <dl class="mt-3 space-y-1.5 text-sm">
                        <div class="flex justify-between"><dt class="text-slate-500">Principal</dt><dd class="text-slate-800">₹{{ number_format($loan->principal_amount, 2) }}</dd></div>
                        <div class="flex justify-between"><dt class="text-slate-500">Outstanding</dt><dd class="text-slate-800 font-medium">₹{{ number_format($loan->totalOutstanding(), 2) }}</dd></div>
                        <div class="flex justify-between"><dt class="text-slate-500">Maturity</dt><dd class="text-slate-800">{{ $loan->maturity_date?->format('d M Y') ?? '—' }}</dd></div>
                    </dl>
                    <a href="{{ route('dhiran.show', $loan) }}" class="inline-flex items-center mt-3 text-sm font-semibold text-[var(--kh-ink)] hover:text-[var(--kh-ink-2)]">View loan →</a>
                </div>
                @endif

                {{-- 6. Item history --}}
                <div class="rounded-2xl border border-slate-200 bg-white shadow-sm p-5">
                    <h3 class="text-xs uppercase tracking-[0.16em] text-[var(--dh-muted)] mb-3">History</h3>
                    <ul class="space-y-3">
                        <li class="flex items-start gap-3">
                            <span class="mt-1.5 h-2 w-2 flex-shrink-0 rounded-full bg-[var(--kh-ink)]"></span>
                            <div><p class="text-sm text-slate-800">Pledged</p><p class="text-xs text-[var(--dh-muted)]">{{ $item->created_at?->format('d M Y, g:i A') }}</p></div>
                        </li>
                        @if($item->released_at)
                        <li class="flex items-start gap-3">
                            <span class="mt-1.5 h-2 w-2 flex-shrink-0 rounded-full bg-emerald-500"></span>
                            <div><p class="text-sm text-slate-800">Released</p><p class="text-xs text-[var(--dh-muted)]">{{ $item->released_at->format('d M Y, g:i A') }}</p></div>
                        </li>
                        @endif
                        @if($item->forfeited_at)
                        <li class="flex items-start gap-3">
                            <span class="mt-1.5 h-2 w-2 flex-shrink-0 rounded-full bg-red-500"></span>
                            <div><p class="text-sm text-slate-800">Forfeited</p><p class="text-xs text-[var(--dh-muted)]">{{ $item->forfeited_at->format('d M Y, g:i A') }}</p></div>
                        </li>
                        @endif
                        @if($loan && $loan->status === 'closed')
                        <li class="flex items-start gap-3">
                            <span class="mt-1.5 h-2 w-2 flex-shrink-0 rounded-full bg-slate-400"></span>
                            <div><p class="text-sm text-slate-800">Loan closed</p></div>
                        </li>
                        @endif
                    </ul>
                </div>
            </div>
        </div>
    </div>
</x-dhiran-layout>
