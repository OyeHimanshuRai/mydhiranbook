<!DOCTYPE html>
{{-- Phone report export: self-contained (inline styles only, no scripts, links, images or tokens); the app turns this into a PDF. Every value is escaped. --}}
<html lang="en">
<head>
<meta charset="UTF-8">
<meta http-equiv="Content-Security-Policy" content="default-src 'none'; style-src 'unsafe-inline'">
<title>{{ $title }} - {{ $shop }}</title>
<style>
@include('dhiran._print-tokens')
    body { font-family: Arial, Helvetica, sans-serif; font-size: 10px; color: var(--pt-warm-ink); margin: 0; padding: 14px; }
    h1 { font-size: 16px; margin: 0 0 2px; }
    .sub { color: var(--pt-warm-muted); margin: 0 0 10px; }
    .totals { width: 100%; border-collapse: collapse; margin-bottom: 10px; }
    .totals td { border: 1px solid var(--pt-warm-rule); padding: 5px 8px; }
    .totals .k { color: var(--pt-warm-muted); }
    .totals .v { text-align: right; font-weight: 700; }
    table.rows { width: 100%; border-collapse: collapse; }
    table.rows th { background: var(--pt-warm-wash); text-align: left; border: 1px solid var(--pt-warm-rule); padding: 4px 5px; }
    table.rows td { border: 1px solid var(--pt-warm-rule-soft); padding: 3px 5px; vertical-align: top; }
    tr { page-break-inside: avoid; }
    thead { display: table-header-group; }
    .r { text-align: right; }
    .note { color: var(--pt-warm-muted); margin-top: 8px; }
</style>
</head>
<body>
<h1>{{ $title }}</h1>
<p class="sub">{{ $shop }} &middot; {{ $period }} &middot; Printed {{ $when }}</p>

<table class="totals">
    @foreach($totals as $label => $value)
        <tr><td class="k">{{ $label }}</td><td class="v">{{ $value }}</td></tr>
    @endforeach
</table>

<table class="rows">
    <thead><tr>@foreach($cols as $c)<th class="{{ in_array($c, $right, true) ? 'r' : '' }}">{{ $c }}</th>@endforeach</tr></thead>
    <tbody>
    @forelse($table as $row)
        <tr>@foreach($row as $i => $cell)<td class="{{ in_array($cols[$i], $right, true) ? 'r' : '' }}">{{ $cell }}</td>@endforeach</tr>
    @empty
        <tr><td colspan="{{ count($cols) }}">Nothing in this report.</td></tr>
    @endforelse
    </tbody>
</table>
@if($total > $shown)
    <p class="note">Showing the first {{ $shown }} of {{ $total }} rows. The totals above cover all of them. Share as CSV to get every row.</p>
@endif
</body>
</html>
