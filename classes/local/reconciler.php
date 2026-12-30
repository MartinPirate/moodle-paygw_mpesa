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

use paygw_mpesa\local\daraja\client;
use paygw_mpesa\local\daraja\daraja_exception;

/**
 * STK Push Query fallback for payments whose callback never arrived.
 *
 * Safaricom callbacks get lost (public URL down, proxy timeouts, deploys). Every pending
 * attempt older than a grace period is queried; success settles it through the same
 * {@see transaction_finaliser} the callback uses, failures close it, and anything still
 * unresolved after the expiry window is marked expired.
 *
 * @package    paygw_mpesa
 * @copyright  2026 Martin Kiragu <sirmartins6@gmail.com>
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class reconciler {
    /** Daraja errorCode while the customer has not answered yet. */
    public const STILL_PROCESSING = '500.001.1001';

    /** @var \Closure fn(gateway_config): client */
    private \Closure $clientfor;

    /** @var \Closure fn(int $accountid): ?gateway_config */
    private \Closure $configfor;

    /**
     * Constructor.
     *
     * @param transaction_repository $repository
     * @param transaction_finaliser $finaliser
     * @param callable $clientfor Builds the Daraja client for an account config.
     * @param callable $configfor Loads an account's config, or null if the account/gateway is gone.
     * @param \core\clock $clock
     */
    public function __construct(
        /** @var transaction_repository Repository. */
        private readonly transaction_repository $repository,
        /** @var transaction_finaliser Finaliser. */
        private readonly transaction_finaliser $finaliser,
        callable $clientfor,
        callable $configfor,
        /** @var \core\clock Clock. */
        private readonly \core\clock $clock,
    ) {
        $this->clientfor = \Closure::fromCallable($clientfor);
        $this->configfor = \Closure::fromCallable($configfor);
    }

    /**
     * Query and settle stale pending payments.
     *
     * @param int $graceseconds Leave younger attempts to the callback.
     * @param int $expireafter Give up on attempts older than this.
     * @param int $limit Max rows per run.
     * @return array<string,int> Counters: checked, completed, failed, expired, pending, errors.
     */
    public function run(int $graceseconds, int $expireafter, int $limit = 100): array {
        $stats = ['checked' => 0, 'completed' => 0, 'failed' => 0, 'expired' => 0, 'pending' => 0, 'errors' => 0];
        $now = $this->clock->time();
        foreach ($this->repository->find_pending_created_before($now - $graceseconds, $limit) as $tx) {
            $stats['checked']++;
            $stats[$this->reconcile_one($tx, $now, $expireafter)]++;
        }
        return $stats;
    }

    /**
     * Reconcile one row.
     *
     * @param \stdClass $tx
     * @param int $now
     * @param int $expireafter
     * @return string Counter name.
     */
    private function reconcile_one(\stdClass $tx, int $now, int $expireafter): string {
        $tooold = ($now - (int) $tx->timecreated) >= $expireafter;
        $config = ($this->configfor)((int) $tx->accountid);
        if ($config === null) {
            return $tooold ? $this->expire($tx, 'Payment account or M-Pesa gateway no longer available') : 'errors';
        }

        try {
            /** @var client $client */
            $client = ($this->clientfor)($config);
            $this->repository->increment_query_count((int) $tx->id);
            $response = $client->stk_query(stk_push_request::build_query($config, $tx->checkoutrequestid, $now));
        } catch (daraja_exception $e) {
            log::warning("STK query for transaction {$tx->id} failed: " . $e->debuginfo);
            return $tooold ? $this->expire($tx, 'No result from M-Pesa') : 'errors';
        }

        if (isset($response['ResultCode']) && is_numeric($response['ResultCode'])) {
            $code = (int) $response['ResultCode'];
            $desc = clean_param((string) ($response['ResultDesc'] ?? ''), PARAM_TEXT);
            if ($code === transaction_status::RESULT_SUCCESS) {
                // STK Query does not return the amount or receipt; the query itself is authenticated
                // server-to-Safaricom for this exact CheckoutRequestID, so the stored amount stands.
                $outcome = $this->finaliser->complete((int) $tx->id, null, null, $desc);
                return $outcome === transaction_status::COMPLETED ? 'completed' : 'pending';
            }
            $this->finaliser->fail((int) $tx->id, $code, $desc, transaction_status::from_failure_code($code));
            return 'failed';
        }

        // Still waiting on the customer, or a transient Daraja error.
        return $tooold ? $this->expire($tx, 'No result from M-Pesa') : 'pending';
    }

    /**
     * Close an attempt that never resolved.
     *
     * @param \stdClass $tx
     * @param string $reason
     * @return string
     */
    private function expire(\stdClass $tx, string $reason): string {
        $this->finaliser->fail((int) $tx->id, null, $reason, transaction_status::EXPIRED);
        return 'expired';
    }
}
