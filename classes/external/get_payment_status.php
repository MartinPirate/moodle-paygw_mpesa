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

namespace paygw_mpesa\external;

use core_external\external_api;
use core_external\external_function_parameters;
use core_external\external_single_structure;
use core_external\external_value;
use paygw_mpesa\local\account_config_loader;
use paygw_mpesa\local\simulator;
use paygw_mpesa\local\status_presenter;
use paygw_mpesa\local\transaction_repository;

/**
 * Polled by the payment modal every few seconds while the payer enters their PIN.
 *
 * @package    paygw_mpesa
 * @copyright  2026 Martin Kiragu <sirmartins6@gmail.com>
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class get_payment_status extends external_api {
    /**
     * Parameters.
     *
     * @return external_function_parameters
     */
    public static function execute_parameters(): external_function_parameters {
        return new external_function_parameters([
            'transactionid' => new external_value(PARAM_INT, 'Transaction id returned by paygw_mpesa_initiate_payment'),
        ]);
    }

    /**
     * Execute.
     *
     * @param int $transactionid
     * @return array
     */
    public static function execute(int $transactionid): array {
        global $DB, $USER;
        ['transactionid' => $transactionid] = self::validate_parameters(
            self::execute_parameters(),
            ['transactionid' => $transactionid]
        );
        self::validate_context(\context_system::instance());

        $repository = new transaction_repository($DB);
        // Scoped to the current user: nobody can poll someone else's payment.
        $tx = $repository->get_for_user($transactionid, (int) $USER->id);
        if (!$tx) {
            throw new \moodle_exception('error:unknowntransaction', 'paygw_mpesa');
        }

        $config = account_config_loader::for_account((int) $tx->accountid);
        if (
            $config && $config->is_simulator()
                && simulator::maybe_fire_callback($tx, \core\di::get(\core\clock::class)->time())
        ) {
            $tx = $repository->get_for_user($transactionid, (int) $USER->id);
        }
        return status_presenter::present($tx);
    }

    /**
     * Returns.
     *
     * @return external_single_structure
     */
    public static function execute_returns(): external_single_structure {
        return status_presenter::structure();
    }
}
