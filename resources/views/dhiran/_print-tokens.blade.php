{{-- Print-safe colour tokens shared by the printable documents. Raw CSS (no <style> tag): @include it INSIDE a document's own <style> block so the vars resolve in standalone/PDF pages with no app CSS. Values are the exact hexes the documents always used. --}}
:root {
    --pt-black: #000;          /* pure black: tag totals and write-in lines, tag body text */
    --pt-ink: #111;            /* document text, strong rules, buttons */
    --pt-paper: #fff;          /* page / button text on ink */
    --pt-backdrop: #f3f4f6;    /* screen-only backdrop behind the sheet */
    --pt-text-soft: #333;      /* terms text */
    --pt-label: #444;          /* row labels, photo captions */
    --pt-muted: #555;          /* secondary text, section titles */
    --pt-faint: #666;          /* footers, tag cut-line */
    --pt-dot: #777;            /* tag dotted separators */
    --pt-grid: #888;           /* table cell borders */
    --pt-field-edge: #999;     /* text field border */
    --pt-rule: #bbb;           /* section rules, photo frames, form border */
    --pt-rule-soft: #ccc;      /* dotted row separators */
    --pt-edge: #d1d5db;        /* sheet border on screen */
    --pt-wash: #f0f0f0;        /* table header fill */
    --pt-wash-soft: #fafafa;   /* table footer fill */
    --pt-warm-ink: #1c1917;    /* phone report PDF text */
    --pt-warm-muted: #57534e;  /* phone report PDF secondary text */
    --pt-warm-rule: #d6d3d1;   /* phone report PDF table borders */
    --pt-warm-rule-soft: #e7e5e4; /* phone report PDF row borders */
    --pt-warm-wash: #f5f5f4;   /* phone report PDF header fill */
}
