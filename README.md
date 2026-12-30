# M-Pesa payment gateway for Moodle (`paygw_mpesa`)

**Requirements:** Moodle 4.5 LTS to 5.0 · PHP 8.2+ · **Maturity:** Beta (0.1.0) · [![Moodle plugin CI](https://github.com/MartinPirate/moodle-paygw_mpesa/actions/workflows/moodle-ci.yml/badge.svg)](https://github.com/MartinPirate/moodle-paygw_mpesa/actions/workflows/moodle-ci.yml)

**Status (beta):** the Daraja integration is covered by unit tests (mocked HTTP) and by the built-in
simulator, which runs the real callback and settlement code. Run it against the Daraja sandbox with
your own app before taking live payments.

Students pay course fees from their phone with **Safaricom M-Pesa**. The gateway plugs into Moodle's core
payment subsystem (`core_payment`), so it works with **Enrolment on payment** (`enrol_fee`) and any other
plugin that charges through core payments.

The payer types their number, gets the M-Pesa prompt on their phone (Lipa na M-Pesa Online / STK Push),
enters their PIN, and Moodle enrols them as soon as Safaricom confirms.

![M-Pesa modal waiting for the PIN](screenshots/04-mpesa-waiting.png)

## Why

Across Kenya and much of East Africa, school and university fees are paid by M-Pesa, not by card. Card
gateways (PayPal, Stripe) shut out most students; a paybill number plus manual reconciliation of SMS
receipts is slow and error-prone. This plugin makes M-Pesa a first-class Moodle payment method: the fee
is collected, matched to the right student and course, and the enrolment happens with no admin work.

## Features

- **Daraja integration**: OAuth client-credentials token (cached in MUC, refreshed on 401), STK Push
  (`/mpesa/stkpush/v1/processrequest`) with the `base64(shortcode + passkey + timestamp)` password and an
  East Africa Time timestamp, and STK Push Query (`/mpesa/stkpushquery/v1/query`).
- **Paybill and Buy Goods (till)** numbers, with an optional separate receiving till.
- **Callback endpoint** (`callback.php`):
  - validates the payload shape;
  - matches `CheckoutRequestID` (and `MerchantRequestID`) to a pending attempt;
  - checks a **one-time token** that is embedded in each attempt's callback URL and stored only as a
    sha256 hash;
  - is **idempotent** under a per-transaction lock, so a retried callback, or a callback racing the
    query task, can never pay or enrol twice.
- **Settling the payment**: `ResultCode 0` runs `\core_payment\helper::save_payment()` and
  `deliver_order()` together with the status update, in one DB transaction. If any step fails, all of
  it rolls back.
- **Amount check**: if the callback reports a different amount from the one requested, the attempt is
  marked `rejected` and nothing is delivered.
- **Lost callbacks**: the scheduled task `reconcile_pending_payments` (every 5 min) runs STK Push Query
  for attempts older than 90 s. It settles successes through the same code path, closes failures, and
  marks attempts `expired` after the configured window (default 1 h).
- **KES only** (`get_supported_currencies()`). Amounts are rounded up to whole shillings, because Daraja
  rejects decimals.
- **Kenyan phone validation**: `07xx`, `01xx`, `7xx`, `+2547xx`, `2541xx`, spaces and dashes are all
  normalised to `2547XXXXXXXX` / `2541XXXXXXXX`. The same check runs server-side and in the browser.
- **Payment modal** (AMD, Boost-styled): phone entry with inline validation, a "Check your phone"
  waiting state that polls an external function, success with the M-Pesa receipt number, and failure
  with a retry button. It respects `prefers-reduced-motion`.
- **Security**:
  - secrets are stored in the payment account's gateway config and never logged;
  - the config object redacts them from `print_r`/`json_encode`;
  - each user can start at most 5 STK pushes per 10 minutes;
  - users can only poll their own transactions;
  - production needs the site to run on HTTPS.
- **Privacy API**:
  - settled payments are exported and deleted through `core_payment` (`paygw_provider`);
  - failed or cancelled attempts are reported in the user context, so their phone numbers are never
    orphaned;
  - Safaricom is declared as an external location.
- **Simulator mode**: a full demo with no Safaricom credentials (see below).

## Requirements

- Moodle 4.5 LTS to 5.0 (developed and tested on 5.0.12), PHP 8.2+.
- For live payments: a Safaricom Daraja app with Lipa na M-Pesa Online enabled, a paybill or till, its
  passkey, and a site served over public HTTPS. Simulator mode needs none of these.

## Install

**From the Moodle plugins directory** (after approval): download the ZIP from
<https://moodle.org/plugins/paygw_mpesa>, or install it from *Site administration > Plugins > Install plugins*.

**From a ZIP**: download the latest release ZIP from
<https://github.com/MartinPirate/moodle-paygw_mpesa/releases> and upload it under
*Site administration > Plugins > Install plugins*. The ZIP holds a single `mpesa/` folder.

**From Git**:

```bash
cd /path/to/moodle
git clone https://github.com/MartinPirate/moodle-paygw_mpesa.git payment/gateway/mpesa
php admin/cli/upgrade.php --non-interactive
```

Either way, finish the install at *Site administration > Notifications* (or with the CLI upgrade above).

Then enable **M-Pesa** under *Site administration > Plugins > Payment gateways > Manage payment gateways*.

## Configuration

1. *Site administration > Payments > Payment accounts*: create or edit an account and click **M-Pesa**.
2. Fill in:

| Field | What it is |
|---|---|
| Environment | **Simulator** (no real calls), **Daraja sandbox** or **Production** |
| Consumer key / secret | From your app on developer.safaricom.co.ke |
| Number type | Paybill (`CustomerPayBillOnline`) or Buy Goods till (`CustomerBuyGoodsOnline`) |
| Business short code | Paybill, or the head-office number for a till (sandbox: `174379`) |
| Till / receiving number | Only for tills whose receiving number differs from the short code |
| Passkey | Lipa na M-Pesa Online passkey |
| Account reference | Up to 12 characters shown on the payer's statement |
| Callback URL | Shown for information. It is sent with every STK push with a one-time token, so there is nothing to register in the Daraja portal |

3. Add **Enrolment on payment** to a course, pick this payment account, currency **KES**, and set the fee.

Site-wide settings (*Plugins > Payment gateways > M-Pesa*) cover the core surcharge and the expiry window
for unanswered payments.

![Admin gateway settings](screenshots/08-admin-gateway-settings.png)

## Simulator mode

When an account's environment is set to **Simulator**, nothing ever reaches Safaricom and no money moves.
The modal shows a yellow **SIMULATOR** banner. The simulator:

- answers the STK push with fake `MerchantRequestID` and `CheckoutRequestID` values;
- after about 6 seconds (the customer "entering the PIN"), **fires the callback through the same handler
  `callback.php` uses**, including the one-time token check, so the demo exercises the real settlement
  code.

The outcome depends on the last four digits of the phone number:

| Number ends in | Outcome |
|---|---|
| `1032` | Customer cancels (ResultCode 1032) |
| `0001` | Insufficient balance (ResultCode 1) |
| `2001` | Wrong PIN (ResultCode 2001) |
| `1037` | Callback never arrives. Only the STK Push Query task settles it (shows the fallback) |
| anything else | Success, with a `SIM…` receipt number |

## Screenshots

| | |
|---|---|
| Course enrolment page with the fee | ![](screenshots/01-enrolment-page.png) |
| M-Pesa in the core payment chooser | ![](screenshots/02-select-mpesa.png) |
| Entering the phone number | ![](screenshots/03-mpesa-enter-phone.png) |
| Inline validation | ![](screenshots/03b-mpesa-invalid-phone.png) |
| Waiting for the PIN | ![](screenshots/04-mpesa-waiting.png) |
| Payment received | ![](screenshots/05-mpesa-success.png) |
| Student lands in the course, enrolled | ![](screenshots/06-enrolled-course.png) |
| Customer cancelled on the phone | ![](screenshots/07-mpesa-cancelled.png) |
| Admin gateway settings | ![](screenshots/08-admin-gateway-settings.png) |

## How it fits together

```
modal (amd/src/gateways_modal.js)
  ├─ paygw_mpesa_get_config_for_js   amount + simulator flag
  ├─ paygw_mpesa_initiate_payment    payment_initiator → Daraja client → STK push, row = pending
  └─ paygw_mpesa_get_payment_status  polled every 3 s (scoped to the current user)

Safaricom ──POST──▶ callback.php?token=… → callback_handler → stk_callback (validate)
                                          → callback_processor (match + token) → transaction_finaliser
task\reconcile_pending_payments → reconciler → STK Push Query  ─────────────────▶ transaction_finaliser
                                                       (lock, re-read, save_payment + deliver_order, one DB transaction)
```

All Daraja traffic goes through `local\daraja\client`, which has three implementations: `http_client`
(real, Guzzle), `simulator_client` (demo), and the PHPUnit fake. Tests never touch the network.

## Tests

```bash
cd /path/to/moodle
php admin/tool/phpunit/cli/init.php
vendor/bin/phpunit --testsuite paygw_mpesa_testsuite
```

79 tests cover:

- password and timestamp generation (EAT, midnight rollover, server timezone ignored);
- phone normalisation (19 valid and invalid cases);
- STK push and query payloads;
- the HTTP client, driven by Guzzle `MockHandler`: token, cache, 401 refresh, business errors on 500,
  network errors without leaking secrets;
- callbacks: success saves the payment and enrols, failure, duplicate, unknown ID, wrong token,
  MerchantRequestID mismatch, amount mismatch, 8 malformed payloads;
- the query-task fallback: success, failure, still processing, grace period, expiry, no double payment;
- the initiator and external functions: rate limit, currency, rounding, other users' transactions;
- the simulator end to end;
- the gateway form and its validation;
- the privacy provider.

## Privacy

The plugin stores each payment attempt (`paygw_mpesa_transactions`): the payer's user id, the phone
number they typed, amount, status, Safaricom request ids, the M-Pesa receipt number and timestamps.
The phone number and amount are sent to Safaricom (Daraja) to start the STK push; Safaricom is
declared as an external location. Settled payments are exported and deleted through `core_payment`;
failed or cancelled attempts are exported and deleted in the user context.

## Issues and support

Report bugs and feature requests at <https://github.com/MartinPirate/moodle-paygw_mpesa/issues>.

## Licence

GNU GPL v3 or later. See [LICENSE](LICENSE).

© 2026 Martin Kiragu
