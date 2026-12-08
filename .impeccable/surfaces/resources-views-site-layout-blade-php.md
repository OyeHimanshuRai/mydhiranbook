---
version: 1
slug: "resources-views-site-layout-blade-php"
primary_target: "resources/views/site/layout.blade.php"
related_targets: ["resources/views/site/_header.blade.php","resources/views/site/_footer.blade.php","resources/views/site/pricing.blade.php","resources/views/site/contact.blade.php","resources/views/site/terms.blade.php","resources/views/site/privacy.blade.php","resources/views/auth/base.blade.php","resources/css/public-pages.css"]
---

# Public pages and shared navigation

Modes: Persuade (home, pricing, contact); Operate (account forms); Read (legal). Extend the approved home, preserving existing factual copy, access terms, real configured business details, account validation and routes. Local-only changes; no ERP, deployment, credentials or production data.

## Direction contract

THESIS: One continuous MyDhiranBook experience from the opening laptop to an approved shop. Navigation gives every page an unmistakable place and a direct next step.

OWN-WORLD: Existing oxblood, cool paper, blue-black ink, serif wordmark and large system-font headings. White floating rectangular navigation with fine rules, restrained active states, no glass, gold, external fonts or new dependencies.

STORY: See the product at Home, understand the one-year approval term at Pricing, reach configured support at Contact, then create or reopen the owner account. Terms and Privacy stay readable and unchanged.

FIRST VIEWPORT: A compact floating white bar joins wordmark, Home / How it works / Pricing / Contact and account actions. On phones a labelled menu expands into generous links with Escape and keyboard access. Pricing pairs an editorial heading with the existing access term; Contact pairs its heading with the support address. Auth pairs an oxblood product panel and synthetic active-loan screenshot with the existing labelled form. Every footer groups product, account and legal links.

FORM: Code-led extension of the user-approved home world and existing page contents, not a new identity or composition tournament. Home laptop, lower sections and application/admin interfaces stay intact. No seed run: specified extension. Existing synthetic screenshots reused as actual copies with provenance.

FINISH: unreviewed and undocumented is unfinished; this build ends with the finish review, the verdict, DESIGN.md, and every shipping raster carrying its provenance

## Implementation handoff — 2026-11-29

This is a local extension of the approved Home surface across Pricing, Contact, account entry/recovery and legal pages. It introduces no new brand or global design system. `site._header` and the public variant of `site._footer` now serve Home and those routes; styles are scoped to `.site-public` and `.site-public-auth`. The compact app/onboarding footer remains a separate variant. The existing Home hero, laptop renderer and fallback contract remain in the Home brief.

Palette and font identity inherit `khata-tokens.css`, corroborated by `DESIGN.md`: oxblood cloth, cool paper, white panels, graphite and blue-black ink; system-ui with Noto Sans/Segoe UI/Roboto/Devanagari fallbacks, Georgia/Times serif for the existing public `mydhiranbook.` wordmark. The approved marketing expression uses spacious 500-weight headings, oxblood account actions and panels, 48px form/actions, normal document scrolling and a full footer. These are public-surface decisions, not changes to the app's density, ink-action rule or fixed shell.

The white rectangular navigation uses a 1200px maximum container, 44px targets, text plus underline for the current page and visible keyboard focus. At 940px and below a labelled Menu reveals page links and account actions; Escape closes it and restores focus, and links/outside clicks close it. With JavaScript unavailable the links remain visible. Shared header height is 88px desktop / 84px compact, including Home's laptop scene and workflow anchor offset. Footer groups Explore, Your account and The details, with existing route destinations and Back to top.

Pricing retains the incumbent one-year manual approval, no online payment and requested renewal terms. Contact retains configured email rendering and its missing-value placeholder. Terms/Privacy templates and account form templates, validation, actions, password rules and state wiring are preserved; their shared layout supplies the new presentation. Auth reuses the local active synthetic loan image; its product image is hidden on narrow screens in favour of the compact text panel. No business details, testimonials or live records are invented.

`DESIGN.md` and `.impeccable/design.json` are preserved byte-for-byte. Their existing paper/component/shadow/link inconsistencies and PRODUCT.md's older paid-plan description are recorded, not repaired, in `.runtime/public-pages-documentation.md`. The final independent finish review records `ship` after the metadata-only provenance correction; earlier visual evidence remains applicable because decoded image pixels are unchanged. Asset origin records disclose unknown original creation sources and retain original backups. Verification results are supplied by the implementation/review evidence, not independently rerun by this documentation pass.
