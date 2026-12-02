# MyDhiranBook app: privacy policy

DRAFT for the owner and a lawyer to review before publishing. Replace the placeholders in `<angle brackets>`.

Last updated: `<date>`

This policy explains what the MyDhiranBook phone app ("the app") collects and why. The app is used by shops (jewellers and moneylenders) and their staff to keep a gold-loan (dhiran) book. It is run by `<business legal name>` ("we"), `<address>`.

## Two roles

- **The shop** that you work for decides which customers and loans it records. For that shop data, the shop is in charge of it and we store and process it for the shop.
- **We** are in charge of your own sign-in account and the technical data needed to run and secure the app.

## What we collect

| Data | Why | Where it comes from |
| --- | --- | --- |
| Your account: name, email address and/or mobile number, role in the shop, password (stored only as a one-way hash) | Sign you in and decide what you may do | You / your shop owner |
| Shop loan and customer data: customer names, addresses, phone numbers, photos, loan details, items pledged, payments, receipts, notes | The app's purpose: keeping the shop's loan book | You type or photograph it |
| KYC identifiers of customers: PAN, ID proof numbers, ID proof photos | The shop's record of who it lent to | You type or photograph it. On our servers PAN and ID numbers are stored encrypted. The app does not show them back after saving |
| Photos you take or choose (item photos, ID proof, customer photo) | Evidence attached to a loan or customer | Camera or photo library, only when you tap to add one |
| Device identifier made by the app, device name, phone type (Android/iOS), app version, last-seen time | Let the owner see and end signed-in phones; protect against misuse | The app |
| Push notification token | Send the daily notices summary to your phone | Your phone's notification service (Expo/Apple/Google) |
| Security logs: IP address, time, action (for example sign-in, payment recorded) | Fraud prevention, audit trail, fixing faults | Our servers |

We do **not** collect your location, contacts, microphone recordings, advertising ID, or browsing activity.

## What stays on your phone

- The sign-in token is kept in the phone's secure storage (Keychain / Android Keystore).
- A copy of recent loans, customers and notices is cached in the app's private storage so they can be read offline. It is removed when you sign out. Reports, KYC data, attachments and documents are never saved this way.
- Fingerprint / face unlock is done by the phone's operating system. We never receive your biometric data.

## Where data is stored

On servers operated for MyDhiranBook at `<hosting provider and country>`, in the shop's own account, separated from other shops. Traffic between the app and the servers is encrypted (HTTPS). Backups are encrypted.

## Who we share it with

We do not sell your data and do not use it for advertising or tracking. There are no ad or analytics SDKs in the app. Data is shared only with:

- **Your shop** (its owner and permitted staff) for shop data.
- **Push delivery services** (Expo, Apple, Google) which receive the push token and the notification text (only a count such as "3 loan alerts need attention today"). It contains no customer names or amounts. Our server sends it through Expo's push service.
- **Hosting and email providers** who process data for us under contract.
- **Authorities**, only where the law requires it.

## How long we keep it

- Shop loan and customer records: kept while the shop has an account and afterwards for as long as the shop or the law needs the loan history. The shop can ask us to export or remove its data. `<retention period>`
- Device sessions: removed or ended when you sign out, are revoked by the owner, change your password or delete the account.
- Security and audit logs: application logs are kept 14 days; the audit trail of money actions is kept with the shop's records.
- Encrypted backups: `<backup retention>`.

## Your choices and deleting your account

- **Delete account:** in the app, Account screen, "Delete account". After you enter your password, your name, email, mobile number and password are erased, you are signed out on every phone, and push tokens are removed. Records you created for the shop (loans, payments, audit entries) stay with the shop, because they are the shop's financial records, but they no longer carry your personal details. The last active owner of a shop cannot delete the account in the app; contact support.
- **Access, correction or deletion of shop data:** ask the shop owner, or contact us at `<support email>`.
- **Notifications:** switch them off in the phone's settings at any time.
- **Camera / photos:** you can refuse the permission and still use the rest of the app.

## Security

Passwords are hashed. Sessions are tied to the phone and can be ended by the owner. Sign-in attempts are limited. Sensitive identifiers are encrypted on the server. No system is perfectly secure; report problems to `<security contact>`.

## Children

The app is for adults running a business. It is not meant for children.

## Changes

If we change this policy we will update the date above and, for material changes, tell you in the app or by email.

## Contact

`<business legal name>`, `<address>`, `<support email>`, `<phone>`.
