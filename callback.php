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

/**
 * Endpoint Safaricom Daraja posts Lipa na M-Pesa Online results to.
 *
 * Every STK push carries its own one-time token in this URL (?token=...), stored hashed;
 * the payload's CheckoutRequestID must match a pending attempt whose token hash matches.
 *
 * @package    paygw_mpesa
 * @copyright  2026 Martin Kiragu <sirmartins6@gmail.com>
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

// phpcs:disable moodle.Files.RequireLogin.Missing -- Called server-to-server by Safaricom; authenticated by the per-attempt token.
define('NO_DEBUG_DISPLAY', true);
define('NO_MOODLE_COOKIES', true);

$config = __DIR__ . '/../../../config.php';
if (!file_exists($config)) {
    // Development checkouts symlinked into payment/gateway/ resolve __DIR__ to the repo; use the served path.
    $config = dirname($_SERVER['SCRIPT_FILENAME'], 4) . '/config.php';
}
require($config);

header('Content-Type: application/json');

if (($_SERVER['REQUEST_METHOD'] ?? '') !== 'POST') {
    http_response_code(405);
    echo json_encode(['ResultCode' => 1, 'ResultDesc' => 'Method not allowed']);
    die();
}

$token = optional_param('token', '', PARAM_ALPHANUM);
// Read at most 20 KB: real callbacks are well under 2 KB.
$rawbody = (string) file_get_contents('php://input', false, null, 0, 20001);

[$status, $response] = \paygw_mpesa\local\callback_handler::create()->handle($rawbody, $token);

http_response_code($status);
echo json_encode($response);
