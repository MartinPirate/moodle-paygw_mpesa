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

namespace paygw_mpesa\privacy;

use core_privacy\local\request\approved_contextlist;
use core_privacy\local\request\approved_userlist;
use core_privacy\local\request\userlist;
use core_privacy\local\request\writer;
use paygw_mpesa\local\callback_handler;
use paygw_mpesa\local\transaction_status;

defined('MOODLE_INTERNAL') || die();

require_once(__DIR__ . '/../fixtures/mpesa_testcase.php');

/**
 * Privacy provider tests.
 *
 * @package    paygw_mpesa
 * @copyright  2026 Martin Kiragu <sirmartins6@gmail.com>
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 * @covers \paygw_mpesa\privacy\provider
 */
#[\PHPUnit\Framework\Attributes\CoversClass(\paygw_mpesa\privacy\provider::class)]
final class provider_test extends \paygw_mpesa\mpesa_testcase {
    protected function setUp(): void {
        parent::setUp();
        $this->setup_fee_course();
    }

    public function test_metadata(): void {
        $collection = provider::get_metadata(new \core_privacy\local\metadata\collection('paygw_mpesa'));
        $names = array_map(fn($item) => $item->get_name(), $collection->get_collection());
        $this->assertContains('paygw_mpesa_transactions', $names);
        $this->assertContains('safaricom', $names);
    }

    public function test_settled_payment_export_and_delete(): void {
        global $DB;
        $this->create_pending();
        callback_handler::create()->handle($this->callback_json(), self::TOKEN);
        $payment = $DB->get_record('payments', ['component' => 'enrol_fee'], '*', MUST_EXIST);
        $context = \context_course::instance($this->course->id);

        provider::export_payment_data($context, ['payments'], $payment);
        $data = writer::with_context($context)->get_data(['payments', get_string('gatewayname', 'paygw_mpesa')]);
        $this->assertSame('NLJ7RT61SV', $data->transactions[0]->mpesareceipt);
        $this->assertSame('254712345678', $data->transactions[0]->phone);

        provider::delete_data_for_payment_sql('SELECT id FROM {payments} WHERE id = :pid', ['pid' => $payment->id]);
        $this->assertSame(0, $DB->count_records('paygw_mpesa_transactions'));
    }

    public function test_unsettled_attempts_in_user_context(): void {
        global $DB;
        $this->create_pending();
        callback_handler::create()->handle($this->callback_json('ws_CO_TEST_1', 1032), self::TOKEN);
        $other = $this->getDataGenerator()->create_user();
        $usercontext = \context_user::instance($this->student->id);

        $contexts = provider::get_contexts_for_userid((int) $this->student->id);
        $this->assertSame([(int) $usercontext->id], array_map('intval', $contexts->get_contextids()));
        $this->assertCount(0, provider::get_contexts_for_userid((int) $other->id));

        $userlist = new userlist($usercontext, 'paygw_mpesa');
        provider::get_users_in_context($userlist);
        $this->assertSame([(int) $this->student->id], array_map('intval', $userlist->get_userids()));

        $approved = new approved_contextlist($this->student, 'paygw_mpesa', [$usercontext->id]);
        provider::export_user_data($approved);
        $data = writer::with_context($usercontext)->get_data([get_string('gatewayname', 'paygw_mpesa'),
            get_string('privacy:unsettled', 'paygw_mpesa')]);
        $this->assertSame(transaction_status::CANCELLED, $data->transactions[0]->status);

        provider::delete_data_for_user($approved);
        $this->assertSame(0, $DB->count_records('paygw_mpesa_transactions'));
    }

    public function test_delete_for_users_and_context(): void {
        global $DB;
        $this->create_pending();
        $usercontext = \context_user::instance($this->student->id);

        // Other contexts are untouched.
        provider::delete_data_for_all_users_in_context(\context_course::instance($this->course->id));
        $this->assertSame(1, $DB->count_records('paygw_mpesa_transactions'));

        provider::delete_data_for_users(new approved_userlist($usercontext, 'paygw_mpesa', [(int) $this->student->id]));
        $this->assertSame(0, $DB->count_records('paygw_mpesa_transactions'));

        $this->create_pending('ws_CO_TEST_2');
        provider::delete_data_for_all_users_in_context($usercontext);
        $this->assertSame(0, $DB->count_records('paygw_mpesa_transactions'));
    }
}
