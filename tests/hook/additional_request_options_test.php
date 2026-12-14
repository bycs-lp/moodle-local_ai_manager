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

namespace local_ai_manager\hook;

use local_ai_manager\base_purpose;

/**
 * Tests for the additional_request_options hook.
 *
 * @package    local_ai_manager
 * @copyright  2026 ISB Bayern
 * @author     Philipp Memmel
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
#[\PHPUnit\Framework\Attributes\CoversClass(additional_request_options::class)]
final class additional_request_options_test extends \basic_testcase {
    /**
     * Test that registered options are returned with their types and validators.
     */
    public function test_add_option(): void {
        $hook = new additional_request_options(new base_purpose());
        $validator = static function (int $value): void {
        };

        $hook->add_option('ids', PARAM_SEQUENCE);
        $hook->add_option('limit', PARAM_INT, $validator);

        $this->assertSame(['ids' => PARAM_SEQUENCE, 'limit' => PARAM_INT], $hook->get_option_types());
        $this->assertSame(['limit' => $validator], $hook->get_validators());
    }

    /**
     * Test that an option cannot be registered twice, for example by two plugins.
     */
    public function test_add_option_twice(): void {
        $hook = new additional_request_options(new base_purpose());
        $hook->add_option('ids', PARAM_SEQUENCE);

        $this->expectException(\coding_exception::class);
        $hook->add_option('ids', PARAM_INT);
    }
}
