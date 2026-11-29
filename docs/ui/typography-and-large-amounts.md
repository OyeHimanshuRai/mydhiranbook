# Typography and large amounts

Approved direction, 29 November 2026: comfortable working screens with full rupee amounts. Keep the existing system fonts, colours and workflows.

The shared scale is in `resources/css/ui-fluid.css`: 16px body and fields, 14px desktop table cells and labels, 12px minimum metadata, 20–28px page titles and key figures. Use regular text (400), medium labels and ordinary numeric cells (500), and semibold headings and important balances (600). Phone card values use 16px. Printed documents retain their paper-specific scale.

Amounts remain formatted by PHP, using Indian grouping and two decimals. `.dh-money` keeps the sign, symbol, digits and paise together with tabular lining numerals. It does not calculate, shorten, round or change a value. Financial inputs and server previews retain their existing behaviour.

Balance breakdowns and report totals wrap based on their contents. Detail tables use labelled cards below 1280px of content width, with room for a complete amount in each field. On phones, list and detail records use the same label-left/value-right arrangement, with 2px vertical cell padding rather than a desktop row height. Admin read-only tables follow this pattern; editable and printed tables keep their existing layouts. Currency readouts take two item-field columns. The sticky form summary wraps by the width of its figures. Lists retain their own table scrolling. Receipt item tables scroll within their region on screen, with normal table layout for printing.

## Research informing the direction

- [Zoho Books organisation settings](https://www.zoho.com/in/books/help/settings/organization/organization-profile.html): configurable Indian grouping and decimal places.
- [SAP Fiori wrapping and truncation](https://www.sap.com/design-system/fiori-design-web/v1-145/foundations/writing-and-wording/ux-writing/wrapping-and-truncating-text): preserve numeric values rather than truncating or wrapping digits.
- [IBM Carbon table specifications](https://www.carbondesignsystem.com/building-blocks/core/components/data-table/specifications): clear table roles, regular row text and stronger headings.
- [TallyPrime report settings](https://help.tallysolutions.com/working-with-reports/): optional display scales exist in accounting products; exact full amounts remain the default chosen here.

## Verification

- 440 regression tests passed (4,365 assertions); a final focused run passed 25 tests (590 assertions).
- Production build and whitespace checks passed.
- Browser checks covered 60 template/width combinations at 320, 390, 768, 1024, 1280 and 1920px, with 420 visible amounts and no detected amount or page overflow.
- Synthetic cases included ₹100 crore plus paise, the maximum individual stored amount, zero, one paisa and a negative report total. Loan balances, customer profiles, lists, report totals, payment displays, dialogs, new-loan summaries and receipts were checked.
- The amount tests verify that rendering leaves the stored loan values unchanged. Browser fixtures come from the isolated test database; no shop records were changed.

To regenerate the optional HTML evidence, set `DHIRAN_TYPOGRAPHY_EVIDENCE_DIR` to a local directory when running `DetailPagesTest` through `scripts/test`. Evidence generation is disabled by default.

## Responsive controls and compact records follow-up

The customer photo dialog has one dismissal action: Close before a selection, Discard photo for an unsaved selection, and Keep photo when cancelling removal. Text controls fit their labels; only photo icon controls are square. Dialog footers wrap or stack while preserving touch targets. Settings switch titles use the existing full-width heading strip when their nested label would be clipped.

Verification: the application suite passed 1,537 tests (15,354 assertions). After the compact-table and heading changes, 28 focused tests (206 assertions) and all 34 JavaScript checks passed. Photo preview/discard and removal/keep were exercised in the browser using a synthetic image, without saving customer data. These changes were kept local pending a separately verified production release.

The final responsive pass covered 132 page/state/width combinations (22 screens or states at 320, 390, 560, 768, 1024 and 1280px), including shop, admin, photo and repayment controls. It checked 1,049 visible control instances, with no detected control-text or page-container overflow. Header fixtures run the production title-fitting method; photo behaviour is checked separately with the actual controller. Typical phone loan data rows measured 24–27px instead of the former 48px; telephone links retain a 44px touch target.
