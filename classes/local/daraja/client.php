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

/**
 * Everything the plugin needs from Safaricom Daraja. Implemented by the real HTTP client,
 * the local simulator and the fake client used in PHPUnit.
 *
 * @package    paygw_mpesa
 * @copyright  2026 Martin Kiragu <sirmartins6@gmail.com>
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
interface client {

    /**
     * Send a Lipa na M-Pesa Online (STK Push) request.
     *
     * @param array $payload Built by {@see \paygw_mpesa\local\stk_push_request::build()}.
     * @return array Decoded Daraja response (MerchantRequestID, CheckoutRequestID, ResponseCode... or errorCode/errorMessage).
     * @throws daraja_exception On transport failure or an unparseable response.
     */
    public function stk_push(array $payload): array;

    /**
     * Ask Daraja for the outcome of an earlier STK push.
     *
     * @param array $payload Built by {@see \paygw_mpesa\local\stk_push_request::build_query()}.
     * @return array Decoded Daraja response (ResultCode/ResultDesc, or errorCode while still processing).
     * @throws daraja_exception On transport failure or an unparseable response.
     */
    public function stk_query(array $payload): array;
}
