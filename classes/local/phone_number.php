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
 * Kenyan mobile number validation and normalisation to the MSISDN form Daraja expects.
 *
 * Accepts the shapes people actually type: 0712 345 678, 0110-345-678, 712345678,
 * +254 712 345 678, 254712345678. Returns 2547XXXXXXXX / 2541XXXXXXXX or null.
 *
 * @package    paygw_mpesa
 * @copyright  2026 Martin Kiragu <sirmartins6@gmail.com>
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
final class phone_number {

    /**
     * Normalise a Kenyan mobile number.
     *
     * @param string $input Raw user input.
     * @return string|null 12-digit MSISDN starting 2547 or 2541, or null when it is not a Kenyan mobile number.
     */
    public static function normalise(string $input): ?string {
        $input = trim($input);
        if ($input === '' || strlen($input) > 20) {
            return null;
        }
        // Only digits, spaces, dashes, dots, brackets and one leading plus are acceptable separators.
        if (!preg_match('/^\+?[0-9\s\-\.\(\)]+$/', $input)) {
            return null;
        }
        $digits = preg_replace('/\D/', '', $input);

        if (preg_match('/^254([17]\d{8})$/', $digits, $m)) {
            return '254' . $m[1];
        }
        if (preg_match('/^0([17]\d{8})$/', $digits, $m)) {
            return '254' . $m[1];
        }
        if (preg_match('/^([17]\d{8})$/', $digits, $m)) {
            return '254' . $m[1];
        }
        return null;
    }

    /**
     * Mask a normalised number for display, e.g. 2547•••••678.
     *
     * @param string $msisdn Normalised number.
     * @return string
     */
    public static function mask(string $msisdn): string {
        if (strlen($msisdn) < 7) {
            return $msisdn;
        }
        return substr($msisdn, 0, 4) . str_repeat('•', strlen($msisdn) - 7) . substr($msisdn, -3);
    }
}
