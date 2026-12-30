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
use paygw_mpesa\local\daraja\client_factory;
use paygw_mpesa\local\gateway_config;
use paygw_mpesa\local\payment_initiator;
use paygw_mpesa\local\status_presenter;
use paygw_mpesa\local\transaction_repository;

/**
 * Sends the STK Push ("enter your M-Pesa PIN") to the payer's phone.
 *
 * @package    paygw_mpesa
 * @copyright  2026 Martin Kiragu <sirmartins6@gmail.com>
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class initiate_payment extends external_api {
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
            'phone' => new external_value(PARAM_TEXT, 'Kenyan mobile number as typed by the payer'),
        ]);
    }

    /**
     * Execute.
     *
     * @param string $component
     * @param string $paymentarea
     * @param int $itemid
     * @param string $phone
     * @return array
     */
    public static function execute(string $component, string $paymentarea, int $itemid, string $phone): array {
        global $DB, $USER;
        $params = self::validate_parameters(
            self::execute_parameters(),
            ['component' => $component, 'paymentarea' => $paymentarea, 'itemid' => $itemid, 'phone' => $phone]
        );
        self::validate_context(\context_system::instance());

        // Throws if the component does not offer this item, or M-Pesa is not enabled on its account.
        $payable = helper::get_payable($params['component'], $params['paymentarea'], $params['itemid']);
        $config = gateway_config::from_array(helper::get_gateway_configuration(
            $params['component'],
            $params['paymentarea'],
            $params['itemid'],
            'mpesa'
        ));
        $cost = helper::get_rounded_cost(
            $payable->get_amount(),
            $payable->get_currency(),
            helper::get_gateway_surcharge('mpesa')
        );

        $clock = \core\di::get(\core\clock::class);
        $initiator = new payment_initiator(client_factory::create($config), new transaction_repository($DB), $clock);
        $tx = $initiator->initiate(
            $config,
            $payable->get_account_id(),
            $params['component'],
            $params['paymentarea'],
            $params['itemid'],
            (int) $USER->id,
            $cost,
            $payable->get_currency(),
            $params['phone']
        );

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
