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

defined('MOODLE_INTERNAL') || die();

require_once(__DIR__ . '/fixtures/mpesa_testcase.php');

/**
 * Tests for the gateway class: currencies, account form and its validation.
 *
 * @package    paygw_mpesa
 * @copyright  2026 Martin Kiragu <sirmartins6@gmail.com>
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 * @covers \paygw_mpesa\gateway
 */
#[\PHPUnit\Framework\Attributes\CoversClass(\paygw_mpesa\gateway::class)]
final class gateway_test extends mpesa_testcase {
    /**
     * Account gateway form for the fixture account.
     *
     * @return \core_payment\form\account_gateway
     */
    private function form(): \core_payment\form\account_gateway {
        $gateway = \core_payment\account_gateway::get_record(['accountid' => $this->accountid, 'gateway' => 'mpesa']);
        return new \core_payment\form\account_gateway(null, ['persistent' => $gateway]);
    }

    public function test_kes_only(): void {
        $this->assertSame(['KES'], gateway::get_supported_currencies());
    }

    public function test_form_renders_every_field(): void {
        $this->setup_fee_course();
        $this->setAdminUser();
        $html = $this->form()->render();
        foreach (
            ['environment', 'consumerkey', 'consumersecret', 'transactiontype', 'shortcode', 'partyb', 'passkey',
                'accountreference'] as $field
        ) {
            $this->assertStringContainsString('name="' . $field . '"', $html);
        }
        $this->assertStringContainsString('/payment/gateway/mpesa/callback.php', $html);
        $this->assertStringContainsString(get_string('environment_simulator', 'paygw_mpesa'), $html);
    }

    public function test_validation(): void {
        $this->setup_fee_course();
        $this->setAdminUser();
        $form = $this->form();

        $errors = [];
        gateway::validate_gateway_form(
            $form,
            (object) ['enabled' => 1, 'environment' => 'sandbox', 'shortcode' => '12'],
            [],
            $errors
        );
        $this->assertArrayHasKey('shortcode', $errors);
        $this->assertArrayHasKey('enabled', $errors);

        global $CFG;
        $production = (object) ['enabled' => 1, 'environment' => 'production', 'shortcode' => '174379',
            'consumerkey' => 'k', 'consumersecret' => 's', 'passkey' => 'p'];
        $errors = [];
        gateway::validate_gateway_form($form, $production, [], $errors);
        $this->assertSame([], $errors, 'PHPUnit wwwroot is https, so production is allowed');

        // Safaricom only posts to HTTPS callbacks: production on an http:// site is refused.
        $CFG->wwwroot = 'http://lms.example';
        $errors = [];
        gateway::validate_gateway_form($form, $production, [], $errors);
        $this->assertArrayHasKey('environment', $errors);

        $errors = [];
        gateway::validate_gateway_form(
            $form,
            (object) ['enabled' => 1, 'environment' => 'simulator', 'shortcode' => '174379'],
            [],
            $errors
        );
        $this->assertSame([], $errors);
    }
}
