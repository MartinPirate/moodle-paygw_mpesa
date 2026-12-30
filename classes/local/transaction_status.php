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
 * Transaction states stored in paygw_mpesa_transactions.status.
 *
 * initiating -> pending -> completed | failed | cancelled | expired | rejected
 *
 * @package    paygw_mpesa
 * @copyright  2026 Martin Kiragu <sirmartins6@gmail.com>
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
final class transaction_status {
    /** Row written, STK push not yet accepted by Daraja. */
    public const INITIATING = 'initiating';
    /** STK prompt is on the customer's phone; waiting for callback or query. */
    public const PENDING = 'pending';
    /** Money received and the order delivered. */
    public const COMPLETED = 'completed';
    /** Daraja reported a failure (insufficient funds, wrong PIN, push rejected...). */
    public const FAILED = 'failed';
    /** Customer dismissed the prompt (ResultCode 1032). */
    public const CANCELLED = 'cancelled';
    /** No result arrived in time. */
    public const EXPIRED = 'expired';
    /** Daraja said success but the amount did not match what we asked for. Needs manual review. */
    public const REJECTED = 'rejected';

    /** Daraja ResultCode for success. */
    public const RESULT_SUCCESS = 0;
    /** Daraja ResultCode: request cancelled by user. */
    public const RESULT_CANCELLED = 1032;
    /** Daraja ResultCode: DS timeout, user could not be reached. */
    public const RESULT_TIMEOUT = 1037;

    /**
     * Whether a status is final (no further transitions allowed).
     *
     * @param string $status
     * @return bool
     */
    public static function is_final(string $status): bool {
        return in_array($status, [self::COMPLETED, self::FAILED, self::CANCELLED, self::EXPIRED, self::REJECTED], true);
    }

    /**
     * Status a non-zero Daraja ResultCode maps to.
     *
     * @param int $resultcode
     * @return string
     */
    public static function from_failure_code(int $resultcode): string {
        return $resultcode === self::RESULT_CANCELLED ? self::CANCELLED : self::FAILED;
    }
}
