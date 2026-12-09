<x-dhiran-layout title="Loan Detail">
    @vite('resources/css/dhiran-detail.css')
    @php
        // Money is always shown with lakh grouping and both decimals; nothing is rounded away.
        $rupee = fn ($n) => '₹' . \App\Support\IndianNumber::format($n, 2);
        $user = auth()->user();
        $service = app(\App\Services\DhiranService::class);
        $isActive = $loan->status === 'active';
        $isPending = $loan->status === 'pending_evidence';
        $canCreate = $user->can('dhiran.create');
        $canPay = $isActive && $user->can('dhiran.pay');
        $canRelease = $isActive && $user->can('dhiran.release');
        $canRenew = $isActive && $user->can('dhiran.renew');
        $canForfeit = $isActive && $user->can('dhiran.forfeit');
        $noticeDue = $canForfeit && $loan->forfeitureNoticeDue();
        $canExecute = $canForfeit && $loan->canExecuteForfeit();
        $removableOld = $loan->brought_forward && $isActive && $loan->payments->isEmpty();
        $canCancel = $user->can('dhiran.cancel');
        $canRemove = $removableOld && $canCancel;
        $off = array_filter(\App\Services\Dhiran\LoanActions::for($loan, $user)); // action => why it is off now
        $hasMore = $canRelease || $canRenew || $canPay || $noticeDue || $canExecute || $canRemove;
        $canView = $user->can('dhiran.view');
        $reversible = $user->can('dhiran.reverse_payment') ? $service->reversiblePayment($loan) : null;
        $docs = $canView && ($loan->forfeitureNoticeSent() || $loan->status === 'closed');
        $hasRail = $canPay || $hasMore || ($isPending && $canCreate) || $docs;
        $through = \Illuminate\Support\Carbon::parse($loan->interest_accrued_through ?? $loan->loan_date)->format('d M Y');
        $owing = fn ($v) => (float) $v > 0 ? 'is-owed' : '';
    @endphp

    <x-dhiran.page-header :title="'Loan '.($loan->loan_number)">
        <x-slot:actions>
            <x-dhiran.btn-collapse icon="arrow-left" label="All Loans" :href="route('dhiran.loans')" />
            <x-dhiran.btn-collapse icon="printer" label="Pledge Receipt" :href="route('dhiran.receipt', $loan)" target="_blank" rel="noopener noreferrer" data-dh-mobile-pin="true" data-turbo-prefetch="false" />
            @if($loan->items->where('status', 'pledged')->isNotEmpty())
            <x-dhiran.btn-collapse icon="package" label="Item Tag" :href="route('dhiran.tag', $loan)" target="_blank" rel="noopener noreferrer" data-turbo-prefetch="false" />
            @endif
        </x-slot:actions>
    </x-dhiran.page-header>

    <div class="content-inner dhiran-show-root dd {{ $isPending ? 'dd--pending' : '' }}" data-stagger>
        <section class="dd-card dd-loan-profile" aria-label="Borrower profile">
            @if($loan->customer)
                <a href="{{ route('dhiran.customer-loans', $loan->customer) }}" class="dd-who">
                    <x-customer-avatar :customer="$loan->customer" size="profile" />
                    <span class="dd-profile-copy">
                        <span class="dd-profile-name">{{ $loan->customer->name }}</span>
                        <span class="dd-profile-link">View customer profile <x-icon name="arrow-right" size="16" /></span>
                    </span>
                </a>
            @else
                <div class="dd-who"><x-customer-avatar size="profile" /><span class="dd-profile-name">Customer unavailable</span></div>
            @endif
            <dl class="dd-profile-field">
                <dt>Mobile</dt>
                <dd>
                    @if(\App\Support\Mobile::isValid($loan->customer?->mobile))
                        <a href="tel:+{{ \App\Support\Mobile::forWhatsApp($loan->customer->mobile) }}" class="dd-tel">{{ \App\Support\Mobile::forDisplay($loan->customer->mobile) }}</a>
                    @else
                        <span class="dd-profile-missing">{{ \App\Support\Mobile::forDisplay($loan->customer?->mobile) ?: 'Not provided' }}</span>
                    @endif
                </dd>
            </dl>
            <dl class="dd-profile-field">
                <dt>Loan status</dt>
                <dd><x-dhiran.status :value="$loan->status" /></dd>
            </dl>
        </section>

        <div class="dd-top {{ $hasRail ? 'dd-top--rail' : '' }}">

            <div class="dd-a">
            @if($loan->brought_forward || $loan->renewedFrom || ($loan->renewals ?? collect())->isNotEmpty())
                <div class="dd-chain">
                    {{-- Renewal chain: the old loan keeps its figures as a record; its balance moved to the new loan. --}}
                    @if($loan->brought_forward)
                        <p data-brought-forward-note>Brought forward from the paper book; lent on {{ $loan->loan_date->format('d M Y') }}.</p>
                    @endif
                    @if($loan->renewedFrom)
                        <p>Renewed from <a href="{{ route('dhiran.show', $loan->renewedFrom) }}">{{ $loan->renewedFrom->loan_number }}</a></p>
                    @endif
                    @foreach($loan->renewals ?? [] as $renewal)
                        <p>Renewed into <a href="{{ route('dhiran.show', $renewal) }}">{{ $renewal->loan_number }}</a>; its balance moved there.</p>
                    @endforeach
                </div>
            @endif

            {{-- Balance: total first, then what it is made of --}}
            <section class="dd-card" aria-labelledby="dd-bal-h">
                <h2 id="dd-bal-h" class="dd-sr">Balance</h2>
                <div class="dd-total">
                    <span class="dd-fig-label">Total Outstanding</span>
                    <span class="dd-total-value"><span class="dh-money">{{ $rupee($loan->total_outstanding ?? 0) }}</span></span>
                </div>
                <dl class="dd-breakdown">
                    <div><dt class="dd-fig-label">Outstanding Principal</dt><dd><span class="dh-money">{{ $rupee($loan->outstanding_principal ?? $loan->principal_amount) }}</span></dd></div>
                    <div><dt class="dd-fig-label">Outstanding Interest</dt><dd><span class="dh-money">{{ $rupee($loan->outstanding_interest ?? 0) }}</span></dd></div>
                    <div><dt class="dd-fig-label">Outstanding Penalty</dt><dd class="{{ $owing($loan->outstanding_penalty) }}"><span class="dh-money">{{ $rupee($loan->outstanding_penalty ?? 0) }}</span></dd></div>
                    <div><dt class="dd-fig-label">Principal</dt><dd><span class="dh-money">{{ $rupee($loan->principal_amount) }}</span></dd></div>
                </dl>
            </section>

            {{-- Paid in advance, month by month: when the next installment falls due and what it is --}}
            @if($installment ?? null)
                @php $late = $installment['days'] < 0; @endphp
                <section class="dd-card" aria-labelledby="dd-inst-h">
                    <h2 id="dd-inst-h" class="dd-h">Interest installment</h2>
                    <dl class="dd-breakdown">
                        <div><dt class="dd-fig-label">Next due</dt><dd>{{ $installment['due']->format('d M Y') }}</dd></div>
                        <div><dt class="dd-fig-label">Amount to collect</dt><dd><span class="dh-money">{{ $rupee($installment['amount']) }}</span></dd></div>
                        <div><dt class="dd-fig-label">Status</dt><dd class="{{ $late ? 'is-owed' : '' }}">
                            @if($late) Late by {{ abs($installment['days']) }} day{{ abs($installment['days']) === 1 ? '' : 's' }}
                            @elseif($installment['days'] === 0) Due today
                            @else Due in {{ $installment['days'] }} day{{ $installment['days'] === 1 ? '' : 's' }} @endif
                        </dd></div>
                    </dl>
                    <p class="dd-reason">Paid in advance: each installment pays the month that starts on its due date{{ $late ? '. The late days are included in the amount' : '' }}.</p>
                    @if($canPay ?? false)
                        <x-ui.button legacy variant="primary" :disabled="$installment['days'] > 7" onclick="document.getElementById('installmentModal').showModal()"><x-icon name="dollar-sign" size="16" />Collect installment</x-ui.button>
                        <p class="dd-reason">The fixed monthly amount for a loan paid in advance. For any other interest payment use Pay Interest.</p>
                    @endif
                </section>
            @endif

            @if($loan->status === 'closed' && ! $loan->items_handed_over_at && $user->can('dhiran.release'))
                <section class="dd-gate">
                    <p>This loan is closed. Once the borrower has the pledged items back, record it here.</p>
                    <form method="POST" action="{{ route('dhiran.handover', $loan) }}" data-turbo-frame="_top">
                        @csrf <x-dhiran.once />
                        <x-ui.check name="confirm" value="1" required>I have handed all pledged items to the borrower</x-ui.check>
                        <x-ui.button legacy variant="success" type="submit">Record handover</x-ui.button>
                    </form>
                </section>
            @endif

            @if($loan->status === 'forfeited')
                @php $sales = \App\Models\Dhiran\DhiranItemSale::where('dhiran_loan_id', $loan->id)->get()->keyBy('dhiran_loan_item_id'); @endphp
                <section class="dd-card" aria-labelledby="dd-sale-h">
                    <h2 id="dd-sale-h" class="dd-h">Forfeited items</h2>
                    @foreach($loan->items->where('status', 'forfeited') as $item)
                        <div class="dd-reason">
                            <strong>{{ $item->description }}</strong>
                            @if($sale = $sales->get($item->id))
                                Sold {{ $sale->sale_date->format('d M Y') }} for {{ $rupee($sale->sale_value) }}: dues recovered {{ $rupee($sale->dues_recovered) }}, still short {{ $rupee($sale->shortfall_after) }}.
                                @if((float) $sale->surplus > 0)
                                    Surplus {{ $rupee($sale->surplus) }} {{ $sale->surplus_paid_at ? 'paid to the borrower.' : 'is owed to the borrower.' }}
                                    @if(! $sale->surplus_paid_at && $user->can('dhiran.sell'))
                                        <form method="POST" action="{{ route('dhiran.sale.surplus', [$loan, $sale]) }}" data-turbo-frame="_top">
                                            @csrf <x-dhiran.once />
                                            <x-dhiran.pay-method id="surplus-method-{{ $sale->id }}" label="Paid by" />
                                            <x-ui.check name="confirm" value="1" required>I have paid {{ $rupee($sale->surplus) }} to the borrower</x-ui.check>
                                            <x-ui.button legacy variant="secondary" type="submit">Record payment</x-ui.button>
                                        </form>
                                    @endif
                                @endif
                            @elseif($user->can('dhiran.sell'))
                                <form method="GET" action="{{ route('dhiran.sale.review', [$loan, $item]) }}" data-turbo-frame="_top">
                                    <label for="sale-{{ $item->id }}">Sale value (₹)</label>
                                    <x-ui.input :id="'sale-'.$item->id" type="number" step="0.01" min="0.01" name="sale_value" :old="false" required inputmode="decimal" class="dh-form-control dd-input" />
                                    <x-ui.button legacy variant="secondary" type="submit">Review sale</x-ui.button>
                                </form>
                            @else
                                Not sold yet.
                            @endif
                        </div>
                    @endforeach
                </section>
            @endif

            {{-- Evidence gate: a pending-evidence loan must have a pledged-item photo AND a borrower ID proof before it can be activated. --}}
            @if($isPending)
                <section class="dd-gate" aria-labelledby="dd-gate-h">
                    <h2 id="dd-gate-h" class="dd-h">Evidence required before activation</h2>
                    <p>This loan is not active yet. Upload the required evidence below, then activate it.</p>
                    <ul class="dd-checks">
                        @foreach(['item_photo' => 'Pledged item photo', 'id_proof' => 'Borrower ID proof'] as $key => $label)
                            <li class="{{ ($evidence[$key] ?? false) ? 'is-done' : '' }}">
                                <x-icon :name="($evidence[$key] ?? false) ? 'check' : 'circle'" size="20" stroke-width="2.5" />
                                {{ $label }}<span class="dd-sr">{{ ($evidence[$key] ?? false) ? ' (uploaded)' : ' (missing)' }}</span>
                            </li>
                        @endforeach
                    </ul>
                    @if(! ($evidence['ok'] ?? false))
                        <a href="#evidence">Go to Evidence &amp; Documents</a>
                    @endif
                </section>
            @elseif($isActive && ! ($evidence['ok'] ?? true))
                {{-- An active loan without its photo or ID proof (an old loan brought in active): flagged, not blocking. --}}
                <section class="dd-gate" data-evidence-missing>
                    <p>Evidence missing: upload {{ collect(['the pledged-item photo' => ! ($evidence['item_photo'] ?? false), 'the borrower ID proof' => ! ($evidence['id_proof'] ?? false)])->filter()->keys()->implode(' and ') }} in Evidence &amp; Documents below.</p>
                    <a href="#evidence">Go to Evidence &amp; Documents</a>
                </section>
            @endif

            </div>

            {{-- Actions: the next step for this loan's state stays in view; the rest sit under "More actions" (always open in the side rail). --}}
            @if($hasRail)
            <section class="dd-card dd-actions dd-rail" aria-labelledby="dd-act-h">
                <h2 id="dd-act-h" class="dd-h">Actions</h2>
                @if($isPending && $canCreate)
                    <div class="dd-act-main">
                        @if($evidence['ok'] ?? false)
                            <x-ui.button legacy variant="success" onclick="document.getElementById('activateModal').showModal()">Activate Loan</x-ui.button>
                        @else
                            <x-ui.button legacy variant="secondary" disabled>Activate Loan</x-ui.button>
                        @endif
                    </div>
                    @unless($evidence['ok'] ?? false)
                        <p class="dd-reason">Upload both required documents in the Evidence &amp; Documents section below to enable activation.</p>
                    @endunless
                    @if($canCancel)<x-ui.button legacy variant="danger" onclick="document.getElementById('cancelLoanModal').showModal()">Cancel loan</x-ui.button>@endif
                @endif

                @if($canPay)
                    <div class="dd-act-main">
                        <x-ui.button legacy variant="primary" :disabled="isset($off['pay_interest'])" :title="$off['pay_interest'] ?? null" :onclick="isset($off['pay_interest']) ? null : 'document.getElementById(\'payInterestModal\').showModal()'"><x-icon name="dollar-sign" size="16" />Pay Interest</x-ui.button>
                        <x-ui.button legacy variant="dark" :disabled="isset($off['repay'])" :title="$off['repay'] ?? null" :onclick="isset($off['repay']) ? null : 'document.getElementById(\'repayModal\').showModal()'"><x-icon name="square-check-big" size="16" />Repay</x-ui.button>
                    </div>
                    @foreach(array_intersect_key($off, ['pay_interest' => 1, 'repay' => 1]) as $why)<p class="dd-reason">{{ $why }}</p>@endforeach
                    <ul class="dd-act-help">
                        <li><strong>Pay Interest</strong>: any amount toward penalty and interest; the principal stays as it is.</li>
                        <li><strong>Repay</strong>: a part-payment or the full balance; penalty is cleared first, then interest, then principal.</li>
                    </ul>
                @endif

                @if($hasMore)
                <div class="dd-more" x-data="{ open: false }" @keydown.escape="if (open) { open = false; $refs.toggle.focus() }" @click.outside="open = false">
                    <x-ui.button legacy variant="secondary" class="dd-more-toggle" x-ref="toggle" ::aria-expanded="open.toString()" aria-controls="dd-more-list" aria-expanded="false"
                            @click="open = !open; if (open) $nextTick(() => $refs.list.querySelector('a, button')?.focus())">
                        More actions <x-icon name="chevron-down" size="16" />
                    </x-ui.button>
                    <div id="dd-more-list" class="dd-more-list" x-ref="list" :class="{ 'is-open': open }" @click="if ($event.target.closest('button:not([type=submit])')) open = false">
                        @if($canRelease || $canRenew)
                            <p class="dd-group">Release and renew</p>
                            @if($canRelease)
                                <x-ui.button legacy variant="secondary" onclick="document.getElementById('releaseItemModal').showModal()"><x-icon name="package-open" size="16" />Release Item</x-ui.button>
                                <p class="dd-reason">Give one pledged item back and pay its share of the loan. The loan stays open for the other items.</p>
                            @endif
                            @if($canRenew)
                                <x-ui.button legacy variant="secondary" :disabled="isset($off['renew'])" :title="$off['renew'] ?? null" :onclick="isset($off['renew']) ? null : 'document.getElementById(\'renewModal\').showModal()'"><x-icon name="rotate-cw" size="16" />Renew</x-ui.button>
                                @isset($off['renew'])<p class="dd-reason">{{ $off['renew'] }}</p>@endisset
                            @endif
                        @endif
                        @if($canPay || $noticeDue || $canExecute || $canRemove)
                            <p class="dd-group">Close out</p>
                            @if($canPay)
                                <x-ui.button legacy variant="danger" :disabled="isset($off['pre_close'])" :title="$off['pre_close'] ?? null" :onclick="isset($off['pre_close']) ? null : 'document.getElementById(\'precloseModal\').showModal()'"><x-icon name="circle-x" size="16" />Pre-Close</x-ui.button>
                                @isset($off['pre_close'])<p class="dd-reason">{{ $off['pre_close'] }}</p>@else<p class="dd-reason">Close the loan: pay everything due and return all the items.</p>@endisset
                            @endif
                            @if($noticeDue)
                                <form method="POST" action="{{ route('dhiran.send-notice', $loan) }}" data-turbo-frame="_top">
                                    @csrf <x-dhiran.once />
                                    <x-ui.button legacy variant="secondary" type="submit"><x-icon name="mail" size="16" />Send Notice</x-ui.button>
                                </form>
                            @endif
                            {{-- Execute Forfeit: only after the notice is sent AND the notice period has elapsed (mirrors the service guard). Serious terminal action: explicit confirm. --}}
                            @if($canExecute)
                                <x-ui.button legacy variant="danger" onclick="document.getElementById('forfeitModal').showModal()"><x-icon name="trash-2" size="16" />Execute Forfeit</x-ui.button>
                            @endif
                            @if($canRemove)
                                <x-ui.button legacy variant="danger" onclick="document.getElementById('cancelLoanModal').showModal()">Remove old loan (entered by mistake)</x-ui.button>
                            @endif
                        @endif
                    </div>
                </div>
                @endif

                @if($docs)
                    <div class="dd-docs">
                        {{-- Print Forfeiture Notice: visible once the notice is sent (and stays after forfeiture, where it is legally useful). --}}
                        @if($loan->forfeitureNoticeSent())
                            <x-ui.button legacy variant="secondary" :href="route('dhiran.forfeiture-notice', $loan)" target="_blank" rel="noopener noreferrer"><x-icon name="file" size="16" />Print Forfeiture Notice</x-ui.button>
                        @endif
                        {{-- Print Closure Certificate: only for closed loans. --}}
                        @if($loan->status === 'closed')
                            <x-ui.button legacy variant="secondary" :href="route('dhiran.closure-certificate', $loan)" target="_blank" rel="noopener noreferrer"><x-icon name="circle-check" size="16" />Print Closure Certificate</x-ui.button>
                        @endif
                    </div>
                @endif
            </section>
            @endif

            {{-- Loan terms --}}
            <section class="dd-card dd-b" aria-labelledby="dd-terms-h">
                <div class="dd-head"><h2 id="dd-terms-h" class="dd-h">Loan terms</h2></div>
                <dl class="dd-pairs">
                    <div><dt>Loan Date</dt><dd>{{ $loan->loan_date->format('d M Y') }}</dd></div>
                    <div><dt>Maturity Date</dt><dd>{{ $loan->maturity_date ? $loan->maturity_date->format('d M Y') : '---' }}</dd></div>
                    <div><dt>Tenure</dt><dd>{{ $loan->tenure_months }} months</dd></div>
                    <div><dt>Interest Rate</dt><dd>{{ $loan->interest_rate_monthly }}% / month</dd></div>
                    <div><dt>Interest Type</dt><dd>{{ ucfirst($loan->interest_type) }}</dd></div>
                    <div class="is-span"><dt>How interest is charged</dt><dd>{{ $loan->interestBasis() }}</dd></div>
                    @if($loan->penaltyBasis())<div class="is-span"><dt>How penalty is charged</dt><dd>{{ $loan->penaltyBasis() }}</dd></div>@endif
                    <div><dt>Interest counted to</dt><dd>{{ $through }}</dd></div>
                    <div><dt>LTV %</dt><dd>{{ number_format($loan->ltv_percent ?? 0, 1) }}%</dd></div>
                    @if((int) $loan->min_lock_months > 0)
                        <div><dt>Lock period</dt><dd>{{ $loan->min_lock_months }} {{ \Illuminate\Support\Str::plural('month', $loan->min_lock_months) }}<small>{{ $loan->isInLockPeriod() ? 'In the lock period now' : 'Lock period is over' }}</small></dd></div>
                    @endif
                    @if((int) $loan->min_interest_months > 0)
                        <div><dt>Minimum interest</dt><dd>{{ $loan->min_interest_months }} {{ \Illuminate\Support\Str::plural('month', $loan->min_interest_months) }}<small>{{ $rupee($loan->minimumInterestAmount()) }}</small></dd></div>
                    @endif
                    @if((float) $loan->gold_rate_on_date > 0)
                        <div><dt>Gold rate (at pledge)</dt><dd><span class="dh-money">{{ $rupee($loan->gold_rate_on_date) }}</span></dd></div>
                    @endif
                    @if((float) ($loan->silver_rate_on_date ?? 0) > 0)
                        <div><dt>Silver rate (at pledge)</dt><dd><span class="dh-money">{{ $rupee($loan->silver_rate_on_date) }}</span></dd></div>
                    @endif
                    @if($loan->kyc_aadhaar)
                        <div><dt>Aadhaar card</dt><dd>{{ $loan->kyc_aadhaar }}</dd></div>
                    @endif
                    @if($loan->kyc_pan)
                        <div><dt>PAN</dt><dd>{{ $loan->kyc_pan }}</dd></div>
                    @endif
                </dl>
            </section>
        </div>

        {{-- Pledged Items --}}
        <section class="dd-card dd-tablecard" aria-labelledby="dd-items-h">
            <div class="dd-head"><h2 id="dd-items-h" class="dd-h">Pledged Items</h2></div>
            <x-dhiran.detail-table kind="rec">
                <thead>
                    <tr>
                        <th scope="col" class="dh-sno-th">#</th>
                        <th scope="col">Description</th>
                        <th scope="col">Metal</th>
                        <th scope="col" class="num">Gross Wt</th>
                        <th scope="col" class="num">Net Wt</th>
                        <th scope="col">Purity</th>
                        <th scope="col" class="num">Fine Wt</th>
                        <th scope="col" class="num">Market Val</th>
                        <th scope="col" class="num">Loan Val</th>
                        <th scope="col">Status</th>
                        <th scope="col">HUID</th>
                    </tr>
                </thead>
                <tbody>
                    @forelse($loan->items ?? [] as $item)
                        <tr>
                            <x-dhiran.sno :rows="null" :n="$loop->iteration" />
                            <td data-cell="title" data-label="Description" class="strong"><a href="{{ route('dhiran.items.show', $item) }}">{{ $item->description }}</a></td>
                            <td data-label="Metal" class="capitalize">{{ $item->metal_type ?? 'gold' }}</td>
                            <td data-label="Gross Wt" class="num">{{ number_format($item->gross_weight, 3) }}g</td>
                            <td data-label="Net Wt" class="num">{{ number_format($item->net_metal_weight, 3) }}g</td>
                            <td data-label="Purity">@if(($item->metal_type ?? "gold") === "other")—@else{{ rtrim(rtrim((string) $item->purity, "0"), ".") }}{{ ($item->metal_type ?? "gold") === "silver" ? "" : "K" }}@endif</td>
                            <td data-label="Fine Wt" class="num">{{ number_format($item->fine_weight, 3) }}g</td>
                            <td data-label="Market Val" class="num"><span class="dh-money">{{ $rupee($item->market_value) }}</span></td>
                            <td data-label="Loan Val" class="num strong"><span class="dh-money">{{ $rupee($item->loan_value) }}</span></td>
                            <td data-label="Status">
                                <x-dhiran.status :value="$item->status ?? 'pledged'" />
                                @if(($item->status ?? '') === 'released' && $item->released_at)
                                    {{-- the log of the release: when, by whom and the condition note typed at the counter --}}
                                    <span class="dd-sub">{{ $item->released_at->format('d M Y') }}{{ $item->releasedBy?->name ? ' · ' . $item->releasedBy->name : '' }}</span>
                                    @if($item->release_condition_note)<span class="dd-sub">{{ $item->release_condition_note }}</span>@endif
                                @endif
                            </td>
                            <td data-label="HUID">{{ $item->huid ?? '---' }}</td>
                        </tr>
                    @empty
                        <tr>
                            <td colspan="11" class="is-empty">
                                @if($loan->status === 'renewed' && $loan->renewals->isNotEmpty())
                                    Items moved to {{ $loan->renewals->first()->loan_number }} with the renewal.
                                @else
                                    No items recorded
                                @endif
                            </td>
                        </tr>
                    @endforelse
                </tbody>
            </x-dhiran.detail-table>
        </section>

        {{-- Evidence & Documents (private, shop-scoped attachments) --}}
        <section id="evidence" class="dd-card dd-card-pad dd-evidence" aria-labelledby="dd-evid-h">
            <h2 id="dd-evid-h" class="dd-h">Evidence &amp; Documents</h2>
            <p class="dd-sub">Pledged-item photos, borrower ID proof, and loan documents. Files are private to your shop.</p>

            <x-dhiran.evidence-gallery :attachments="$attachments ?? collect()" :loan="$loan" :removable="$removable ?? []" />

            @can('dhiran.create')
            @if($errors->has('file'))
                <p class="dd-error" role="alert">{{ $errors->first('file') }}</p>
            @endif
            <form method="POST" action="{{ route('dhiran.attachments.store') }}" enctype="multipart/form-data" data-turbo-frame="_top" class="dh-upload-form dd-upload" x-data="{ preview: '', name: '' }">
                @csrf
                <input type="hidden" name="owner_type" value="dhiran_loan">
                <input type="hidden" name="owner_id" value="{{ $loan->id }}">
                <div>
                    <label for="ev-type">Document type</label>
                    <x-ui.select id="ev-type" name="document_type" :invalid="false" required class="dh-form-control dh-native-select">
                        {{-- The two documents every loan needs come first, with the one still missing chosen; the rest are grouped below. --}}
                        <optgroup label="Needed for every loan">
                            <option value="item_photo" @selected(! ($evidence['item_photo'] ?? false))>Pledged item photo</option>
                            <option value="id_proof_front" @selected(($evidence['item_photo'] ?? false) && ! ($evidence['id_proof'] ?? false))>ID proof (front)</option>
                            <option value="id_proof_back">ID proof (back)</option>
                        </optgroup>
                        <optgroup label="Other documents">
                            <option value="address_proof">Address proof</option>
                            <option value="borrower_photo">Borrower photo</option>
                            <option value="pan_card">PAN card</option>
                            <option value="pledge_agreement">Pledge agreement</option>
                            <option value="signed_terms">Signed terms</option>
                            <option value="valuation_proof">Valuation proof</option>
                            <option value="loan_document">Other loan document</option>
                        </optgroup>
                    </x-ui.select>
                </div>
                <div>
                    <label for="ev-file">File <small>(JPG/PNG/PDF, max 8 MB)</small></label>
                    <x-ui.file-input id="ev-file" name="file" required accept=".jpg,.jpeg,.png,.pdf,image/jpeg,image/png,application/pdf" class="dh-file-input"
                           @change="const f = $event.target.files[0]; if (preview) URL.revokeObjectURL(preview); preview = f && f.type.startsWith('image/') ? URL.createObjectURL(f) : ''; name = f ? f.name : ''" />
                    <template x-if="preview"><img :src="preview" alt="Preview of the chosen file" class="dd-ev-preview"></template>
                    <p class="dd-hint" x-show="name && !preview" x-text="name + ' (PDF, no preview)'" x-cloak></p>
                </div>
                <x-ui.button legacy variant="dark" type="submit" data-turbo-submits-with="Uploading…">Upload</x-ui.button>
            </form>
            @endcan
        </section>

        {{-- Payment History --}}
        <section class="dd-card dd-tablecard" aria-labelledby="dd-pay-h">
            <div class="dd-head"><h2 id="dd-pay-h" class="dd-h">Payment History</h2></div>
            <x-dhiran.detail-table kind="pay">
                <thead>
                    <tr>
                        <th scope="col" class="dh-sno-th">#</th>
                        <th scope="col">Date</th>
                        <th scope="col">Type</th>
                        <th scope="col" class="num">Amount</th>
                        <th scope="col" class="num">Principal</th>
                        <th scope="col" class="num">Interest</th>
                        <th scope="col" class="num">Penalty</th>
                        <th scope="col">Method</th>
                        <th scope="col"><span class="dd-sr">Receipt</span></th>
                    </tr>
                </thead>
                <tbody>
                    @forelse($loan->payments ?? [] as $payment)
                        <tr>
                            <x-dhiran.sno :rows="null" :n="$loop->iteration" />
                            <td data-label="Date">{{ $payment->payment_date ? $payment->payment_date->format('d M Y') : '---' }}</td>
                            <td data-cell="title" data-label="Type" class="strong">
                                @if(str_starts_with((string) $payment->notes, 'Item release payment:'))
                                    Item Release<span class="dd-sub">{{ trim(substr((string) $payment->notes, strlen('Item release payment:'))) }}</span>
                                @else
                                    {{ $payment->type ? ucwords(str_replace('_', ' ', $payment->type)) : '---' }}
                                @endif
                            </td>
                            <td data-cell="amount" data-label="Amount" class="num strong"><span class="dh-money">{{ $rupee($payment->amount) }}</span></td>
                            <td data-label="Principal" class="num"><span class="dh-money">{{ $rupee($payment->principal_component ?? 0) }}</span></td>
                            <td data-label="Interest" class="num"><span class="dh-money">{{ $rupee($payment->interest_component ?? 0) }}</span></td>
                            <td data-label="Penalty" class="num"><span class="dh-money">{{ $rupee($payment->penalty_component ?? 0) }}</span></td>
                            <td data-label="Method"><span class="dd-method">{{ \App\Models\Dhiran\DhiranPayment::methodLabel($payment->payment_method) }}</span></td>
                            <td data-cell="act" data-label="Receipt"><a href="{{ route('dhiran.payment-receipt', [$loan, $payment]) }}" target="_blank" rel="noopener noreferrer" class="dd-tlink" data-turbo-prefetch="false">Payment Receipt</a>@if($reversible?->id === $payment->id) <button type="button" class="dd-tlink" onclick="document.getElementById('reverseModal').showModal()">Reverse</button>@endif</td>
                        </tr>
                    @empty
                        <tr><td colspan="9" class="is-empty">No payments recorded yet</td></tr>
                    @endforelse
                </tbody>
            </x-dhiran.detail-table>
        </section>

        {{-- Activity log: the loan's own private record of everything that happened to it (only for people the owner allows) --}}
        @if(($activity ?? null) !== null)
        <section class="dd-card dd-card-pad" aria-labelledby="dd-act-log-h">
            <div class="dd-head">
                <h2 id="dd-act-log-h" class="dd-h">Activity log</h2>
                <a href="{{ route('dhiran.activity', $loan) }}" class="dd-tlink">Open full log</a>
            </div>
            <x-dhiran.loan-log :events="$activity" />
        </section>
        @endif

        {{-- Notes --}}
        @if($loan->notes)
        <section class="dd-card dd-card-pad" aria-labelledby="dd-notes-h">
            <h2 id="dd-notes-h" class="dd-h">Notes</h2>
            <p class="dd-lead dd-notes">{{ $loan->notes }}</p>
        </section>
        @endif
    </div>

    {{-- Cancel a loan that is waiting for evidence, or remove an old loan entered by mistake --}}
    @if(($isPending || $removableOld) && $canCancel)
        <x-dhiran.sheet id="cancelLoanModal" :title="($removableOld ? 'Remove' : 'Cancel') . ' ' . $loan->loan_number . '?'" :sub="$loan->customer->name ?? null"
                        :action="route('dhiran.cancel', $loan)" :submit="$removableOld ? 'Remove old loan' : 'Cancel loan'" cancel="Keep loan" variant="danger" busy="Working…">
            <p>
                @if($removableOld)
                    Use this only if this old loan was entered by mistake. It is marked cancelled and its opening balance withdrawn; nothing goes into the cash book. Enter it again with the right figures. This cannot be undone.
                @else
                    Use this when the loan will not go ahead. The cash book gets the {{ $rupee($loan->outstanding_principal) }} paid out back in{{ (float) $loan->processing_fee > 0 ? ' and the ' . $rupee($loan->processing_fee) . ' fee back out' : '' }}, and the items are marked returned to the borrower. This cannot be undone.
                @endif
            </p>
            <div>
                <label for="cancel-reason">Reason <x-req /></label>
                <x-ui.input id="cancel-reason" type="text" name="reason" :old="false" :invalid="false" maxlength="255" required aria-required="true" autofocus class="dh-form-control dd-input" placeholder="e.g. Borrower changed mind" />
            </div>
        </x-dhiran.sheet>
    @endif

    {{-- Activation starts interest: a dialog with the consequence stated, not a bare browser confirm --}}
    @if($isPending && $canCreate && ($evidence['ok'] ?? false))
        <x-dhiran.sheet id="activateModal" title="Activate loan {{ $loan->loan_number }}?" :sub="$loan->customer->name ?? null" :action="route('dhiran.activate-loan', $loan)" submit="Activate loan" variant="success" busy="Activating…">
            <p class="dd-takes">Interest starts counting from today. Check that the pledged items and the borrower's ID proof match the evidence uploaded below.</p>
        </x-dhiran.sheet>
    @endif

    {{-- Forfeiture is the one action here that cannot be taken back: tick the box and type the loan number (the server checks both) --}}
    @if($canExecute)
        <x-dhiran.sheet id="forfeitModal" title="Execute forfeiture?" :sub="$loan->loan_number . ' · ' . ($loan->customer->name ?? '')" :action="route('dhiran.forfeit', $loan)" submit="Execute Forfeit" cancel="Keep loan" variant="danger" busy="Forfeiting…">
            <dl class="dd-readback">
                <div><dt>Dues</dt><dd><span class="dh-money">{{ $rupee($loan->total_outstanding) }}</span></dd></div>
                <div><dt>Pledged value at pledge</dt><dd><span class="dh-money">{{ $rupee($loan->items->where('status', 'pledged')->sum('market_value')) }}</span></dd></div>
            </dl>
            <p class="dd-takes is-danger">This permanently forfeits all pledged items and writes off the outstanding balance. It cannot be undone.</p>
            <x-ui.check name="confirm" value="1" required>I understand the items are forfeited for good</x-ui.check>
            <div>
                <label for="forfeit-number">Type the loan number <strong>{{ $loan->loan_number }}</strong> to confirm <x-req /></label>
                <x-ui.input id="forfeit-number" type="text" name="confirm_loan_number" :old="false" :invalid="false" required aria-required="true" autocomplete="off" autocapitalize="characters" spellcheck="false" class="dh-form-control dd-input" />
            </div>
        </x-dhiran.sheet>
    @endif

    {{-- The balance as the page shows it, repeated where money is taken --}}
    @php $readback = [['Outstanding Principal', $loan->outstanding_principal ?? $loan->principal_amount], ['Outstanding Interest', $loan->outstanding_interest ?? 0], ['Outstanding Penalty', $loan->outstanding_penalty ?? 0]]; @endphp

    <x-dhiran.sheet id="payInterestModal" title="Pay Interest" :sub="$loan->loan_number . ' · ' . ($loan->customer->name ?? '')" :action="route('dhiran.pay-interest', $loan)" submit="Pay Interest" busy="Recording…">
        <dl class="dd-readback">
            @foreach($readback as [$k, $v])<div><dt>{{ $k }}</dt><dd><span class="dh-money">{{ $rupee($v) }}</span></dd></div>@endforeach
            <div class="is-total"><dt>Total Outstanding</dt><dd><span class="dh-money">{{ $rupee($loan->total_outstanding ?? 0) }}</span></dd></div>
        </dl>
        <x-dhiran.amount-assist id="pi-amount" name="amount" mode="interest" :penalty="$loan->outstanding_penalty ?? 0" :interest="$loan->outstanding_interest ?? 0" autofocus />
        <x-dhiran.pay-method id="pi-method" />
    </x-dhiran.sheet>

    @if($reversible)
    <x-dhiran.sheet id="reverseModal" title="Reverse Payment" :sub="$loan->loan_number" :action="route('dhiran.reverse-payment', [$loan, $reversible])" submit="Reverse Payment" variant="danger" busy="Reversing…">
        <p class="dd-takes is-danger">This takes back the payment of <strong>{{ $rupee($reversible->amount) }}</strong> on {{ $reversible->payment_date->format('d M Y') }}. The cash book shows it going out again and the balance returns.{{ $loan->status === 'closed' ? ' The loan reopens and its items stay pledged.' : '' }}</p>
        <dl class="dd-readback">
            <div><dt>Payment taken back</dt><dd><span class="dh-money">{{ $rupee($reversible->amount) }}</span></dd></div>
            <div><dt>Paid on</dt><dd>{{ $reversible->payment_date->format('d M Y') }}</dd></div>
        </dl>
        <div>
            <label for="rv-reason">Reason <x-req /></label>
            <x-ui.input id="rv-reason" type="text" name="reason" :old="false" :invalid="false" maxlength="255" required aria-required="true" autofocus class="dh-form-control dd-input" />
        </div>
        <x-dhiran.gate id="rv-gate" :number="$loan->loan_number" />
    </x-dhiran.sheet>
    @endif

    @if($installment ?? null)
    <x-dhiran.sheet id="installmentModal" title="Collect Installment" :sub="$loan->loan_number . ' · ' . ($loan->customer->name ?? '')" :action="route('dhiran.pay-installment', $loan)" submit="Collect {{ $rupee($installment['amount']) }}" busy="Recording…">
        <dl class="dd-readback">
            <div><dt>Due date</dt><dd>{{ $installment['due']->format('d M Y') }}</dd></div>
            <div class="is-total"><dt>Amount</dt><dd><span class="dh-money">{{ $rupee($installment['amount']) }}</span></dd></div>
        </dl>
        <p class="dd-reason">The amount is worked out from the days in the month and the principal still owed. It cannot be changed here.</p>
        <x-dhiran.pay-method id="inst-method" />
    </x-dhiran.sheet>
    @endif

    <x-dhiran.sheet id="repayModal" title="Repay Loan" :sub="$loan->loan_number . ' · ' . ($loan->customer->name ?? '')" :action="route('dhiran.repay', $loan)" submit="Submit Payment" busy="Recording…">
        <dl class="dd-readback">
            @foreach($readback as [$k, $v])<div><dt>{{ $k }}</dt><dd><span class="dh-money">{{ $rupee($v) }}</span></dd></div>@endforeach
            <div class="is-total"><dt>Total Outstanding</dt><dd><span class="dh-money">{{ $rupee($loan->total_outstanding ?? 0) }}</span></dd></div>
        </dl>
        <x-dhiran.amount-assist id="rp-amount" name="amount" mode="repay" :penalty="$loan->outstanding_penalty ?? 0" :interest="$loan->outstanding_interest ?? 0" :principal="$loan->outstanding_principal ?? $loan->principal_amount" autofocus />
        <x-dhiran.pay-method id="rp-method" />
    </x-dhiran.sheet>

    <x-dhiran.sheet id="releaseItemModal" title="Release Pledged Item" :sub="$loan->loan_number" :action="route('dhiran.release-item', $loan)" submit="Release Item" busy="Releasing…">
        <div x-data="{ min: '' }" class="dd-fields">
        <div>
            <label for="rel-item">Select Item <x-req /></label>
            <x-ui.select id="rel-item" name="item_id" :invalid="false" required aria-required="true" autofocus class="dh-form-control dh-native-select dd-input"
                    @change="min = $event.target.selectedOptions[0].dataset.min || ''; $nextTick(() => { $refs.relAmount.value = min })">
                <option value="">Choose item...</option>
                @foreach($loan->items ?? [] as $item)
                    @if(($item->status ?? 'pledged') === 'pledged')
                        @php $releaseMin = rescue(fn () => $service->releaseMinimum($loan, $item), null, false); @endphp
                        <option value="{{ $item->id }}" @if($releaseMin !== null) data-min="{{ number_format($releaseMin, 2, '.', '') }}" @endif>{{ $item->description }} ({{ number_format($item->gross_weight, 3) }}g){{ $releaseMin !== null ? ' — pay at least ' . $rupee($releaseMin) : '' }}</option>
                    @endif
                @endforeach
            </x-ui.select>
            <p class="dd-hint">The amount covers interest and penalty due up to {{ $through }}, plus the item's share of the principal. Interest for any days since is added when you release.</p>
        </div>
        {{-- DhiranService::releaseMinimum: interest and penalty due plus the item's share of the principal among the items still pledged. --}}
        <x-dhiran.amount id="rel-amount" name="payment_amount" label="Amount" min="0" x-ref="relAmount" ::placeholder="min ? min : '0.00'" />
        <p class="dd-hint" x-show="min" x-cloak>At least <strong x-text="'₹' + Number(min).toLocaleString('en-IN', { minimumFractionDigits: 2 })"></strong> to release this item. You can pay more.</p>
        </div>
        <x-dhiran.pay-method id="rel-method" />
        <div>
            <label for="rel-note">Condition Note</label>
            <x-ui.input id="rel-note" type="text" name="condition_note" :old="false" :invalid="false" maxlength="500" class="dh-form-control dd-input" />
        </div>
    </x-dhiran.sheet>

    {{-- Closing takes the principal plus interest and penalty due, at least the minimum interest (as preCloseLoan). --}}
    @php $closeTakes = $isActive ? (float) $loan->outstanding_principal + $service->renewalDue($loan) : 0; $unusedAdvance = $isActive ? $service->unusedAdvance($loan) : 0; @endphp
    <x-dhiran.sheet id="precloseModal" title="Pre-Close Loan" :sub="$loan->loan_number . ' · ' . ($loan->customer->name ?? '')" :action="route('dhiran.pre-close', $loan)" submit="Pre-Close Loan" variant="danger" busy="Closing…">
        <p class="dd-takes is-danger">This will close the loan and release all pledged items. To close, collect <strong>{{ $rupee($closeTakes) }}</strong>: the principal, plus interest and penalty due (at least the minimum interest), up to {{ $through }}. Interest for any days since is added.</p>
        @if($unusedAdvance > 0)<p class="dd-hint">Interest paid in advance and not yet used (about {{ $rupee($unusedAdvance) }}) is not refunded: it stays with the shop.</p>@endif
        <dl class="dd-readback">
            <div><dt>To collect now</dt><dd><span class="dh-money">{{ $rupee($closeTakes) }}</span></dd></div>
            <div><dt>Items released</dt><dd>{{ $loan->items->where('status', 'pledged')->count() }}</dd></div>
        </dl>
        <x-dhiran.pay-method id="pc-method" autofocus />
        <x-dhiran.gate id="pc-gate" :number="$loan->loan_number" />
    </x-dhiran.sheet>

    @php
        $renewDue = $isActive ? $service->renewalDue($loan) : 0;
        // Paid in advance: the renewed loan takes its first months' interest on the renewal day too, so the clerk sees how much (it follows the rate typed below).
        $renewAdv = null;
        if ($isActive && (int) $loan->advance_interest_months > 0 && \App\Models\Dhiran\DhiranSettings::getForShop($loan->shop_id)->advance_interest_enabled) {
            $n = min((int) $loan->advance_interest_months, 3);
            $renewAdv = ['months' => $n, 'days' => (int) today()->diffInDays(today()->addMonthsNoOverflow($n)), 'principal' => (float) $loan->outstanding_principal];
        }
    @endphp
    <x-dhiran.sheet id="renewModal" title="Renew Loan" :sub="$loan->loan_number . ' · ' . ($loan->customer->name ?? '')" :action="route('dhiran.renew', $loan)" submit="Renew Loan" busy="Renewing…">
        @if($renewDue > 0)
            <p class="dd-takes">To renew, collect {{ $rupee($renewDue) }} now: interest and penalty due (at least the minimum interest), up to {{ $through }}. Interest for any days since is added.</p>
            <x-dhiran.pay-method id="rn-method" label="Paid by" autofocus />
        @endif
        <div x-data="{
            rate: {{ (float) $loan->interest_rate_monthly }}, tenure: {{ (int) $loan->tenure_months }}, amount: '', state: 'loading', request: null,
            init() {
                this.request = window.createServerPreview({
                    url: '{{ route('dhiran.renew-preview', $loan) }}',
                    payload: () => ({ interest_rate_monthly: this.rate, tenure_months: this.tenure }),
                    onResult: result => { this.amount = result.formatted; },
                    onState: state => { this.state = state; }
                });
                @if($renewAdv) this.request.schedule(); @endif
            },
            destroy() { this.request?.destroy(); }
        }" class="dd-fields">
            @if($renewAdv)
                <p class="dd-takes">This loan is paid in advance, so the renewed loan is too: collect <strong x-text="state === 'ready' ? amount : (state === 'failed' ? 'Preview unavailable' : 'Updating…')"></strong> more now, the first {{ $renewAdv['months'] }} month{{ $renewAdv['months'] > 1 ? 's' : '' }} of the new loan's interest at the rate below. The advance not yet used on this loan stays with the shop.</p>
            @endif
            <div>
                <label for="rn-tenure">New Tenure (Months)</label>
                <x-ui.input id="rn-tenure" type="number" inputmode="numeric" name="tenure_months" min="1" x-model.number="tenure" @input="request.schedule()" :autofocus="$renewDue <= 0 ? true : null" :value="$loan->tenure_months" :old="false" :invalid="false" class="dh-form-control dd-input" />
            </div>
            <div>
                <label for="rn-rate">New Interest Rate (%/month)</label>
                <x-ui.input id="rn-rate" type="number" step="0.01" inputmode="decimal" name="interest_rate_monthly" x-model.number="rate" @input="request.schedule()" :value="$loan->interest_rate_monthly" :old="false" :invalid="false" class="dh-form-control dd-input" />
            </div>
        </div>
    </x-dhiran.sheet>
</x-dhiran-layout>
