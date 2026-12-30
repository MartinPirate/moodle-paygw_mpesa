# M-Pesa payment gateway for Moodle (`paygw_mpesa`)

![CI](https://github.com/MartinPirate/moodle-paygw_mpesa/actions/workflows/moodle-ci.yml/badge.svg)

**Requirements:** Moodle 4.5 LTS to 5.0 · PHP 8.2+ · **Maturity:** Beta (0.1.1)

**Status (beta):** the Daraja integration is covered by unit tests (mocked HTTP) and by the built-in
simulator, which runs the real callback and settlement code. Run it against the Daraja sandbox with
your own app before taking live payments.

![The M-Pesa payment modal waiting for the student to enter their PIN](screenshots/04-mpesa-waiting.png)

*The payment modal after the STK push has been sent: the student enters their M-Pesa PIN on their phone
and the modal updates by itself.*

Students pay course fees from their phone with **Safaricom M-Pesa**. The plugin is a gateway for Moodle's
core payment subsystem (`core_payment`), so it works with **Enrolment on payment** (`enrol_fee`) and with
any other plugin that charges through core payments.

The payer types their phone number, gets the M-Pesa prompt on their phone (Lipa na M-Pesa Online, also
called STK Push), enters their PIN, and Moodle enrols them as soon as Safaricom confirms the payment.

Across Kenya and much of East Africa, school and university fees are paid by M-Pesa, not by card. Card
gateways shut out most of those students, and a paybill number plus manual matching of SMS receipts is
slow and error-prone. This plugin collects the fee, matches it to the right student and course, and
enrols the student with no admin work.

## Contents

- [Features](#features)
- [How it works](#how-it-works)
- [Requirements](#requirements)
- [Installation](#installation)
- [Configuration](#configuration)
- [Usage](#usage)
- [Privacy and data](#privacy-and-data)
- [Security notes](#security-notes)
- [Testing](#testing)
- [Status and roadmap](#status-and-roadmap)
- [Contributing and issues](#contributing-and-issues)
- [Licence](#licence)
- [Author](#author)

## Features

### Works with Enrolment on payment

A teacher or admin adds **Enrolment on payment** to a course, picks a payment account that has M-Pesa
enabled, and sets the fee in KES. Students who are not enrolled see the fee on the course's enrolment
page.

![Course enrolment page showing a KES 1,500 course fee and the Select payment type button](screenshots/01-enrolment-page.png)

*The course enrolment page with a KES 1,500.00 fee.*

### M-Pesa in the core payment chooser

M-Pesa shows up in Moodle's standard **Select payment type** dialog next to any other enabled gateway,
with a short description and the M-Pesa logo.

![Moodle's Select payment type dialog with M-Pesa as an option](screenshots/02-select-mpesa.png)

*M-Pesa in the core payment chooser.*

### Phone number entry with Kenyan number validation

The modal asks for the Safaricom number that should receive the prompt. These formats are all accepted
and normalised to `2547XXXXXXXX` or `2541XXXXXXXX`: `07xx…`, `01xx…`, `7xx…` (no prefix), `+2547xx…`,
`2547xx…`, `2541xx…`, with spaces or dashes anywhere. The same check runs in the browser and again on
the server, so a bad number never reaches Safaricom.

![The Pay with M-Pesa modal with a phone number field and a Send payment request button](screenshots/03-mpesa-enter-phone.png)

*Entering the phone number. The yellow banner only appears when the payment account is in simulator
mode.*

![The phone field showing an inline validation error](screenshots/03b-mpesa-invalid-phone.png)

*Inline validation for a number that is not a Safaricom mobile number.*

### Live status while the student enters their PIN

After **Send payment request**, the modal switches to a "Check your phone" state and polls the server
every 3 seconds for the result. The student can also go back and use a different number. Animations
respect `prefers-reduced-motion`.

![The modal showing Check your phone while waiting for the PIN](screenshots/04-mpesa-waiting.png)

*Waiting for the student to enter their PIN.*

### Payment received and automatic enrolment

When Safaricom confirms, the modal shows the M-Pesa receipt number, then hands control back to Moodle
core, which takes the student into the course. The payment is recorded with
`\core_payment\helper::save_payment()` and the enrolment is done with `deliver_order()`, inside the same
database transaction as the status change.

![The modal showing Payment received with an M-Pesa receipt number](screenshots/05-mpesa-success.png)

*Payment received, with the M-Pesa receipt number (a `SIM…` receipt in simulator mode).*

![The student inside the course after paying, now enrolled](screenshots/06-enrolled-course.png)

*The student lands in the course, enrolled.*

### Clear failure messages and retry

If the student cancels the prompt, has too little balance, enters the wrong PIN or never answers, the
modal says what happened and offers **Try again**. No money is taken in these cases.

![The modal showing Payment not completed after the student cancelled on their phone](screenshots/07-mpesa-cancelled.png)

*The student cancelled the request on their phone.*

### Per-account configuration

Credentials live on each Moodle payment account, so one site can have a sandbox account and a production
account, or separate accounts for different paybills or tills. Both **Paybill** and **Buy Goods (till)**
numbers are supported, with an optional separate receiving till.

![The Create payment account form with the M-Pesa gateway fields](screenshots/08-admin-gateway-settings.png)

*The M-Pesa fields on a payment account.*

### Simulator mode

An account set to **Simulator** never calls Safaricom and no money moves, so you can demonstrate and
test the full enrolment flow without Daraja credentials. See [Simulator outcomes](#simulator-outcomes).

### Lost-callback recovery

Safaricom callbacks can get lost (site down, proxy timeout, deploy in progress). A scheduled task asks
Daraja for the result of any payment still pending after 90 seconds and settles it through the same code
the callback uses. See [How it works](#how-it-works).

### Other details

- **KES only.** `get_supported_currencies()` returns `['KES']`. Amounts are rounded **up** to whole
  shillings, because Daraja rejects decimals; the plugin never under-charges.
- **Amount check.** If the callback reports a different amount from the one requested, the attempt is
  marked `rejected`, nothing is delivered, and the student is told the payment is on hold for the admin
  to review.
- **Daraja API coverage:** OAuth client-credentials token (cached, refreshed once on HTTP 401), STK Push
  (`/mpesa/stkpush/v1/processrequest`) with the `base64(shortcode + passkey + timestamp)` password and an
  East Africa Time timestamp, and STK Push Query (`/mpesa/stkpushquery/v1/query`).

## How it works

```mermaid
sequenceDiagram
    autonumber
    participant B as Browser (payment modal)
    participant M as Moodle (external functions)
    participant D as Safaricom Daraja
    participant P as Student's phone
    participant C as callback.php
    participant F as transaction_finaliser
    participant T as Scheduled task (every 5 min)

    B->>M: paygw_mpesa_get_config_for_js
    M-->>B: amount, simulator flag
    B->>M: paygw_mpesa_initiate_payment (phone number)
    M->>M: validate phone, rate limit, round to whole KES, store attempt with hashed one-time token
    M->>D: STK push (callback URL carries the one-time token)
    D-->>M: CheckoutRequestID, MerchantRequestID
    M-->>B: transaction id, status pending
    D->>P: M-Pesa PIN prompt
    P->>D: student enters PIN (or cancels)
    loop every 3 seconds
        B->>M: paygw_mpesa_get_payment_status
        M-->>B: pending, completed, failed, cancelled, expired or rejected
    end
    D->>C: POST result (ResultCode, receipt, amount)
    C->>C: validate payload, match CheckoutRequestID and MerchantRequestID, check token hash
    C->>F: complete or fail
    F->>F: take per-transaction lock, re-read row, skip if already final
    F->>F: one DB transaction: save_payment, status completed, deliver_order (enrol)
    C-->>D: 200 Accepted
    opt callback never arrives
        T->>D: STK Push Query for attempts pending over 90 s
        D-->>T: result
        T->>F: complete or fail (same code path), or mark expired after the expiry window
    end
```

In words:

1. The modal (`amd/src/gateways_modal.js`) gets the amount and the simulator flag from
   `paygw_mpesa_get_config_for_js`.
2. `paygw_mpesa_initiate_payment` validates the phone number, applies the rate limit, stores a pending
   attempt in `paygw_mpesa_transactions` and sends the STK push. The callback URL in the push carries a
   one-time token; only its sha256 hash is stored.
3. The modal polls `paygw_mpesa_get_payment_status` every 3 seconds. A user can only read their own
   attempts.
4. Safaricom posts the result to `callback.php`. The handler checks the payload, finds the pending
   attempt by `CheckoutRequestID`, checks `MerchantRequestID` and the token, then hands over to the
   finaliser.
5. `transaction_finaliser` takes a lock for that attempt, re-reads it, and settles it exactly once:
   on success it saves the payment, marks the attempt `completed` and enrols the user in one database
   transaction. If any step fails, all of it rolls back.
6. If no callback arrives, the scheduled task `\paygw_mpesa\task\reconcile_pending_payments` (every
   5 minutes) runs STK Push Query for attempts pending for more than 90 seconds, settles them through the
   same finaliser, and marks them `expired` once the expiry window has passed (default 1 hour).

All Daraja traffic goes through one interface, `local\daraja\client`, with three implementations:
`http_client` (real, Guzzle), `simulator_client` (demo) and a PHPUnit fake. Tests never touch the
network.

### Simulator outcomes

When an account's environment is **Simulator**, nothing reaches Safaricom and no money moves. The modal
shows a yellow **SIMULATOR** banner. The simulator answers the STK push with fake `MerchantRequestID` and
`CheckoutRequestID` values. About 6 seconds later (the customer "entering the PIN"), the next status
poll **fires the callback through the same handler `callback.php` uses**, including the one-time token
check, so a demo exercises the real settlement code.

The outcome depends on the last four digits of the phone number:

| Number ends in | Outcome |
|---|---|
| `1032` | Customer cancels (ResultCode 1032) |
| `0001` | Insufficient balance (ResultCode 1) |
| `2001` | Wrong PIN (ResultCode 2001) |
| `1037` | Callback never arrives. Only the STK Push Query task settles it (shows the fallback) |
| anything else | Success, with a `SIM…` receipt number |

## Requirements

- Moodle 4.5 LTS to 5.0 (developed and tested on 5.0.12).
- PHP 8.2 or later.
- Cron running, so the reconcile task can settle payments whose callback was lost.
- For live payments: a Safaricom Daraja app with Lipa na M-Pesa Online enabled, a paybill or till, its
  passkey, and a site served over public HTTPS. Simulator mode needs none of these.

## Installation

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

### Payment account fields

*Site administration > Payments > Payment accounts*: create or edit an account and click **M-Pesa**.

| Field | What it is |
|---|---|
| Enable | Turns M-Pesa on for this account. Moodle refuses to enable it until the configuration is complete: the short code in simulator mode; the short code, consumer key, consumer secret and passkey in sandbox and production. |
| Environment | **Simulator** (default, no real calls), **Daraja sandbox** (`sandbox.safaricom.co.ke`) or **Production** (`api.safaricom.co.ke`, live payments). Production is refused unless the site's URL starts with `https://`. |
| Consumer key | Consumer key of your app on the Safaricom Daraja portal (developer.safaricom.co.ke). Not needed in simulator mode. |
| Consumer secret | Consumer secret of your Daraja app. Stored with the payment account, masked in the form, never logged. |
| Number type | **Paybill** (`CustomerPayBillOnline`) or **Buy Goods till** (`CustomerBuyGoodsOnline`). |
| Business short code | Your paybill number, or the head-office number for a Buy Goods till. 5 to 7 digits. Safaricom's sandbox uses `174379`. |
| Till / receiving number | For Buy Goods only: the till that receives the money, if it differs from the short code. Leave empty for Paybill. 5 to 7 digits. |
| Lipa na M-Pesa Online passkey | The passkey Safaricom issues for Lipa na M-Pesa Online. Used to sign each request, masked in the form, never logged. |
| Account reference | Up to 12 characters shown on the payer's M-Pesa statement and SMS (for example your institution's short name). If empty, `Moodle <transaction id>` is sent instead. |
| Callback URL | Read-only. The URL Safaricom posts results to (`/payment/gateway/mpesa/callback.php`). It is sent with every STK push with a one-time token appended, so there is nothing to register in the Daraja portal. It must be reachable over public HTTPS in production. |

### Site settings

*Site administration > Plugins > Payment gateways > M-Pesa*:

| Setting | What it is |
|---|---|
| Surcharge | Moodle's standard gateway surcharge (a percentage added to the cost when the payer picks M-Pesa). |
| Give up on unanswered payments after | How long a pending STK push with no result is kept before the reconcile task marks it `expired`. Default 1 hour; the task never uses less than 5 minutes. |

## Usage

### Site administrator

1. Install the plugin and enable **M-Pesa** under *Manage payment gateways*.
2. Create a payment account and configure the M-Pesa fields (start with **Simulator** to try the flow).
3. Make sure the **Enrolment on payment** plugin is enabled under
   *Site administration > Plugins > Enrolments > Manage enrol plugins*.
4. Make sure cron runs, so the reconcile task can recover lost callbacks.
5. Before going live, switch the account to **Daraja sandbox** with your own Daraja app and run real
   sandbox payments, then switch to **Production**.

### Teacher (setting a course fee)

1. In the course, open *Participants > Enrolment methods* and add **Enrolment on payment**.
2. Pick the payment account that has M-Pesa enabled.
3. Set the **Enrolment fee** and choose currency **KES** (M-Pesa only takes Kenyan shillings).
4. Save. Students now see the fee on the course's enrolment page.

Adding the enrolment method needs the `enrol/fee:config` capability in the course.

### Student (paying)

1. Open the course and click **Select payment type**, choose **M-Pesa**, then **Proceed**.
2. Type the Safaricom number that should get the prompt and click **Send payment request**.
3. Enter the M-Pesa PIN on the phone when the prompt appears.
4. The modal shows **Payment received** with the M-Pesa receipt number, then Moodle opens the course.

If the payment does not go through, the modal explains why and offers **Try again**. If no answer comes
back in time, the student is told to contact the site administrator with their M-Pesa SMS if money left
their account.

## Privacy and data

The plugin implements Moodle's Privacy API (`classes/privacy/provider.php`).

- **Stored:** each payment attempt in `paygw_mpesa_transactions`: the payer's user id, the phone number
  they typed, amount, status, Safaricom request ids, the M-Pesa receipt number and timestamps.
- **Sent to Safaricom:** the phone number and amount, to start the STK push. Safaricom (M-Pesa Daraja
  API) is declared as an external location.
- **Settled payments** are exported and deleted through `core_payment` (the gateway's `paygw_provider`
  implementation), together with the core payment record.
- **Failed, cancelled or still-pending attempts** have no core payment record, so they are reported,
  exported and deleted in the user's own context. Their phone numbers are never orphaned.

## Security notes

- **One-time callback token, stored hashed.** Each STK push gets a fresh 40-character random token in
  its callback URL. Only the sha256 hash is stored, and the callback is compared with `hash_equals()`.
  A callback with a missing or wrong token, or a `MerchantRequestID` that does not match, is rejected
  with HTTP 403.
- **Idempotent settlement.** The finaliser takes a per-transaction lock and re-reads the row inside it.
  An attempt that is already final is skipped, so a retried callback, or a callback racing the query
  task, can never pay or enrol twice.
- **Atomic.** Saving the payment, updating the status and enrolling the user happen in one database
  transaction; any failure rolls all of it back.
- **Rate limit.** Each user can start at most 5 STK pushes per 10 minutes, so nobody can flood a phone
  with prompts.
- **Users see only their own payments.** The status function looks up attempts by id **and** the current
  user id.
- **Secrets redacted.** The consumer key, consumer secret and passkey are stored in the payment account's
  gateway config. The config object returns `[redacted]` for them from `print_r`/`var_dump` and
  `json_encode`, and the plugin's log and exception messages do not include them.
- **HTTPS.** Production can only be selected when the site URL is `https://`, because Safaricom only
  posts results to HTTPS callback URLs. Daraja is always called over HTTPS.
- **Input limits.** The callback endpoint only accepts POST, reads at most 20,000 bytes of body, and
  validates the payload shape before touching the database. Phone numbers are validated server-side.

## Testing

Run the plugin's PHPUnit suite from the Moodle root:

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

**CI:** every push to `main`, every `v*` tag and every pull request runs the
[moodle-plugin-ci workflow](.github/workflows/moodle-ci.yml) on Moodle 4.5 (PHP 8.2, PostgreSQL) and
Moodle 5.0 (PHP 8.3, PostgreSQL and MySQL): PHP lint, PHP CodeSniffer (no warnings allowed), PHPDoc,
plugin validation, upgrade savepoints, Mustache, Grunt (AMD build and lint) and PHPUnit.

## Status and roadmap

- **Beta (0.1.1).** The full flow runs in the simulator and is covered by unit tests with mocked HTTP.
  Test with your own Daraja sandbox app before taking live payments, and report anything that behaves
  differently against the real API.
- **KES and Safaricom only.** Other M-Pesa markets and currencies are not supported.
- **Plugins directory:** the plugin is being prepared for the Moodle plugins directory; the
  moodle.org link above works only once it is approved.
- **Not included:** refunds and reversals, and an admin report of payment attempts. `rejected`
  (amount mismatch) and `expired` attempts need to be checked by hand against the M-Pesa statement.

## Contributing and issues

Bug reports, feature requests and pull requests are welcome at
<https://github.com/MartinPirate/moodle-paygw_mpesa/issues>. Please run the PHPUnit suite and follow the
Moodle coding style (the CI runs `phpcs` with no warnings allowed).

## Licence

GNU GPL v3 or later. See [LICENSE](LICENSE).

## Author

Martin Kiragu, <https://github.com/MartinPirate>

© 2026 Martin Kiragu
