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

namespace local_ai_manager\local;

use core\navigation\views\primary;

/**
 * Tests for the hook callbacks.
 *
 * @package    local_ai_manager
 * @copyright  2026, ISB Bayern
 * @author     Dr. Peter Mayer
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
#[\PHPUnit\Framework\Attributes\CoversClass(hook_callbacks::class)]
final class hook_callbacks_test extends \advanced_testcase {
    /**
     * Test that the entry in the primary navigation depends on the setting.
     *
     * @param bool $enabled Whether the navigation entry is enabled.
     */
    #[\PHPUnit\Framework\Attributes\DataProvider('extend_primary_navigation_provider')]
    public function test_extend_primary_navigation(bool $enabled): void {
        global $PAGE;
        $this->resetAfterTest();
        $this->setAdminUser();
        set_config('addnavigationentry', (int) $enabled, 'local_ai_manager');
        $PAGE->set_url('/');

        $primary = new primary($PAGE);
        $primary->initialise();

        $this->assertSame($enabled, in_array('local_ai_manager', $primary->get_children_key_list(), true));
    }

    /**
     * Data provider for test_extend_primary_navigation.
     *
     * @return array Datasets with the state of the setting.
     */
    public static function extend_primary_navigation_provider(): array {
        return [
            'enabled' => ['enabled' => true],
            'disabled' => ['enabled' => false],
        ];
    }
}
