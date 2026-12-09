{{-- The same form adds a customer and edits one ($customer is set only when editing). --}}
<x-dhiran-layout :title="isset($customer) ? 'Edit Customer' : 'Add Customer'">
    @php $editing = isset($customer); @endphp
    @vite('resources/css/dhiran-forms.css')
    <x-dhiran.page-header>
        <div>
            <h1 class="page-title">{{ $editing ? 'Edit Customer' : 'Add Customer' }}</h1>
            <p class="text-sm text-gray-500 mt-1">{{ $editing ? 'Correct this customer\'s details. Loans already made keep the details they were made with.' : 'Save a customer\'s details now; start a loan for them whenever they need one.' }}</p>
        </div>
        <div class="page-actions">
            <x-dhiran.btn-collapse icon="arrow-left" :label="$editing ? 'Back to profile' : 'Back to Customers'" :href="$editing ? route('dhiran.borrowers.show', $customer) : route('dhiran.borrowers.index')" />
        </div>
    </x-dhiran.page-header>

    @php
        // [name, label, type, required, maxlength, extra attributes]
        $fields = [
            ['first_name', 'First name', 'text', true, 255, 'autofocus'],
            ['last_name', 'Last name', 'text', false, 255, ''],
            ['mobile', 'Mobile number', 'tel', true, 10, 'inputmode="numeric" placeholder="10 digits" data-rule="mobile"'],
            ['pan', 'PAN', 'text', false, 10, 'placeholder="ABCDE1234F" autocapitalize="characters" spellcheck="false" style="text-transform:uppercase" data-rule="pan"'],
            ['id_number', 'Aadhaar card', 'text', false, 50, $editing && filled($customer->id_number) ? 'inputmode="numeric" placeholder="Saved' . (\App\Support\AadhaarMask::mask($customer->id_number) ? ' (' . \App\Support\AadhaarMask::mask($customer->id_number) . ')' : '') . '. Leave blank to keep it."' : 'inputmode="numeric" placeholder="12 digits, e.g. 1234 5678 9012"'],
            ['state_code', 'GST state code', 'text', false, 5, 'placeholder="e.g. 27" inputmode="numeric"'],
        ];
    @endphp

    <div class="content-inner">
        <form method="POST" action="{{ $editing ? route('dhiran.borrowers.update', $customer) : route('dhiran.customers.store') }}" enctype="multipart/form-data" id="bc-form" class="fm-page fm-page--narrow" @unless($editing) data-autosave="new-borrower" data-autosave-label="customer" @endunless data-validate
              x-data="{ busy: false }" @submit="busy = !$event.defaultPrevented" @pageshow.window="busy = false" @turbo:submit-end="if (!$event.detail.success) busy = false">
            @csrf
            @if($editing) @method('PUT') @endif
            @if($errors->any())
                <div class="fm-alert" role="alert" tabindex="-1" x-init="$nextTick(() => $el.focus())">
                    <x-icon name="circle-alert" size="20" />
                    <div>
                        <p class="fm-alert-title">The customer was not saved. Please fix:</p>
                        <ul>
                            @foreach($errors->keys() as $k)
                                <li><a href="#{{ in_array($k, ['first_name', 'last_name', 'mobile', 'pan', 'id_number', 'state_code', 'address', 'notes'], true) ? 'bc-' . $k : 'bc-form' }}">{{ $errors->first($k) }}</a></li>
                            @endforeach
                        </ul>
                    </div>
                </div>
            @endif

            <section class="fm-card" aria-labelledby="bc-h">
                <header class="fm-card-head">
                    <div>
                        <h2 class="fm-title" id="bc-h">Customer details</h2>
                        <p class="fm-desc">Name and mobile number are needed.</p>
                    </div>
                </header>
                <div class="fm-card-body">
                    @if(! $editing)
                    @can('dhiran.create')
                        <x-customer-photo mode="form" />
                    @endcan
                    @endif
                    <div class="fm-grid">
                        @foreach($fields as [$f, $label, $type, $req, $max, $extra])
                            <div class="fm-field">
                                <label class="fm-label" for="bc-{{ $f }}">{{ $label }}@if($req) <x-req />@endif</label>
                                <input type="{{ $type }}" id="bc-{{ $f }}" name="{{ $f }}" value="{{ old($f, $editing && $f !== 'id_number' ? $customer->{$f} : null) }}" @if($req) required aria-required="true" @endif maxlength="{{ $max }}" class="fm-control" autocomplete="off" {!! $extra !!}
                                       @error($f) aria-invalid="true" aria-describedby="bc-err-{{ $f }}" @enderror>
                                @error($f)<p class="fm-error" id="bc-err-{{ $f }}" role="alert"><x-icon name="circle-alert" size="16" />{{ $message }}</p>@enderror
                            </div>
                        @endforeach
                        <div class="fm-field fm-wide">
                            <label class="fm-label" for="bc-address">Address</label>
                            <textarea id="bc-address" name="address" rows="3" maxlength="500" class="fm-control" @error('address') aria-invalid="true" aria-describedby="bc-err-address" @enderror>{{ old('address', $editing ? $customer->address : null) }}</textarea>
                            @error('address')<p class="fm-error" id="bc-err-address" role="alert"><x-icon name="circle-alert" size="16" />{{ $message }}</p>@enderror
                        </div>
                        <div class="fm-field fm-wide">
                            <label class="fm-label" for="bc-notes">Notes</label>
                            <textarea id="bc-notes" name="notes" rows="2" maxlength="1000" class="fm-control" @error('notes') aria-invalid="true" aria-describedby="bc-err-notes" @enderror>{{ old('notes', $editing ? $customer->notes : null) }}</textarea>
                            @error('notes')<p class="fm-error" id="bc-err-notes" role="alert"><x-icon name="circle-alert" size="16" />{{ $message }}</p>@enderror
                        </div>
                    </div>
                </div>
            </section>

            <div class="fm-bar" role="region" aria-label="Save this customer">
                <p class="fm-bar-text">{{ $editing ? 'Every change is saved with who made it.' : 'You can start a loan for them right after.' }}</p>
                <div class="fm-bar-acts">
                    <a href="{{ $editing ? route('dhiran.borrowers.show', $customer) : route('dhiran.borrowers.index') }}" class="btn btn-secondary">Cancel</a>
                    <button type="submit" class="btn btn-primary" :disabled="busy" :aria-busy="busy.toString()"><x-icon name="save" size="16" /> <span x-text="busy ? 'Saving…' : '{{ $editing ? 'Save changes' : 'Save customer' }}'">{{ $editing ? 'Save changes' : 'Save customer' }}</span></button>
                </div>
            </div>
        </form>
    </div>
</x-dhiran-layout>
