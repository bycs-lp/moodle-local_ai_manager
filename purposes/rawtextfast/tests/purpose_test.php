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

namespace aipurpose_rawtextfast;

/**
 * Tests for the purpose "Fast raw text".
 *
 * @package    aipurpose_rawtextfast
 * @copyright  2026, ISB Bayern
 * @author     Dr. Peter Mayer
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
#[\PHPUnit\Framework\Attributes\CoversClass(purpose::class)]
final class purpose_test extends \basic_testcase {
    /**
     * Data provider for test_format_output.
     *
     * @return array Datasets with an output of the AI tool.
     */
    public static function format_output_provider(): array {
        return [
            'json_in_code_block' => ['output' => str_repeat(chr(96), 3) . "json\n{\"a\": \"<b>x</b>\"}\n" . str_repeat(chr(96), 3)],
            'html_document' => ['output' => "<!DOCTYPE html>\n<html><script>let a = 1;</script></html>"],
            'markdown' => ['output' => "# Title\n\n- **one**\n- two\n"],
        ];
    }

    /**
     * The output is passed on unchanged.
     *
     * @param string $output The output of the AI tool.
     */
    #[\PHPUnit\Framework\Attributes\DataProvider('format_output_provider')]
    public function test_format_output(string $output): void {
        $this->assertSame($output, (new purpose())->format_output($output));
    }

    /**
     * The purpose is not internal (course switches and limits apply), but only server side code may request it.
     */
    public function test_server_side_only(): void {
        $purpose = new purpose();

        $this->assertFalse($purpose->is_internal());
        $this->assertTrue($purpose->is_server_side_only());
    }
}
