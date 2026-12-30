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
 * Applies a validated STK callback to the matching pending transaction.
 *
 * @package    paygw_mpesa
 * @copyright  2026 Martin Kiragu <sirmartins6@gmail.com>
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class callback_processor {
    /** No pending transaction has this CheckoutRequestID. */
    public const UNKNOWN = 'unknown';
    /** The per-attempt callback token was missing or wrong. */
    public const FORBIDDEN = 'forbidden';

    /**
     * Constructor.
     *
     * @param transaction_repository $repository
     * @param transaction_finaliser $finaliser
     */
    public function __construct(
        /** @var transaction_repository Repository. */
        private readonly transaction_repository $repository,
        /** @var transaction_finaliser Finaliser. */
        private readonly transaction_finaliser $finaliser,
    ) {
    }

    /**
     * Process a callback.
     *
     * @param stk_callback $callback
     * @param string $token Raw token from the callback URL.
     * @return string A transaction_status value, transaction_finaliser::DUPLICATE, UNKNOWN or FORBIDDEN.
     */
    public function process(stk_callback $callback, string $token): string {
        $tx = $this->repository->get_by_checkout_id($callback->checkoutrequestid);
        if (!$tx) {
            log::warning('Callback for unknown CheckoutRequestID ignored');
            return self::UNKNOWN;
        }
        if ($token === '' || !hash_equals($tx->callbacktoken, hash('sha256', $token))) {
            log::warning("Callback for transaction {$tx->id} rejected: bad callback token");
            return self::FORBIDDEN;
        }
        if (!empty($tx->merchantrequestid) && $tx->merchantrequestid !== $callback->merchantrequestid) {
            log::warning("Callback for transaction {$tx->id} rejected: MerchantRequestID mismatch");
            return self::FORBIDDEN;
        }
        if ($callback->resultcode === transaction_status::RESULT_SUCCESS) {
            return $this->finaliser->complete((int) $tx->id, $callback->amount, $callback->receipt, $callback->resultdesc);
        }
        return $this->finaliser->fail(
            (int) $tx->id,
            $callback->resultcode,
            $callback->resultdesc,
            transaction_status::from_failure_code($callback->resultcode)
        );
    }
}
