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

/**
 * Raised when Daraja cannot be reached or answers with something we cannot parse.
 *
 * Messages are written by this plugin only and never contain credentials, tokens or passwords.
 *
 * @package    paygw_mpesa
 * @copyright  2026 Martin Kiragu <sirmartins6@gmail.com>
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class daraja_exception extends \moodle_exception {

    /**
     * Constructor.
     *
     * @param string $detail Safe, credential-free description for the logs.
     */
    public function __construct(string $detail) {
        parent::__construct('error:daraja', 'paygw_mpesa', '', null, $detail);
    }
}
