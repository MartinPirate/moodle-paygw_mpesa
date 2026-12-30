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

/**
 * Site-wide settings for the M-Pesa payment gateway.
 *
 * Credentials live on each payment account (Site administration > Payments > Payment accounts);
 * the settings here only cover what core offers every gateway (surcharge) plus our timeouts.
 *
 * @package    paygw_mpesa
 * @copyright  2026 Martin Kiragu <sirmartins6@gmail.com>
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

defined('MOODLE_INTERNAL') || die();

if ($ADMIN->fulltree) {
    $settings->add(new admin_setting_heading(
        'paygw_mpesa_settings',
        '',
        get_string('pluginname_desc', 'paygw_mpesa')
    ));

    \core_payment\helper::add_common_gateway_settings($settings, 'paygw_mpesa');

    $settings->add(new admin_setting_configduration(
        'paygw_mpesa/expireafter',
        get_string('expireafter', 'paygw_mpesa'),
        get_string('expireafter_desc', 'paygw_mpesa'),
        HOURSECS,
        MINSECS
    ));
}
