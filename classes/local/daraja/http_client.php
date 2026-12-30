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

use GuzzleHttp\ClientInterface;
use GuzzleHttp\Exception\GuzzleException;
use paygw_mpesa\local\gateway_config;

/**
 * Real Daraja client: OAuth client-credentials token + STK Push + STK Push Query over HTTPS.
 *
 * The Guzzle client is injectable so PHPUnit can drive this class with a MockHandler
 * and never touch Safaricom.
 *
 * @package    paygw_mpesa
 * @copyright  2026 Martin Kiragu <sirmartins6@gmail.com>
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class http_client implements client {
    /** @var ClientInterface */
    private ClientInterface $http;

    /** @var \cache|null Application cache for access tokens. */
    private ?\cache $cache;

    /**
     * Constructor.
     *
     * @param gateway_config $config Account config (must not be the simulator).
     * @param ClientInterface|null $http Guzzle client; defaults to Moodle's \core\http_client.
     * @param \cache|null $cache Token cache; defaults to the paygw_mpesa/accesstokens definition.
     */
    public function __construct(
        /** @var gateway_config Account config (must not be the simulator). */
        private readonly gateway_config $config,
        ?ClientInterface $http = null,
        ?\cache $cache = null,
    ) {
        if ($config->is_simulator()) {
            throw new \coding_exception('Use simulator_client for the simulator environment');
        }
        $this->http = $http ?? new \core\http_client(['timeout' => 30, 'connect_timeout' => 10]);
        $this->cache = $cache ?? \cache::make('paygw_mpesa', 'accesstokens');
    }

    /**
     * OAuth access token, cached until shortly before Daraja expires it.
     *
     * @return string
     * @throws daraja_exception
     */
    public function access_token(): string {
        $key = $this->config->token_cache_key();
        $cached = $this->cache?->get($key);
        if (is_string($cached) && $cached !== '') {
            return $cached;
        }
        $body = $this->send('GET', '/oauth/v1/generate?grant_type=client_credentials', [
            'auth' => [$this->config->consumer_key(), $this->config->consumer_secret()],
        ]);
        $token = $body['access_token'] ?? null;
        if (!is_string($token) || $token === '') {
            throw new daraja_exception('OAuth response did not contain an access_token');
        }
        $this->cache?->set($key, $token);
        return $token;
    }

    /**
     * Send an STK push (Lipa na M-Pesa Online) request.
     *
     * @param array $payload Daraja STK push payload.
     * @return array Decoded Daraja response.
     */
    public function stk_push(array $payload): array {
        return $this->authorised_post('/mpesa/stkpush/v1/processrequest', $payload);
    }

    /**
     * Query the status of an STK push.
     *
     * @param array $payload Daraja STK query payload.
     * @return array Decoded Daraja response.
     */
    public function stk_query(array $payload): array {
        return $this->authorised_post('/mpesa/stkpushquery/v1/query', $payload);
    }

    /**
     * POST JSON with a bearer token. A 401 drops the cached token and retries once.
     *
     * @param string $path
     * @param array $payload
     * @return array
     */
    private function authorised_post(string $path, array $payload): array {
        for ($attempt = 0; $attempt < 2; $attempt++) {
            $status = 0;
            $body = $this->send('POST', $path, [
                'headers' => ['Authorization' => 'Bearer ' . $this->access_token()],
                'json' => $payload,
            ], $status);
            if ($status !== 401) {
                return $body;
            }
            $this->cache?->delete($this->config->token_cache_key());
        }
        throw new daraja_exception('Daraja rejected the access token twice (HTTP 401)');
    }

    /**
     * Send a request and decode JSON. Daraja reports business errors as JSON on 4xx/5xx,
     * so non-2xx JSON bodies are returned to the caller rather than thrown.
     *
     * @param string $method
     * @param string $path
     * @param array $options Guzzle options.
     * @param int|null $status Receives the HTTP status code.
     * @return array
     * @throws daraja_exception
     */
    private function send(string $method, string $path, array $options, ?int &$status = null): array {
        $options['http_errors'] = false;
        $options['headers'] = ($options['headers'] ?? []) + ['Accept' => 'application/json'];
        try {
            $response = $this->http->request($method, $this->config->base_url() . $path, $options);
        } catch (GuzzleException $e) {
            // Guzzle messages can echo the request; log only the class to stay credential-free.
            throw new daraja_exception('Could not reach Daraja (' . get_class($e) . ')');
        }
        $status = $response->getStatusCode();
        if ($status === 401) {
            return [];
        }
        $decoded = json_decode((string) $response->getBody(), true);
        if (!is_array($decoded)) {
            throw new daraja_exception("Daraja returned a non-JSON response (HTTP {$status}) for {$path}");
        }
        return $decoded;
    }
}
