# MyDhiranBook app: store listing (draft)

Used for Google Play Console and App Store Connect. Everything here is a draft for the owner to review. Placeholders in `<angle brackets>` need real values.

## Basics

| Field | Value |
| --- | --- |
| App name | MyDhiranBook (max 30 characters on both stores) |
| Android package / iOS bundle id | `shop.mydhiranbook.app` |
| Category | Primary: Finance. Alternative if rejected: Business (Play) / Business (App Store) |
| Languages | English; Hindi (the app has a language switch) |
| Pricing | Free to download. The shop pays for its subscription on the website, not in the app (see "Payments" below) |
| Support email | `<support email>` (use the value of `BUSINESS_EMAIL` in the live `.env`) |
| Support URL | `https://mydhiranbook.shop` |
| Privacy policy URL | `https://mydhiranbook.shop/<privacy-path>` (publish `PRIVACY_POLICY.md` as a public page first; both stores require a live URL) |
| Marketing URL | `https://mydhiranbook.shop` |

## Short description (Play, max 80 characters)

Run your gold loan (dhiran) shop from your phone: loans, interest, customers, reports.

## Subtitle (App Store, max 30 characters)

Gold loan book for your shop

## Long description (max 4000 characters)

MyDhiranBook is the phone companion of the MyDhiranBook dhiran (gold and silver pledge loan) software for jewellers and moneylenders.

Sign in with the same login you use on the website and keep your whole loan book in your pocket.

What you can do
- See every loan, its pledged items, interest due and what the customer owes today
- Record interest payments, part-repayments of principal and instalments, and pre-close a loan with a clear preview first
- Create a new loan with item details and photos taken with the camera
- Add and edit customers, with photo and ID proof photos
- Print or share pledge receipts, interest receipts and closing documents as PDF
- Add earlier (old) loans to your book
- Read reports and the daily notices: loans due, overdue, nearing forfeiture
- Get a daily summary notification (you can turn it off in the phone settings)
- Lock the app with your fingerprint or face, and end any signed-in phone from the Account screen

Built for a shop
- Your data stays on your shop's MyDhiranBook account on our servers, separate from every other shop
- Works with staff logins: each person only sees and does what the owner allows
- Money actions are submitted once, so a double tap never records a payment twice
- Recent loans and customers stay readable when you are offline; payments need a connection

You need an active MyDhiranBook shop account to sign in. Create it on mydhiranbook.shop.

## Keywords (App Store, max 100 characters, comma separated, no spaces after commas)

dhiran,gold loan,pledge,jeweller,pawn,interest,ledger,loan book,girvi,moneylender

Play has no keyword field: the words above should appear naturally in the long description (they do).

## Screenshots checklist

Phone, portrait. Play: 2 to 8 images, 16:9 to 9:16, min 320 px, max 3840 px. App Store: 6.9-inch (1320x2868) is required; 6.5-inch (1284x2778) if you do not supply 6.9. No iPad shots (app is phone only: `supportsTablet: false`). Use a demo shop with made-up names; never real customer data, real PAN/ID numbers or real phone numbers.

- [ ] Sign-in screen
- [ ] Home / loans list with a few loans
- [ ] Loan detail (balance, interest due, items)
- [ ] Pay interest with the preview
- [ ] New loan: item photos / camera evidence step
- [ ] Customer profile
- [ ] Documents: pledge receipt PDF
- [ ] Reports
- [ ] Notices
- [ ] Optional: Play feature graphic 1024x500, Play hi-res icon 512x512 (from `assets/icon.png`)

## Content rating notes

- Play (IARC questionnaire): no violence, sexual content, profanity, drugs, gambling or user-generated content shared with other users. The app handles real money records ("financial features": it records loans and payments; it does not move money, hold a wallet or pay anyone). Expect an "Everyone"/PEGI 3 style result. Answer "no" to user-to-user communication and location sharing.
- App Store age rating: all "None". Do not tick "Unrestricted web access" or gambling.
- Target audience: adults (shop owners and staff), not designed for children. Do not enrol in Families/Designed for Kids.

## Review notes for the store reviewers

- The app needs a shop account. Provide a **demo shop login** created for review (email + password), with sample data only. Create it on the live site before submitting and put it in the "App access" (Play) / "Sign-in required" (App Store) fields. Never use a real shop.
- Permissions used: camera (photograph pledged items and ID proof), photos (choose a picture instead), biometrics (app lock), notifications (daily summary). No location, contacts, microphone or background tracking.
- Account deletion: Account screen, "Delete account" (asks for the password). Play also requires a web link for account deletion: `<URL or support email instructions>`.

## Payments

The app sells nothing and has no in-app purchases. The shop's own subscription is handled on the website. Apple may ask about this (guideline 3.1.3): answer that the app is a companion to an existing business account purchased outside the app, with no purchase UI or pricing in the app. If the app shows subscription state, keep it informational (no price, no pay button, no link to pay).

## Version / release notes (first release)

First release: loans, payments, customers, documents, reports and notices on your phone.
