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

use core_payment\helper;
use paygw_mpesa\local\transaction_repository;
use paygw_mpesa\local\transaction_status;

defined('MOODLE_INTERNAL') || die();

require_once(__DIR__ . '/fake_daraja_client.php');

/**
 * Shared fixture: a course with an enrol_fee instance (KES 1,500) on a payment account with M-Pesa enabled.
 *
 * @package    paygw_mpesa
 * @copyright  2026 Martin Kiragu <sirmartins6@gmail.com>
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
abstract class mpesa_testcase extends \advanced_testcase {
    /** Raw callback token used by {@see create_pending()}. */
    protected const TOKEN = 'testtoken1234567890';

    /** @var \stdClass */
    protected \stdClass $course;
    /** @var \stdClass */
    protected \stdClass $student;
    /** @var \stdClass enrol instance */
    protected \stdClass $instance;
    /** @var int */
    protected int $accountid;

    /**
     * Build the fixture.
     *
     * @param array $config Gateway config overrides.
     */
    protected function setup_fee_course(array $config = []): void {
        global $DB;
        $this->resetAfterTest();
        \core\plugininfo\enrol::enable_plugin('fee', 1);
        \core\plugininfo\paygw::enable_plugin('mpesa', 1);

        $account = $this->getDataGenerator()->get_plugin_generator('core_payment')->create_payment_account();
        $this->accountid = (int) $account->get('id');
        helper::save_payment_gateway((object) [
            'accountid' => $this->accountid,
            'gateway' => 'mpesa',
            'enabled' => 1,
            'config' => json_encode($config + [
                'environment' => 'sandbox',
                'consumerkey' => 'ck_test',
                'consumersecret' => 'cs_test',
                'shortcode' => '174379',
                'passkey' => 'pk_test',
                'transactiontype' => 'CustomerPayBillOnline',
            ]),
        ]);

        $this->course = $this->getDataGenerator()->create_course();
        $studentrole = $DB->get_field('role', 'id', ['shortname' => 'student']);
        $instanceid = enrol_get_plugin('fee')->add_instance($this->course, [
            'cost' => 1500,
            'currency' => 'KES',
            'customint1' => $this->accountid,
            'roleid' => $studentrole,
            'status' => ENROL_INSTANCE_ENABLED,
        ]);
        $this->instance = $DB->get_record('enrol', ['id' => $instanceid]);
        $this->student = $this->getDataGenerator()->create_user();
    }

    /**
     * Insert a pending attempt as if the STK push had been accepted.
     *
     * @param string $checkout
     * @param int $amount
     * @param int|null $timecreated
     * @return \stdClass
     */
    protected function create_pending(string $checkout = 'ws_CO_TEST_1', int $amount = 1500, ?int $timecreated = null): \stdClass {
        global $DB;
        $repo = new transaction_repository($DB);
        return $repo->create([
            'userid' => $this->student->id,
            'accountid' => $this->accountid,
            'component' => 'enrol_fee',
            'paymentarea' => 'fee',
            'itemid' => $this->instance->id,
            'amount' => $amount,
            'phone' => '254712345678',
            'callbacktoken' => hash('sha256', self::TOKEN),
            'status' => transaction_status::PENDING,
            'checkoutrequestid' => $checkout,
            'merchantrequestid' => 'MR-1',
        ], $timecreated ?? time());
    }

    /**
     * Daraja callback JSON.
     *
     * @param string $checkout
     * @param int $resultcode
     * @param float $amount
     * @param string $merchant
     * @return string
     */
    protected function callback_json(
        string $checkout = 'ws_CO_TEST_1',
        int $resultcode = 0,
        float $amount = 1500,
        string $merchant = 'MR-1'
    ): string {
        $cb = [
            'MerchantRequestID' => $merchant,
            'CheckoutRequestID' => $checkout,
            'ResultCode' => $resultcode,
            'ResultDesc' => $resultcode === 0 ? 'The service request is processed successfully.' : 'Request cancelled by user',
        ];
        if ($resultcode === 0) {
            $cb['CallbackMetadata'] = ['Item' => [
                ['Name' => 'Amount', 'Value' => $amount],
                ['Name' => 'MpesaReceiptNumber', 'Value' => 'NLJ7RT61SV'],
                ['Name' => 'Balance'],
                ['Name' => 'TransactionDate', 'Value' => 20261230102115],
                ['Name' => 'PhoneNumber', 'Value' => 254712345678],
            ]];
        }
        return json_encode(['Body' => ['stkCallback' => $cb]]);
    }

    /**
     * Whether the student is enrolled in the course.
     *
     * @return bool
     */
    protected function is_enrolled(): bool {
        return is_enrolled(\context_course::instance($this->course->id), $this->student);
    }
}
