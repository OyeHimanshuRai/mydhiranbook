<style>
@include('dhiran._print-tokens')
    @page { size: A4; margin: 14mm; }
    * { box-sizing: border-box; }
    body.rc-body { margin: 0; background: var(--pt-backdrop); color: var(--pt-ink); font: 13px/1.45 "Helvetica Neue", Arial, sans-serif; }
    .rc-bar { max-width: 190mm; margin: 12px auto 0; padding: 0 8px; display: flex; gap: 8px; justify-content: flex-end; }
    .rc-btn { border: 1px solid var(--pt-ink); background: var(--pt-ink); color: var(--pt-paper); padding: 7px 14px; border-radius: 4px; font: inherit; font-weight: 600; cursor: pointer; text-decoration: none; display: inline-flex; align-items: center; gap: 6px; }
    .rc-btn.rc-btn-light { background: var(--pt-paper); color: var(--pt-ink); }
    .receipt-container { max-width: 190mm; margin: 12px auto 24px; padding: 14mm 12mm; background: var(--pt-paper); border: 1px solid var(--pt-edge); }
    .rc-head { text-align: center; padding-bottom: 10px; border-bottom: 2px solid var(--pt-ink); margin-bottom: 14px; }
    .receipt-shop-name { font-size: 20px; font-weight: 700; letter-spacing: .02em; }
    .rc-muted { color: var(--pt-muted); font-size: 12px; }
    .rc-title { margin: 8px 0 0; font-size: 13px; font-weight: 700; text-transform: uppercase; letter-spacing: .12em; }
    .rc-sec { margin-bottom: 14px; break-inside: avoid; }
    .rc-sec-title { margin: 0 0 4px; font-size: 11px; font-weight: 700; text-transform: uppercase; letter-spacing: .08em; color: var(--pt-muted); border-bottom: 1px solid var(--pt-rule); padding-bottom: 3px; }
    .rc-rows { margin: 0; }
    .rc-row { display: flex; flex-wrap: wrap; align-items: baseline; justify-content: space-between; gap: 16px; padding: 4px 0; border-bottom: 1px dotted var(--pt-rule-soft); break-inside: avoid; }
    .rc-row dt { color: var(--pt-label); margin: 0; }
    .rc-row dd { margin: 0 0 0 auto; font-weight: 600; text-align: right; }
    .rc-cols { column-count: 2; column-gap: 24px; }
    .rc-row.rc-strong { border-bottom: 1px solid var(--pt-ink); border-top: 1px solid var(--pt-ink); font-size: 14px; }
    .rc-row.rc-strong dt, .rc-row.rc-strong dd { color: var(--pt-ink); font-weight: 700; }
    @media screen { .rc-table-wrap { max-width: 100%; overflow-x: auto; margin-bottom: 14px; } .rc-table-wrap .rc-table { margin-bottom: 0; } }
    .rc-table { width: 100%; border-collapse: collapse; margin-bottom: 14px; }
    .rc-table th, .rc-table td { border: 1px solid var(--pt-grid); padding: 5px 7px; text-align: left; vertical-align: top; }
    .rc-table th { background: var(--pt-wash); font-size: 11px; text-transform: uppercase; letter-spacing: .04em; }
    .rc-table tfoot td { font-weight: 700; background: var(--pt-wash-soft); }
    .rc-table .r { text-align: right; } .rc-table .c { text-align: center; }
    .dh-money { display: inline-block; white-space: nowrap; font-variant-numeric: lining-nums tabular-nums; }
    .rc-item-meta { color: var(--pt-muted); font-size: 11px; display: block; }
    .rc-summary { margin: 0 0 14px auto; width: 100%; min-width: 0; }
    .rc-terms { white-space: pre-line; font-size: 11px; color: var(--pt-text-soft); }
    .rc-sigs { display: flex; gap: 40px; margin-top: 44px; }
    .rc-sig { flex: 1; border-top: 1px solid var(--pt-ink); padding-top: 5px; text-align: center; font-size: 12px; }
    .rc-foot { margin-top: 16px; text-align: center; font-size: 10px; color: var(--pt-faint); }
    .rc-head-with-photo { display: grid; grid-template-columns: minmax(0, 1fr) 24mm; align-items: start; gap: 6mm; break-inside: avoid; }
    .rc-customer-photo { display: block; width: 24mm; height: 30mm; object-fit: contain; border: 1px solid var(--pt-rule); }
    .rc-item-photos { margin-top: 18px; }
    .rc-item-photos > h2 { break-after: avoid; }
    .rc-photo-grid { display: grid; grid-template-columns: repeat(3, minmax(0, 1fr)); gap: 4mm; }
    .rc-item-photo { margin: 0; padding: 2mm; border: 1px solid var(--pt-rule); break-inside: avoid; }
    .rc-item-photo img { display: block; width: 100%; height: 30mm; object-fit: contain; }
    .rc-item-photo figcaption { margin-top: 2mm; font-size: 10px; color: var(--pt-label); overflow-wrap: anywhere; }
    @media print {
        body.rc-body { background: var(--pt-paper); }
        .rc-bar { display: none; }
        .receipt-container { margin: 0; padding: 0; border: 0; max-width: none; }
    }
    @media (max-width: 560px) { .rc-cols { column-count: 1; } .receipt-container { padding: 14px; } .rc-summary { width: 100%; } }
</style>
