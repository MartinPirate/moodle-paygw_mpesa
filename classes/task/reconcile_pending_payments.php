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

namespace paygw_mpesa\task;

use paygw_mpesa\local\account_config_loader;
use paygw_mpesa\local\daraja\client_factory;
use paygw_mpesa\local\reconciler;
use paygw_mpesa\local\transaction_finaliser;
use paygw_mpesa\local\transaction_repository;

/**
 * Settles M-Pesa payments whose callback never arrived, using STK Push Query.
 *
 * @package    paygw_mpesa
 * @copyright  2026 Martin Kiragu <sirmartins6@gmail.com>
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class reconcile_pending_payments extends \core\task\scheduled_task {

    /** Leave attempts younger than this to the callback. */
    public const GRACE_SECONDS = 90;

    /**
     * Task name.
     *
     * @return string
     */
    public function get_name(): string {
        return get_string('task:reconcile', 'paygw_mpesa');
    }

    /**
     * Run.
     */
    public function execute(): void {
        global $DB;
        $clock = \core\di::get(\core\clock::class);
        $repository = new transaction_repository($DB);
        $reconciler = new reconciler(
            $repository,
            new transaction_finaliser($DB, $repository, $clock),
            [client_factory::class, 'create'],
            [account_config_loader::class, 'for_account'],
            $clock,
        );
        $expireafter = max(5 * MINSECS, (int) (get_config('paygw_mpesa', 'expireafter') ?: HOURSECS));
        $stats = $reconciler->run(self::GRACE_SECONDS, $expireafter);
        mtrace('M-Pesa reconcile: ' . json_encode($stats));
    }
}
