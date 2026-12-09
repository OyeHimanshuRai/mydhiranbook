<x-dhiran-layout title="New Loan">
    @vite('resources/css/dhiran-forms.css')
    <x-dhiran.page-header>
        <div>
            <h1 class="page-title">New Pledge Loan</h1>
            <p class="text-sm text-gray-500 mt-1">Create a new gold &amp; silver pledge loan</p>
        </div>
        <div class="page-actions">
            <x-dhiran.btn-collapse icon="arrow-left" label="Back to Loans" :href="route('dhiran.loans')" />
        </div>
    </x-dhiran.page-header>

    @php
        $sym = $currencySymbol ?? '₹';
        // Server refusals per pledged item (items.N.field), handed to the Alpine items so each card shows its own.
        $itemErrors = [];
        foreach ($errors->getMessages() as $k => $msgs) {
            if (preg_match('/^items\.(\d+)\./', $k, $m)) { $itemErrors[(int) $m[1]][] = $msgs[0]; }
        }
        $fieldIds = ['principal_amount', 'gold_rate_on_date', 'interest_rate_monthly', 'interest_type', 'advance_interest_months', 'tenure_months', 'penalty_rate_monthly', 'notes'];
        $anchorFor = fn ($k) => match (true) {
            $k === 'customer_id' => 'fm-customer-search',
            str_starts_with($k, 'items') => 'fm-step-items',
            in_array($k, ['pan', 'aadhaar'], true) => 'fm-step-kyc',
            in_array($k, $fieldIds, true) => $k,
            default => 'fm-form',
        };
    @endphp

    <div class="content-inner"
         x-data="dhiranCreateForm()"
         x-effect="document.body.classList.toggle('dh-modal-open', newBorrowerOpen)"
         @turbo:before-cache.window="document.body.classList.remove('dh-modal-open')"
         @pageshow.window="submitting = false">

        <form method="POST" action="{{ route('dhiran.store') }}" enctype="multipart/form-data" id="fm-form" class="fm-page dhiran-create-form" data-autosave="new-loan" data-autosave-label="loan" @input="schedulePreview()" @change="schedulePreview()" @submit="prepareSubmit($event)" @turbo:submit-end="if (!$event.detail.success) submitting = false" data-turbo-frame="_top">
            @csrf
            <input type="hidden" name="apply_gold_rate" :value="applyGoldRatePending ? '1' : '0'">
            <input type="hidden" name="previous_gold_rate" :value="lastGoldRate">
            <x-dhiran.once />

            @if($errors->any())
                <div class="fm-alert" role="alert" tabindex="-1" x-init="$nextTick(() => $el.focus())">
                    <x-icon name="circle-alert" size="20" />
                    <div>
                        <p class="fm-alert-title">The loan was not created. Please fix:</p>
                        <ul>
                            @foreach($errors->keys() as $k)
                                <li><a href="#{{ $anchorFor($k) }}">{{ $errors->first($k) }}</a></li>
                            @endforeach
                        </ul>
                    </div>
                </div>
            @endif



            <div class="fm-layout">
            <div class="fm-main">
            {{-- 1 Customer --}}
            <section class="fm-card" id="fm-step-customer" aria-labelledby="fm-h-customer">
                <header class="fm-card-head">
                    <div>
                        <h2 class="fm-title" id="fm-h-customer">Customer</h2>
                        <p class="fm-desc">Who is pledging? Search the borrowers you have saved, or add a new one.</p>
                    </div>
                </header>
                <div class="fm-card-body">
                    <input type="hidden" name="customer_id" :value="customer_id">
                    <div class="fm-borrower-row">
                    <div class="fm-field fm-combo" @click.outside="customerDropdownOpen = false">
                        <label class="fm-label" for="fm-customer-search">Borrower <x-req /></label>
                        <div class="fm-affix" :class="{ 'is-invalid': {{ $errors->has('customer_id') ? 'true' : 'false' }} && !selectedCustomer }">
                            <span class="fm-unit fm-unit--pre" aria-hidden="true"><x-icon name="search" size="16" /></span>
                            <input type="search" id="fm-customer-search" class="fm-control"
                                   placeholder="Name or mobile" autocomplete="off" autocapitalize="off" spellcheck="false"
                                   role="combobox" aria-required="true" aria-autocomplete="list" aria-controls="fm-customer-list" :aria-expanded="customerDropdownOpen.toString()"
                                   @if($errors->has('customer_id')) aria-invalid="true" aria-describedby="err-customer_id" @endif
                                   x-model="customerSearch"
                                   @input="handleCustomerSearchInput()"
                                   @keydown.escape="customerDropdownOpen = false"
                                   @keydown.arrow-down.prevent="if (customerSearch.trim()) { customerDropdownOpen = true; $nextTick(() => $refs.custList.querySelector('button')?.focus()) }">
                        </div>
                        <ul class="fm-combo-list" id="fm-customer-list" role="listbox" aria-label="Borrowers" x-ref="custList" x-show="customerDropdownOpen" x-cloak
                            @keydown.escape="customerDropdownOpen = false; document.getElementById('fm-customer-search').focus()"
                            @keydown.arrow-down.prevent="$event.target.closest('li')?.nextElementSibling?.querySelector('button')?.focus()"
                            @keydown.arrow-up.prevent="($event.target.closest('li')?.previousElementSibling?.querySelector('button') || document.getElementById('fm-customer-search'))?.focus()">
                            <template x-for="c in results" :key="c.id">
                                <li role="presentation">
                                    <button type="button" role="option" class="fm-combo-opt" @click="selectCustomer(c)">
                                        <span class="dh-person">
                                            <x-dhiran.live-person of="c" />
                                            <span class="dh-person-name">
                                                <span class="fm-combo-name" x-text="c.name"></span>
                                                <span class="fm-combo-sub" x-text="[c.mobile, c.address].filter(Boolean).join(' · ') || 'No profile details added'"></span>
                                            </span>
                                        </span>
                                    </button>
                                </li>
                            </template>
                            <li class="fm-combo-none" x-show="searchState !== 'done' || results.length === 0" role="presentation" aria-live="polite" x-text="searchState === 'loading' ? 'Searching…' : (searchState === 'failed' ? 'Could not search. Check your connection and try again.' : (searchState === 'done' ? 'No borrower matches. Check the spelling or add a new borrower.' : 'Type at least 2 letters or digits.'))"></li>
                        </ul>
                        @error('customer_id')
                            <p class="fm-error" id="err-customer_id" role="alert"><x-icon name="circle-alert" size="16" />{{ $message }}</p>
                        @enderror
                    </div>

                    <button type="button" class="btn btn-secondary fm-add-borrower" @click="openNewBorrower()">
                        <x-icon name="user-plus" size="16" /> Add new borrower
                    </button>
                    </div>

                    <div class="fm-picked" x-show="selectedCustomer" x-cloak aria-live="polite">
                        <div class="fm-picked-head">
                            <button type="button" class="fm-avatar-btn" @click="selectedCustomer && selectedCustomer.photoUrl && viewPhoto(selectedCustomer.photoUrl, selectedCustomer.name)" :disabled="!(selectedCustomer && selectedCustomer.photoUrl)" :aria-label="selectedCustomer && selectedCustomer.photoUrl ? 'View the borrower photo full size' : 'No borrower photo'" :title="selectedCustomer && selectedCustomer.photoUrl ? 'View full size' : 'No photo yet'">
                                <span class="customer-avatar">
                                    <span x-show="!(selectedCustomer && selectedCustomer.photoUrl)" x-text="borrowerInitials"></span>
                                    <img x-show="selectedCustomer && selectedCustomer.photoUrl" :src="selectedCustomer ? selectedCustomer.photoUrl : ''" alt="" decoding="async">
                                </span>
                            </button>
                            <p class="fm-picked-name" x-text="selectedCustomer && selectedCustomer.name ? selectedCustomer.name : 'Borrower'"></p>
                        </div>
                        <dl class="fm-facts">
                            <div><dt>Mobile</dt><dd x-text="selectedCustomer && selectedCustomer.mobile ? selectedCustomer.mobile : 'Not added'"></dd></div>
                            <div><dt>State code</dt><dd x-text="selectedCustomer && selectedCustomer.state_code ? selectedCustomer.state_code : 'Not added'"></dd></div>
                            <div class="fm-wide"><dt>Address</dt><dd x-text="selectedCustomer && selectedCustomer.address ? selectedCustomer.address : 'Not added'"></dd></div>
                        </dl>
                    </div>
                    <p class="fm-note" x-show="!selectedCustomer" x-cloak>No borrower chosen yet. Their details will show here.</p>
                    <p class="fm-alert fm-alert--inline" role="status" x-show="borrowerNote" x-cloak><x-icon name="circle-alert" size="20" /><span x-text="borrowerNote"></span></p>
                </div>
            </section>

            {{-- 2 Pledged items --}}
            <section class="fm-card" id="fm-step-items" aria-labelledby="fm-h-items">
                <header class="fm-card-head">
                    <div>
                        <h2 class="fm-title" id="fm-h-items">Pledged items</h2>
                        <p class="fm-desc">One card for each piece the customer leaves with you.</p>
                        @php($itemShop = auth()->user()->shop)
                        @if(($itemCap = $itemShop->itemLimit()) > 0 && ($itemUsed = $itemShop->pledgedItemCount()) * 100 >= $itemCap * 80)
                            <p class="fm-desc">Pledged items: {{ $itemUsed }} of {{ $itemCap }} (this access term)</p>
                        @endif
                    </div>
                    <button type="button" class="btn btn-secondary fm-add-item" data-autosave-add-row aria-label="Add another item" title="Add another item" @click="addItem(); $nextTick(() => focusItem(items.length - 1))">
                        <x-icon name="plus" size="16" /> <span class="fm-add-text">Add another item</span>
                    </button>
                </header>
                <div class="fm-card-body">
                    <template x-for="(item, index) in items" :key="index">
                        <fieldset class="fm-item" :id="'fm-item-' + index" :aria-labelledby="'fm-item-h-' + index">
                            <div class="fm-item-head">
                                <h3 :id="'fm-item-h-' + index" x-text="'Item ' + (index + 1)"></h3>
                                <button type="button" class="btn btn-secondary fm-remove" x-show="items.length > 1" @click="confirmRemove(index)" :aria-label="'Remove item ' + (index + 1)">
                                    <x-icon name="trash-2" size="16" /> Remove
                                </button>
                            </div>
                            <p class="fm-error" role="alert" x-show="itemErr(index)" x-cloak><x-icon name="circle-alert" size="16" /><span x-text="itemErr(index)"></span></p>

                            {{-- Rows of right-sized fields (.fm-w-*): description + HUID, metal / valuation / purity / rate, weights with the worked-out net and fine, then value and photo. --}}
                            <div class="fm-row fm-irow fm-irow--ident">
                                <div class="fm-field fm-span fm-w-xl">
                                    <label class="fm-label" :for="'it-desc-' + index">Description <x-req /></label>
                                    <input type="text" :id="'it-desc-' + index" :name="'items['+index+'][description]'" x-model="item.description" data-item-desc
                                           placeholder="e.g. Gold chain, silver anklet" class="fm-control" required aria-required="true" autocomplete="off">
                                </div>
                                <div class="fm-field fm-span fm-w-lg">
                                    <label class="fm-label" :for="'it-huid-' + index">HUID</label>
                                    <input type="text" :id="'it-huid-' + index" :name="'items['+index+'][huid]'" x-model="item.huid"
                                           placeholder="6-character ID" class="fm-control" maxlength="12" autocomplete="off" autocapitalize="characters" spellcheck="false">
                                </div>
                            </div>

                            <div class="fm-row fm-irow">
                                <div class="fm-field fm-w-md">
                                    <label class="fm-label" :for="'it-metal-' + index">Metal</label>
                                    <select :id="'it-metal-' + index" :name="'items['+index+'][metal_type]'" x-model="item.metal_type" class="fm-control" @change="onMetalChange(index)">
                                        <option value="gold">Gold</option>
                                        <option value="silver">Silver</option>
                                        <option value="other">Other (diamond, platinum, watch…)</option>
                                    </select>
                                </div>
                                {{-- Metal-mode fields (gold/silver, auto valuation) --}}
                                <template x-if="item.metal_type !== 'other'">
                                    <div class="fm-field fm-w-sm">
                                        <label class="fm-label" :for="'it-purity-' + index">Purity</label>
                                        {{-- Standard purities (from MetalRegistry) or Other = type any value. The posted purity is the hidden field: gold = karat, silver = fineness. --}}
                                        <select :id="'it-purity-' + index" data-autosave-include class="fm-control" @change="pickPurity(index, $event.target.value)">
                                            <template x-for="opt in purityOptions(item.metal_type)" :key="opt.value">
                                                {{-- :selected — the options draw after the value is set, so a plain value showed the first option. --}}
                                                <option :value="String(opt.value)" x-text="opt.label" :selected="String(opt.value) === item.purityPick"></option>
                                            </template>
                                            <option value="other" :selected="item.purityPick === 'other'">Other</option>
                                        </select>
                                        <input type="hidden" :name="'items['+index+'][purity]'" :value="item.purity">
                                    </div>
                                </template>
                                {{-- Custom purity sits in its own grid field so picking "Other" never pushes sibling controls out of alignment. --}}
                                <div class="fm-field fm-w-sm" x-show="item.metal_type !== 'other' && item.purityPick === 'other'" x-cloak>
                                    <label class="fm-label" :for="'it-purity-custom-' + index" x-text="item.metal_type === 'silver' ? 'Custom fineness' : 'Custom karat'">Custom purity</label>
                                    <input type="number" inputmode="decimal" step="0.01" min="0" data-autosave-include :id="'it-purity-custom-' + index" x-model.number="item.purity"
                                           class="fm-control" :placeholder="item.metal_type === 'silver' ? 'e.g. 925.5' : 'e.g. 22.5'" :aria-label="'Purity, ' + (item.metal_type === 'silver' ? 'fineness' : 'karat')" @input="recalcItem(index)" @focus="$event.target.select()">
                                </div>
                                {{-- Valuation: metal-melt (auto from purity × rate) OR appraised (operator enters value). 'Other' is always appraised. --}}
                                <div class="fm-field fm-span fm-w-lg" x-show="item.metal_type !== 'other'">
                                    <label class="fm-label" :for="'it-mode-' + index">Valuation</label>
                                    <select :id="'it-mode-' + index" :name="'items['+index+'][value_mode]'" x-model="item.value_mode" class="fm-control" @change="recalcItem(index)">
                                        <option value="metal">Auto (metal value)</option>
                                        <option value="appraised">Appraised (enter value)</option>
                                    </select>
                                </div>

                                <template x-if="item.metal_type !== 'other' && item.value_mode !== 'appraised'">
                                    <div class="fm-field fm-w-md">
                                        <label class="fm-label" :for="'it-rate-' + index" x-text="item.metal_type === 'silver' ? 'Silver rate per gram (999), from today\'s rate above' : 'Gold rate per gram (24K), from today\'s rate above'">Gold rate per gram (24K), from today's rate above</label>
                                        <div class="fm-affix">
                                            <span class="fm-unit fm-unit--pre">{{ $sym }}</span>
                                            <input type="number" inputmode="decimal" step="0.01" min="0" :id="'it-rate-' + index" :name="'items['+index+'][rate_per_gram_at_pledge]'" x-model.number="item.rate_per_gram_at_pledge"
                                                   placeholder="0.00" class="fm-control" @input="recalcItem(index)" @focus="$event.target.select()">
                                        </div>
                                    </div>
                                </template>

                                <div class="fm-field fm-w-md" x-show="item.metal_type === 'other' || item.value_mode === 'appraised'">
                                    <label class="fm-label" :for="'it-value-' + index">Appraised value</label>
                                    <div class="fm-affix">
                                        <span class="fm-unit fm-unit--pre">{{ $sym }}</span>
                                        <input type="number" inputmode="decimal" step="0.01" min="0" :id="'it-value-' + index" :name="'items['+index+'][market_value]'"
                                               :disabled="!(item.metal_type === 'other' || item.value_mode === 'appraised')"
                                               x-model.number="item.market_value" placeholder="0.00" class="fm-control" @input="recalcItem(index)" @focus="$event.target.select()">
                                    </div>
                                </div>
                            </div>
                            <p class="fm-note fm-hint" aria-live="polite" x-text="purityNote(item)"></p>

                            <div class="fm-row fm-irow">
                                <div class="fm-field fm-w-sm">
                                    <label class="fm-label" :for="'it-gross-' + index">Gross weight</label>
                                    <div class="fm-affix">
                                        <input type="number" inputmode="decimal" step="0.001" min="0" :id="'it-gross-' + index" :name="'items['+index+'][gross_weight]'" x-model.number="item.gross_weight"
                                               placeholder="0.000" class="fm-control" @input="recalcItem(index)" @focus="$event.target.select()">
                                        <span class="fm-unit fm-unit--suf">g</span>
                                    </div>
                                </div>
                                <div class="fm-field fm-w-sm">
                                    <label class="fm-label" :for="'it-stone-' + index">Stone / other weight</label>
                                    <div class="fm-affix">
                                        <input type="number" inputmode="decimal" step="0.001" min="0" :id="'it-stone-' + index" :name="'items['+index+'][stone_weight]'" x-model.number="item.stone_weight"
                                               placeholder="0.000" class="fm-control" @input="recalcItem(index)" @focus="$event.target.select()">
                                        <span class="fm-unit fm-unit--suf">g</span>
                                    </div>
                                </div>
                                {{-- Net = gross - stone; fine (pure metal) = net x purity (gold / silver only). Worked out as you type, same rule as the server, whether the value is melt or appraised. --}}
                                <dl class="fm-readout fm-readout--stat fm-span" aria-live="polite">
                                    <div><dt>Net weight</dt><dd x-text="previewState === 'ready' ? item.net_metal_weight.toFixed(3) + ' g' : '—'"></dd></div>
                                    <div x-show="item.metal_type !== 'other'"><dt>Fine (pure metal) weight</dt><dd x-text="previewState === 'ready' ? item.fine_weight.toFixed(3) + ' g' : '—'"></dd></div>
                                </dl>
                            </div>
                            <p class="fm-error" role="alert" x-show="stoneTooHeavy(item)" x-cloak><x-icon name="circle-alert" size="16" /><span>Stone weight must be less than the gross weight.</span></p>

                            {{-- What the item is worth, worked out as you type; the photo of this item (saved with the loan as item_photo evidence, so activation needs no second trip) sits at the end of the row. --}}
                            <div class="fm-row fm-irow fm-item-foot">
                                <dl class="fm-readout fm-readout--stat fm-span" aria-live="polite">
                                    <div><dt>Market value</dt><dd class="dh-money" x-text="'{{ $sym }}' + money(item.preview_market_value)"></dd></div>
                                    <div><dt>Loan value</dt><dd class="dh-money" x-text="'{{ $sym }}' + money(item.loan_value)"></dd></div>
                                </dl>
                                <div class="fm-field fm-span fm-foot-end">
                                    <span class="fm-label" x-text="'Photos of this item (' + item.photos.length + ' of 3)'">Photos of this item</span>
                                    <div class="fm-photo-row">
                                        <template x-for="(shot, n) in item.photos" :key="shot.url">
                                            <span class="fm-shot">
                                                <button type="button" class="fm-thumb-btn" @click="viewPhoto(shot.url, 'Item ' + (index + 1) + ', photo ' + (n + 1))" :aria-label="'View photo ' + (n + 1) + ' of item ' + (index + 1) + ' full size'" title="View full size">
                                                    <img class="fm-photo-thumb" :src="shot.url" alt="">
                                                </button>
                                                <button type="button" class="fm-shot-x" @click="removeItemPhoto(index, n)" :aria-label="'Remove photo ' + (n + 1) + ' of item ' + (index + 1)" title="Remove photo">
                                                    <x-icon name="x" size="14" />
                                                </button>
                                            </span>
                                        </template>
                                        <button type="button" class="btn btn-secondary fm-photo-act" x-show="item.photos.length + item.photoPending < 3" @click="document.getElementById('it-photo-pick-' + index).click()" title="Upload photos" :aria-label="'Upload a photo of item ' + (index + 1)">
                                            <x-icon name="upload" size="18" />
                                        </button>
                                        <button type="button" class="btn btn-secondary fm-photo-act" x-show="item.photos.length + item.photoPending < 3" @click="openCamera({ kind: 'item', index })" title="Take a photo with the camera" :aria-label="'Take a photo of item ' + (index + 1) + ' with the camera'">
                                            <x-icon name="camera" size="18" />
                                        </button>
                                    </div>
                                    <input type="file" hidden multiple :id="'it-photo-pick-' + index" accept="image/jpeg,image/png" @change="pickItemPhoto(index, $event)">
                                    <p class="fm-hint" role="status" x-show="item.photoPending" x-cloak>Preparing photo…</p>
                                    <p class="fm-error" role="alert" x-show="item.photoError" x-cloak><x-icon name="circle-alert" size="16" /><span x-text="item.photoError"></span></p>
                                    {{-- The files that are posted: filled from the item's own photos at submit, so removing or reordering items can never mismatch a photo. --}}
                                    <input type="file" multiple class="fm-sr" tabindex="-1" aria-hidden="true" :id="'it-photo-submit-' + index" :name="'items['+index+'][photos][]'">
                                </div>
                            </div>
                        </fieldset>
                    </template>
                </div>
            </section>

            {{-- 3 Loan terms --}}
            <section class="fm-card" id="fm-step-terms" aria-labelledby="fm-h-terms">
                <header class="fm-card-head">
                    <div>
                        <h2 class="fm-title" id="fm-h-terms">Loan terms</h2>
                        <p class="fm-desc">Amount, interest and period.</p>
                    </div>
                    @if($settings->advance_interest_enabled)
                    {{-- This loan only: switching it never changes the shop's Loan settings. --}}
                    <label class="ui-switch-row fm-head-switch" for="advance_on">
                        <span class="ui-switch-text"><span class="ui-switch-label">Interest paid in advance</span></span>
                        <span class="ui-switch">
                            <input type="checkbox" role="switch" id="advance_on" data-autosave-include class="ui-switch-input" x-model="advance_on">
                            <span class="ui-switch-track" aria-hidden="true"><span class="ui-switch-thumb"></span></span>
                        </span>
                    </label>
                    @endif
                </header>
                <div class="fm-card-body">
                    <div class="fm-field">
                        <label for="principal_amount" class="fm-label">Principal amount <x-req /></label>
                        <div class="fm-affix fm-affix--lead fm-w-lg" :class="{ 'is-invalid': principalProblem }">
                                <span class="fm-unit fm-unit--pre">{{ $sym }}</span>
                                <input type="number" inputmode="decimal" step="0.01" name="principal_amount" id="principal_amount"
                                       x-model.number="principal_amount"
                                       value="{{ old('principal_amount') }}"
                                       placeholder="0.00" class="fm-control" required aria-required="true" @focus="$event.target.select()"
                                       :aria-invalid="principalProblem ? 'true' : 'false'" aria-describedby="principal-limit @error('principal_amount') err-principal_amount @enderror">
                            </div>
                            <p id="principal-limit" class="fm-limit" data-principal-limit :class="principalProblem && 'is-problem'" x-text="principalHint" aria-live="polite"></p>
                            @error('principal_amount')
                                <p class="fm-error" id="err-principal_amount" role="alert"><x-icon name="circle-alert" size="16" />{{ $message }}</p>
                            @enderror
                            {{-- What can be lent: the limit, what the items are worth, what is still free, and how much of the limit this principal uses. --}}
                            <div class="fm-limitbox" :class="{ 'is-over': previewState === 'ready' && preview.overLimit }">
                                <dl class="fm-limitbox-figs">
                                    <div class="fm-limitbox-lead"><dt>Maximum principal</dt><dd class="dh-money" x-text="'{{ $sym }}' + money(maxPrincipal)"></dd></div>
                                    <div><dt>Items' market value</dt><dd class="dh-money" x-text="'{{ $sym }}' + money(totalMarketValue)"></dd></div>
                                    <div>
                                        <dt x-text="preview.overLimit ? 'Over the limit by' : 'Still available'">Still available</dt>
                                        <dd class="dh-money" x-text="'{{ $sym }}' + money(preview.limitDifference)"></dd>
                                    </div>
                                </dl>
                                <div class="fm-meter" role="meter" aria-label="Principal against the maximum loan" aria-valuemin="0" aria-valuemax="100"
                                     :aria-valuenow="preview.limitPercent || 0"
                                     :aria-valuetext="preview.limitLabel || 'Updating amounts'">
                                    <span :style="'--used:' + (preview.limitRatio || 0)"></span>
                                </div>
                            </div>
                    </div>
                    <div class="fm-row">
                        <div class="fm-field fm-w-unit">
                            <label for="interest_rate_monthly" class="fm-label">Interest rate <x-req /></label>
                            <div class="fm-affix">
                                <input type="number" inputmode="decimal" step="0.01" name="interest_rate_monthly" id="interest_rate_monthly" required aria-required="true"
                                       x-model.number="interest_rate_monthly"
                                       value="{{ old('interest_rate_monthly', $defaults['interest_rate_monthly'] ?? '') }}"
                                       placeholder="e.g. 1.5" class="fm-control" @focus="$event.target.select()"
                                       @error('interest_rate_monthly') aria-invalid="true" aria-describedby="err-interest_rate_monthly" @enderror>
                                <span class="fm-unit fm-unit--suf">% / month</span>
                            </div>
                            @error('interest_rate_monthly')
                                <p class="fm-error" id="err-interest_rate_monthly" role="alert"><x-icon name="circle-alert" size="16" />{{ $message }}</p>
                            @enderror
                        </div>
                        <div class="fm-field fm-w-unit">
                            <label for="penalty_rate_monthly" class="fm-label">Penalty rate</label>
                            <div class="fm-affix">
                                <input type="number" inputmode="decimal" step="0.01" name="penalty_rate_monthly" id="penalty_rate_monthly"
                                       x-model.number="penalty_rate_monthly"
                                       value="{{ old('penalty_rate_monthly', $defaults['penalty_rate_monthly'] ?? '') }}"
                                       placeholder="e.g. 2.0" class="fm-control" @focus="$event.target.select()"
                                       @error('penalty_rate_monthly') aria-invalid="true" aria-describedby="err-penalty_rate_monthly" @enderror>
                                <span class="fm-unit fm-unit--suf">% / month</span>
                            </div>
                            @error('penalty_rate_monthly')
                                <p class="fm-error" id="err-penalty_rate_monthly" role="alert"><x-icon name="circle-alert" size="16" />{{ $message }}</p>
                            @enderror
                        </div>
                        <div class="fm-field fm-span fm-w-unit">
                            <label for="interest_type" class="fm-label">Interest type</label>
                            <select name="interest_type" id="interest_type" x-model="interest_type" class="fm-control"
                                    @error('interest_type') aria-invalid="true" aria-describedby="err-interest_type" @enderror>
                                <option value="flat">Flat (Simple)</option>
                                <option value="daily">Daily</option>
                                <option value="compound">Compound</option>
                            </select>
                            @error('interest_type')
                                <p class="fm-error" id="err-interest_type" role="alert"><x-icon name="circle-alert" size="16" />{{ $message }}</p>
                            @enderror
                        </div>
                        <div class="fm-field fm-w-sm">
                            <label for="tenure_months" class="fm-label">Tenure <x-req /></label>
                            <div class="fm-affix">
                                <input type="number" inputmode="numeric" name="tenure_months" id="tenure_months" required aria-required="true"
                                       x-model.number="tenure_months"
                                       value="{{ old('tenure_months', $defaults['tenure_months'] ?? 6) }}"
                                       placeholder="6" class="fm-control" min="1" step="1" @focus="$event.target.select()"
                                       @error('tenure_months') aria-invalid="true" aria-describedby="err-tenure_months" @enderror>
                                <span class="fm-unit fm-unit--suf">months</span>
                            </div>
                            @error('tenure_months')
                                <p class="fm-error" id="err-tenure_months" role="alert"><x-icon name="circle-alert" size="16" />{{ $message }}</p>
                            @enderror
                        </div>
                        @if($settings->advance_interest_enabled)
                        <div class="fm-field fm-span fm-w-lg" x-show="advance_on" x-cloak>
                            <label for="advance_interest_months" class="fm-label">Months taken now</label>
                            {{-- Off posts a single 0 (a paid-afterwards loan); on posts the chosen months and the next installment falls due each month after. --}}
                            <input type="hidden" name="advance_interest_months" value="0" :disabled="advance_on">
                            <select name="advance_interest_months" id="advance_interest_months" x-model.number="advance_months_choice" :disabled="!advance_on" class="fm-control"
                                    @error('advance_interest_months') aria-invalid="true" aria-describedby="err-advance_interest_months" @enderror>
                                @foreach([1 => 'First month now', 2 => 'First 2 months now', 3 => 'First 3 months now'] as $m => $label)
                                    <option value="{{ $m }}">{{ $label }}</option>
                                @endforeach
                            </select>
                            @error('advance_interest_months')
                                <p class="fm-error" id="err-advance_interest_months" role="alert"><x-icon name="circle-alert" size="16" />{{ $message }}</p>
                            @enderror
                        </div>
                        @endif
                        <div class="fm-field fm-span fm-w-lg">
                            <label for="gold_rate_on_date" class="fm-label">Gold rate today (24K)</label>
                            <div class="fm-affix">
                                <span class="fm-unit fm-unit--pre">{{ $sym }}</span>
                                <input type="number" inputmode="decimal" step="0.01" name="gold_rate_on_date" id="gold_rate_on_date"
                                       x-model.number="goldRateOnDate" @input="applyGoldRate()"
                                       value="{{ old('gold_rate_on_date') }}"
                                       placeholder="Reference rate" class="fm-control" @focus="$event.target.select()"
                                       @error('gold_rate_on_date') aria-invalid="true" aria-describedby="err-gold_rate_on_date" @enderror>
                                <span class="fm-unit fm-unit--suf">/ g</span>
                            </div>
                            @error('gold_rate_on_date')
                                <p class="fm-error" id="err-gold_rate_on_date" role="alert"><x-icon name="circle-alert" size="16" />{{ $message }}</p>
                            @enderror
                        </div>
                        {{-- the server requires the silver reference rate when any silver item is valued by metal weight --}}
                        <div class="fm-field fm-span fm-w-lg" x-cloak x-show="items.some(i => i.metal_type === 'silver' && i.value_mode !== 'appraised')">
                            <label for="silver_rate_on_date" class="fm-label">Silver rate today (pure, per gram)</label>
                            <div class="fm-affix">
                                <span class="fm-unit fm-unit--pre">{{ $sym }}</span>
                                <input type="number" inputmode="decimal" step="0.01" name="silver_rate_on_date" id="silver_rate_on_date"
                                       x-model.number="silverRateOnDate" @input="applySilverRate()"
                                       value="{{ old('silver_rate_on_date') }}"
                                       placeholder="Reference rate" class="fm-control" @focus="$event.target.select()"
                                       @error('silver_rate_on_date') aria-invalid="true" aria-describedby="err-silver_rate_on_date" @enderror>
                                <span class="fm-unit fm-unit--suf">/ g</span>
                            </div>
                            @error('silver_rate_on_date')
                                <p class="fm-error" id="err-silver_rate_on_date" role="alert"><x-icon name="circle-alert" size="16" />{{ $message }}</p>
                            @enderror
                        </div>
                    </div>

                </div>
            </section>

            {{-- 4 KYC & notes --}}
            <section class="fm-card" id="fm-step-kyc" aria-labelledby="fm-h-kyc">
                <header class="fm-card-head">
                    <div>
                        <h2 class="fm-title" id="fm-h-kyc">KYC &amp; notes</h2>
                        <p class="fm-desc">PAN and Aadhaar card come from the borrower's saved profile. Add the ID proof and PAN card photos here.</p>
                    </div>
                </header>
                <div class="fm-card-body">
                    <input type="hidden" name="pan" x-model="loanPan">
                    <input type="hidden" name="aadhaar" x-model="loanAadhaar">
                    <dl class="fm-facts">
                        <div><dt>PAN</dt><dd x-text="loanPan ? loanPan : (selectedCustomer ? 'Not added' : 'Choose a borrower first')"></dd></div>
                        <div><dt>Aadhaar card</dt><dd x-text="loanAadhaar ? loanAadhaar : (selectedCustomer ? 'Not added' : 'Choose a borrower first')"></dd></div>
                    </dl>
                    @error('pan')
                        <p class="fm-error" role="alert"><x-icon name="circle-alert" size="16" />{{ $message }}</p>
                    @enderror
                    @error('aadhaar')
                        <p class="fm-error" role="alert"><x-icon name="circle-alert" size="16" />{{ $message }}</p>
                    @enderror
                    {{-- The borrower's ID proof and PAN card, saved to the borrower: upload a file or take a live photo. --}}
                    <div class="fm-row fm-slots">
                        <template x-for="d in docDefs" :key="d.key">
                            <div class="fm-field fm-span fm-slot">
                                <span class="fm-label" x-text="d.label"></span>
                                <div class="fm-photo-row">
                                    <button type="button" class="fm-thumb-btn" x-show="docs[d.key].url" x-cloak @click="viewPhoto(docs[d.key].url, d.label)" :aria-label="'View ' + d.label + ' full size'" title="View full size">
                                        <img class="fm-photo-thumb" :src="docs[d.key].url" alt="">
                                    </button>
                                    <span class="fm-doc-chip" x-show="docs[d.key].pdf" x-cloak><x-icon name="file-text" size="18" /><span x-text="docs[d.key].name"></span></span>
                                    <button type="button" class="btn btn-secondary fm-photo-act" @click="document.getElementById('doc-pick-' + d.key).click()" :title="'Upload ' + d.label" :aria-label="'Upload ' + d.label">
                                        <x-icon name="upload" size="18" />
                                    </button>
                                    <button type="button" class="btn btn-secondary fm-photo-act" @click="openCamera({ kind: 'doc', key: d.key })" :title="'Take a photo of ' + d.label" :aria-label="'Take a photo of ' + d.label + ' with the camera'">
                                        <x-icon name="camera" size="18" />
                                    </button>
                                    <button type="button" class="btn btn-secondary fm-photo-act" x-show="docs[d.key].url" x-cloak @click="viewPhoto(docs[d.key].url, d.label)" :aria-label="'View ' + d.label + ' full size'" title="View full size">
                                        <x-icon name="eye" size="18" />
                                    </button>
                                    <button type="button" class="btn btn-secondary fm-photo-act" x-show="docs[d.key].file" x-cloak @click="clearDoc(d.key)" :aria-label="'Remove ' + d.label" title="Remove">
                                        <x-icon name="trash-2" size="18" />
                                    </button>
                                </div>
                                <input type="file" hidden :id="'doc-pick-' + d.key" accept="image/jpeg,image/png,application/pdf" @change="pickDoc(d.key, $event)">
                                <p class="fm-hint" role="status" x-show="docs[d.key].busy" x-cloak>Preparing photo…</p>
                                <p class="fm-error" role="alert" x-show="docs[d.key].error" x-cloak><x-icon name="circle-alert" size="16" /><span x-text="docs[d.key].error"></span></p>
                                {{-- The file that is posted: filled from the slot at submit. --}}
                                <input type="file" class="fm-sr" tabindex="-1" aria-hidden="true" :id="'doc-submit-' + d.key" :name="d.key">
                            </div>
                        </template>
                    </div>
                    <p class="fm-note" x-show="selectedCustomer && selectedCustomer.hasIdProof" x-cloak>This borrower already has an ID proof saved. Add one here only if it has changed.</p>
                    <p class="fm-note">JPG, PNG or PDF, up to 8 MB each. Saved to the borrower's profile.</p>
                    @error('id_proof_front')<p class="fm-error" role="alert"><x-icon name="circle-alert" size="16" />{{ $message }}</p>@enderror
                    @error('id_proof_back')<p class="fm-error" role="alert"><x-icon name="circle-alert" size="16" />{{ $message }}</p>@enderror
                    @error('pan_card')<p class="fm-error" role="alert"><x-icon name="circle-alert" size="16" />{{ $message }}</p>@enderror
                    <div class="fm-field">
                        <label for="notes" class="fm-label">Notes</label>
                        <textarea name="notes" id="notes" rows="3" placeholder="Anything else to remember about this loan" class="fm-control">{{ old('notes') }}</textarea>
                    </div>
                </div>
            </section>

            </div>
            <aside class="fm-aside" aria-labelledby="fm-h-summary">
                <div class="fm-aside-card">
                    <h2 class="fm-aside-title" id="fm-h-summary">Loan summary</h2>
                    <p class="fm-note" role="status" x-show="previewState !== 'ready'" x-text="previewState === 'failed' ? 'Live amounts are unavailable. Retry the lending check before creating this loan.' : 'Updating amounts…'"></p>
                    <button type="button" class="btn btn-secondary" x-show="previewState === 'failed'" x-cloak @click="schedulePreview()">Retry lending check</button>
                    <dl class="fm-sum" aria-live="polite" :aria-busy="previewState === 'loading'">
                        <div><dt>Total market value</dt><dd class="dh-money" x-text="'{{ $sym }}' + money(totalMarketValue)"></dd></div>
                        <div><dt>Total loan value (from items)</dt><dd class="dh-money" x-text="'{{ $sym }}' + money(totalLoanValue)"></dd></div>
                        <div class="fm-sum-main"><dt>Principal amount</dt><dd class="dh-money" x-text="'{{ $sym }}' + money((principal_amount || 0))"></dd></div>
                        <div><dt>Monthly interest (approx.)</dt><dd class="dh-money" x-text="'{{ $sym }}' + money(monthlyInterest)"></dd></div>
                        <div>
                            <dt>Processing fee</dt>
                            <dd class="dh-money" x-text="'{{ $sym }}' + money(processingFee)"></dd>
                        </div>
                        @if($settings->advance_interest_enabled)
                        <div x-show="advanceInterest > 0" x-cloak>
                            <dt>Interest taken now</dt>
                            <dd class="dh-money" x-text="'{{ $sym }}' + money(advanceInterest)"></dd>
                        </div>
                        <div class="fm-sum-main" x-show="advanceInterest > 0" x-cloak>
                            <dt>Cash to hand over</dt>
                            <dd class="dh-money" x-text="'{{ $sym }}' + money(preview.cashToHandOver)"></dd>
                        </div>
                        <div x-show="advanceInterest > 0" x-cloak>
                            <dt>Next installment due</dt>
                            <dd x-text="nextInstallmentLabel"></dd>
                        </div>
                        @endif
                    </dl>
                    <p class="fm-limit is-problem" role="status" x-cloak x-show="!submitting && previewState !== 'loading' && !limitReady" x-text="principalHint || 'Choose a borrower, add at least one item and enter a principal within the limit.'"></p>
                    <div class="fm-aside-acts">
                        <a href="{{ route('dhiran.loans') }}" class="btn btn-secondary">Cancel</a>
                        <button type="submit" class="btn btn-primary" :disabled="submitting || (previewState !== 'loading' && !limitReady)" :aria-busy="submitting.toString()">
                            <x-icon name="save" size="16" /> <span x-text="submitting ? 'Creating…' : (queuedForm ? 'Checking…' : 'Create loan')">Create loan</span>
                        </button>
                    </div>
                </div>
            </aside>
            </div>

            {{-- Always in reach: the three figures that matter and the way to finish. --}}
            <div class="fm-bar" role="region" aria-label="Loan totals and create">
                <dl class="fm-bar-figs">
                    <div><dt>Principal</dt><dd class="dh-money" x-text="'{{ $sym }}' + money((principal_amount || 0))"></dd></div>
                    <div><dt>Max loan</dt><dd class="dh-money" x-text="'{{ $sym }}' + money(maxPrincipal)"></dd></div>
                    <div><dt>Items total</dt><dd class="dh-money" x-text="'{{ $sym }}' + money(totalMarketValue)"></dd></div>
                </dl>
                <p class="fm-limit is-problem" role="status" x-cloak x-show="!submitting && previewState !== 'loading' && !limitReady" x-text="principalHint || 'Choose a borrower, add at least one item and enter a principal within the limit.'"></p>
                <div class="fm-bar-acts">
                    <a href="{{ route('dhiran.loans') }}" class="btn btn-secondary">Cancel</a>
                    <button type="submit" class="btn btn-primary" :disabled="submitting || (previewState !== 'loading' && !limitReady)" :aria-busy="submitting.toString()">
                        <x-icon name="save" size="16" /> <span x-text="submitting ? 'Creating…' : (queuedForm ? 'Checking…' : 'Create loan')">Create loan</span>
                    </button>
                </div>
            </div>
        </form>

        {{-- Live camera for an item photo. Esc or Close stops the camera; the shot becomes the item's photo straight away. --}}
        <dialog class="fm-dialog fm-cam" x-ref="camDialog" aria-labelledby="fm-cam-title" @cancel.prevent="closeCamera()" @click.self="closeCamera()">
            <div class="fm-dialog-card">
                <div class="fm-dialog-head">
                    <div>
                        <h2 id="fm-cam-title" x-text="camTitle">Take photo</h2>
                        <p>Hold it in view, then take the photo.</p>
                    </div>
                    <button type="button" class="btn btn-secondary fm-dialog-x" @click="closeCamera()" title="Close"><x-icon name="x" size="18" /><span class="fm-sr">Close</span></button>
                </div>
                <div class="fm-dialog-body">
                    <p class="fm-alert fm-alert--inline" role="alert" x-show="camError" x-cloak><x-icon name="circle-alert" size="20" /><span x-text="camError"></span></p>
                    <video class="fm-cam-video" x-ref="camVideo" playsinline muted autoplay aria-label="Live camera preview"></video>
                </div>
                <div class="fm-dialog-foot">
                    <button type="button" class="btn btn-secondary" x-show="camCanSwitch" x-cloak @click="switchCamera()"><x-icon name="switch-camera" size="16" /> Switch camera</button>
                    <button type="button" class="btn btn-secondary" @click="closeCamera()">Cancel</button>
                    <button type="button" class="btn btn-primary" @click="captureItemPhoto()"><x-icon name="camera" size="16" /> Take photo</button>
                </div>
            </div>
        </dialog>

        {{-- Full-size view of any photo on this form (item, ID proof, PAN card, borrower). Click outside, Esc or Close to leave. --}}
        <dialog class="fm-view" x-ref="photoView" aria-label="Photo, full size" @cancel.prevent="closePhotoView()" @click="closePhotoView()">
            <figure class="fm-view-card" @click.stop>
                <button type="button" class="btn btn-secondary fm-view-x" @click="closePhotoView()" title="Close"><x-icon name="x" size="18" /><span class="fm-sr">Close</span></button>
                <img :src="viewUrl" :alt="viewTitle">
                <figcaption x-text="viewTitle"></figcaption>
            </figure>
        </dialog>

        {{-- Add new borrower: a full-height sheet on phones, a centred dialog from 768px. The native dialog gives the focus trap, Esc and the scrim. --}}
        <dialog class="fm-dialog" x-ref="nbDialog" aria-labelledby="fm-nb-title"
                x-effect="newBorrowerOpen ? ($refs.nbDialog.open || $refs.nbDialog.showModal()) : ($refs.nbDialog.open && $refs.nbDialog.close())"
                @cancel.prevent="closeNewBorrower()"
                @click.self="closeNewBorrower()"
                @keydown.enter="if (!$event.target.closest('textarea, button')) { $event.preventDefault(); saveBorrower(); }">
            <div class="fm-dialog-card">
                <div class="fm-dialog-head">
                    <div>
                        <h2 id="fm-nb-title">Add new borrower</h2>
                        <p>Saved to your borrowers and chosen for this loan.</p>
                    </div>
                    <button type="button" class="btn btn-secondary fm-dialog-x" @click="closeNewBorrower()" :disabled="nbSaving" title="Close">
                        <x-icon name="x" size="18" /><span class="fm-sr">Close</span>
                    </button>
                </div>
                <div class="fm-dialog-body">
                    <p class="fm-alert fm-alert--inline" role="alert" x-show="nbError" x-cloak><x-icon name="circle-alert" size="20" /><span x-text="nbError"></span></p>
                    @can('dhiran.create')
                        <x-customer-photo mode="form" />
                    @endcan
                    <div class="fm-row">
                        <div class="fm-field fm-w-lg">
                            <label class="fm-label" for="nb-first_name">First name <x-req /></label>
                            <input type="text" id="nb-first_name" class="fm-control" x-model="nb.first_name" aria-required="true" autocomplete="off" maxlength="255" :aria-invalid="nbField === 'first_name' ? 'true' : null" autofocus>
                        </div>
                        <div class="fm-field fm-w-lg">
                            <label class="fm-label" for="nb-last_name">Last name</label>
                            <input type="text" id="nb-last_name" class="fm-control" x-model="nb.last_name" autocomplete="off" maxlength="255">
                        </div>
                        <div class="fm-field fm-w-md">
                            <label class="fm-label" for="nb-mobile">Mobile number <x-req /></label>
                            <input type="tel" id="nb-mobile" class="fm-control" inputmode="numeric" placeholder="10 digits" maxlength="10" autocomplete="off" aria-required="true" x-model="nb.mobile" :aria-invalid="nbField === 'mobile' ? 'true' : null">
                        </div>
                        <div class="fm-field fm-w-md">
                            <label class="fm-label" for="nb-pan">PAN</label>
                            <input type="text" id="nb-pan" class="fm-control" placeholder="ABCDE1234F" maxlength="10" autocomplete="off" autocapitalize="characters" spellcheck="false" x-model="nb.pan" @input="nb.pan = nb.pan.toUpperCase()">
                        </div>
                        <div class="fm-field fm-w-lg">
                            <label class="fm-label" for="nb-id_number">Aadhaar card</label>
                            <input type="text" id="nb-id_number" class="fm-control" inputmode="numeric" autocomplete="off" placeholder="12 digits, e.g. 1234 5678 9012" x-model="nb.id_number">
                        </div>
                        <div class="fm-field fm-w-xs">
                            <label class="fm-label" for="nb-state_code">GST state code</label>
                            <input type="text" id="nb-state_code" class="fm-control" maxlength="5" autocomplete="off" inputmode="numeric" placeholder="e.g. 27" x-model="nb.state_code">
                        </div>
                        <div class="fm-field fm-span">
                            <label class="fm-label" for="nb-address">Address</label>
                            <textarea id="nb-address" class="fm-control" rows="3" autocomplete="off" x-model="nb.address"></textarea>
                        </div>
                    </div>
                </div>
                <div class="fm-dialog-foot">
                    <button type="button" class="btn btn-secondary" @click="closeNewBorrower()" :disabled="nbSaving">Cancel</button>
                    <button type="button" class="btn btn-primary" @click="saveBorrower()" :disabled="nbSaving" :aria-busy="nbSaving.toString()">
                        <span x-text="nbSaving ? 'Saving…' : 'Save borrower'">Save borrower</span>
                    </button>
                </div>
            </div>
        </dialog>
    </div>

    @push('scripts')
    <script>
        (() => {
        const registerDhiranCreateForm = () => {
            Alpine.data('dhiranCreateForm', () => ({
                // The borrower is one value, selectedCustomer; the posted id is read from it, so the form can never
                // send an id for a borrower the screen does not show (owner 2026-11-12, state-machine audit).
                preselected: {{ Illuminate\Support\Js::from($preselected ?? null) }},
                get customer_id() {
                    return this.selectedCustomer ? this.selectedCustomer.id : '';
                },
                customerDisplayName: '',
                customerDropdownOpen: false,
                customerSearch: '',
                // Matches for what was typed, fetched from the server (8 at most): the page never carries the borrower book.
                results: [],
                searchState: 'idle', // idle | loading | done | failed
                selectedCustomer: null,
                // Add Borrower dialog: one state, 'closed' -> 'open' -> 'saving' -> 'closed' (saved) or 'open' (refused).
                nbState: 'closed',
                borrowerNote: '',
                // ID proof and PAN card: each slot holds its file (chosen or taken with the camera) until the form is sent.
                docDefs: [{ key: 'id_proof_front', label: 'ID proof, front' }, { key: 'id_proof_back', label: 'ID proof, back' }, { key: 'pan_card', label: 'PAN card' }],
                docs: {
                    id_proof_front: { file: null, url: '', name: '', pdf: false, error: '', busy: false },
                    id_proof_back: { file: null, url: '', name: '', pdf: false, error: '', busy: false },
                    pan_card: { file: null, url: '', name: '', pdf: false, error: '', busy: false },
                },
                pickDoc(key, ev) {
                    const f = ev.target.files && ev.target.files[0];
                    ev.target.value = '';
                    this.setDoc(key, f);
                },
                setDoc(key, f) {
                    const d = this.docs[key];
                    if (!f || !d) return Promise.resolve();
                    const pdf = f.type === 'application/pdf';
                    if (!pdf && !/^image\/(jpeg|png)$/.test(f.type)) { d.error = 'Choose a JPG, PNG or PDF file.'; return Promise.resolve(); }
                    if (f.size > (pdf ? 8 : 40) * 1024 * 1024) { d.error = 'That file is over 8 MB. Choose a smaller one.'; return Promise.resolve(); }
                    d.busy = !pdf; d.error = '';
                    const ready = pdf ? Promise.resolve(f) : window.loadPhotoTools().then((t) => t.resizeImage(f, { maxBytes: 8 * 1024 * 1024 }), () => f);
                    return ready.then((g) => {
                        d.busy = false;
                        if (g.size > 8 * 1024 * 1024) { d.error = 'That file is over 8 MB. Choose a smaller one.'; return; }
                        if (d.url) URL.revokeObjectURL(d.url);
                        d.file = g; d.name = g.name; d.pdf = pdf; d.url = pdf ? '' : URL.createObjectURL(g); d.error = '';
                    });
                },
                clearDoc(key) {
                    const d = this.docs[key];
                    if (d.url) URL.revokeObjectURL(d.url);
                    d.file = null; d.url = ''; d.name = ''; d.pdf = false; d.error = '';
                },
                // One full-size viewer for every photo on the form.
                viewUrl: '', viewTitle: '',
                viewPhoto(url, title) {
                    if (!url) return;
                    this.viewUrl = url; this.viewTitle = title || '';
                    this.$refs.photoView.showModal();
                },
                closePhotoView() {
                    if (this.$refs.photoView?.open) this.$refs.photoView.close();
                },
                get borrowerInitials() {
                    const n = (this.selectedCustomer && this.selectedCustomer.name ? this.selectedCustomer.name : '').trim().split(/\s+/).filter(Boolean);
                    return ((n[0] || '')[0] || '') + ((n[1] || '')[0] || '') || 'CU';
                },
                nbError: '',
                nbField: '',
                submitting: false,
                itemErrors: {{ Illuminate\Support\Js::from((object) array_map(fn ($m) => implode(' ', array_unique($m)), $itemErrors)) }},
                get newBorrowerOpen() {
                    return this.nbState !== 'closed';
                },
                get nbSaving() {
                    return this.nbState === 'saving';
                },
                nb: { first_name: '', last_name: '', mobile: '', pan: '', id_number: '', state_code: '', address: '' },
                loanPan: {{ Illuminate\Support\Js::from(old('pan', '')) }},
                loanAadhaar: {{ Illuminate\Support\Js::from(old('aadhaar', '')) }},
                goldRateOnDate: {{ old('gold_rate_on_date', 0) }},
                lastGoldRate: {{ old('previous_gold_rate', old('gold_rate_on_date', 0)) }},
                applyGoldRatePending: {{ old('apply_gold_rate') ? 'true' : 'false' }},
                silverRateOnDate: {{ old('silver_rate_on_date') ? old('silver_rate_on_date') : "''" }},
                lastSilverRate: {{ old('silver_rate_on_date', 0) ?: 0 }},
                principal_amount: {{ old('principal_amount', 0) }},
                interest_rate_monthly: {{ old('interest_rate_monthly', $defaults['interest_rate_monthly'] ?? 1.5) }},
                interest_type: '{{ old('interest_type', $defaults['interest_type'] ?? 'flat') }}',
                // Per loan: the header switch (starts on when the shop allows it, as before) and the months chosen. Off means paid afterwards.
                advance_on: {{ $settings->advance_interest_enabled && (old('advance_interest_months') === null || (int) old('advance_interest_months') > 0) ? 'true' : 'false' }},
                advance_months_choice: {{ max(1, min(3, (int) (old('advance_interest_months') ?: $settings->advance_interest_default_months))) }},
                get advanceMonths() { return this.advance_on ? (Number(this.advance_months_choice) || 0) : 0; },
                tenure_months: {{ old('tenure_months', $defaults['tenure_months'] ?? 6) }},
                penalty_rate_monthly: {{ old('penalty_rate_monthly', $defaults['penalty_rate_monthly'] ?? 2) }},
                preview: {},
                previewState: 'loading',
                previewRequest: null,
                previewKey: '', // what the last lending check was asked about
                queuedForm: null, // Create was clicked while that check was still running
                newItemDefaults: {{ Illuminate\Support\Js::from([
                    'description' => '', 'metal_type' => 'gold', 'value_mode' => 'metal', 'gross_weight' => 0,
                    'stone_weight' => 0, 'purity' => 22, 'purityPick' => '22', 'huid' => '',
                    'rate_per_gram_at_pledge' => 0, 'net_metal_weight' => 0, 'fine_weight' => 0,
                    'market_value' => 0, 'preview_market_value' => 0, 'loan_value' => 0,
                    'photoError' => '', 'photoPending' => 0,
                ]) }},
                // What PHP will accept in one save: past either, files (or the whole form) are lost without a trace.
                maxFiles: {{ (int) ini_get('max_file_uploads') }},
                maxPostBytes: {{ ini_parse_quantity((string) ini_get('post_max_size')) }},
                metalDefaults: {{ Illuminate\Support\Js::from([
                    'gold' => ['purity' => 22, 'purityPick' => '22'],
                    'silver' => ['purity' => 925, 'purityPick' => '925'],
                    'other' => ['purity' => '', 'purityPick' => '', 'value_mode' => 'appraised'],
                ]) }},

                // Standard purities per metal with the server's own multiplier (MetalRegistry::purityPresetTable).
                purityTable: {{ Illuminate\Support\Js::from(\App\Services\MetalRegistry::purityPresetTable()) }},

                // After a refused save, the items come back as typed (init() recalculates their values).
                items: {{ Illuminate\Support\Js::from(collect(old('items') ?: [[]])->values()->map(fn ($i) => [
                    'description' => (string) ($i['description'] ?? ''),
                    'metal_type' => (string) ($i['metal_type'] ?? 'gold'),
                    'value_mode' => (string) ($i['value_mode'] ?? 'metal'),
                    'gross_weight' => (float) ($i['gross_weight'] ?? 0),
                    'stone_weight' => (float) ($i['stone_weight'] ?? 0),
                    'purity' => ($i['purity'] ?? '') === '' ? ($i ? '' : 22) : (float) $i['purity'], 'purityPick' => '', // the pick is worked out in init()
                    'rate_per_gram_at_pledge' => (float) ($i['rate_per_gram_at_pledge'] ?? 0),
                    'huid' => (string) ($i['huid'] ?? ''),
                    'net_metal_weight' => 0, 'fine_weight' => 0,
                    'market_value' => (float) ($i['market_value'] ?? 0), 'loan_value' => 0,
                    'photos' => [], 'photoError' => '', 'photoPending' => 0, // chosen photos cannot be refilled after a refusal: choose again
                ])) }},

                get totalMarketValue() { return this.preview.totalMarketValue ?? 0; },
                get totalLoanValue() { return this.preview.totalLoanValue ?? 0; },
                get maxPrincipal() { return this.preview.maxPrincipal ?? 0; },
                get principalProblem() { return this.previewState === 'ready' && (this.preview.principalProblem ?? false); },
                get limitReady() { return this.previewState === 'ready' && this.preview.itemsDone === true && this.preview.principalProblem === false && this.preview.overLimit === false; },
                get principalHint() { return this.previewState === 'ready' ? (this.preview.principalHint || '') : (this.previewState === 'failed' ? 'Live limit unavailable. Retry the lending check before creating this loan.' : 'Updating lending limit…'); },
                get monthlyInterest() { return this.preview.monthlyInterest ?? 0; },
                get advanceDays() { return this.preview.advanceDays ?? 0; },
                get advanceInterest() { return this.preview.advanceInterest ?? 0; },
                get nextInstallmentLabel() { return this.previewState === 'ready' ? (this.preview.nextInstallmentLabel || '') : '—'; },
                get processingFee() { return this.preview.processingFee ?? 0; },
                get itemsDone() { return this.previewState === 'ready' && (this.preview.itemsDone ?? false); },
                get termsDone() { return this.previewState === 'ready' && (this.preview.termsDone ?? false); },
                get customerDone() { return !!this.selectedCustomer; },
                schedulePreview() {
                    if (!this.previewRequest) return;
                    // Leaving a field fires `change` just before the click on Create lands. Nothing new to check means
                    // no new check, so Create is not disabled under the pointer.
                    const key = JSON.stringify(this.previewPayload());
                    if (key === this.previewKey && this.previewState !== 'failed') return;
                    this.previewKey = key;
                    this.queuedForm = null; // amounts changed after the click: ask for a new click
                    this.previewRequest.schedule();
                },
                previewPayload() {
                    return {
                        principal_amount: this.principal_amount,
                        interest_rate_monthly: this.interest_rate_monthly,
                        tenure_months: this.tenure_months,
                        advance_interest_months: this.advanceMonths,
                        apply_gold_rate: this.applyGoldRatePending, gold_rate_on_date: this.goldRateOnDate, previous_gold_rate: this.lastGoldRate,
                        items: this.items.map(item => ({
                            description: item.description, metal_type: item.metal_type, value_mode: item.value_mode,
                            gross_weight: item.gross_weight, stone_weight: item.stone_weight, purity: item.purity,
                            purityPick: item.purityPick, rate_per_gram_at_pledge: item.rate_per_gram_at_pledge,
                            market_value: item.market_value,
                        })),
                    };
                },
                destroy() { this.previewRequest?.destroy(); this.borrowerSearch?.cancel(); },
                // Rupees as the rest of the app shows them (₹44,000.00); Number() also covers a value typed as text.
                money(v) {
                    if (this.previewState !== 'ready') return '—';
                    return (Number(v) || 0).toLocaleString('en-IN', { minimumFractionDigits: 2, maximumFractionDigits: 2 });
                },

                init() {
                    this.items.forEach(it => { it.purityPick = this.purityPickFor(it); });
                    this.previewRequest = window.createServerPreview({
                        url: '{{ route('dhiran.preview') }}',
                        payload: () => this.previewPayload(),
                        onState: state => {
                            this.previewState = state;
                            const form = this.queuedForm;
                            if (state === 'loading' || !form) return;
                            this.queuedForm = null;
                            this.$nextTick(() => form.requestSubmit()); // runs every guard in prepareSubmit again
                        },
                        onResult: result => {
                            this.preview = result;
                            result.items.forEach((values, index) => {
                                const item = this.items[index];
                                item.net_metal_weight = values.net_metal_weight;
                                item.fine_weight = values.fine_weight;
                                item.preview_market_value = values.market_value;
                                item.loan_value = values.loan_value;
                                item.purity_note = values.purity_note;
                                item.stone_too_heavy = values.stone_too_heavy;
                                item.rate_per_gram_at_pledge = values.rate_per_gram_at_pledge;
                            });
                            if (result.goldRateApplied) { this.lastGoldRate = result.goldRate; this.applyGoldRatePending = false; }
                            this.previewKey = JSON.stringify(this.previewPayload()); // the answer itself fills in rates
                        },
                    });
                    this.schedulePreview();
                    // If a borrower was preselected (?customer_id= from the borrower
                    // profile/list), show their name in the picker on load.
                    if (this.preselected) this.selectCustomer(this.preselected, true);
                },

                // 300 ms after typing stops, 2+ characters, the request still in flight is cancelled, repeated names come from the session cache.
                borrowerSearch: null,
                searchBorrowers() {
                    this.borrowerSearch ??= window.createLiveSearch({
                        url: (q) => '{{ route('dhiran.borrowers.search') }}?q=' + encodeURIComponent(q),
                        onPending: () => { this.searchState = 'loading'; },
                        onIdle: () => { this.results = []; this.searchState = 'idle'; }, // suggestions only after typing
                        onResult: (q, rows) => { this.results = rows; this.searchState = 'done'; },
                        onError: () => { this.results = []; this.searchState = 'failed'; },
                    });
                    this.borrowerSearch.query(this.customerSearch);
                },

                handleCustomerSearchInput() {
                    this.customerDropdownOpen = this.customerSearch.trim().length > 0;
                    this.searchBorrowers();
                    if (this.selectedCustomer && this.customerSearch.trim() !== (this.selectedCustomer.name || '')) {
                        this.selectedCustomer = null;
                        this.customerDisplayName = '';
                        this.loanPan = '';
                        this.loanAadhaar = '';
                    }
                },

                openNewBorrower() {
                    this.customerDropdownOpen = false;
                    this.nbError = '';
                    this.nbField = '';
                    this.nbState = 'open';
                },

                // The dialog is reused for the next borrower: clear the photo the last one chose.
                resetBorrowerPhoto() {
                    const root = this.$refs.nbDialog.querySelector('[data-customer-photo]');
                    if (!root) return;
                    const file = root.querySelector('[data-photo-form-file]');
                    if (file) file.value = '';
                    root.querySelectorAll('[data-photo-image]').forEach(img => { img.hidden = true; img.removeAttribute('src'); });
                    root.querySelectorAll('[data-photo-initials]').forEach(el => { el.hidden = false; });
                    root.querySelectorAll('[data-photo-action="change"], [data-photo-action="remove"]').forEach(b => { b.hidden = true; });
                    const status = root.querySelector('[data-photo-status]');
                    if (status) status.textContent = '';
                },

                closeNewBorrower() {
                    if (this.nbState === 'open') this.nbState = 'closed'; // never mid-save: the answer would land unseen
                },

                async selectCustomer(customer, keepExistingKyc = false) {
                    customer.photoUrl = customer.photo_url || customer.photoUrl || '';
                    this.selectedCustomer = customer;
                    this.customerDisplayName = customer.name + (customer.mobile ? ' (' + customer.mobile + ')' : '');
                    this.customerSearch = customer.name || '';
                    this.customerDropdownOpen = false;
                    this.results = []; this.borrowerSearch?.cancel(); // drop any search still in flight
                    if (!keepExistingKyc) { this.loanPan = ''; this.loanAadhaar = ''; } // never keep the previous borrower's KYC
                    // PAN / ID are not in the page: fetch this one borrower's, then prefill as before.
                    try {
                        const res = await fetch('{{ url('/dhiran/borrowers') }}/' + encodeURIComponent(customer.id) + '/kyc', { headers: { 'Accept': 'application/json' } });
                        if (!res.ok) return;
                        const kyc = await res.json();
                        if (!this.selectedCustomer || this.selectedCustomer.id !== customer.id) return; // picked someone else meanwhile
                        this.selectedCustomer.pan = kyc.pan || '';
                        this.selectedCustomer.id_number = kyc.id_number || '';
                        this.selectedCustomer.hasIdProof = !!kyc.has_id_proof;
                        this.selectedCustomer.loan_aadhaar = kyc.loan_aadhaar || '';
                    } catch (e) { return; }
                    if (!keepExistingKyc || !this.loanPan) this.loanPan = this.selectedCustomer.pan;
                    if (!keepExistingKyc || !this.loanAadhaar) this.loanAadhaar = this.selectedCustomer.loan_aadhaar || '';
                },

                // Names the field a refusal is about, puts the cursor there and says so (aria-invalid).
                nbRefuse(message, field) {
                    this.nbError = message;
                    this.nbField = field;
                    const el = document.getElementById('nb-' + field);
                    if (el) el.focus();
                },

                async saveBorrower() {
                    this.nbError = '';
                    this.nbField = '';
                    if (this.nbState !== 'open') return; // one save at a time
                    this.nbState = 'saving';
                    try {
                        // multipart, so the optional photo (held by the photo component in the dialog) goes with the borrower
                        const fd = new FormData();
                        Object.entries(this.nb).forEach(([k, v]) => fd.append(k, v ?? ''));
                        const photo = this.$refs.nbDialog.querySelector('[data-photo-form-file]')?.files?.[0];
                        if (photo) fd.append('customer_photo', photo);
                        const res = await fetch('{{ route('dhiran.customers.store') }}', {
                            method: 'POST',
                            headers: {
                                'Accept': 'application/json',
                                'X-CSRF-TOKEN': document.querySelector('meta[name="csrf-token"]').content,
                            },
                            body: fd,
                        });
                        const out = await res.json().catch(() => ({}));
                        if (!res.ok || !out.ok) {
                            this.nbError = (out.errors ? Object.values(out.errors)[0][0] : out.message) || 'Could not save borrower.';
                            this.nbField = out.errors ? Object.keys(out.errors)[0] : '';
                            return;
                        }
                        const savedCustomer = {
                            id: out.customer.id,
                            name: out.customer.name,
                            mobile: out.customer.mobile || '',
                            address: out.customer.address || '',
                            pan: out.customer.pan || '',
                            id_number: out.customer.id_number || '',
                            state_code: out.customer.state_code || '',
                            photoUrl: out.customer.photo_url || '',
                        };

                        this.selectCustomer(savedCustomer);
                        this.borrowerNote = out.warning ? out.warning : out.photo_error ? 'Borrower saved, but the photo was not: ' + out.photo_error + ' Add it from the borrower profile.' : '';
                        this.nbState = 'closed';
                        this.nb = { first_name: '', last_name: '', mobile: '', pan: '', id_number: '', state_code: '', address: '' };
                        this.resetBorrowerPhoto();
                    } catch (e) {
                        this.nbError = 'Network error. Please try again.';
                    } finally {
                        if (this.nbState === 'saving') this.nbState = 'open'; // refused: back to the form, error shown
                    }
                },

                addItem() {
                    this.items.push({ ...this.newItemDefaults, photos: [], rate_per_gram_at_pledge: this.goldRateOnDate || 0 });
                    this.schedulePreview();
                },

                // An item's photos are held on the item itself (not in a file input), so they follow the item when others are removed.
                pickItemPhoto(index, ev) {
                    const files = Array.from(ev.target.files || []);
                    ev.target.value = '';
                    const item = this.items[index];
                    if (!item) return;
                    const room = 3 - item.photos.length - item.photoPending;
                    item.photoError = '';
                    files.slice(0, room).forEach(f => this.setItemPhoto(index, f));
                    if (files.length > room) item.photoError = 'Only 3 photos per item. The extra ones were left out.';
                },
                setItemPhoto(index, f) {
                    const item = this.items[index];
                    if (!f || !item || item.photos.length + item.photoPending >= 3) return;
                    if (!/^image\/(jpeg|png)$/.test(f.type)) { item.photoError = 'Choose a JPG or PNG photo.'; return; }
                    if (f.size > 40 * 1024 * 1024) { item.photoError = 'That photo is over 8 MB. Choose a smaller one.'; return; }
                    item.photoPending++;
                    // shrink to about 1600 px in the browser first, like the phone app (the server re-encodes anyway)
                    window.loadPhotoTools().then((t) => t.resizeImage(f, { maxSide: 1600, maxBytes: 8 * 1024 * 1024 }), () => f).then((g) => {
                        if (!this.items.includes(item)) return;
                        if (g.size > 8 * 1024 * 1024) { item.photoError = 'That photo is over 8 MB. Choose a smaller one.'; return; }
                        item.photos.push({ file: g, url: URL.createObjectURL(g) });
                    }).finally(() => item.photoPending--);
                },
                removeItemPhoto(index, n) {
                    const item = this.items[index];
                    const [shot] = item.photos.splice(n, 1);
                    if (shot) URL.revokeObjectURL(shot.url);
                    item.photoError = '';
                },
                // Live camera for an item photo: one shared dialog, the same camera helper as the borrower photo.
                camTarget: null, camTitle: 'Take photo', camError: '', camCanSwitch: false, cam: null,
                async openCamera(target) {
                    this.camTarget = target; this.camError = '';
                    this.camTitle = target.kind === 'item' ? 'Photo of item ' + (target.index + 1) : (this.docDefs.find(d => d.key === target.key) || {}).label || 'Take photo';
                    const dialog = this.$refs.camDialog;
                    if (!dialog.open) dialog.showModal();
                    try {
                        await window.loadPhotoTools(); // the camera code loads on first use
                        this.cam = this.cam || new window.PhotoCamera(this.$refs.camVideo);
                        await this.cam.start();
                        this.camCanSwitch = await this.cam.canSwitch();
                    } catch (e) {
                        this.camError = window.cameraError ? window.cameraError(e) : 'The camera could not start. Check your connection and try again.';
                    }
                },
                async switchCamera() {
                    try {
                        if (await this.cam.switchFacing() === 'unavailable') this.camError = 'The other camera is unavailable, so this one stays on.';
                    } catch (e) { this.camError = window.cameraError(e); }
                },
                captureItemPhoto() {
                    const v = this.$refs.camVideo;
                    if (!v.videoWidth || !v.videoHeight) { this.camError = 'Wait for the camera preview, then take the photo.'; return; }
                    const canvas = document.createElement('canvas');
                    canvas.width = v.videoWidth; canvas.height = v.videoHeight;
                    canvas.getContext('2d').drawImage(v, 0, 0);
                    canvas.toBlob(blob => {
                        if (!blob) { this.camError = 'Capture failed. Try again, or use Add photo.'; return; }
                        const shot = new File([blob], 'camera-photo.jpg', { type: 'image/jpeg' });
                        if (this.camTarget.kind === 'item') this.setItemPhoto(this.camTarget.index, shot); else this.setDoc(this.camTarget.key, shot);
                        this.closeCamera();
                    }, 'image/jpeg', 0.92);
                },
                closeCamera() {
                    this.cam?.stop();
                    if (this.$refs.camDialog?.open) this.$refs.camDialog.close();
                    this.camTarget = null; this.camError = '';
                },

                focusItem(index) {
                    document.getElementById('it-desc-' + index)?.focus();
                },

                itemErr(index) {
                    return this.itemErrors[index] || '';
                },

                // Purity choices are server-provided. All weights, values and purity hints come from the preview endpoint.
                purityOptions(metal) {
                    return this.purityTable[metal] || [];
                },
                purityPickFor(item) {
                    if (item.metal_type === 'other') return '';
                    return this.purityOptions(item.metal_type).some(o => o.value === Number(item.purity)) ? String(Number(item.purity)) : 'other';
                },
                purityNote(item) { return this.previewState === 'ready' ? (item.purity_note || '') : ''; },
                stoneTooHeavy(item) { return this.previewState === 'ready' && item.stone_too_heavy; },

                pickPurity(index, value) {
                    const item = this.items[index];
                    item.purityPick = value;
                    item.purity = value === 'other' ? '' : Number(value);
                    if (value === 'other') this.$nextTick(() => document.getElementById('it-purity-custom-' + index)?.focus());
                    this.recalcItem(index);
                },

                // A new metal gets a valid default purity (gold 22K, silver 925), never the old metal's value.
                onMetalChange(index) {
                    const item = this.items[index];
                    Object.assign(item, this.metalDefaults[item.metal_type]);
                    this.recalcItem(index);
                },

                removeItem(index) {
                    if (this.items.length > 1) {
                        this.items[index].photos.forEach(shot => URL.revokeObjectURL(shot.url));
                        this.items.splice(index, 1);
                        this.schedulePreview();
                    }
                },

                // A removed item is not asked about: it goes at once and a toast offers Undo for a few seconds (nothing is posted either way,
                // the form is still open). Its photo previews are released only when the Undo window ends.
                confirmRemove(index) {
                    if (this.items.length <= 1) return;
                    const item = this.items[index];
                    const typed = (item.description || '').trim() || item.gross_weight > 0 || item.market_value > 0 || item.photos.length || item.photoPending;
                    if (!typed || !window.toast?.show) { this.removeItem(index); return; }
                    this.items.splice(index, 1);
                    this.schedulePreview();
                    window.toast.show({
                        message: 'Item ' + (index + 1) + (item.description ? ' (' + item.description.trim() + ')' : '') + ' removed',
                        undo: () => { this.items.splice(Math.min(index, this.items.length), 0, item); this.schedulePreview(); },
                        commit: () => item.photos.forEach(shot => URL.revokeObjectURL(shot.url)),
                    });
                },

                // "Gold rate today" fills each gold item's rate that is empty or still the previous rate; a rate typed per item is kept.
                applyGoldRate() {
                    this.applyGoldRatePending = true;
                    this.schedulePreview();
                },

                // "Silver rate today" does the same for silver items: one rate per metal, filled into every silver item that has none or still shows the previous one.
                applySilverRate() {
                    const rate = Number(this.silverRateOnDate) || 0;
                    this.items.forEach(item => {
                        if (item.metal_type !== 'silver' || item.value_mode === 'appraised') return;
                        const own = Number(item.rate_per_gram_at_pledge) || 0;
                        if (!own || own === this.lastSilverRate) item.rate_per_gram_at_pledge = rate;
                    });
                    this.lastSilverRate = rate;
                    this.schedulePreview();
                },

                recalcItem() { this.schedulePreview(); },

                prepareSubmit(e) {
                    if (this.submitting) { e.preventDefault(); return; } // one tap = one loan; the key below also guards it server-side
                    if (this.previewState === 'loading') { e.preventDefault(); this.queuedForm = e.target; return; }
                    if (!this.limitReady) {
                        e.preventDefault();
                        window.showToast?.(this.principalHint);
                        const principal = document.getElementById('principal_amount');
                        principal?.focus();
                        principal?.scrollIntoView({ block: 'center', behavior: 'smooth' });
                        return;
                    }
                    // a photo still being shrunk would be left out: wait for it (one tap = one loan, so the person taps again)
                    if (this.items.some(i => i.photoPending) || Object.values(this.docs).some(d => d.busy)) { e.preventDefault(); window.showToast?.('A photo is still being prepared. Try again in a moment.'); return; }
                    // each item's own photos go into the file input named for its position, so the server pairs them right
                    this.docDefs.forEach(d => {
                        const el = document.getElementById('doc-submit-' + d.key);
                        if (!el) return;
                        const dt = new DataTransfer();
                        if (this.docs[d.key].file) dt.items.add(this.docs[d.key].file);
                        el.files = dt.files;
                    });
                    this.items.forEach((it, i) => {
                        const el = document.getElementById('it-photo-submit-' + i);
                        if (!el) return;
                        const dt = new DataTransfer();
                        it.photos.forEach(shot => dt.items.add(shot.file));
                        el.files = dt.files;
                    });
                    const files = Array.from(e.target.querySelectorAll('input[type=file][name]')).flatMap(el => Array.from(el.files || []));
                    const bytes = files.reduce((sum, f) => sum + f.size, 0);
                    if (files.length > this.maxFiles || (this.maxPostBytes && bytes > this.maxPostBytes - 256 * 1024)) {
                        e.preventDefault();
                        window.showToast?.('Too many photos to save at once (' + files.length + ' files, ' + (bytes / 1048576).toFixed(1) + ' MB). Remove some here and add them on the loan page after saving.');
                        return;
                    }
                    this.submitting = true;
                }
            }));
        };
        // A Turbo visit runs this script again but alpine:init fired on an earlier page: register now, so the form
        // gets this render's values (not none, nor a previous page's). The IIFE keeps the const re-runnable.
        window.Alpine ? registerDhiranCreateForm() : document.addEventListener('alpine:init', registerDhiranCreateForm);
        })();
    </script>
    @endpush
</x-dhiran-layout>
