# Resetting a shop owner login

Open **Platform admin → Shops → the shop → Reset owner password**. Verify the owner’s request, enter and confirm a password of at least 12 characters, enter your own platform admin password, and record the reason. Share the new password securely with the owner. No email is sent by this action.

Only an active, MFA-verified super admin can use this action; ordinary platform support accounts cannot. Failed submissions are limited to five per minute. The action changes only the unique owner login assigned to this shop’s actual owner role. It never accepts a submitted user ID and refuses missing, ambiguous, or foreign-shop owner roles. Staff, permissions, account activation, verification status, subscriptions and financial records remain unchanged.

The password is hashed, remembered access is rotated, previous reset links are deleted, and owner account login caps are cleared. Existing owner sessions are rejected on their next request by the existing password-hash session check. The platform audit records the actor, shop, owner user ID and reason; no password or password hash is included. Passwords are not retained in validation old input. The update and its audit record share a database transaction, so an audit failure rolls back the reset.

The existing self-service email reset remains available. This addition needs no database migration. Tests use only the isolated test database; no live customer password is reset during verification.

## Verification

Thirteen dedicated regression cases cover the correct owner (with an older staff account), old and new email/mobile passwords, old recovery-link replay, remembered access, active sessions, owner/foreign-shop isolation, unchanged permissions and staff, missing/ambiguous owner roles, super-admin restrictions, MFA, admin-password confirmation, throttling, CSRF, blocked accounts, malformed input, secret retention and transactional audit failure. The existing admin audit and router-derived access matrix also include the new route.

An end-to-end browser run used a synthetic shop in the verified isolated test database: wrong admin credentials were refused with empty password fields on return; a valid reset ended the existing owner session, rejected the previous password, accepted the new password by mobile number, and wrote the expected audit entry. The synthetic staff password remained unchanged. The form passed six responsive widths from 320 to 1280px without detected control or page overflow.

Final checks: 1,550 application tests (15,538 assertions), a focused 104-test security run (888 assertions), 34 JavaScript checks, and six form-width checks passed. PHP syntax and changed-source whitespace checks passed. No new dependency, asset build, or database migration is required.
