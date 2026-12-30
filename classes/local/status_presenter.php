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
 * Turns a transaction row into what the payment modal shows. Shared by both external functions.
 *
 * @package    paygw_mpesa
 * @copyright  2026 Martin Kiragu <sirmartins6@gmail.com>
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
final class status_presenter {
    /**
     * External-function return structure.
     *
     * @return \core_external\external_single_structure
     */
    public static function structure(): \core_external\external_single_structure {
        return new \core_external\external_single_structure([
            'transactionid' => new \core_external\external_value(PARAM_INT, 'Transaction id'),
            'status' => new \core_external\external_value(
                PARAM_ALPHA,
                'initiating, pending, completed, failed, cancelled, expired or rejected'
            ),
            'final' => new \core_external\external_value(PARAM_BOOL, 'Whether the status will not change any more'),
            'message' => new \core_external\external_value(PARAM_TEXT, 'Message for the payer'),
            'phone' => new \core_external\external_value(PARAM_TEXT, 'Masked phone number'),
            'amount' => new \core_external\external_value(PARAM_TEXT, 'Amount requested, formatted'),
            'receipt' => new \core_external\external_value(PARAM_ALPHANUM, 'M-Pesa receipt number', VALUE_DEFAULT, ''),
        ]);
    }

    /**
     * Present a row.
     *
     * @param \stdClass $tx
     * @return array
     */
    public static function present(\stdClass $tx): array {
        return [
            'transactionid' => (int) $tx->id,
            'status' => $tx->status,
            'final' => transaction_status::is_final($tx->status),
            'message' => self::message($tx),
            'phone' => phone_number::mask($tx->phone),
            'amount' => \core_payment\helper::get_cost_as_string((float) $tx->amount, $tx->currency),
            'receipt' => (string) ($tx->mpesareceipt ?? ''),
        ];
    }

    /**
     * Payer-facing message.
     *
     * @param \stdClass $tx
     * @return string
     */
    private static function message(\stdClass $tx): string {
        return match ($tx->status) {
            transaction_status::COMPLETED => get_string('status:completed', 'paygw_mpesa', $tx->mpesareceipt ?: '-'),
            transaction_status::CANCELLED => get_string('status:cancelled', 'paygw_mpesa'),
            transaction_status::EXPIRED => get_string('status:expired', 'paygw_mpesa'),
            transaction_status::REJECTED => get_string('status:rejected', 'paygw_mpesa'),
            transaction_status::FAILED => get_string('status:failed', 'paygw_mpesa', s((string) $tx->resultdesc)),
            default => get_string('status:pending', 'paygw_mpesa'),
        };
    }
}
