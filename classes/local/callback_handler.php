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
 * HTTP-level handling of the callback endpoint: parse, process, choose a response.
 *
 * callback.php is a thin wrapper around this so the same code path is exercised by
 * PHPUnit and by the simulator.
 *
 * @package    paygw_mpesa
 * @copyright  2026 Martin Kiragu <sirmartins6@gmail.com>
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class callback_handler {
    /**
     * Constructor.
     *
     * @param callback_processor $processor
     */
    public function __construct(
        /** @var callback_processor Processes validated callbacks. */
        private readonly callback_processor $processor,
    ) {
    }

    /**
     * Default wiring.
     *
     * @return self
     */
    public static function create(): self {
        global $DB;
        $clock = \core\di::get(\core\clock::class);
        $repository = new transaction_repository($DB);
        return new self(new callback_processor($repository, new transaction_finaliser($DB, $repository, $clock)));
    }

    /**
     * Handle one callback request.
     *
     * @param string $rawbody Raw POST body.
     * @param string $token Token query parameter.
     * @return array{0:int,1:array} HTTP status and JSON body for Daraja.
     */
    public function handle(string $rawbody, string $token): array {
        try {
            $callback = stk_callback::from_json($rawbody);
        } catch (invalid_callback_exception $e) {
            log::warning('Malformed callback rejected: ' . $e->debuginfo);
            return [400, ['ResultCode' => 1, 'ResultDesc' => 'Rejected: malformed payload']];
        }
        $outcome = $this->processor->process($callback, $token);
        return match ($outcome) {
            callback_processor::UNKNOWN => [404, ['ResultCode' => 1, 'ResultDesc' => 'Rejected: unknown CheckoutRequestID']],
            callback_processor::FORBIDDEN => [403, ['ResultCode' => 1, 'ResultDesc' => 'Rejected']],
            default => [200, ['ResultCode' => 0, 'ResultDesc' => 'Accepted']],
        };
    }
}
