---
version: 1
slug: "resources-views-site-home-blade-php"
primary_target: "resources/views/site/home.blade.php"
related_targets: ["resources/css/landing.css","resources/js/landing.js","resources/js/landing-laptop.js","resources/js/landing-laptop-materials.js"]
---

# Home — public landing page

Mode: Persuade. Indian pledge-shop owners should understand the loan book and register their shop. Existing registration, pricing, contact and legal routes remain. No live records, invented testimonials, prices or proof claims.

## Direction contract

THESIS: Open the book. The actual Dhiran interface emerges as a laptop opens with the visitor's scroll; the product, not a generic photograph, leads.

OWN-WORLD: Preserve MyDhiranBook's oxblood, white paper, blue-black ink and serif wordmark. Use large centered system-font headings and broad burgundy sections, following the supplied 101GenAI composition. No new global design system, external fonts, yellow accents or copied reference artwork.

STORY: Recognize the pledge-book problem, see Dhiran itself, understand valuation / repayments / printing, then register. Existing one-year manual shop approval terms remain accurate.

FIRST VIEWPORT: Light navigation, centered two-line title and concise subtitle, registration and pricing actions. A closed Tevy silver laptop sits below; its hinged screen opens into an active synthetic Dhiran loan with a realistic fictional borrower portrait while the title recedes. No extra access note, scroll-text button or device caption. Use full-detail materials and a matte display bezel: no bright reflection over the screen.

FORM: User-specified references, 101gen.ai for section rhythm and getuni.co for hero motion; no direction roll needed. User chose the recommended Tevy model to replace handmade geometry. Code-led, using its supplied hinge and full-detail LOD0 with 2048px textures. Model, decoder and synthetic screen stay local. Reduced-motion, no-JavaScript and unavailable-3D visitors see a matching static open laptop with all copy available.

FINISH: unreviewed and undocumented is unfinished; this build ends with the finish review, the verdict, DESIGN.md, and every shipping raster carrying its provenance

## Implementation handoff — 2026-11-29

The shipped home extension uses the existing cloth, paper and text tokens, system-font headings and serif wordmark. Its marketing scale is local: desktop hero 42–76px/500, section headings 34–58px/500, 48px actions and broad section spacing. These values and the scrolling public page are surface decisions, not replacements for the app's recorded type ramp, density or shell.

The hero loads the approved local Tevy model (`/models/landing/tevy-laptop.glb`) and synthetic screen (`/images/landing/dhiran-active-loan.jpg`). The screen is a real local capture of active demo loan DH-20, for fictional borrower Ramesh Soni, using a built-in imagegen portrait documented in `output/landing-demo/portrait-prompt.md`. Its separate guarded fixture uses the ordinary photo, evidence and activation services; previous receipt fixture39 is unchanged. No live records are copied. The renderer rotates the supplied hinge from closed to −110° on scroll. Copy becomes inert only when hidden. Materials, matte bezel, unlit screenshot and local decoder remain as previously reviewed.

The matching active-loan poster (`/images/landing/dhiran-active-laptop.jpg`) is present in the initial HTML. Earlier screenshot/poster files remain unchanged. No JavaScript, reduced motion, a failed model load or lost WebGL context leaves the static image and copy available in normal flow. The visible access note, scroll-text button and device caption were removed as requested; the `#laptop-open` bookmark and scroll animation remain. Synthetic-data disclosure remains in image alt text and asset provenance. Workflow tabs, FAQs, registration, pricing and commercial terms are unchanged.

`DESIGN.md` and `.impeccable/design.json` are preserved. Their incumbent palette and font identity still govern this extension; existing sidecar inconsistencies in paper, component radii, shadow and link guidance are outside this surface's scope and are not new house rules. Independent finish review owns the visual verdict; this note records source behavior, not a fresh browser or test run.

Finish verification: independent reviewer returned `ship` again on 2026-11-29 after the active-loan/portrait and copy cleanup. Fifteen focused PHP/Node tests pass (11 PHP /126 assertions and4 Node), plus local build and browser checks at390,1022 and1280px. Updated fallback was checked with reduced motion and no JavaScript; blocked-model fallback passed in the prior renderer round, and renderer logic is unchanged. Open screenshots omit the sticky header in the browser compositor; its visible bounds were checked separately. Physical-phone performance and production deployment were not tested or performed.
