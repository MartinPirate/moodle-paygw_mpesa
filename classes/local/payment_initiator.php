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
 * Starts a Lipa na M-Pesa Online payment: records the attempt, sends the STK push, stores Daraja's IDs.
 *
 * @package    paygw_mpesa
 * @copyright  2026 Martin Kiragu <sirmartins6@gmail.com>
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class payment_initiator {
    /** Max STK pushes one user may start per window (stops prompt-spamming a phone). */
    public const RATE_LIMIT = 5;
    /** Rate-limit window in seconds. */
    public const RATE_WINDOW = 600;

    /**
     * Constructor.
     *
     * @param client $client Daraja client (real, simulator or fake).
     * @param transaction_repository $repository
     * @param \core\clock $clock
     */
    public function __construct(
        /** @var client Daraja client (real, simulator or fake). */
        private readonly client $client,
        /** @var transaction_repository Repository. */
        private readonly transaction_repository $repository,
        /** @var \core\clock Clock. */
        private readonly \core\clock $clock,
    ) {
    }

    /**
     * Send the STK push.
     *
     * @param gateway_config $config Account configuration.
     * @param int $accountid core_payment account id.
     * @param string $component Payable component.
     * @param string $paymentarea
     * @param int $itemid
     * @param int $userid Payer.
     * @param float $cost Amount due including surcharge, in KES.
     * @param string $currency Must be KES.
     * @param string $phoneinput Raw phone number as typed.
     * @return \stdClass The transaction row (status pending or failed).
     * @throws \moodle_exception For invalid input or configuration.
     */
    public function initiate(
        gateway_config $config,
        int $accountid,
        string $component,
        string $paymentarea,
        int $itemid,
        int $userid,
        float $cost,
        string $currency,
        string $phoneinput
    ): \stdClass {
        if ($currency !== 'KES') {
            throw new \moodle_exception('error:currency', 'paygw_mpesa');
        }
        if (!$config->is_complete()) {
            throw new \moodle_exception('error:notconfigured', 'paygw_mpesa');
        }
        $msisdn = phone_number::normalise($phoneinput);
        if ($msisdn === null) {
            throw new \moodle_exception('error:invalidphone', 'paygw_mpesa');
        }
        $now = $this->clock->time();
        if ($this->repository->count_recent_for_user($userid, $now - self::RATE_WINDOW) >= self::RATE_LIMIT) {
            throw new \moodle_exception('error:ratelimited', 'paygw_mpesa');
        }
        $amount = self::whole_shillings($cost);
        if ($amount < 1) {
            throw new \moodle_exception('error:amount', 'paygw_mpesa');
        }

        $token = random_string(40);
        $tx = $this->repository->create([
            'userid' => $userid,
            'accountid' => $accountid,
            'component' => $component,
            'paymentarea' => $paymentarea,
            'itemid' => $itemid,
            'amount' => $amount,
            'currency' => $currency,
            'phone' => $msisdn,
            'callbacktoken' => hash('sha256', $token),
        ], $now);

        $payload = stk_push_request::build(
            $config,
            $amount,
            $msisdn,
            self::callback_url($token),
            'Moodle ' . $tx->id,
            'Course fee',
            $now
        );

        try {
            $response = $this->client->stk_push($payload);
        } catch (daraja_exception $e) {
            log::warning("STK push for transaction {$tx->id} failed: " . $e->debuginfo);
            return $this->mark_failed($tx, null, get_string('error:unreachable', 'paygw_mpesa'));
        }

        $checkout = $response['CheckoutRequestID'] ?? null;
        if ((string) ($response['ResponseCode'] ?? '') !== '0' || !is_string($checkout) || $checkout === '') {
            $desc = (string) ($response['errorMessage'] ?? $response['ResponseDescription'] ?? 'STK push rejected');
            log::warning("STK push for transaction {$tx->id} rejected by Daraja: " . clean_param($desc, PARAM_TEXT));
            return $this->mark_failed($tx, null, clean_param($desc, PARAM_TEXT));
        }

        $fields = [
            'status' => transaction_status::PENDING,
            'checkoutrequestid' => clean_param($checkout, PARAM_ALPHANUMEXT),
            'merchantrequestid' => clean_param((string) ($response['MerchantRequestID'] ?? ''), PARAM_ALPHANUMEXT),
        ];
        $this->repository->update($tx->id, $fields, $this->clock->time());
        return $this->repository->get($tx->id);
    }

    /**
     * Daraja only takes whole shillings: round up so we never under-charge.
     *
     * @param float $cost
     * @return int
     */
    public static function whole_shillings(float $cost): int {
        return (int) ceil(round($cost, 2));
    }

    /**
     * Absolute callback URL carrying this attempt's one-time token.
     *
     * @param string $token
     * @return string
     */
    public static function callback_url(string $token): string {
        return (new \moodle_url('/payment/gateway/mpesa/callback.php', ['token' => $token]))->out(false);
    }

    /**
     * Mark an attempt failed before it ever reached the phone.
     *
     * @param \stdClass $tx
     * @param int|null $code
     * @param string $desc
     * @return \stdClass
     */
    private function mark_failed(\stdClass $tx, ?int $code, string $desc): \stdClass {
        $this->repository->update($tx->id, [
            'status' => transaction_status::FAILED,
            'resultcode' => $code,
            'resultdesc' => $desc,
        ], $this->clock->time());
        return $this->repository->get($tx->id);
    }
}
