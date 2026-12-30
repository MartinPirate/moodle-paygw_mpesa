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

use paygw_mpesa\local\gateway_config;
use paygw_mpesa\local\stk_push_request;

/**
 * Tests for the STK push payload.
 *
 * @package    paygw_mpesa
 * @copyright  2026 Martin Kiragu <sirmartins6@gmail.com>
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 * @covers \paygw_mpesa\local\stk_push_request
 * @covers \paygw_mpesa\local\gateway_config
 */
#[\PHPUnit\Framework\Attributes\CoversClass(\paygw_mpesa\local\stk_push_request::class)]
#[\PHPUnit\Framework\Attributes\CoversClass(\paygw_mpesa\local\gateway_config::class)]
final class stk_push_request_test extends \basic_testcase {
    /**
     * Config fixture.
     *
     * @param array $overrides
     * @return gateway_config
     */
    private function config(array $overrides = []): gateway_config {
        return gateway_config::from_array($overrides + [
            'environment' => 'sandbox', 'shortcode' => '174379', 'passkey' => 'pk', 'consumerkey' => 'k', 'consumersecret' => 's',
        ]);
    }

    public function test_paybill_payload(): void {
        $unix = gmmktime(7, 21, 15, 12, 30, 2026);
        $payload = stk_push_request::build(
            $this->config(),
            1500,
            '254712345678',
            'https://lms.example/cb?token=abc',
            'Moodle 42',
            'Course fee',
            $unix
        );

        $this->assertSame([
            'BusinessShortCode' => '174379',
            'Password' => base64_encode('174379pk20261230102115'),
            'Timestamp' => '20261230102115',
            'TransactionType' => 'CustomerPayBillOnline',
            'Amount' => 1500,
            'PartyA' => '254712345678',
            'PartyB' => '174379',
            'PhoneNumber' => '254712345678',
            'CallBackURL' => 'https://lms.example/cb?token=abc',
            'AccountReference' => 'Moodle 42',
            'TransactionDesc' => 'Course fee',
        ], $payload);
    }

    public function test_till_payload_uses_partyb_and_clips_texts(): void {
        $config = $this->config(['transactiontype' => 'CustomerBuyGoodsOnline', 'partyb' => '600100',
            'accountreference' => 'DEMOCOLLEGE-KENYA-LONG']);
        $payload = stk_push_request::build(
            $config,
            10,
            '254110345678',
            'https://x/cb',
            'ignored',
            'A description that is too long',
            time()
        );
        $this->assertSame('CustomerBuyGoodsOnline', $payload['TransactionType']);
        $this->assertSame('600100', $payload['PartyB']);
        $this->assertSame('174379', $payload['BusinessShortCode']);
        $this->assertSame('DEMOCOLLEGE-', $payload['AccountReference']);
        $this->assertSame(13, strlen($payload['TransactionDesc']));
    }

    public function test_rejects_unnormalised_phone(): void {
        $this->expectException(\coding_exception::class);
        stk_push_request::build($this->config(), 10, '0712345678', 'https://x/cb', 'r', 'd', time());
    }

    public function test_rejects_zero_amount(): void {
        $this->expectException(\coding_exception::class);
        stk_push_request::build($this->config(), 0, '254712345678', 'https://x/cb', 'r', 'd', time());
    }

    public function test_query_payload(): void {
        $unix = gmmktime(7, 21, 15, 12, 30, 2026);
        $this->assertSame([
            'BusinessShortCode' => '174379',
            'Password' => base64_encode('174379pk20261230102115'),
            'Timestamp' => '20261230102115',
            'CheckoutRequestID' => 'ws_CO_1',
        ], stk_push_request::build_query($this->config(), 'ws_CO_1', $unix));
    }

    public function test_config_never_leaks_secrets(): void {
        $config = $this->config(['consumersecret' => 'SUPERSECRET', 'passkey' => 'PASSKEYSECRET']);
        $dump = print_r($config, true) . json_encode($config); // phpcs:ignore moodle.PHP.ForbiddenFunctions.Found
        $this->assertStringNotContainsString('SUPERSECRET', $dump);
        $this->assertStringNotContainsString('PASSKEYSECRET', $dump);
    }

    public function test_unknown_environment_falls_back_to_simulator(): void {
        $this->assertTrue(gateway_config::from_array(['environment' => 'other'])->is_simulator());
        $this->assertSame('https://api.safaricom.co.ke', $this->config(['environment' => 'production'])->base_url());
    }
}
