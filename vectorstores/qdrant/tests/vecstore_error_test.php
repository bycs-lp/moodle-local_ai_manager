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

namespace aivecstore_qdrant;

use aivecstore_qdrant\tests\testable_vecstore;
use local_ai_manager\base_vecstore_instance;

/**
 * Tests for the error responses of the Qdrant vector store driver, without a Qdrant server.
 *
 * The integration tests in vecstore_test.php are skipped without a reachable Qdrant server, so these tests live in their
 * own class.
 *
 * @package    aivecstore_qdrant
 * @copyright  2026 ISB Bayern
 * @author     Philipp Memmel
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
#[\PHPUnit\Framework\Attributes\CoversClass(vecstore::class)]
final class vecstore_error_test extends \advanced_testcase {
    /**
     * The technical error of Qdrant is only part of the debug info, the user gets the localized message.
     */
    public function test_error_of_qdrant_is_only_debug_info(): void {
        $this->resetAfterTest();
        $instance = new base_vecstore_instance();
        $instance->set_vecstore('qdrant');
        $instance->set_endpoint('https://qdrant.example.com');
        $driver = new testable_vecstore($instance);
        $driver->response = ['status' => 500, 'data' => ['status' => ['error' => 'Internal detail of the server']]];

        $response = $driver->is_available();

        $this->assertSame(500, $response->get_code());
        $this->assertSame(get_string('vecstoreerror_connect', 'local_ai_manager'), $response->get_errormessage());
        $this->assertStringContainsString('Internal detail of the server', $response->get_debuginfo());
    }

    /**
     * A rejected API key is reported as authentication failure.
     */
    public function test_rejected_api_key_is_reported(): void {
        $this->resetAfterTest();
        $instance = new base_vecstore_instance();
        $instance->set_vecstore('qdrant');
        $instance->set_endpoint('https://qdrant.example.com');
        $driver = new testable_vecstore($instance);
        $driver->response = ['status' => 403, 'data' => null];

        $response = $driver->is_available();

        $this->assertSame(403, $response->get_code());
        $this->assertSame(get_string('error_authenticationfailed', 'aivecstore_qdrant'), $response->get_errormessage());
    }

    /**
     * Data provider for test_blocked_endpoint_is_reported.
     *
     * @return array Datasets with the endpoint and the cURL security settings.
     */
    public static function blocked_endpoint_provider(): array {
        return [
            'blocked_host' => [
                'endpoint' => 'https://127.0.0.1',
                'blockedhosts' => '127.0.0.0/8',
                'allowedports' => '',
            ],
            'blocked_port' => [
                'endpoint' => 'https://qdrant.example.com:6333',
                'blockedhosts' => '',
                'allowedports' => "443\n80",
            ],
        ];
    }

    /**
     * An endpoint blocked by the cURL security settings is reported as such without sending a request.
     *
     * @param string $endpoint the endpoint of the Qdrant server
     * @param string $blockedhosts the setting curlsecurityblockedhosts
     * @param string $allowedports the setting curlsecurityallowedport
     */
    #[\PHPUnit\Framework\Attributes\DataProvider('blocked_endpoint_provider')]
    public function test_blocked_endpoint_is_reported(string $endpoint, string $blockedhosts, string $allowedports): void {
        $this->resetAfterTest();
        set_config('curlsecurityblockedhosts', $blockedhosts);
        set_config('curlsecurityallowedport', $allowedports);
        $instance = new base_vecstore_instance();
        $instance->set_vecstore('qdrant');
        $instance->set_endpoint($endpoint);
        $driver = new vecstore($instance);

        $response = $driver->is_available();

        $this->assertSame(400, $response->get_code());
        $this->assertSame(get_string('error_endpointblocked', 'aivecstore_qdrant'), $response->get_errormessage());
    }
}
