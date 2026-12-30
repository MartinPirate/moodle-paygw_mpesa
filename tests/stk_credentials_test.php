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

namespace paygw_mpesa;

use paygw_mpesa\local\stk_credentials;

#[\PHPUnit\Framework\Attributes\CoversClass(\paygw_mpesa\local\stk_credentials::class)]
/**
 * Tests for timestamp and password generation.
 *
 * @package    paygw_mpesa
 * @copyright  2026 Martin Kiragu <sirmartins6@gmail.com>
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 * @covers \paygw_mpesa\local\stk_credentials
 */
final class stk_credentials_test extends \basic_testcase {
    public function test_timestamp_is_east_africa_time(): void {
        // 2026-12-30 07:21:15 UTC is 10:21:15 in Nairobi (UTC+3, no DST).
        $unix = gmmktime(7, 21, 15, 12, 30, 2026);
        $this->assertSame('20261230102115', stk_credentials::timestamp($unix));
    }

    public function test_timestamp_rolls_over_midnight(): void {
        $unix = gmmktime(22, 30, 0, 12, 31, 2026);
        $this->assertSame('20270101013000', stk_credentials::timestamp($unix));
    }

    public function test_timestamp_ignores_server_timezone(): void {
        $original = date_default_timezone_get();
        date_default_timezone_set('America/New_York');
        try {
            $this->assertSame('20261230102115', stk_credentials::timestamp(gmmktime(7, 21, 15, 12, 30, 2026)));
        } finally {
            date_default_timezone_set($original);
        }
    }

    public function test_password_matches_daraja_formula(): void {
        // Placeholder passkey; the formula is what matters.
        $passkey = 'test-passkey-not-real';
        $password = stk_credentials::password('174379', $passkey, '20261230102115');
        $this->assertSame(base64_encode('174379' . $passkey . '20261230102115'), $password);
        $this->assertSame('174379' . $passkey . '20261230102115', base64_decode($password));
    }
}
