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

use paygw_mpesa\local\account_config_loader;
use paygw_mpesa\local\daraja\daraja_exception;
use paygw_mpesa\local\gateway_config;
use paygw_mpesa\local\reconciler;
use paygw_mpesa\local\transaction_finaliser;
use paygw_mpesa\local\transaction_repository;
use paygw_mpesa\local\transaction_status;

defined('MOODLE_INTERNAL') || die();

require_once(__DIR__ . '/fixtures/mpesa_testcase.php');

#[\PHPUnit\Framework\Attributes\CoversClass(\paygw_mpesa\local\reconciler::class)]
#[\PHPUnit\Framework\Attributes\CoversClass(\paygw_mpesa\task\reconcile_pending_payments::class)]
/**
 * Tests for the STK Push Query fallback.
 *
 * @package    paygw_mpesa
 * @copyright  2026 Martin Kiragu <sirmartins6@gmail.com>
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 * @covers \paygw_mpesa\local\reconciler
 * @covers \paygw_mpesa\task\reconcile_pending_payments
 */
final class reconciler_test extends mpesa_testcase {
    /** @var fake_daraja_client */
    private fake_daraja_client $client;

    protected function setUp(): void {
        parent::setUp();
        $this->setup_fee_course();
        $this->client = new fake_daraja_client();
    }

    /**
     * Reconciler wired to the fake client.
     *
     * @return reconciler
     */
    private function reconciler(): reconciler {
        global $DB;
        $clock = \core\di::get(\core\clock::class);
        $repo = new transaction_repository($DB);
        return new reconciler(
            $repo,
            new transaction_finaliser($DB, $repo, $clock),
            fn(gateway_config $c) => $this->client,
            [account_config_loader::class, 'for_account'],
            $clock
        );
    }

    public function test_query_success_completes_lost_callback(): void {
        global $DB;
        $tx = $this->create_pending('ws_CO_TEST_1', 1500, time() - 600);
        $this->client->queryresponses[] = ['ResponseCode' => '0', 'ResultCode' => '0',
            'ResultDesc' => 'The service request is processed successfully.'];

        $stats = $this->reconciler()->run(90, 3600);

        $this->assertSame(1, $stats['completed']);
        $this->assertSame('ws_CO_TEST_1', $this->client->queries[0]['CheckoutRequestID']);
        $this->assertSame('174379', $this->client->queries[0]['BusinessShortCode']);
        $row = $DB->get_record('paygw_mpesa_transactions', ['id' => $tx->id]);
        $this->assertSame(transaction_status::COMPLETED, $row->status);
        $this->assertEquals(1, $row->querycount);
        $this->assertNotEmpty($row->paymentid);
        $this->assertTrue($this->is_enrolled());
    }

    public function test_query_failure_closes_attempt(): void {
        global $DB;
        $tx = $this->create_pending('ws_CO_TEST_1', 1500, time() - 600);
        $this->client->queryresponses[] = [
            'ResponseCode' => '0', 'ResultCode' => '1032', 'ResultDesc' => 'Request cancelled by user',
        ];

        $stats = $this->reconciler()->run(90, 3600);

        $this->assertSame(1, $stats['failed']);
        $this->assertSame(transaction_status::CANCELLED, $DB->get_field('paygw_mpesa_transactions', 'status', ['id' => $tx->id]));
        $this->assertFalse($this->is_enrolled());
    }

    public function test_still_processing_stays_pending(): void {
        global $DB;
        $tx = $this->create_pending('ws_CO_TEST_1', 1500, time() - 600);

        $stats = $this->reconciler()->run(90, 3600);

        $this->assertSame(1, $stats['pending']);
        $this->assertSame(transaction_status::PENDING, $DB->get_field('paygw_mpesa_transactions', 'status', ['id' => $tx->id]));
    }

    public function test_young_attempts_are_left_to_the_callback(): void {
        $this->create_pending('ws_CO_TEST_1', 1500, time() - 10);
        $stats = $this->reconciler()->run(90, 3600);
        $this->assertSame(0, $stats['checked']);
        $this->assertCount(0, $this->client->queries);
    }

    public function test_old_unresolved_attempt_expires(): void {
        global $DB;
        $tx = $this->create_pending('ws_CO_TEST_1', 1500, time() - 7200);
        $this->client->queryresponses[] = new daraja_exception('timeout');

        $stats = $this->reconciler()->run(90, 3600);

        $this->assertSame(1, $stats['expired']);
        $this->assertSame(transaction_status::EXPIRED, $DB->get_field('paygw_mpesa_transactions', 'status', ['id' => $tx->id]));
    }

    public function test_already_settled_by_callback_is_not_paid_twice(): void {
        global $DB;
        $tx = $this->create_pending('ws_CO_TEST_1', 1500, time() - 600);
        $repo = new transaction_repository($DB);
        // Callback lands between the task selecting the row and querying it.
        $finaliser = new transaction_finaliser($DB, $repo, \core\di::get(\core\clock::class));
        $finaliser->complete((int) $tx->id, 1500.0, 'ABC123XYZ', 'ok');
        $this->assertSame(transaction_finaliser::DUPLICATE, $finaliser->complete((int) $tx->id, null, null, 'ok'));
        $this->assertSame(1, $DB->count_records('payments'));
    }

    public function test_scheduled_task_uses_factory_client(): void {
        global $DB;
        $tx = $this->create_pending('ws_CO_TEST_1', 1500, time() - 600);
        $this->client->queryresponses[] = ['ResponseCode' => '0', 'ResultCode' => '0', 'ResultDesc' => 'ok'];
        \paygw_mpesa\local\daraja\client_factory::set_test_client($this->client);
        try {
            ob_start();
            (new \paygw_mpesa\task\reconcile_pending_payments())->execute();
            $output = ob_get_clean();
        } finally {
            \paygw_mpesa\local\daraja\client_factory::set_test_client(null);
        }
        $this->assertStringContainsString('"completed":1', $output);
        $this->assertSame(transaction_status::COMPLETED, $DB->get_field('paygw_mpesa_transactions', 'status', ['id' => $tx->id]));
    }
}
