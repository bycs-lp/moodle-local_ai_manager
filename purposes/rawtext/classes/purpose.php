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

namespace aipurpose_rawtext;

use local_ai_manager\base_purpose;

/**
 * Purpose "Raw text": returns the answer of the AI tool exactly as it is, for plugins that process it themselves.
 *
 * The other text purposes format their output for display (Markdown to cleaned HTML) or for a special format (Moodle
 * XML). That destroys structured answers such as JSON, and HTML documents that a plugin generates on purpose. This
 * purpose leaves the output unchanged. The calling plugin is responsible for validating and cleaning it, so clients
 * cannot request it directly ({@see self::is_server_side_only()}).
 *
 * @package    aipurpose_rawtext
 * @copyright  2026, ISB Bayern
 * @author     Dr. Peter Mayer
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class purpose extends base_purpose {
    #[\Override]
    public function format_output(string $output): string {
        return $output;
    }

    #[\Override]
    public function is_server_side_only(): bool {
        return true;
    }
}
