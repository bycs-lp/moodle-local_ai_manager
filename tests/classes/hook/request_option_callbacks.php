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

namespace local_ai_manager\tests\hook;

use local_ai_manager\hook\additional_request_options;

/**
 * Listeners of the additional_request_options hook for testing, registered by the hook files in tests/fixtures.
 *
 * @package    local_ai_manager
 * @copyright  2026 ISB Bayern
 * @author     Philipp Memmel
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class request_option_callbacks {
    /**
     * Registers the option "ids" (sequence) and the option "limit" (positive integer).
     *
     * @param additional_request_options $hook The hook.
     */
    public static function register_options(additional_request_options $hook): void {
        $hook->add_option('ids', PARAM_SEQUENCE);
        $hook->add_option('limit', PARAM_INT, static function (int $limit): void {
            if ($limit < 1) {
                throw new \coding_exception('Option limit must be a positive number');
            }
        });
    }

    /**
     * Registers the option "itemid", which is already defined by the base purpose.
     *
     * @param additional_request_options $hook The hook.
     */
    public static function register_conflicting_option(additional_request_options $hook): void {
        $hook->add_option('itemid', PARAM_INT);
    }
}
