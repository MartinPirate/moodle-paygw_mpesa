<?php
// This file is part of Moodle - https://moodle.org/
//
// Moodle is free software: you can redistribute it and/or modify
// it under the terms of the GNU General Public License as published by
// the Free Software Foundation, either version 3 of the License, or
// (at your option) any later version.
//
// Moodle is distributed in the hope that it will be useful,
// but WITHOUT ANY WARRANTY; without even the implied warranty of
// MERCHANTABILITY or FITNESS FOR A PARTICULAR PURPOSE.  See the
// GNU General Public License for more details.
//
// You should have received a copy of the GNU General Public License
// along with Moodle.  If not, see <https://www.gnu.org/licenses/>.

/**
 * English strings for paygw_mpesa.
 *
 * @package    paygw_mpesa
 * @copyright  2026 Martin Kiragu <sirmartins6@gmail.com>
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

defined('MOODLE_INTERNAL') || die();

$string['accountreference'] = 'Account reference';
$string['accountreference_help'] = 'Up to 12 letters or digits shown on the payer\'s M-Pesa statement and SMS (for example your institution\'s short name). Left empty, the Moodle transaction number is used.';
$string['callbackurl'] = 'Callback URL';
$string['callbackurl_desc'] = 'Sent to Safaricom with every STK push (with a one-time token appended). It must be reachable over public HTTPS in production. Nothing to paste into the Daraja portal.';
$string['changephone'] = 'Use a different number';
$string['checkphone'] = 'Check your phone';
$string['checkphone_desc'] = 'We sent an M-Pesa request for {$a->amount} to {$a->phone}. Enter your M-Pesa PIN on your phone to complete the payment.';
$string['close'] = 'Close';
$string['consumerkey'] = 'Consumer key';
$string['consumerkey_help'] = 'Consumer key of your app on the Safaricom Daraja portal (developer.safaricom.co.ke). Not needed in simulator mode.';
$string['consumersecret'] = 'Consumer secret';
$string['consumersecret_help'] = 'Consumer secret of your Daraja app. Stored with the payment account and never written to logs.';
$string['continuetocourse'] = 'Continue';
$string['environment'] = 'Environment';
$string['environment_help'] = 'Simulator fakes the whole M-Pesa flow locally (no money moves, no calls to Safaricom) so you can demonstrate and test enrolment. Sandbox uses Safaricom\'s Daraja test environment, Production takes real payments.';
$string['environment_production'] = 'Production (live payments)';
$string['environment_sandbox'] = 'Daraja sandbox';
$string['environment_simulator'] = 'Simulator (no real M-Pesa calls)';
$string['error:amount'] = 'The amount to pay must be at least KES 1.';
$string['error:currency'] = 'M-Pesa can only take payments in Kenyan shillings (KES).';
$string['error:daraja'] = 'M-Pesa could not be reached.';
$string['error:httpsrequired'] = 'Production needs the site to run on HTTPS: Safaricom only posts results to HTTPS callback URLs.';
$string['error:invalidcallback'] = 'Invalid M-Pesa callback.';
$string['error:invalidphone'] = 'Enter a Safaricom number like 0712 345 678 or +254 712 345 678.';
$string['error:locktimeout'] = 'The payment is being processed by another request. Please try again.';
$string['error:notconfigured'] = 'M-Pesa is not fully configured for this payment account.';
$string['error:ratelimited'] = 'Too many payment requests. Please wait a few minutes and try again.';
$string['error:shortcode'] = 'Short codes are 5 to 7 digits.';
$string['error:unknowntransaction'] = 'Payment not found.';
$string['error:unreachable'] = 'M-Pesa could not be reached. No money was taken. Please try again.';
$string['expireafter'] = 'Give up on unanswered payments after';
$string['expireafter_desc'] = 'Pending STK pushes with no callback are checked with STK Push Query every 5 minutes, and marked expired after this long.';
$string['gatewaydescription'] = 'Pay from your phone with M-Pesa. You will get a prompt to enter your M-Pesa PIN.';
$string['gatewayname'] = 'M-Pesa';
$string['partyb'] = 'Till / receiving number';
$string['partyb_help'] = 'For Buy Goods: the till number that receives the money, if it differs from the head-office short code. For Paybill leave empty (the short code is used).';
$string['passkey'] = 'Lipa na M-Pesa Online passkey';
$string['passkey_help'] = 'Passkey Safaricom issues for Lipa na M-Pesa Online. Used to sign each request; stored with the payment account and never logged.';
$string['payamount'] = 'Pay {$a}';
$string['paymentfailed'] = 'Payment not completed';
$string['paymentsuccess'] = 'Payment received';
$string['paywithmpesa'] = 'Pay with M-Pesa';
$string['phone'] = 'M-Pesa phone number';
$string['phone_hint'] = 'Safaricom number, e.g. 0712 345 678';
$string['pluginname'] = 'M-Pesa';
$string['pluginname_desc'] = 'Take course fees through Safaricom M-Pesa (Lipa na M-Pesa Online / STK Push). Credentials are set per payment account.';
$string['privacy:metadata:safaricom'] = 'To request the payment, the phone number and amount are sent to Safaricom (M-Pesa Daraja API).';
$string['privacy:metadata:safaricom:amount'] = 'Amount to be paid.';
$string['privacy:metadata:safaricom:phone'] = 'Phone number that receives the payment prompt.';
$string['privacy:metadata:transactions'] = 'M-Pesa payment attempts.';
$string['privacy:metadata:transactions:amount'] = 'Amount requested.';
$string['privacy:metadata:transactions:mpesareceipt'] = 'M-Pesa receipt number of a successful payment.';
$string['privacy:metadata:transactions:phone'] = 'Phone number the payment was requested from.';
$string['privacy:metadata:transactions:status'] = 'Outcome of the attempt.';
$string['privacy:metadata:transactions:timecreated'] = 'When the attempt was started.';
$string['privacy:metadata:transactions:userid'] = 'User who paid.';
$string['privacy:unsettled'] = 'Unsettled payment attempts';
$string['sendrequest'] = 'Send payment request';
$string['shortcode'] = 'Business short code';
$string['shortcode_help'] = 'Your Paybill number, or the head-office number for a Buy Goods till. Safaricom\'s sandbox uses 174379.';
$string['simulatorbadge'] = 'Simulator';
$string['simulatornote'] = 'Simulator mode: no request reaches Safaricom and no money moves. Numbers ending 1032 cancel, 0001 fail (insufficient funds), 1037 never answer; any other number succeeds after a few seconds.';
$string['status:cancelled'] = 'You cancelled the M-Pesa request on your phone. No money was taken.';
$string['status:completed'] = 'Payment received. M-Pesa receipt {$a}.';
$string['status:expired'] = 'We did not get a response from M-Pesa in time. If money left your account, contact the site administrator with your M-Pesa SMS.';
$string['status:failed'] = 'M-Pesa did not complete the payment: {$a}';
$string['status:pending'] = 'Waiting for you to enter your M-Pesa PIN…';
$string['status:rejected'] = 'M-Pesa reported a different amount from the one requested. The payment is on hold until the site administrator reviews it.';
$string['task:reconcile'] = 'Check unanswered M-Pesa payments (STK Push Query)';
$string['transactiontype'] = 'Number type';
$string['transactiontype_help'] = 'Paybill: payers pay to your business number with an account reference. Buy Goods: payers pay to a till number.';
$string['transactiontype_paybill'] = 'Paybill (CustomerPayBillOnline)';
$string['transactiontype_till'] = 'Buy Goods till (CustomerBuyGoodsOnline)';
$string['tryagain'] = 'Try again';
$string['waitingfor'] = 'Waiting for confirmation';
