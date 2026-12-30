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
 * Data access for paygw_mpesa_transactions.
 *
 * @package    paygw_mpesa
 * @copyright  2026 Martin Kiragu <sirmartins6@gmail.com>
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class transaction_repository {
    /** Table name. */
    public const TABLE = 'paygw_mpesa_transactions';

    /**
     * Constructor.
     *
     * @param \moodle_database $db
     */
    public function __construct(
        /** @var \moodle_database Database connection. */
        private readonly \moodle_database $db,
    ) {
    }

    /**
     * Insert a new attempt.
     *
     * @param array $fields
     * @param int $now
     * @return \stdClass
     */
    public function create(array $fields, int $now): \stdClass {
        $record = (object) array_merge([
            'status' => transaction_status::INITIATING,
            'currency' => 'KES',
            'querycount' => 0,
        ], $fields, ['timecreated' => $now, 'timemodified' => $now]);
        $record->id = $this->db->insert_record(self::TABLE, $record);
        return $record;
    }

    /**
     * Fetch by id.
     *
     * @param int $id
     * @return \stdClass|null
     */
    public function get(int $id): ?\stdClass {
        return $this->db->get_record(self::TABLE, ['id' => $id]) ?: null;
    }

    /**
     * Fetch by id, scoped to the owning user.
     *
     * @param int $id
     * @param int $userid
     * @return \stdClass|null
     */
    public function get_for_user(int $id, int $userid): ?\stdClass {
        return $this->db->get_record(self::TABLE, ['id' => $id, 'userid' => $userid]) ?: null;
    }

    /**
     * Fetch by Daraja CheckoutRequestID.
     *
     * @param string $checkoutrequestid
     * @return \stdClass|null
     */
    public function get_by_checkout_id(string $checkoutrequestid): ?\stdClass {
        if ($checkoutrequestid === '') {
            return null;
        }
        return $this->db->get_record(self::TABLE, ['checkoutrequestid' => $checkoutrequestid]) ?: null;
    }

    /**
     * Update fields on a row.
     *
     * @param int $id
     * @param array $fields
     * @param int $now
     */
    public function update(int $id, array $fields, int $now): void {
        $fields['id'] = $id;
        $fields['timemodified'] = $now;
        if (isset($fields['resultdesc'])) {
            $fields['resultdesc'] = \core_text::substr((string) $fields['resultdesc'], 0, 255);
        }
        $this->db->update_record(self::TABLE, (object) $fields);
    }

    /**
     * Atomically bump the query counter (no read-then-write).
     *
     * @param int $id
     */
    public function increment_query_count(int $id): void {
        $this->db->execute('UPDATE {' . self::TABLE . '} SET querycount = querycount + 1 WHERE id = ?', [$id]);
    }

    /**
     * Pending attempts created before a cut-off, oldest first.
     *
     * @param int $createdbefore
     * @param int $limit
     * @return \stdClass[]
     */
    public function find_pending_created_before(int $createdbefore, int $limit): array {
        return $this->db->get_records_select(
            self::TABLE,
            'status = :status AND timecreated < :cutoff AND checkoutrequestid IS NOT NULL',
            ['status' => transaction_status::PENDING, 'cutoff' => $createdbefore],
            'timecreated ASC',
            '*',
            0,
            $limit
        );
    }

    /**
     * Number of attempts a user started since a time (for rate limiting).
     *
     * @param int $userid
     * @param int $since
     * @return int
     */
    public function count_recent_for_user(int $userid, int $since): int {
        return $this->db->count_records_select(
            self::TABLE,
            'userid = :userid AND timecreated >= :since',
            ['userid' => $userid, 'since' => $since]
        );
    }
}
