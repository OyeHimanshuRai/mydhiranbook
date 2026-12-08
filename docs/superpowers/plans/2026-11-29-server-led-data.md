# Server-led Data Implementation Plan

> **For agentic workers:** Use superpowers:executing-plans to implement this plan in this session.

**Goal:** Move business data decisions to Laravel without breaking existing workflows.

**Architecture:** Shared PHP valuation methods serve saving and read-only previews. Blade and JavaScript render server results; drafts use tenant/user-scoped server storage.

**Tech Stack:** Laravel 12, Blade, Alpine, Vite, PHPUnit, Node test runner.

**Spec:** docs/superpowers/specs/2026-11-29-server-led-data-design.md

## Global Constraints

- Preserve business rules, forms, financial records, evidence gates and submit-once handling.
- Preserve existing unrelated workspace edits; work in the current feature checkout.
- No new dependencies; no deployment or automatic commits.

## Review Focus

- Fractional weights and per-item paise rounding must match saved collateral.
- Tier thresholds must produce the same accepted principal limits.
- Advance interest must match across month ends and leap years.
- Preview responses must never overwrite newer user input or chosen photos.
- Drafts and renewal previews must be isolated by shop, user and permissions.

### Task 1: Server financial previews

Files: `app/Services/Dhiran/DhiranCollateral.php`, `app/Services/DhiranService.php`, new `app/Services/Dhiran/LoanPreview.php`, new `app/Http/Controllers/DhiranPreviewController.php`, `routes/dhiran.php`, new `tests/Feature/Dhiran/ServerPreviewTest.php`.

- [x] Add and run failing tests for preview/save parity, tier limits, month ends, invalid payloads and tenant isolation.
- [x] Extract existing collateral valuation without changing its rules; expose the existing interest interval calculation for previews.
- [x] Add read-only create and renewal preview endpoints. Ignore submitted derived fields and use current shop settings.
- [x] Replace browser calculations with debounced preview requests, discard stale responses, preserve photos and normal submission.
- [x] Run focused financial, form and preview tests.

### Task 2: Server drafts and browser boundary

Files: new `app/Http/Controllers/DhiranDraftController.php`, `resources/js/ux/autosave.js`, `resources/js/ux/inline-validate.js`, `resources/js/report-screen.js`, `resources/js/app.js`, `routes/dhiran.php`, new `tests/Feature/Dhiran/ServerDraftTest.php`.

- [x] Add and run failing tests for draft expiry, identity exclusion, successful-save cleanup and shop/user isolation.
- [x] Move draft persistence to authenticated server cache; preserve restore/discard and validation-error recovery.
- [x] Remove business validation duplication and unused browser report sorting; keep native constraints and UI interactions.
- [x] Run draft, browser and form regression tests.

### Task 3: Verification

- [x] Run the full existing PHP/Node suite, compare failures against baseline, and inspect remaining browser business calculations.
- [x] Build committed assets and inspect the scoped diff for accidental changes.
- [x] Record results and any existing failures before reporting completion.

## Execution notes

- Worked in the existing feature checkout to preserve substantial uncommitted work already present. No commits or deployment.
- Baseline: 1,514 tests, five failures. Existing failures were InputBoundaryAuditTest::test_validation_keeps_good_input_and_nested_rows_but_never_passwords_or_bad_array_fields; NewFeaturesBreakTest::test_the_seen_route_is_post_only_guarded_and_touches_only_the_caller; AccessMatrixTest::test_every_get_route_ends_without_loop_or_server_error for guest, admin-pre-mfa and admin-post-mfa.
- Form previews and drafts use a separate rate-limit bucket, so typing does not consume the business write allowance. The limiter also now allows unauthenticated requests to reach the existing authentication gate, resolving the pre-existing null-user error.
- Updated existing source-shape tests for server-owned values and supplied the new form-name fixture to the access matrix. Caller-scoped drafts have no foreign object ID; dedicated isolation tests cover them.
- Browser checks: signed in to the existing local shop and MFA-protected admin; verified loan totals after typing, server draft restore, metal defaults and adding items. Verified the renewal dialog initially renders the server amount. Did not submit a local loan or renewal during browser checks.
- Financial parity tests check actual saved item count as well as each net weight, fine weight, market value, loan value, fee and prepaid interest. Month-end case: 31 Jan 2028 to leap-day 29 Feb 2028.

## Final verification

- Full suite: `bash scripts/test` — 1,525 tests, 15,274 assertions; one pre-existing failure remains: `InputBoundaryAuditTest::test_validation_keeps_good_input_and_nested_rows_but_never_passwords_or_bad_array_fields` (invalid email array remains in old input on its synthetic audit route). No new failures. The other four baseline failures no longer occur after the rate limiter's null-user fix.
- Financial, lifecycle, forms, previews, drafts, shop isolation and browser transport tests pass, including preview-to-save parity and late-response cancellation.
- `npm run build` succeeds. Existing landing model chunk-size warning remains.
- PHP/JavaScript syntax checks and `git diff --check` pass.
- Local server remains running at `http://127.0.0.1:8787`; shop and admin sign-in pages each return HTTP 200. Existing demo shop and admin sessions are open in the preview browser.
