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
use paygw_mpesa\local\daraja\daraja_exception;
use paygw_mpesa\local\gateway_config;
use paygw_mpesa\local\payment_initiator;
use paygw_mpesa\local\transaction_repository;
use paygw_mpesa\local\transaction_status;

defined('MOODLE_INTERNAL') || die();

require_once(__DIR__ . '/fixtures/mpesa_testcase.php');

#[\PHPUnit\Framework\Attributes\CoversClass(\paygw_mpesa\local\payment_initiator::class)]
#[\PHPUnit\Framework\Attributes\CoversClass(\paygw_mpesa\external\initiate_payment::class)]
#[\PHPUnit\Framework\Attributes\CoversClass(\paygw_mpesa\external\get_payment_status::class)]
#[\PHPUnit\Framework\Attributes\CoversClass(\paygw_mpesa\external\get_config_for_js::class)]
/**
 * Tests for starting an STK push, and the external functions around it.
 *
 * @package    paygw_mpesa
 * @copyright  2026 Martin Kiragu <sirmartins6@gmail.com>
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 * @covers \paygw_mpesa\local\payment_initiator
 * @covers \paygw_mpesa\external\initiate_payment
 * @covers \paygw_mpesa\external\get_payment_status
 * @covers \paygw_mpesa\external\get_config_for_js
 */
final class payment_initiator_test extends mpesa_testcase {
    /** @var fake_daraja_client */
    private fake_daraja_client $client;

    protected function setUp(): void {
        parent::setUp();
        $this->setup_fee_course();
        $this->client = new fake_daraja_client();
    }

    /**
     * Initiator wired to the fake client.
     *
     * @return payment_initiator
     */
    private function initiator(): payment_initiator {
        global $DB;
        return new payment_initiator($this->client, new transaction_repository($DB), \core\di::get(\core\clock::class));
    }

    /**
     * Config fixture.
     *
     * @return gateway_config
     */
    private function config(): gateway_config {
        return gateway_config::from_array(['environment' => 'sandbox', 'shortcode' => '174379', 'passkey' => 'pk',
            'consumerkey' => 'k', 'consumersecret' => 's']);
    }

    /**
     * Start a payment for the fixture student.
     *
     * @param string $phone
     * @param float $cost
     * @return \stdClass
     */
    private function initiate(string $phone = '0712 345 678', float $cost = 1500): \stdClass {
        return $this->initiator()->initiate(
            $this->config(),
            $this->accountid,
            'enrol_fee',
            'fee',
            (int) $this->instance->id,
            (int) $this->student->id,
            $cost,
            'KES',
            $phone
        );
    }

    public function test_accepted_push_is_pending_with_checkout_id(): void {
        $tx = $this->initiate();

        $this->assertSame(transaction_status::PENDING, $tx->status);
        $this->assertSame('ws_CO_TEST_1', $tx->checkoutrequestid);
        $this->assertSame('MR-1', $tx->merchantrequestid);
        $this->assertSame('254712345678', $tx->phone);
        $payload = $this->client->pushes[0];
        $this->assertSame(1500, $payload['Amount']);
        $this->assertSame('254712345678', $payload['PhoneNumber']);
        // Callback URL carries a one-time token whose sha256 is what we store.
        parse_str(parse_url($payload['CallBackURL'], PHP_URL_QUERY), $query);
        $this->assertSame(40, strlen($query['token']));
        $this->assertSame(hash('sha256', $query['token']), $tx->callbacktoken);
        $this->assertStringContainsString('/payment/gateway/mpesa/callback.php', $payload['CallBackURL']);
    }

    public function test_fractional_cost_is_rounded_up(): void {
        $tx = $this->initiate('0712345678', 1500.40);
        $this->assertEquals(1501, $tx->amount);
        $this->assertSame(1501, $this->client->pushes[0]['Amount']);
    }

    public function test_rejected_push_marks_failed(): void {
        $this->client->pushresponses[] = [
            'requestId' => 'r', 'errorCode' => '400.002.02', 'errorMessage' => 'Bad Request - Invalid PhoneNumber',
        ];
        $tx = $this->initiate();
        $this->assertSame(transaction_status::FAILED, $tx->status);
        $this->assertSame('Bad Request - Invalid PhoneNumber', $tx->resultdesc);
        $this->assertNull($tx->checkoutrequestid);
    }

    public function test_unreachable_daraja_marks_failed(): void {
        $this->client->pushresponses[] = new daraja_exception('Could not reach Daraja');
        $tx = $this->initiate();
        $this->assertSame(transaction_status::FAILED, $tx->status);
        $this->assertSame(get_string('error:unreachable', 'paygw_mpesa'), $tx->resultdesc);
    }

    public function test_invalid_phone_never_calls_daraja(): void {
        try {
            $this->initiate('0201234567');
            $this->fail('Expected exception');
        } catch (\moodle_exception $e) {
            $this->assertSame('error:invalidphone', $e->errorcode);
        }
        $this->assertCount(0, $this->client->pushes);
    }

    public function test_non_kes_currency_is_refused(): void {
        $this->expectExceptionMessage(get_string('error:currency', 'paygw_mpesa'));
        $this->initiator()->initiate(
            $this->config(),
            $this->accountid,
            'enrol_fee',
            'fee',
            (int) $this->instance->id,
            (int) $this->student->id,
            10,
            'USD',
            '0712345678'
        );
    }

    public function test_rate_limit(): void {
        for ($i = 0; $i < payment_initiator::RATE_LIMIT; $i++) {
            $this->initiate();
        }
        $this->expectExceptionMessage(get_string('error:ratelimited', 'paygw_mpesa'));
        $this->initiate();
    }

    public function test_external_functions_end_to_end(): void {
        $this->setUser($this->student);
        client_factory::set_test_client($this->client);
        try {
            $config = external\get_config_for_js::execute('enrol_fee', 'fee', (int) $this->instance->id);
            $this->assertSame(1500, $config['amount']);
            $this->assertFalse($config['simulator']);

            $result = external\initiate_payment::execute('enrol_fee', 'fee', (int) $this->instance->id, '+254 712 345 678');
            $result = \core_external\external_api::clean_returnvalue(external\initiate_payment::execute_returns(), $result);
            $this->assertSame('pending', $result['status']);
            $this->assertSame('2547•••••678', $result['phone']);

            $status = external\get_payment_status::execute($result['transactionid']);
            $this->assertSame('pending', $status['status']);
            $this->assertFalse($status['final']);
        } finally {
            client_factory::set_test_client(null);
        }
    }

    public function test_cannot_poll_someone_elses_payment(): void {
        $tx = $this->create_pending();
        $this->setUser($this->getDataGenerator()->create_user());
        $this->expectException(\moodle_exception::class);
        external\get_payment_status::execute((int) $tx->id);
    }
}
