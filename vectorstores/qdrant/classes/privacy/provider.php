<?php
// This file is part of Moodle - http://moodle.org/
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
// along with Moodle.  If not, see <http://www.gnu.org/licenses/>.

namespace aivecstore_qdrant\privacy;

use core_privacy\local\metadata\collection;
use core_privacy\local\request\approved_contextlist;
use core_privacy\local\request\approved_userlist;
use core_privacy\local\request\contextlist;
use core_privacy\local\request\userlist;

/**
 * Privacy provider of aivecstore_qdrant.
 *
 * The subplugin stores no personal data in Moodle. Plugins using the vector store send text content to the external
 * Qdrant server, which stores it with its embedding vector. The stored vectors are not linked to users: they belong to
 * documents of the calling plugin, which deletes them together with its documents. So there is no user data to export
 * or delete here.
 *
 * @package    aivecstore_qdrant
 * @copyright  2026 ISB Bayern
 * @author     Philipp Memmel
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class provider implements
    \core_privacy\local\metadata\provider,
    \core_privacy\local\request\core_userlist_provider,
    \core_privacy\local\request\plugin\provider {
    #[\Override]
    public static function get_metadata(collection $collection): collection {
        return $collection->add_external_location_link('qdrant', [
            'content' => 'privacy:metadata:qdrant:content',
            'documentid' => 'privacy:metadata:qdrant:documentid',
            'metadata' => 'privacy:metadata:qdrant:metadata',
        ], 'privacy:metadata:qdrant');
    }

    #[\Override]
    public static function get_contexts_for_userid(int $userid): contextlist {
        return new contextlist();
    }

    #[\Override]
    public static function get_users_in_context(userlist $userlist): void {
    }

    #[\Override]
    public static function export_user_data(approved_contextlist $contextlist): void {
    }

    #[\Override]
    public static function delete_data_for_all_users_in_context(\context $context): void {
    }

    #[\Override]
    public static function delete_data_for_user(approved_contextlist $contextlist): void {
    }

    #[\Override]
    public static function delete_data_for_users(approved_userlist $userlist): void {
    }
}
