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

use paygw_mpesa\local\daraja\client_factory;
use paygw_mpesa\local\daraja\simulator_client;
use paygw_mpesa\local\simulator;

defined('MOODLE_INTERNAL') || die();

require_once(__DIR__ . '/fixtures/mpesa_testcase.php');

/**
 * Tests for the local simulator mode.
 *
 * @package    paygw_mpesa
 * @copyright  2026 Martin Kiragu <sirmartins6@gmail.com>
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 * @covers \paygw_mpesa\local\simulator
 * @covers \paygw_mpesa\local\daraja\simulator_client
 */
#[\PHPUnit\Framework\Attributes\CoversClass(\paygw_mpesa\local\simulator::class)]
#[\PHPUnit\Framework\Attributes\CoversClass(\paygw_mpesa\local\daraja\simulator_client::class)]
final class simulator_test extends mpesa_testcase {
    public function test_simulated_flow_settles_through_callback_code(): void {
        $this->setup_fee_course(['environment' => 'simulator']);
        $this->setUser($this->student);
        $clock = $this->mock_clock_with_frozen();

        $this->assertInstanceOf(
            simulator_client::class,
            client_factory::create(\paygw_mpesa\local\account_config_loader::for_account($this->accountid))
        );
        $result = external\initiate_payment::execute('enrol_fee', 'fee', (int) $this->instance->id, '0712345678');
        $this->assertSame('pending', $result['status']);

        // Before the simulated PIN delay nothing happens.
        $this->assertSame('pending', external\get_payment_status::execute($result['transactionid'])['status']);
        $clock->bump(simulator::PIN_DELAY + 1);
        $status = external\get_payment_status::execute($result['transactionid']);

        $this->assertSame('completed', $status['status']);
        $this->assertStringStartsWith('SIM', $status['receipt']);
        $this->assertTrue($this->is_enrolled());
    }

    public function test_outcomes_by_phone_suffix(): void {
        $this->assertSame(1032, simulator::outcome_for('254712341032')[0]);
        $this->assertSame(1, simulator::outcome_for('254712340001')[0]);
        $this->assertSame(0, simulator::outcome_for('254712345678')[0]);
        $this->assertTrue(simulator::callback_is_lost('254712341037'));
    }
}
