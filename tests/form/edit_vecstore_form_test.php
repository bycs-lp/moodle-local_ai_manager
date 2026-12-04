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

namespace local_ai_manager\form;

/**
 * Tests for edit_vecstore_form.
 *
 * @package    local_ai_manager
 * @copyright  2026 ISB Bayern
 * @author     Philipp Memmel
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
#[\PHPUnit\Framework\Attributes\CoversClass(edit_vecstore_form::class)]
#[\PHPUnit\Framework\Attributes\CoversClass(\local_ai_manager\base_vecstore_instance::class)]
final class edit_vecstore_form_test extends \advanced_testcase {
    /**
     * The backend of a vector store instance is defined by the page, a manipulated request cannot change it.
     */
    public function test_vecstore_cannot_be_changed_by_request(): void {
        $this->resetAfterTest();
        $this->setAdminUser();

        edit_vecstore_form::mock_submit([
            'name' => 'My Qdrant',
            'tenant' => 'default',
            'vecstore' => 'postgres',
            'endpoint' => 'https://qdrant.example.com',
            'collection' => 'moodle_rag',
        ]);
        $form = new edit_vecstore_form(null, ['id' => 0, 'tenant' => 'default', 'vecstore' => 'qdrant']);

        $this->assertSame('qdrant', $form->get_data()->vecstore);
    }
}

