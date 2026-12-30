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

namespace paygw_mpesa\local;

/**
 * Typed view of one payment account's M-Pesa configuration.
 *
 * Secrets are kept private and excluded from var_dump/print_r/json so they cannot end up in logs.
 *
 * @package    paygw_mpesa
 * @copyright  2026 Martin Kiragu <sirmartins6@gmail.com>
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
final class gateway_config implements \JsonSerializable {
    /** Local simulator: no network calls, fakes the STK flow. */
    public const ENV_SIMULATOR = 'simulator';
    /** Safaricom Daraja sandbox. */
    public const ENV_SANDBOX = 'sandbox';
    /** Safaricom Daraja production. */
    public const ENV_PRODUCTION = 'production';

    /** Paybill numbers. */
    public const TYPE_PAYBILL = 'CustomerPayBillOnline';
    /** Buy Goods (till) numbers. */
    public const TYPE_TILL = 'CustomerBuyGoodsOnline';

    /** @var array<string, string> Base URLs per real environment. */
    private const BASE_URLS = [
        self::ENV_SANDBOX => 'https://sandbox.safaricom.co.ke',
        self::ENV_PRODUCTION => 'https://api.safaricom.co.ke',
    ];

    /**
     * Constructor.
     *
     * @param string $environment One of the ENV_* constants.
     * @param string $shortcode BusinessShortCode used for the password.
     * @param string $partyb Receiving number (paybill, or till number for Buy Goods). Defaults to the shortcode.
     * @param string $transactiontype TYPE_PAYBILL or TYPE_TILL.
     * @param string $consumerkey Daraja app consumer key.
     * @param string $consumersecret Daraja app consumer secret.
     * @param string $passkey Lipa na M-Pesa Online passkey.
     * @param string $accountreference Text shown on the customer's statement (max 12 chars).
     */
    public function __construct(
        /** @var string One of the ENV_* constants. */
        public readonly string $environment,
        /** @var string BusinessShortCode used for the password. */
        public readonly string $shortcode,
        /** @var string Receiving number (paybill, or till number for Buy Goods). Defaults to the shortcode. */
        public readonly string $partyb,
        /** @var string TYPE_PAYBILL or TYPE_TILL. */
        public readonly string $transactiontype,
        /** @var string Daraja app consumer key. */
        private readonly string $consumerkey,
        /** @var string Daraja app consumer secret. */
        private readonly string $consumersecret,
        /** @var string Lipa na M-Pesa Online passkey. */
        private readonly string $passkey,
        /** @var string Text shown on the customer's statement (max 12 chars). */
        public readonly string $accountreference = '',
    ) {
    }

    /**
     * Build from the array core_payment stores for the account.
     *
     * @param array $config Output of \core_payment\helper::get_gateway_configuration().
     * @return self
     */
    public static function from_array(array $config): self {
        $environment = (string) ($config['environment'] ?? self::ENV_SIMULATOR);
        if (!in_array($environment, [self::ENV_SIMULATOR, self::ENV_SANDBOX, self::ENV_PRODUCTION], true)) {
            $environment = self::ENV_SIMULATOR;
        }
        $type = (string) ($config['transactiontype'] ?? self::TYPE_PAYBILL);
        if ($type !== self::TYPE_TILL) {
            $type = self::TYPE_PAYBILL;
        }
        $shortcode = trim((string) ($config['shortcode'] ?? ''));
        $partyb = trim((string) ($config['partyb'] ?? ''));
        return new self(
            $environment,
            $shortcode,
            $partyb !== '' ? $partyb : $shortcode,
            $type,
            trim((string) ($config['consumerkey'] ?? '')),
            trim((string) ($config['consumersecret'] ?? '')),
            trim((string) ($config['passkey'] ?? '')),
            trim((string) ($config['accountreference'] ?? '')),
        );
    }

    /**
     * Whether this account uses the local simulator.
     *
     * @return bool
     */
    public function is_simulator(): bool {
        return $this->environment === self::ENV_SIMULATOR;
    }

    /**
     * Daraja base URL for real environments.
     *
     * @return string
     */
    public function base_url(): string {
        if ($this->is_simulator()) {
            throw new \coding_exception('The simulator has no Daraja base URL');
        }
        return self::BASE_URLS[$this->environment];
    }

    /**
     * Whether everything needed to talk to Daraja is present.
     *
     * @return bool
     */
    public function is_complete(): bool {
        if ($this->is_simulator()) {
            return $this->shortcode !== '';
        }
        return $this->shortcode !== '' && $this->consumerkey !== '' && $this->consumersecret !== '' && $this->passkey !== '';
    }

    /**
     * Consumer key (secret-ish; only the HTTP client should call this).
     *
     * @return string
     */
    public function consumer_key(): string {
        return $this->consumerkey;
    }

    /**
     * Consumer secret (only the HTTP client should call this).
     *
     * @return string
     */
    public function consumer_secret(): string {
        return $this->consumersecret;
    }

    /**
     * Passkey (only the request builder should call this).
     *
     * @return string
     */
    public function passkey(): string {
        return $this->passkey;
    }

    /**
     * Stable cache key for this account's OAuth token that does not reveal the key.
     *
     * @return string
     */
    public function token_cache_key(): string {
        return 'tok_' . substr(hash('sha256', $this->environment . '|' . $this->consumerkey), 0, 32);
    }

    /**
     * Hide secrets from var_dump().
     *
     * @return array
     */
    public function __debugInfo(): array { // phpcs:ignore moodle.NamingConventions.ValidFunctionName.MagicLikeMethod
        return $this->jsonSerialize();
    }

    /**
     * Hide secrets from json_encode().
     *
     * @return array
     */
    public function jsonSerialize(): array {
        return [
            'environment' => $this->environment,
            'shortcode' => $this->shortcode,
            'partyb' => $this->partyb,
            'transactiontype' => $this->transactiontype,
            'consumerkey' => $this->consumerkey === '' ? '' : '[redacted]',
            'consumersecret' => $this->consumersecret === '' ? '' : '[redacted]',
            'passkey' => $this->passkey === '' ? '' : '[redacted]',
        ];
    }
}
