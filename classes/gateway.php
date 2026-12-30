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

/**
 * M-Pesa (Safaricom Daraja, Lipa na M-Pesa Online) payment gateway.
 *
 * @package    paygw_mpesa
 * @copyright  2026 Martin Kiragu <sirmartins6@gmail.com>
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class gateway extends \core_payment\gateway {
    /**
     * M-Pesa settles in Kenyan shillings only.
     *
     * @return string[]
     */
    public static function get_supported_currencies(): array {
        return ['KES'];
    }

    /**
     * Per-account configuration fields.
     *
     * @param \core_payment\form\account_gateway $form
     */
    public static function add_configuration_to_gateway_form(\core_payment\form\account_gateway $form): void {
        $mform = $form->get_mform();

        $mform->addElement('select', 'environment', get_string('environment', 'paygw_mpesa'), [
            gateway_config::ENV_SIMULATOR => get_string('environment_simulator', 'paygw_mpesa'),
            gateway_config::ENV_SANDBOX => get_string('environment_sandbox', 'paygw_mpesa'),
            gateway_config::ENV_PRODUCTION => get_string('environment_production', 'paygw_mpesa'),
        ]);
        $mform->setDefault('environment', gateway_config::ENV_SIMULATOR);
        $mform->addHelpButton('environment', 'environment', 'paygw_mpesa');

        $mform->addElement(
            'text',
            'consumerkey',
            get_string('consumerkey', 'paygw_mpesa'),
            ['size' => 50, 'autocomplete' => 'off']
        );
        $mform->setType('consumerkey', PARAM_RAW_TRIMMED);
        $mform->addHelpButton('consumerkey', 'consumerkey', 'paygw_mpesa');

        $mform->addElement('passwordunmask', 'consumersecret', get_string('consumersecret', 'paygw_mpesa'), ['size' => 50]);
        $mform->setType('consumersecret', PARAM_RAW_TRIMMED);
        $mform->addHelpButton('consumersecret', 'consumersecret', 'paygw_mpesa');

        $mform->addElement('select', 'transactiontype', get_string('transactiontype', 'paygw_mpesa'), [
            gateway_config::TYPE_PAYBILL => get_string('transactiontype_paybill', 'paygw_mpesa'),
            gateway_config::TYPE_TILL => get_string('transactiontype_till', 'paygw_mpesa'),
        ]);
        $mform->addHelpButton('transactiontype', 'transactiontype', 'paygw_mpesa');

        $mform->addElement('text', 'shortcode', get_string('shortcode', 'paygw_mpesa'), ['size' => 12]);
        $mform->setType('shortcode', PARAM_ALPHANUM);
        $mform->addHelpButton('shortcode', 'shortcode', 'paygw_mpesa');

        $mform->addElement('text', 'partyb', get_string('partyb', 'paygw_mpesa'), ['size' => 12]);
        $mform->setType('partyb', PARAM_ALPHANUM);
        $mform->addHelpButton('partyb', 'partyb', 'paygw_mpesa');

        $mform->addElement('passwordunmask', 'passkey', get_string('passkey', 'paygw_mpesa'), ['size' => 70]);
        $mform->setType('passkey', PARAM_RAW_TRIMMED);
        $mform->addHelpButton('passkey', 'passkey', 'paygw_mpesa');

        $mform->addElement(
            'text',
            'accountreference',
            get_string('accountreference', 'paygw_mpesa'),
            ['size' => 12, 'maxlength' => 12]
        );
        $mform->setType('accountreference', PARAM_TEXT);
        $mform->addHelpButton('accountreference', 'accountreference', 'paygw_mpesa');

        $callback = (new \moodle_url('/payment/gateway/mpesa/callback.php'))->out(false);
        $mform->addElement(
            'static',
            'callbackurlinfo',
            get_string('callbackurl', 'paygw_mpesa'),
            \html_writer::tag('code', s($callback)) . \html_writer::div(
                get_string('callbackurl_desc', 'paygw_mpesa'),
                'form-text text-muted'
            )
        );
    }

    /**
     * Validate the account configuration.
     *
     * @param \core_payment\form\account_gateway $form
     * @param \stdClass $data
     * @param array $files
     * @param array $errors
     */
    public static function validate_gateway_form(
        \core_payment\form\account_gateway $form,
        \stdClass $data,
        array $files,
        array &$errors
    ): void {
        $config = gateway_config::from_array((array) $data);

        if ($config->shortcode !== '' && !preg_match('/^\d{5,7}$/', $config->shortcode)) {
            $errors['shortcode'] = get_string('error:shortcode', 'paygw_mpesa');
        }
        if (!empty($data->partyb) && !preg_match('/^\d{5,7}$/', $data->partyb)) {
            $errors['partyb'] = get_string('error:shortcode', 'paygw_mpesa');
        }
        if (
            $config->environment === gateway_config::ENV_PRODUCTION
                && !str_starts_with((new \moodle_url('/'))->out(false), 'https://')
        ) {
            $errors['environment'] = get_string('error:httpsrequired', 'paygw_mpesa');
        }
        if (!empty($data->enabled) && !$config->is_complete()) {
            $errors['enabled'] = get_string('gatewaycannotbeenabled', 'payment');
        }
    }
}
