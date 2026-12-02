# Maestro flows

Run against an Android emulator with the app built (`npx expo run:android`, id `shop.mydhiranbook.app`) and the local server up.

1. Server: `php artisan serve --port=8787` in the backend, then `adb reverse tcp:8787 tcp:8787` (the app defaults to `http://127.0.0.1:8787`).
2. Run all: `maestro test -e MDB_EMAIL=you@shop.test -e MDB_PASSWORD=... -e MDB_BORROWER=Ramesh .maestro` (one flow: add its path instead of the folder).
3. Env vars: `MDB_EMAIL`, `MDB_PASSWORD` (required, never commit them); `MDB_BORROWER` (new-loan smoke); `MDB_PAY_AMOUNT` (default 1);
   `MDB_ALLOW_WRITE=1` lets `03_pay_two_step` press Confirm and record real payments (default 0: stops at the Confirm sheet). Use a demo shop.
4. Needs a demo shop with an active loan, a customer, and a user holding `dhiran.create`, `dhiran.pay`, `dhiran.reports`.
5. `05_offline_banner` uses `setAirplaneMode` (Android). If the emulator ignores it, stop the local server while the banner step waits.
6. `subflows/ensure_login.yaml` is shared (not run on its own); flows start with `launchApp`, so the app lock (if switched on) must be off.
