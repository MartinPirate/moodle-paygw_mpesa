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
use core_payment\helper;
use paygw_mpesa\local\gateway_config;

/**
 * What the payment modal needs before the payer types a number: amount and environment.
 *
 * @package    paygw_mpesa
 * @copyright  2026 Martin Kiragu <sirmartins6@gmail.com>
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class get_config_for_js extends external_api {
    /**
     * Parameters.
     *
     * @return external_function_parameters
     */
    public static function execute_parameters(): external_function_parameters {
        return new external_function_parameters([
            'component' => new external_value(PARAM_COMPONENT, 'Component'),
            'paymentarea' => new external_value(PARAM_AREA, 'Payment area in the component'),
            'itemid' => new external_value(PARAM_INT, 'An identifier for payment area in the component'),
        ]);
    }

    /**
     * Execute.
     *
     * @param string $component
     * @param string $paymentarea
     * @param int $itemid
     * @return array
     */
    public static function execute(string $component, string $paymentarea, int $itemid): array {
        ['component' => $component, 'paymentarea' => $paymentarea, 'itemid' => $itemid] = self::validate_parameters(
            self::execute_parameters(),
            ['component' => $component, 'paymentarea' => $paymentarea, 'itemid' => $itemid]
        );
        self::validate_context(\context_system::instance());

        $config = gateway_config::from_array(helper::get_gateway_configuration($component, $paymentarea, $itemid, 'mpesa'));
        $payable = helper::get_payable($component, $paymentarea, $itemid);
        $cost = helper::get_rounded_cost($payable->get_amount(), $payable->get_currency(), helper::get_gateway_surcharge('mpesa'));
        $amount = \paygw_mpesa\local\payment_initiator::whole_shillings($cost);
        return [
            'amount' => $amount,
            'cost' => helper::get_cost_as_string((float) $amount, $payable->get_currency()),
            'currency' => $payable->get_currency(),
            'simulator' => $config->is_simulator(),
        ];
    }

    /**
     * Returns.
     *
     * @return external_single_structure
     */
    public static function execute_returns(): external_single_structure {
        return new external_single_structure([
            'amount' => new external_value(PARAM_INT, 'Whole shillings to be requested'),
            'cost' => new external_value(PARAM_TEXT, 'Formatted amount'),
            'currency' => new external_value(PARAM_ALPHA, 'Currency'),
            'simulator' => new external_value(PARAM_BOOL, 'Whether the account runs in simulator mode'),
        ]);
    }
}
