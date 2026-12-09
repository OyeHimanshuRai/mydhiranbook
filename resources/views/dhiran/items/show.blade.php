<x-dhiran-layout title="Pledged Item">
    @php
        $borrower = $loan?->customer;
    @endphp

    {{-- 1. Header --}}
    <x-dhiran.page-header>
        <div>
            <h1 class="page-title">{{ $item->description }}</h1>
            <p class="page-subtitle">
                @if($loan)Loan {{ $loan->loan_number }}@endif
                @if($borrower) · {{ $borrower->name }}@endif
                @if($item->created_at) · Pledged {{ $item->created_at->format('d M Y') }}@endif
            </p>
            <x-dhiran.status :value="$item->status ?? 'pledged'" />
        </div>
        <div class="page-actions">
            @if($loan)
                <a href="{{ route('dhiran.show', $loan) }}" class="btn btn-dark">
                    <x-icon name="arrow-left" size="14" class="mr-1" />
                    Back to Loan
                </a>
            @endif
            @if($borrower)
                <a href="{{ route('dhiran.borrowers.show', $borrower) }}" class="btn btn-secondary">Back to Customer</a>
            @endif
        </div>
    </x-dhiran.page-header>

    <div class="content-inner kc-stack">

        {{-- Status banners --}}
        @if($item->status === 'released')
            <x-ui.banner tone="ok" >This pledged item has been released{{ $item->released_at ? ' on ' . $item->released_at->format('d M Y') : '' }}.</x-ui.banner>
        @elseif($item->status === 'forfeited')
            <x-ui.banner tone="err" >This pledged item has been forfeited{{ $item->forfeited_at ? ' on ' . $item->forfeited_at->format('d M Y') : '' }}.</x-ui.banner>
        @endif

        <div class="kc-split">
            {{-- 2. Item details --}}
            <div class="kc-stack">
                <div class="kc-card">
                    <h2 class="kc-card-title">Item details</h2>
                    <dl class="kc-dl">
                        <div><dt>Description</dt><dd class="kc-strong">{{ $item->description }}</dd></div>
                        @if($item->category)<div><dt>Category</dt><dd>{{ $item->category }}</dd></div>@endif
                        <div><dt>Metal</dt><dd class="kc-cap">{{ $item->metal_type ?? 'gold' }}</dd></div>
                        <div><dt>Quantity</dt><dd>{{ $item->quantity ?? 1 }}</dd></div>
                        <div><dt>Purity</dt><dd>@if(($item->metal_type ?? "gold") === "other")—@else{{ rtrim(rtrim((string) $item->purity, "0"), ".") }}{{ ($item->metal_type ?? "gold") === "silver" ? "" : "K" }}@endif</dd></div>
                        @if($item->huid)<div><dt>HUID</dt><dd class="kc-mono">{{ $item->huid }}</dd></div>@endif
                        <div><dt>Gross weight</dt><dd>{{ number_format($item->gross_weight, 3) }} g</dd></div>
                        <div><dt>Stone weight</dt><dd>{{ number_format($item->stone_weight, 3) }} g</dd></div>
                        <div><dt>Net metal weight</dt><dd>{{ number_format($item->net_metal_weight, 3) }} g</dd></div>
                        <div><dt>Fine weight</dt><dd>{{ number_format($item->fine_weight, 3) }} g</dd></div>
                        <div><dt>Rate at pledge</dt><dd>₹{{ number_format($item->rate_per_gram_at_pledge, 2) }}/g</dd></div>
                        <div><dt>Market value</dt><dd>₹{{ number_format($item->market_value, 2) }}</dd></div>
                        <div><dt>Loan value</dt><dd class="kc-strong">₹{{ number_format($item->loan_value, 2) }}</dd></div>
                        <div><dt>Status</dt><dd class="kc-cap">{{ $item->status ?? 'pledged' }}</dd></div>
                        @if($item->released_at)<div><dt>Released at</dt><dd>{{ $item->released_at->format('d M Y') }}</dd></div>@endif
                        @if($item->forfeited_at)<div><dt>Forfeited at</dt><dd>{{ $item->forfeited_at->format('d M Y') }}</dd></div>@endif
                        @if($item->release_condition_note)<div class="kc-span-all"><dt>Release note</dt><dd>{{ $item->release_condition_note }}</dd></div>@endif
                    </dl>
                </div>

                {{-- 3. Evidence / photos --}}
                <div class="kc-card">
                    <h2 class="kc-card-title">Evidence &amp; documents</h2>
                    <p class="kc-hint">Item photos, valuation proof, and loan documents. Files are private to your shop.</p>
                    <x-dhiran.evidence-gallery :attachments="$attachments" empty="No item evidence uploaded yet." />

                    @can('dhiran.create')
                        <form method="POST" action="{{ route('dhiran.attachments.store') }}" enctype="multipart/form-data" data-turbo-frame="_top" class="dh-upload-form kc-card-sep">
                            @csrf
                            <input type="hidden" name="owner_type" value="dhiran_loan_item">
                            <input type="hidden" name="owner_id" value="{{ $item->id }}">
                            <div>
                                <label class="kc-label">Document type</label>
                                <select name="document_type" class="dh-form-control dh-native-select">
                                    <option value="item_photo">Item photo</option>
                                    <option value="valuation_proof">Valuation proof</option>
                                    <option value="loan_document">Loan document</option>
                                </select>
                            </div>
                            <div>
                                <label class="kc-label">File <span class="kc-muted">(JPG/PNG/PDF, max 8 MB)</span></label>
                                <input type="file" name="file" accept=".jpg,.jpeg,.png,.pdf" class="dh-file-input">
                            </div>
                            <button type="submit" class="btn btn-dark">Upload</button>
                        </form>
                    @endcan
                </div>
            </div>

            {{-- Right column: borrower + loan cards + history --}}
            <div class="kc-stack">
                {{-- 4. Linked borrower --}}
                @if($borrower)
                <div class="kc-card">
                    <h3 class="kc-eyebrow">Customer</h3>
                    <p class="kc-text kc-strong">{{ $borrower->name }}</p>
                    <p class="kc-text kc-muted">{{ \App\Support\Mobile::forDisplay($borrower->mobile) ?: '—' }}</p>
                    <p class="kc-hint kc-mono">{{ $borrower->customer_code }}</p>
                    <a href="{{ route('dhiran.borrowers.show', $borrower) }}" class="kc-link">View customer profile →</a>
                </div>
                @endif

                {{-- 5. Linked loan --}}
                @if($loan)
                <div class="kc-card">
                    <h3 class="kc-eyebrow">Loan</h3>
                    <p class="kc-text kc-mono kc-strong">{{ $loan->loan_number }}</p>
                    <x-dhiran.status :value="$loan->status" />
                    <dl class="kc-rows">
                        <div><dt>Principal</dt><dd>₹{{ number_format($loan->principal_amount, 2) }}</dd></div>
                        <div><dt>Outstanding</dt><dd class="kc-strong">₹{{ number_format($loan->totalOutstanding(), 2) }}</dd></div>
                        <div><dt>Maturity</dt><dd>{{ $loan->maturity_date?->format('d M Y') ?? '—' }}</dd></div>
                    </dl>
                    <a href="{{ route('dhiran.show', $loan) }}" class="kc-link">View loan →</a>
                </div>
                @endif

                {{-- 6. Item history --}}
                <div class="kc-card">
                    <h3 class="kc-eyebrow">History</h3>
                    <ul class="kc-timeline">
                        <li>
                            <span class="kc-dot"></span>
                            <div><p class="kc-text">Pledged</p><p class="kc-meta">{{ $item->created_at?->format('d M Y, g:i A') }}</p></div>
                        </li>
                        @if($item->released_at)
                        <li>
                            <span class="kc-dot kc-dot--ok"></span>
                            <div><p class="kc-text">Released</p><p class="kc-meta">{{ $item->released_at->format('d M Y, g:i A') }}</p></div>
                        </li>
                        @endif
                        @if($item->forfeited_at)
                        <li>
                            <span class="kc-dot kc-dot--err"></span>
                            <div><p class="kc-text">Forfeited</p><p class="kc-meta">{{ $item->forfeited_at->format('d M Y, g:i A') }}</p></div>
                        </li>
                        @endif
                        @if($loan && $loan->status === 'closed')
                        <li>
                            <span class="kc-dot kc-dot--neutral"></span>
                            <div><p class="kc-text">Loan closed</p></div>
                        </li>
                        @endif
                    </ul>
                </div>
            </div>
        </div>
    </div>
</x-dhiran-layout>
