{{-- Table: :columns is [['key' => 'loan', 'label' => 'Loan', 'priority' => 'high|low', 'num' => false], ...]. Slot = <tr>s whose <td>s carry data-label and data-priority
     (use x-ui.cell, or write them out). Phone: cards (label + value rows), tablet: low-priority columns hidden, desktop: full table. Scrolls inside its card, never the page. --}}
@props(['columns', 'caption' => null, 'maxHeight' => null])
<div class="kc-table-wrap"@if($maxHeight) style="max-height: {{ $maxHeight }}" tabindex="0" role="region" aria-label="{{ $caption ?? 'Table' }}"@endif>
    <table {{ $attributes->class('kc-table') }}>
        @if($caption)<caption class="ux-sr">{{ $caption }}</caption>@endif
        <thead><tr>@foreach($columns as $c)<th scope="col" @if(($c['priority'] ?? 'high') === 'low') data-priority="low" @endif @class(['kc-num' => $c['num'] ?? false])>{{ $c['label'] }}</th>@endforeach</tr></thead>
        <tbody>{{ $slot }}</tbody>
    </table>
</div>
