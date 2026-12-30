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
 * SIMULATOR ONLY. Plays the customer's phone and Safaricom's callback for demo accounts.
 *
 * Outcome is chosen by the last four digits of the phone number:
 *   ...1032  customer cancels the prompt (ResultCode 1032)
 *   ...0001  insufficient balance (ResultCode 1)
 *   ...2001  wrong PIN (ResultCode 2001)
 *   ...1037  callback never arrives; only the STK Push Query fallback settles it (ResultCode 1037)
 *   anything else  success with a fake receipt number
 *
 * @package    paygw_mpesa
 * @copyright  2026 Martin Kiragu <sirmartins6@gmail.com>
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
final class simulator {
    /** Seconds the simulated customer takes to "enter the PIN". */
    public const PIN_DELAY = 6;

    /** @var array<string, array{0:int,1:string}> */
    private const OUTCOMES = [
        '1032' => [1032, 'Request cancelled by user'],
        '0001' => [1, 'The balance is insufficient for the transaction'],
        '2001' => [2001, 'The initiator information is invalid'],
        '1037' => [1037, 'DS timeout user cannot be reached'],
    ];

    /**
     * Result code and description the simulator returns for a phone number.
     *
     * @param string $msisdn
     * @return array{0:int,1:string}
     */
    public static function outcome_for(string $msisdn): array {
        return self::OUTCOMES[substr($msisdn, -4)] ?? [0, 'The service request is processed successfully.'];
    }

    /**
     * Whether the simulated callback for this number never arrives.
     *
     * @param string $msisdn
     * @return bool
     */
    public static function callback_is_lost(string $msisdn): bool {
        return substr($msisdn, -4) === '1037';
    }

    /**
     * Remember where to post the simulated callback.
     *
     * @param string $checkoutrequestid
     * @param string $callbackurl
     */
    public static function remember_callback(string $checkoutrequestid, string $callbackurl): void {
        \cache::make('paygw_mpesa', 'simulator')->set(self::key($checkoutrequestid), $callbackurl);
    }

    /**
     * Fire the simulated callback if the customer has had time to "enter the PIN".
     *
     * Goes through {@see callback_handler}, i.e. exactly the code callback.php runs,
     * including the one-time token check.
     *
     * @param \stdClass $tx Transaction row.
     * @param int $now
     * @return bool Whether a callback was fired.
     */
    public static function maybe_fire_callback(\stdClass $tx, int $now): bool {
        if (
            $tx->status !== transaction_status::PENDING || $now - (int) $tx->timecreated < self::PIN_DELAY
                || self::callback_is_lost($tx->phone)
        ) {
            return false;
        }
        $url = \cache::make('paygw_mpesa', 'simulator')->get(self::key($tx->checkoutrequestid));
        if (!is_string($url)) {
            return false; // Cache lost: the scheduled STK Push Query will settle it instead.
        }
        parse_str((string) parse_url($url, PHP_URL_QUERY), $query);
        [$status, ] = callback_handler::create()->handle(
            json_encode(self::callback_payload($tx, $now)),
            (string) ($query['token'] ?? '')
        );
        return $status === 200;
    }

    /**
     * Callback body in Daraja's documented shape.
     *
     * @param \stdClass $tx
     * @param int $now
     * @return array
     */
    public static function callback_payload(\stdClass $tx, int $now): array {
        [$code, $desc] = self::outcome_for($tx->phone);
        $callback = [
            'MerchantRequestID' => $tx->merchantrequestid,
            'CheckoutRequestID' => $tx->checkoutrequestid,
            'ResultCode' => $code,
            'ResultDesc' => $desc,
        ];
        if ($code === 0) {
            $callback['CallbackMetadata'] = ['Item' => [
                ['Name' => 'Amount', 'Value' => (float) $tx->amount],
                ['Name' => 'MpesaReceiptNumber', 'Value' => 'SIM' . strtoupper(random_string(7))],
                ['Name' => 'Balance'],
                ['Name' => 'TransactionDate', 'Value' => (int) stk_credentials::timestamp($now)],
                ['Name' => 'PhoneNumber', 'Value' => (int) $tx->phone],
            ]];
        }
        return ['Body' => ['stkCallback' => $callback]];
    }

    /**
     * Cache key for a CheckoutRequestID.
     *
     * @param string $checkoutrequestid
     * @return string
     */
    private static function key(string $checkoutrequestid): string {
        return 'cb_' . sha1($checkoutrequestid);
    }
}
