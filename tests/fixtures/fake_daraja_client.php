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

namespace paygw_mpesa;

use paygw_mpesa\local\daraja\client;
use paygw_mpesa\local\daraja\daraja_exception;

/**
 * Scriptable Daraja double for PHPUnit. Never touches the network.
 *
 * @package    paygw_mpesa
 * @copyright  2026 Martin Kiragu <sirmartins6@gmail.com>
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class fake_daraja_client implements client {
    /** @var array[] Payloads received by stk_push(). */
    public array $pushes = [];
    /** @var array[] Payloads received by stk_query(). */
    public array $queries = [];
    /** @var array<array|\Throwable> Queued push responses. */
    public array $pushresponses = [];
    /** @var array<array|\Throwable> Queued query responses. */
    public array $queryresponses = [];

    /**
     * Send an STK push (Lipa na M-Pesa Online) request.
     *
     * @param array $payload Daraja STK push payload.
     * @return array Decoded Daraja response.
     */
    public function stk_push(array $payload): array {
        $this->pushes[] = $payload;
        return $this->next($this->pushresponses, [
            'MerchantRequestID' => 'MR-' . count($this->pushes),
            'CheckoutRequestID' => 'ws_CO_TEST_' . count($this->pushes),
            'ResponseCode' => '0',
            'ResponseDescription' => 'Success. Request accepted for processing',
            'CustomerMessage' => 'Success. Request accepted for processing',
        ]);
    }

    /**
     * Query the status of an STK push.
     *
     * @param array $payload Daraja STK query payload.
     * @return array Decoded Daraja response.
     */
    public function stk_query(array $payload): array {
        $this->queries[] = $payload;
        return $this->next(
            $this->queryresponses,
            ['requestId' => 'x', 'errorCode' => '500.001.1001', 'errorMessage' => 'The transaction is being processed']
        );
    }

    /**
     * Pop the next queued response.
     *
     * @param array $queue
     * @param array $default
     * @return array
     */
    private function next(array &$queue, array $default): array {
        $response = $queue ? array_shift($queue) : $default;
        if ($response instanceof \Throwable) {
            throw $response;
        }
        return $response;
    }
}
