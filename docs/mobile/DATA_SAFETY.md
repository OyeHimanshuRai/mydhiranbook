# MyDhiranBook app: Google Play Data safety and Apple privacy labels

Draft answers to the two store questionnaires, based on what the app and API do today. Re-check it whenever a feature that collects data is added (for example crash reporting: Sentry is NOT in the app now; if added, update both forms). Must match `PRIVACY_POLICY.md`.

Global answers
- Data sold or shared for advertising: **No**. Tracking across other apps/sites: **No** (Apple: "Data not used to track you").
- Data encrypted in transit: **Yes** (HTTPS).
- Users can request deletion: **Yes**, in-app "Delete account" (Account screen) plus support email. Play also wants a web URL: `<URL>`.
- All data below is **collected** (leaves the phone to our server), is **not shared** with third parties for their own use (the push providers and hosting only process it for us), and is needed for **app functionality** (and, for account data, account management; for security logs, fraud prevention/security).

## Google Play: Data safety

| Play category | Data type | Collected | Shared | Optional | Purpose |
| --- | --- | --- | --- | --- | --- |
| Personal info | Name | Yes | No | No | App functionality, account management |
| Personal info | Email address | Yes | No | No (or mobile number) | App functionality, account management |
| Personal info | Phone number | Yes | No | No (or email) | App functionality, account management |
| Personal info | Address | Yes (customer addresses entered by the shop) | No | Yes | App functionality |
| Personal info | Other info (PAN, ID proof numbers) | Yes (KYC of customers) | No | Yes | App functionality |
| Financial info | Other financial info (loans, payments, interest, balances) | Yes | No | No | App functionality |
| Photos and videos | Photos | Yes (item, ID and customer photos) | No | Yes | App functionality |
| App activity | Other user-generated content (notes) | Yes | No | Yes | App functionality |
| App info and performance | Diagnostics / logs | Yes (server logs: errors, actions) | No | No | App functionality, fraud prevention and security |
| Device or other IDs | Device or other IDs (app-generated device id, push token) | Yes | No | No | App functionality, fraud prevention and security |
| Location, contacts, audio, health, web browsing, messages, calendar | Not collected | | | | |

Notes for the form
- "Shared": answer No. Push tokens go to Expo/Google/Apple only to deliver notifications as our service provider, which Play does not count as sharing.
- Security practices: data encrypted in transit: yes; deletion request mechanism: yes; "committed to Play Families policy": no; independent security review: no (do not claim one).
- Financial features declaration (Play policy): the app is a record-keeping tool for a shop's own loans. It does not offer loans to the app user, does not move money and is not a payments app. Select "My app doesn't provide any financial features" only if the console wording matches that; otherwise declare "other" and describe it as a ledger tool.

## Apple: App Privacy ("nutrition labels")

Data **linked to the user's identity** (all, because accounts are named), **not used for tracking**:

| Apple category | Data type | Purposes |
| --- | --- | --- |
| Contact Info | Name; Email Address; Phone Number; Physical Address (customers) | App Functionality |
| Financial Info | Other Financial Info (loan and payment records) | App Functionality |
| Sensitive Info | Not used (do not tick; PAN/ID numbers are entered as ordinary data. If App Review insists, tick Government ID under "Other"/Sensitive) | |
| User Content | Photos or Videos; Other User Content (notes) | App Functionality |
| Identifiers | Device ID (app-generated), plus push token | App Functionality |
| Diagnostics | Other Diagnostic Data (server logs) | App Functionality |
| Usage Data, Location, Contacts, Browsing History, Search History, Purchases | Not collected | |

Also fill in
- Privacy Policy URL (required): see STORE_LISTING.md.
- Account deletion: Apple requires in-app initiation (done: Account screen, "Delete account").
- Export compliance: `ITSAppUsesNonExemptEncryption` is `false` in `app.json` (HTTPS only, standard OS encryption).
- Permission strings are in `app.json`: camera, photos, Face ID. No microphone string (microphone disabled).

## Android permissions declared (from app.json)

`CAMERA`, `USE_BIOMETRIC`, `USE_FINGERPRINT`, `POST_NOTIFICATIONS`. Explicitly blocked: `RECORD_AUDIO`, storage read/write, `READ_MEDIA_IMAGES/VIDEO`, `SYSTEM_ALERT_WINDOW` (the photo picker needs no storage permission). Play may ask why camera is needed: to photograph pledged items and ID proof.
