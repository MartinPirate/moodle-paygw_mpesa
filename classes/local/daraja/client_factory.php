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

namespace paygw_mpesa\local\daraja;

use paygw_mpesa\local\gateway_config;

/**
 * Picks the Daraja client for an account's environment.
 *
 * Tests swap in a fake with {@see set_test_client()}; that hook refuses to work outside PHPUnit.
 *
 * @package    paygw_mpesa
 * @copyright  2026 Martin Kiragu <sirmartins6@gmail.com>
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
final class client_factory {

    /** @var client|null Test double. */
    private static ?client $testclient = null;

    /**
     * Client for a config.
     *
     * @param gateway_config $config
     * @return client
     */
    public static function create(gateway_config $config): client {
        if (self::$testclient !== null) {
            return self::$testclient;
        }
        if ($config->is_simulator()) {
            return new simulator_client();
        }
        return new http_client($config);
    }

    /**
     * Install (or clear with null) a test double. PHPUnit only.
     *
     * @param client|null $client
     */
    public static function set_test_client(?client $client): void {
        if (!defined('PHPUNIT_TEST') || !PHPUNIT_TEST) {
            throw new \coding_exception('client_factory::set_test_client() is for PHPUnit only');
        }
        self::$testclient = $client;
    }
}
