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
 * Loads an account's M-Pesa configuration from core_payment.
 *
 * @package    paygw_mpesa
 * @copyright  2026 Martin Kiragu <sirmartins6@gmail.com>
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
final class account_config_loader {

    /**
     * Config for an account, or null when the account is deleted or M-Pesa is not enabled on it.
     *
     * @param int $accountid
     * @return gateway_config|null
     */
    public static function for_account(int $accountid): ?gateway_config {
        global $DB;
        $record = $DB->get_record('payment_gateways', ['accountid' => $accountid, 'gateway' => 'mpesa', 'enabled' => 1]);
        if (!$record || !$DB->record_exists('payment_accounts', ['id' => $accountid, 'archived' => 0])) {
            return null;
        }
        $config = json_decode((string) $record->config, true);
        return gateway_config::from_array(is_array($config) ? $config : []);
    }
}
