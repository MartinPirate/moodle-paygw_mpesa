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

use paygw_mpesa\local\callback_handler;
use paygw_mpesa\local\transaction_status;

defined('MOODLE_INTERNAL') || die();

require_once(__DIR__ . '/fixtures/mpesa_testcase.php');

/**
 * Tests for the callback endpoint logic (parse, match, settle, idempotency).
 *
 * @package    paygw_mpesa
 * @copyright  2026 Martin Kiragu <sirmartins6@gmail.com>
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 * @covers \paygw_mpesa\local\callback_handler
 * @covers \paygw_mpesa\local\callback_processor
 * @covers \paygw_mpesa\local\stk_callback
 * @covers \paygw_mpesa\local\transaction_finaliser
 */
#[\PHPUnit\Framework\Attributes\CoversClass(\paygw_mpesa\local\callback_handler::class)]
#[\PHPUnit\Framework\Attributes\CoversClass(\paygw_mpesa\local\callback_processor::class)]
#[\PHPUnit\Framework\Attributes\CoversClass(\paygw_mpesa\local\stk_callback::class)]
#[\PHPUnit\Framework\Attributes\CoversClass(\paygw_mpesa\local\transaction_finaliser::class)]
final class callback_test extends mpesa_testcase {
    protected function setUp(): void {
        parent::setUp();
        $this->setup_fee_course();
    }

    public function test_success_saves_payment_and_enrols(): void {
        global $DB;
        $tx = $this->create_pending();

        [$status, $body] = callback_handler::create()->handle($this->callback_json(), self::TOKEN);

        $this->assertSame(200, $status);
        $this->assertSame(0, $body['ResultCode']);
        $row = $DB->get_record('paygw_mpesa_transactions', ['id' => $tx->id]);
        $this->assertSame(transaction_status::COMPLETED, $row->status);
        $this->assertSame('NLJ7RT61SV', $row->mpesareceipt);
        $payment = $DB->get_record('payments', ['id' => $row->paymentid], '*', MUST_EXIST);
        $this->assertSame('mpesa', $payment->gateway);
        $this->assertSame('enrol_fee', $payment->component);
        $this->assertEquals(1500, $payment->amount);
        $this->assertSame('KES', $payment->currency);
        $this->assertTrue($this->is_enrolled());
    }

    public function test_failure_marks_cancelled_without_payment(): void {
        global $DB;
        $tx = $this->create_pending();

        [$status] = callback_handler::create()->handle($this->callback_json('ws_CO_TEST_1', 1032), self::TOKEN);

        $this->assertSame(200, $status);
        $row = $DB->get_record('paygw_mpesa_transactions', ['id' => $tx->id]);
        $this->assertSame(transaction_status::CANCELLED, $row->status);
        $this->assertEquals(1032, $row->resultcode);
        $this->assertNull($row->paymentid);
        $this->assertSame(0, $DB->count_records('payments'));
        $this->assertFalse($this->is_enrolled());
    }

    public function test_other_failure_code_marks_failed(): void {
        global $DB;
        $tx = $this->create_pending();
        callback_handler::create()->handle($this->callback_json('ws_CO_TEST_1', 1), self::TOKEN);
        $this->assertSame(transaction_status::FAILED, $DB->get_field('paygw_mpesa_transactions', 'status', ['id' => $tx->id]));
    }

    public function test_duplicate_callback_is_idempotent(): void {
        global $DB;
        $this->create_pending();
        $handler = callback_handler::create();

        $handler->handle($this->callback_json(), self::TOKEN);
        [$status, $body] = $handler->handle($this->callback_json(), self::TOKEN);
        // A late failure for the same checkout must not undo the success either.
        $handler->handle($this->callback_json('ws_CO_TEST_1', 1032), self::TOKEN);

        $this->assertSame(200, $status);
        $this->assertSame(0, $body['ResultCode']);
        $this->assertSame(1, $DB->count_records('payments'));
        $this->assertSame(
            transaction_status::COMPLETED,
            $DB->get_field('paygw_mpesa_transactions', 'status', ['checkoutrequestid' => 'ws_CO_TEST_1'])
        );
    }

