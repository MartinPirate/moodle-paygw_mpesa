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
 * Validated contents of a Daraja STK callback (Body.stkCallback).
 *
 * @package    paygw_mpesa
 * @copyright  2026 Martin Kiragu <sirmartins6@gmail.com>
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
final class stk_callback {
    /**
     * Constructor.
     *
     * @param string $merchantrequestid
     * @param string $checkoutrequestid
     * @param int $resultcode
     * @param string $resultdesc
     * @param float|null $amount Only on success.
     * @param string|null $receipt Only on success.
     * @param string|null $phone Only on success.
     */
    private function __construct(
        /** @var string Merchantrequestid. */
        public readonly string $merchantrequestid,
        /** @var string Checkoutrequestid. */
        public readonly string $checkoutrequestid,
        /** @var int Resultcode. */
        public readonly int $resultcode,
        /** @var string Resultdesc. */
        public readonly string $resultdesc,
        /** @var ?float Only on success. */
        public readonly ?float $amount,
        /** @var ?string Only on success. */
        public readonly ?string $receipt,
        /** @var ?string Only on success. */
        public readonly ?string $phone,
    ) {
    }

    /**
     * Parse and validate the raw JSON body Daraja posts.
     *
     * @param string $json
     * @return self
     * @throws invalid_callback_exception
     */
    public static function from_json(string $json): self {
        if ($json === '' || strlen($json) > 20000) {
            throw new invalid_callback_exception('empty or oversized body');
        }
        $data = json_decode($json, true);
        if (!is_array($data)) {
            throw new invalid_callback_exception('body is not JSON');
        }
        $cb = $data['Body']['stkCallback'] ?? null;
        if (!is_array($cb)) {
            throw new invalid_callback_exception('missing Body.stkCallback');
        }
        $checkout = $cb['CheckoutRequestID'] ?? null;
        $merchant = $cb['MerchantRequestID'] ?? null;
        if (!is_string($checkout) || !preg_match('/^[A-Za-z0-9_\-]{1,100}$/', $checkout)) {
            throw new invalid_callback_exception('invalid CheckoutRequestID');
        }
        if (!is_string($merchant) || strlen($merchant) > 100) {
            throw new invalid_callback_exception('invalid MerchantRequestID');
        }
        if (!isset($cb['ResultCode']) || !is_numeric($cb['ResultCode'])) {
            throw new invalid_callback_exception('invalid ResultCode');
        }
        $resultcode = (int) $cb['ResultCode'];
        $resultdesc = is_string($cb['ResultDesc'] ?? null) ? $cb['ResultDesc'] : '';

        $amount = $receipt = $phone = null;
        if ($resultcode === transaction_status::RESULT_SUCCESS) {
            $items = $cb['CallbackMetadata']['Item'] ?? null;
            if (!is_array($items)) {
                throw new invalid_callback_exception('successful callback without CallbackMetadata');
            }
            $meta = [];
            foreach ($items as $item) {
                if (is_array($item) && isset($item['Name']) && is_string($item['Name']) && array_key_exists('Value', $item)) {
                    $meta[$item['Name']] = $item['Value'];
                }
            }
            if (!isset($meta['Amount']) || !is_numeric($meta['Amount'])) {
                throw new invalid_callback_exception('successful callback without Amount');
            }
            if (!isset($meta['MpesaReceiptNumber']) || !preg_match('/^[A-Z0-9]{6,30}$/', (string) $meta['MpesaReceiptNumber'])) {
                throw new invalid_callback_exception('successful callback without a valid MpesaReceiptNumber');
            }
            $amount = (float) $meta['Amount'];
            $receipt = (string) $meta['MpesaReceiptNumber'];
            $phone = isset($meta['PhoneNumber']) ? (string) $meta['PhoneNumber'] : null;
        }
        return new self($merchant, $checkout, $resultcode, $resultdesc, $amount, $receipt, $phone);
    }
}
