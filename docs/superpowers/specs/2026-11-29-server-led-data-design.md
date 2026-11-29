# Server-led business data

The server owns business calculations, validation, persisted drafts and report ordering. The browser captures input and renders server results. Existing loan creation, interest, payment, renewal, evidence and accounting rules must keep working.

Use authenticated, permission-checked preview endpoints for new loans and renewal interest. Reuse the existing collateral and interest calculations; previews never create loans, accrue interest or write ledger entries. Saving always recomputes from raw input and current shop settings, ignoring browser-supplied calculated values. Preserve existing forms and submit-once handling. Ignore stale preview responses and show network failures explicitly without blocking the normal server-validated save.

Move form drafts to server cache scoped by shop and user, retaining the existing restore/discard experience, expiry and identity-field exclusions. Keep browser state only for unsent user input and presentation (dialogs, focus, cameras, upload preparation and layout). Native browser input constraints remain convenience checks; business validation lives on the server.

Approaches: removing previews would disrupt working screens; duplicating PHP calculations in JavaScript would violate the requested boundary. Server previews using shared calculation methods preserve the workflow and make the server authoritative. Report queries already run server-side; remove the unused browser sorting implementation.

Verification: run the existing suite before changes, add preview-to-save parity tests including rounding, tier thresholds, month ends, tampered calculated fields and shop isolation, then rerun the suite and build assets. Do not overwrite the workspace's existing unrelated changes.
