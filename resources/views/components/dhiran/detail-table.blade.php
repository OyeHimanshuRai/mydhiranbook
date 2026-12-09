{{-- The table inside a detail card (loan and customer detail): ledger rhythm and the phone card layout come from .dd-table (dhiran-detail.css).
     kind="rec" for records (loans, items), "pay" for payments. Cells carry data-label (card label) and data-cell="title" (card heading). --}}
@props(['kind' => 'rec'])
<table {{ $attributes->class(['dd-table', 'dd-t-'.$kind]) }}>{{ $slot }}</table>
