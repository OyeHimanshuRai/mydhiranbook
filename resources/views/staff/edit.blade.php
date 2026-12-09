<x-dhiran-layout title="Edit staff" settings>
    <x-dhiran.page-header :title="'Edit Staff: '.($staff->name)" :subtitle="'Member since '.($staff->created_at->format('d M Y'))">
        <x-slot:actions>
            <x-dhiran.btn-collapse icon="arrow-left" label="Back to Staff" :href="route('staff.index')" />
        </x-slot:actions>
    </x-dhiran.page-header>

    <div class="content-inner">
        <x-settings.live />
        <div class="st-page">@include('staff._form')</div>
    </div>
</x-dhiran-layout>
