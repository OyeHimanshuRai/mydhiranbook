{{-- Avatar for a borrower held in Alpine (a search result or the picked one): initials, with the photo over them when there is one. --}}
@props(['of'])
<span class="customer-avatar customer-avatar--sm" aria-hidden="true">
    <span x-text="{{ $of }}.name.split(' ').filter(Boolean).slice(0, 2).map(w => w.charAt(0)).join('').toUpperCase()"></span>
    <template x-if="{{ $of }}.photo_url"><img :src="{{ $of }}.photo_url" alt="" decoding="async" x-on:error="$el.remove()"></template>
</span>
