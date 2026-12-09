{{-- Search bar: an input at control size md, so it is exactly as tall as the buttons beside it. Live-search ready (same behaviour as x-dhiran.search,
     which now renders this markup): typing pauses 300 ms, then the results frame refreshes. Clear button has a 44px hit area. --}}
@props(['value' => '', 'placeholder' => 'Search', 'label' => 'Search', 'name' => 'search'])
<div {{ $attributes->class('kc-search') }} data-dhiran-search
     x-data="{
         q: @js((string) $value),
         go() {
             const form = this.$el.closest('form');
             if (!form) return;
             if (!document.getElementById('dh-results') || !window.Turbo) return form.requestSubmit();
             const url = new URL(form.action, location.href);
             for (const [key, val] of new FormData(form)) if (val !== '' && key !== 'page') url.searchParams.append(key, val);
             const perPage = new URL(location.href).searchParams.get('per_page');
             if (perPage) url.searchParams.set('per_page', perPage);
             window.Turbo.visit(url.toString(), { frame: 'dh-results', action: 'replace' });
         },
     }">
    <x-icon name="search" size="20" />
    <input type="search" name="{{ $name }}" x-model="q" value="{{ $value }}" placeholder="{{ $placeholder }}" aria-label="{{ $label }}"
           autocomplete="off" enterkeyhint="search" @input.debounce.300ms="(q.trim().length !== 1) && go()" @keydown.enter.prevent="go()">
    <button type="button" class="kc-search-clear" x-show="q" x-cloak @click="q = ''; $nextTick(() => { go(); $el.parentElement.querySelector('input').focus() })" aria-label="Clear search">
        <x-icon name="x" size="16" />
    </button>
</div>
