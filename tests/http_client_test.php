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

use GuzzleHttp\Client;
use GuzzleHttp\Exception\ConnectException;
use GuzzleHttp\Handler\MockHandler;
use GuzzleHttp\HandlerStack;
use GuzzleHttp\Middleware;
use GuzzleHttp\Psr7\Request;
use GuzzleHttp\Psr7\Response;
use paygw_mpesa\local\daraja\daraja_exception;
use paygw_mpesa\local\daraja\http_client;
use paygw_mpesa\local\gateway_config;

/**
 * Tests for the real Daraja HTTP client, driven by Guzzle's MockHandler (no network).
 *
 * @package    paygw_mpesa
 * @copyright  2026 Martin Kiragu <sirmartins6@gmail.com>
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 * @covers \paygw_mpesa\local\daraja\http_client
 */
#[\PHPUnit\Framework\Attributes\CoversClass(\paygw_mpesa\local\daraja\http_client::class)]
final class http_client_test extends \advanced_testcase {
    /** @var array Requests sent. */
    private array $history = [];

    /**
     * Client with queued responses.
     *
     * @param array $responses
     * @return http_client
     */
    private function client(array $responses): http_client {
        $this->resetAfterTest();
        $stack = HandlerStack::create(new MockHandler($responses));
        $stack->push(Middleware::history($this->history));
        $config = gateway_config::from_array(['environment' => 'sandbox', 'shortcode' => '174379', 'passkey' => 'pk',
            'consumerkey' => 'ck', 'consumersecret' => 'cs']);
        return new http_client($config, new Client(['handler' => $stack]));
    }

    /**
     * JSON response.
     *
     * @param array $body
     * @param int $status
     * @return Response
     */
    private static function json(array $body, int $status = 200): Response {
        return new Response($status, ['Content-Type' => 'application/json'], json_encode($body));
    }

    public function test_token_then_push_with_bearer(): void {
        $client = $this->client([
            self::json(['access_token' => 'TOKEN1', 'expires_in' => '3599']),
            self::json(['MerchantRequestID' => 'm', 'CheckoutRequestID' => 'ws_CO_1', 'ResponseCode' => '0']),
        ]);

        $response = $client->stk_push(['Amount' => 1]);

        $this->assertSame('ws_CO_1', $response['CheckoutRequestID']);
        /** @var Request $tokenrequest */
        $tokenrequest = $this->history[0]['request'];
        $this->assertSame(
            'https://sandbox.safaricom.co.ke/oauth/v1/generate?grant_type=client_credentials',
            (string) $tokenrequest->getUri()
        );
        $this->assertSame('Basic ' . base64_encode('ck:cs'), $tokenrequest->getHeaderLine('Authorization'));
        $pushrequest = $this->history[1]['request'];
        $this->assertSame('https://sandbox.safaricom.co.ke/mpesa/stkpush/v1/processrequest', (string) $pushrequest->getUri());
        $this->assertSame('Bearer TOKEN1', $pushrequest->getHeaderLine('Authorization'));
        $this->assertSame(['Amount' => 1], json_decode((string) $pushrequest->getBody(), true));
    }

    public function test_token_is_cached(): void {
        $client = $this->client([
            self::json(['access_token' => 'TOKEN1']),
            self::json(['ResponseCode' => '0']),
            self::json(['ResponseCode' => '0']),
        ]);
        $client->stk_push([]);
        $client->stk_query([]);
        $this->assertCount(3, $this->history);
        $this->assertSame('/mpesa/stkpushquery/v1/query', $this->history[2]['request']->getUri()->getPath());
    }

    public function test_expired_token_is_refreshed_once(): void {
        $client = $this->client([
            self::json(['access_token' => 'OLD']),
            new Response(401),
            self::json(['access_token' => 'NEW']),
            self::json(['ResponseCode' => '0']),
        ]);
        $this->assertSame('0', $client->stk_push([])['ResponseCode']);
        $this->assertSame('Bearer NEW', $this->history[3]['request']->getHeaderLine('Authorization'));
    }

    public function test_business_error_on_500_is_returned(): void {
        $client = $this->client([
            self::json(['access_token' => 'T']),
            self::json(['errorCode' => '500.001.1001', 'errorMessage' => 'The transaction is being processed'], 500),
        ]);
        $this->assertSame('500.001.1001', $client->stk_query([])['errorCode']);
    }

    public function test_network_error_throws_without_secrets(): void {
        $client = $this->client([new ConnectException('cURL error 6 ck cs', new Request('GET', 'x'))]);
        try {
            $client->access_token();
            $this->fail('Expected exception');
        } catch (daraja_exception $e) {
            $this->assertStringNotContainsString('cs', str_replace('class', '', $e->debuginfo . $e->getMessage()));
        }
    }

    public function test_non_json_throws(): void {
        $client = $this->client([new Response(502, [], '<html>Bad gateway</html>')]);
        $this->expectException(daraja_exception::class);
        $client->access_token();
    }

    public function test_simulator_config_is_refused(): void {
        $this->expectException(\coding_exception::class);
        new http_client(gateway_config::from_array(['environment' => 'simulator']), new Client());
    }
}
