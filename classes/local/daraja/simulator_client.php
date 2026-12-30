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

namespace paygw_mpesa\local\daraja;

use paygw_mpesa\local\simulator;

/**
 * SIMULATOR ONLY. Pretends to be Daraja so the whole flow can be demonstrated without
 * Safaricom credentials. Never contacts the network.
 *
 * @package    paygw_mpesa
 * @copyright  2026 Martin Kiragu <sirmartins6@gmail.com>
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class simulator_client implements client {
    /**
     * Send an STK push (Lipa na M-Pesa Online) request.
     *
     * @param array $payload Daraja STK push payload.
     * @return array Decoded Daraja response.
     */
    public function stk_push(array $payload): array {
        foreach (['BusinessShortCode', 'Password', 'Timestamp', 'Amount', 'PhoneNumber', 'CallBackURL'] as $field) {
            if (empty($payload[$field])) {
                return ['requestId' => 'SIM-' . random_string(8), 'errorCode' => '400.002.02',
                    'errorMessage' => "Bad Request - Invalid {$field}"];
            }
        }
        $checkout = 'ws_CO_SIM_' . date('dmYHis') . random_string(6);
        simulator::remember_callback($checkout, $payload['CallBackURL']);
        return [
            'MerchantRequestID' => 'SIM-' . random_string(10),
            'CheckoutRequestID' => $checkout,
            'ResponseCode' => '0',
            'ResponseDescription' => 'Success. Request accepted for processing (simulator)',
            'CustomerMessage' => 'Success. Request accepted for processing (simulator)',
        ];
    }

    /**
     * Query the status of an STK push.
     *
     * @param array $payload Daraja STK query payload.
     * @return array Decoded Daraja response.
     */
    public function stk_query(array $payload): array {
        global $DB;
        $record = $DB->get_record('paygw_mpesa_transactions', ['checkoutrequestid' => $payload['CheckoutRequestID'] ?? '']);
        if (!$record) {
            return ['requestId' => 'SIM', 'errorCode' => '400.002.02', 'errorMessage' => 'Bad Request - Invalid CheckoutRequestID'];
        }
        [$code, $desc] = simulator::outcome_for($record->phone);
        return [
            'ResponseCode' => '0',
            'ResponseDescription' => 'The service request has been accepted successsfully',
            'MerchantRequestID' => $record->merchantrequestid,
            'CheckoutRequestID' => $record->checkoutrequestid,
            'ResultCode' => (string) $code,
            'ResultDesc' => $desc,
        ];
    }
}
