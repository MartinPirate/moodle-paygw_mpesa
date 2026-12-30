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

use core_payment\helper;

/**
 * Moves a pending attempt to a final state exactly once.
 *
 * Shared by the callback endpoint and the STK Push Query fallback so both paths settle
 * payments identically. A per-transaction lock plus a re-read inside it makes concurrent
 * callback + query (or Safaricom retrying the callback) safe: only the first one wins.
 *
 * @package    paygw_mpesa
 * @copyright  2026 Martin Kiragu <sirmartins6@gmail.com>
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class transaction_finaliser {
    /** Outcome when the row was already final. */
    public const DUPLICATE = 'duplicate';

    /**
     * Constructor.
     *
     * @param \moodle_database $db
     * @param transaction_repository $repository
     * @param \core\clock $clock
     */
    public function __construct(
        /** @var \moodle_database Db. */
        private readonly \moodle_database $db,
        /** @var transaction_repository Repository. */
        private readonly transaction_repository $repository,
        /** @var \core\clock Clock. */
        private readonly \core\clock $clock,
    ) {
    }

    /**
     * Record a successful payment and deliver the order.
     *
     * @param int $transactionid
     * @param float|null $paidamount Amount Daraja says was paid (null from STK Query, which does not report it).
     * @param string|null $receipt M-Pesa receipt number.
     * @param string $resultdesc
     * @return string Resulting status, or DUPLICATE.
     */
    public function complete(int $transactionid, ?float $paidamount, ?string $receipt, string $resultdesc): string {
        return $this->with_lock($transactionid, function (\stdClass $tx) use ($paidamount, $receipt, $resultdesc): string {
            $now = $this->clock->time();
            if ($paidamount !== null && abs($paidamount - (float) $tx->amount) > 0.001) {
                $this->repository->update($tx->id, [
                    'status' => transaction_status::REJECTED,
                    'resultcode' => transaction_status::RESULT_SUCCESS,
                    'resultdesc' => sprintf(
                        'Amount mismatch: expected KES %d, M-Pesa reported KES %s',
                        $tx->amount,
                        format_float($paidamount, 2, false)
                    ),
                    'mpesareceipt' => $receipt,
                ], $now);
                log::warning("Transaction {$tx->id} rejected: paid amount does not match the requested amount");
                return transaction_status::REJECTED;
            }

            // Payment row, our status and enrolment succeed or fail together.
            $dbtransaction = $this->db->start_delegated_transaction();
            try {
                $paymentid = helper::save_payment(
                    (int) $tx->accountid,
                    $tx->component,
                    $tx->paymentarea,
                    (int) $tx->itemid,
                    (int) $tx->userid,
                    (float) $tx->amount,
                    $tx->currency,
                    'mpesa'
                );
                $this->repository->update($tx->id, [
                    'status' => transaction_status::COMPLETED,
                    'resultcode' => transaction_status::RESULT_SUCCESS,
                    'resultdesc' => $resultdesc,
                    'mpesareceipt' => $receipt,
                    'paymentid' => $paymentid,
                ], $now);
                helper::deliver_order($tx->component, $tx->paymentarea, (int) $tx->itemid, $paymentid, (int) $tx->userid);
                $dbtransaction->allow_commit();
            } catch (\Throwable $e) {
                log::warning("Transaction {$tx->id}: recording the payment failed, rolled back (" . get_class($e) . ')');
                $dbtransaction->rollback($e);
            }
            return transaction_status::COMPLETED;
        });
    }

    /**
     * Record a failure (cancelled, insufficient funds, timeout...).
     *
     * @param int $transactionid
     * @param int|null $resultcode
     * @param string $resultdesc
     * @param string $status Final status to set.
     * @return string Resulting status, or DUPLICATE.
     */
    public function fail(int $transactionid, ?int $resultcode, string $resultdesc, string $status): string {
        if (!transaction_status::is_final($status) || $status === transaction_status::COMPLETED) {
            throw new \coding_exception('fail() needs a final, non-completed status');
        }
        return $this->with_lock($transactionid, function (\stdClass $tx) use ($resultcode, $resultdesc, $status): string {
            $this->repository->update($tx->id, [
                'status' => $status,
                'resultcode' => $resultcode,
                'resultdesc' => $resultdesc,
            ], $this->clock->time());
            return $status;
        });
    }

    /**
     * Run $work on a freshly read, still-open row while holding its lock.
     *
     * @param int $transactionid
     * @param callable $work fn(\stdClass $tx): string
     * @return string
     */
    private function with_lock(int $transactionid, callable $work): string {
        $factory = \core\lock\lock_config::get_lock_factory('paygw_mpesa');
        $lock = $factory->get_lock('tx_' . $transactionid, 10);
        if (!$lock) {
            throw new \moodle_exception('error:locktimeout', 'paygw_mpesa');
        }
        try {
            $tx = $this->repository->get($transactionid);
            if (!$tx) {
                throw new \coding_exception("Unknown M-Pesa transaction {$transactionid}");
            }
            if (transaction_status::is_final($tx->status)) {
                return self::DUPLICATE;
            }
            return $work($tx);
        } finally {
            $lock->release();
        }
    }
}
