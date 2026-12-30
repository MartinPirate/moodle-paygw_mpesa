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
 * Timestamp and password generation for Lipa na M-Pesa Online requests.
 *
 * Daraja expects Timestamp as YYYYMMDDHHmmss in East Africa Time and
 * Password = base64(BusinessShortCode . Passkey . Timestamp).
 *
 * @package    paygw_mpesa
 * @copyright  2026 Martin Kiragu <sirmartins6@gmail.com>
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
final class stk_credentials {

    /** Daraja interprets timestamps in Kenyan time regardless of the server's timezone. */
    public const TIMEZONE = 'Africa/Nairobi';

    /**
     * Daraja timestamp for a unix time.
     *
     * @param int $unixtime
     * @return string YYYYMMDDHHmmss in Africa/Nairobi.
     */
    public static function timestamp(int $unixtime): string {
        $date = new \DateTimeImmutable('@' . $unixtime);
        return $date->setTimezone(new \DateTimeZone(self::TIMEZONE))->format('YmdHis');
    }

    /**
     * STK password.
     *
     * @param string $shortcode Business short code (paybill or head-office till).
     * @param string $passkey Lipa na M-Pesa Online passkey.
     * @param string $timestamp Output of {@see timestamp()}.
     * @return string
     */
    public static function password(string $shortcode, string $passkey, string $timestamp): string {
        return base64_encode($shortcode . $passkey . $timestamp);
    }
}
