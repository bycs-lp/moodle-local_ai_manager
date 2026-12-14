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

/**
 * Lang strings for aivecstore_qdrant - EN.
 *
 * @package    aivecstore_qdrant
 * @copyright  2026 ISB Bayern
 * @author     Philipp Memmel
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

$string['error_authenticationfailed'] = 'The Qdrant server rejected the request. Check the API key.';
$string['error_endpointblocked'] = 'The host or port of the Qdrant server is blocked by the cURL security settings of the site (Site administration > General > Security > HTTP security: "cURL blocked hosts list" and "cURL allowed ports list").';
$string['pluginname'] = 'Qdrant';
$string['privacy:metadata:qdrant'] = 'Text content of other plugins (e.g. course contents to be searched with AI) is sent to the configured Qdrant server and stored there together with its embedding vector. The stored content is not linked to users.';
$string['privacy:metadata:qdrant:content'] = 'The text content (excerpt of a document), which may contain personal data.';
$string['privacy:metadata:qdrant:documentid'] = 'The id of the document the excerpt belongs to.';
$string['privacy:metadata:qdrant:metadata'] = 'Additional technical data of the excerpt defined by the calling plugin, e.g. the position of the excerpt in the document.';
