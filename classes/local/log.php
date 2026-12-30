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
 * Minimal operational log for unattended code paths (callback endpoint, scheduled task).
 *
 * Callers pass plugin-written text only; never credentials, tokens, passwords or full payloads.
 *
 * @package    paygw_mpesa
 * @copyright  2026 Martin Kiragu <sirmartins6@gmail.com>
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
final class log {

    /**
     * Write a warning to the PHP error log (silenced under PHPUnit to keep test output clean).
     *
     * @param string $message
     */
    public static function warning(string $message): void {
        if (defined('PHPUNIT_TEST') && PHPUNIT_TEST) {
            return;
        }
        // phpcs:ignore moodle.PHP.ForbiddenFunctions.FoundWithAlternative
        error_log('[paygw_mpesa] ' . $message);
    }
}
