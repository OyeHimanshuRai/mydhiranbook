<x-dhiran-layout title="Add Staff Member" settings>
    <x-dhiran.page-header title="Add Staff Member" subtitle="Create a new employee account">
        <x-slot:actions>
            <x-dhiran.btn-collapse icon="arrow-left" label="Back to Staff" :href="route('staff.index')" />
        </x-slot:actions>
    </x-dhiran.page-header>

    <div class="content-inner">
        @php
            $staffLimit = $shop->staffLimit();
            $staffCount = $shop->currentStaffCount();
        @endphp
        <x-settings.live />
        <div class="st-page">
            <p class="st-notice">
                <x-icon name="info" size="20" />
                <span>Staff accounts: <strong>{{ $staffCount }}{{ $staffLimit !== -1 ? ' of ' . $staffLimit : '' }}</strong> used.
                    @if($staffLimit !== -1){{ $staffLimit - $staffCount }} slot(s) remaining after this one.@else Unlimited.@endif</span>
            </p>
            @include('staff._form')
        </div>
    </div>
</x-dhiran-layout>
