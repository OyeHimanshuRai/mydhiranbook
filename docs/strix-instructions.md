Target: a LOCAL development copy of Dhiran, a multi-tenant pledge-loan SaaS (Laravel 12). All data is synthetic demo data. Stay on http://172.17.0.1:8788 only. Never contact any other host. No denial-of-service, no load testing, no brute force beyond a handful of attempts to confirm rate limits exist.

You may self-register owner accounts at /register using addresses ending in @example.test. Email verification codes cannot be read by you, so most of the shop app (/dhiran/*) will sit behind /verify-email: test what is reachable. The platform admin panel is at /admin (separate session cookie, password plus authenticator code); test only its unauthenticated behaviour.

Focus:
- Authentication: /login, /register, /verify-email, /forgot-password, reset-password; session fixation, CSRF, rate limiting, account enumeration.
- Access control: unauthenticated or unverified access to /dhiran/*, /onboarding/*, /subscription/*, /settings, /admin/*; IDOR on numeric ids (loans, customers, payments, receipts, attachments, staff, roles).
- Payments: the Razorpay webhook endpoint (POST /subscription/payment/webhook) must reject unsigned or forged payloads; payment callback must reject forged signatures.
- Reports: every /dhiran/reports/* page and every CSV export (?export=csv on loans, borrowers, reports) must be unreachable without a signed-in session, the reports permission and the password confirmation.
- Injection and XSS in public and auth pages, open redirects, security headers, information leakage in error pages (non-numeric and very long ids must not 500).

Report only confirmed findings, each with a reproduction request.