    public function test_unknown_checkout_id_is_ignored(): void {
        global $DB;
        $tx = $this->create_pending();

        [$status] = callback_handler::create()->handle($this->callback_json('ws_CO_NOPE'), self::TOKEN);

        $this->assertSame(404, $status);
        $this->assertSame(0, $DB->count_records('payments'));
        $this->assertSame(transaction_status::PENDING, $DB->get_field('paygw_mpesa_transactions', 'status', ['id' => $tx->id]));
    }

    public function test_wrong_token_is_forbidden(): void {
        global $DB;
        $this->create_pending();
        [$status] = callback_handler::create()->handle($this->callback_json(), 'not-the-token');
        [$status2] = callback_handler::create()->handle($this->callback_json(), '');
        $this->assertSame(403, $status);
        $this->assertSame(403, $status2);
        $this->assertSame(0, $DB->count_records('payments'));
    }

    public function test_merchant_request_id_mismatch_is_forbidden(): void {
        $this->create_pending();
        [$status] = callback_handler::create()->handle($this->callback_json('ws_CO_TEST_1', 0, 1500, 'MR-OTHER'), self::TOKEN);
        $this->assertSame(403, $status);
        $this->assertFalse($this->is_enrolled());
    }

    public function test_amount_mismatch_is_rejected(): void {
        global $DB;
        $tx = $this->create_pending();

        [$status] = callback_handler::create()->handle($this->callback_json('ws_CO_TEST_1', 0, 1.0), self::TOKEN);

        $this->assertSame(200, $status);
        $row = $DB->get_record('paygw_mpesa_transactions', ['id' => $tx->id]);
        $this->assertSame(transaction_status::REJECTED, $row->status);
        $this->assertStringContainsString('Amount mismatch', $row->resultdesc);
        $this->assertSame(0, $DB->count_records('payments'));
        $this->assertFalse($this->is_enrolled());
    }

    /**
     * Malformed bodies.
     *
     * @return array
     */
    public static function malformed_provider(): array {
        return [
            'empty' => [''],
            'not json' => ['<xml/>'],
            'no Body' => ['{"foo":1}'],
            'no checkout id' => ['{"Body":{"stkCallback":{"MerchantRequestID":"MR-1","ResultCode":0}}}'],
            'bad checkout id' => ['{"Body":{"stkCallback":{"MerchantRequestID":"MR-1","CheckoutRequestID":"a b<",'
                . '"ResultCode":1}}}'],
            'non-numeric result' => ['{"Body":{"stkCallback":{"MerchantRequestID":"MR-1","CheckoutRequestID":"ws_CO_TEST_1",'
                . '"ResultCode":"x"}}}'],
            'success without metadata' => ['{"Body":{"stkCallback":{"MerchantRequestID":"MR-1",'
                . '"CheckoutRequestID":"ws_CO_TEST_1","ResultCode":0}}}'],
            'success without receipt' => ['{"Body":{"stkCallback":{"MerchantRequestID":"MR-1",'
                . '"CheckoutRequestID":"ws_CO_TEST_1","ResultCode":0,'
                . '"CallbackMetadata":{"Item":[{"Name":"Amount","Value":1500}]}}}}'],
        ];
    }

    /**
     * Malformed callback payloads are rejected without changing the transaction.
     *
     * @param string $body
     * @dataProvider malformed_provider
     */
    #[\PHPUnit\Framework\Attributes\DataProvider('malformed_provider')]
    public function test_malformed_payload_is_rejected(string $body): void {
        global $DB;
        $this->create_pending();
        [$status] = callback_handler::create()->handle($body, self::TOKEN);
        $this->assertSame(400, $status);
        $this->assertSame(0, $DB->count_records('payments'));
    }
}
