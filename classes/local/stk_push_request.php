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

namespace paygw_mpesa\local;

/**
 * Builds the JSON body for POST /mpesa/stkpush/v1/processrequest and the STK Push Query body.
 *
 * @package    paygw_mpesa
 * @copyright  2026 Martin Kiragu <sirmartins6@gmail.com>
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
final class stk_push_request {
    /** Daraja limit for AccountReference. */
    public const MAX_ACCOUNT_REFERENCE = 12;
    /** Daraja limit for TransactionDesc. */
    public const MAX_DESCRIPTION = 13;

    /**
     * STK push payload.
     *
     * @param gateway_config $config Account config.
     * @param int $amount Whole shillings.
     * @param string $msisdn Normalised payer number (2547XXXXXXXX).
     * @param string $callbackurl Absolute HTTPS URL Daraja posts the result to.
     * @param string $reference Fallback account reference (e.g. "Moodle 42").
     * @param string $description Short description.
     * @param int $unixtime Request time.
     * @return array
     */
    public static function build(
        gateway_config $config,
        int $amount,
        string $msisdn,
        string $callbackurl,
        string $reference,
        string $description,
        int $unixtime
    ): array {
        if ($amount < 1) {
            throw new \coding_exception('M-Pesa amounts must be at least KES 1');
        }
        if (phone_number::normalise($msisdn) !== $msisdn) {
            throw new \coding_exception('Phone number must be normalised before building an STK request');
        }
        $timestamp = stk_credentials::timestamp($unixtime);
        $accountref = $config->accountreference !== '' ? $config->accountreference : $reference;
        return [
            'BusinessShortCode' => $config->shortcode,
            'Password' => stk_credentials::password($config->shortcode, $config->passkey(), $timestamp),
            'Timestamp' => $timestamp,
            'TransactionType' => $config->transactiontype,
            'Amount' => $amount,
            'PartyA' => $msisdn,
            'PartyB' => $config->partyb,
            'PhoneNumber' => $msisdn,
            'CallBackURL' => $callbackurl,
            'AccountReference' => self::clip($accountref, self::MAX_ACCOUNT_REFERENCE),
            'TransactionDesc' => self::clip($description, self::MAX_DESCRIPTION),
        ];
    }

    /**
     * STK Push Query payload.
     *
     * @param gateway_config $config
     * @param string $checkoutrequestid
     * @param int $unixtime
     * @return array
     */
    public static function build_query(gateway_config $config, string $checkoutrequestid, int $unixtime): array {
        $timestamp = stk_credentials::timestamp($unixtime);
        return [
            'BusinessShortCode' => $config->shortcode,
            'Password' => stk_credentials::password($config->shortcode, $config->passkey(), $timestamp),
            'Timestamp' => $timestamp,
            'CheckoutRequestID' => $checkoutrequestid,
        ];
    }

    /**
     * Daraja rejects long references; keep ASCII letters/digits/spaces and clip.
     *
     * @param string $text
     * @param int $max
     * @return string
     */
    private static function clip(string $text, int $max): string {
        $text = trim(preg_replace('/[^A-Za-z0-9 \-]/', '', $text));
        if ($text === '') {
            $text = 'Moodle';
        }
        return substr($text, 0, $max);
    }
}
