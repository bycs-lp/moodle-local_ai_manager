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

namespace local_ai_manager;

use local_ai_manager\local\vecstore_factory;
use stdClass;

/**
 * Test class for the base_vecstore_instance class and the instance classes of the backends.
 *
 * @package    local_ai_manager
 * @copyright  2026 Exputo Inc.
 * @author     David Pesce <david.pesce@exputo.com>
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
#[\PHPUnit\Framework\Attributes\CoversClass(base_vecstore_instance::class)]
#[\PHPUnit\Framework\Attributes\CoversClass(\aivecstore_postgres\instance::class)]
#[\PHPUnit\Framework\Attributes\CoversClass(\aivecstore_postgres\local\host_security_helper::class)]
final class base_vecstore_instance_test extends \advanced_testcase {
    /**
     * Tests that a vector store instance can be stored and loaded again from the database.
     */
    public function test_store_and_load(): void {
        $this->resetAfterTest();

        $instance = new base_vecstore_instance();
        $instance->set_name('My Qdrant');
        $instance->set_tenant('sometenant');
        $instance->set_vecstore('qdrant');
        $instance->set_endpoint('https://qdrant.example.com');
        $instance->set_secret('secret');
        $instance->set_collection('moodle_rag');
        $instance->store();

        $id = $instance->get_id();
        $this->assertNotEmpty($id);

        $loaded = new base_vecstore_instance($id);
        $this->assertSame('My Qdrant', $loaded->get_name());
        $this->assertSame('sometenant', $loaded->get_tenant());
        $this->assertSame('qdrant', $loaded->get_vecstore());
        $this->assertSame('https://qdrant.example.com', $loaded->get_endpoint());
        $this->assertSame('secret', $loaded->get_secret());
        $this->assertSame('moodle_rag', $loaded->get_collection());
    }

    /**
     * Tests that updating an existing instance does not create a second record.
     */
    public function test_update_does_not_duplicate(): void {
        global $DB;
        $this->resetAfterTest();

        $instance = new base_vecstore_instance();
        $instance->set_name('Initial');
        $instance->set_vecstore('qdrant');
        $instance->store();
        $id = $instance->get_id();

        $instance->set_name('Renamed');
        $instance->store();

        $this->assertSame(1, $DB->count_records('local_ai_manager_vecstore'));
        $this->assertSame('Renamed', (new base_vecstore_instance($id))->get_name());
    }

    /**
     * Tests the store_formdata/get_formdata round trip via a backend subclass.
     */
    public function test_formdata_roundtrip(): void {
        $this->resetAfterTest();

        $instance = new \aivecstore_qdrant\instance();
        $data = new stdClass();
        $data->name = '  Trimmed Name  ';
        $data->tenant = 'tenantx';
        $data->vecstore = 'qdrant';
        $data->endpoint = 'https://qdrant.example.com';
        $data->secret = 'abc';
        $data->collection = 'col';
        $instance->store_formdata($data);

        $formdata = (new vecstore_factory())->get_vecstore_instance_by_id($instance->get_id())->get_formdata();
        $this->assertSame('Trimmed Name', $formdata->name);
        $this->assertSame('qdrant', $formdata->vecstore);
        $this->assertSame('col', $formdata->collection);
    }

    /**
     * Tests that validation rejects an empty name and a non-SSL endpoint.
     */
    public function test_validation(): void {
        $this->resetAfterTest();

        $instance = new base_vecstore_instance();
        $errors = $instance->validation(
            ['name' => '', 'endpoint' => 'http://insecure.example.com'],
            []
        );
        $this->assertArrayHasKey('name', $errors);
        $this->assertArrayHasKey('endpoint', $errors);

        $instance = new base_vecstore_instance();
        $errors = $instance->validation(
            ['name' => 'Valid', 'endpoint' => 'https://secure.example.com'],
            []
        );
        $this->assertEmpty($errors);
    }

    /**
     * Tests that deleting an instance removes its database record and the bookkeeping of its collections.
     */
    public function test_delete(): void {
        global $DB;
        $this->resetAfterTest();

        $instance = new base_vecstore_instance();
        $instance->set_name('To delete');
        $instance->set_vecstore('qdrant');
        $instance->store();
        $id = $instance->get_id();
        $DB->insert_record('local_ai_manager_collection', ['vecstoreid' => $id, 'embeddingmodel' => 'model',
            'collection' => 'prefix_model', 'dimensions' => 3, 'timecreated' => 0, 'timemodified' => 0]);

        $this->assertTrue($DB->record_exists('local_ai_manager_vecstore', ['id' => $id]));
        $instance->delete();
        $this->assertFalse($DB->record_exists('local_ai_manager_vecstore', ['id' => $id]));
        $this->assertFalse($DB->record_exists('local_ai_manager_collection', ['vecstoreid' => $id]));
    }

    /**
     * Tests that the Postgres backend stores the endpoint, user name and password in the shared fields and builds the
     * connection string from them.
     */
    public function test_postgres_connection_settings(): void {
        $this->resetAfterTest();
        set_config('blockedhosts', '', 'aivecstore_postgres');

        $instance = new \aivecstore_postgres\instance();
        $data = new stdClass();
        $data->name = 'PG';
        $data->tenant = 'tn';
        $data->vecstore = 'postgres';
        $data->endpoint = 'postgresql://db.example.com:5433/vectors?sslmode=verify-full';
        $data->username = 'moodle';
        $data->secret = "pa'ss\\word";
        $data->collection = 'embeddings';
        $instance->store_formdata($data);

        $reloaded = (new vecstore_factory())->get_vecstore_instance_by_id($instance->get_id());
        $this->assertSame('moodle', $reloaded->get_username());
        $this->assertSame("pa'ss\\word", $reloaded->get_secret());
        $this->assertSame('moodle', $reloaded->get_formdata()->username);
        $this->assertSame(
            "host='db.example.com' port='5433' dbname='vectors' user='moodle' password='pa\\'ss\\\\word' sslmode='verify-full'",
            $reloaded->get_connection_string()
        );
    }

    /**
     * Tests that the Postgres backend requires encryption unless insecure connections are allowed.
     */
    public function test_postgres_requires_ssl_by_default(): void {
        $this->resetAfterTest();
        set_config('blockedhosts', '', 'aivecstore_postgres');

        $instance = new \aivecstore_postgres\instance();
        $instance->set_endpoint('postgresql://db.example.com/vectors');
        $instance->set_username('moodle');
        $this->assertSame(
            "host='db.example.com' port='5432' dbname='vectors' user='moodle' sslmode='require'",
            $instance->get_connection_string()
        );

        $instance->set_endpoint('postgresql://db.example.com/vectors?sslmode=disable');
        try {
            $instance->get_connection_string();
            $this->fail('A connection without encryption must be refused');
        } catch (\moodle_exception $exception) {
            $this->assertSame('connectionrefused', $exception->errorcode);
        }

        set_config('allowinsecurevecstore', 1, 'local_ai_manager');
        $this->assertSame(
            "host='db.example.com' port='5432' dbname='vectors' user='moodle' sslmode='disable'",
            $instance->get_connection_string()
        );
        $instance->set_endpoint('postgresql://db.example.com/vectors');
        $this->assertSame("host='db.example.com' port='5432' dbname='vectors' user='moodle'", $instance->get_connection_string());
    }

    /**
     * Tests that the schema of the Postgres endpoint is optional and not part of the connection string.
     */
    public function test_postgres_schema(): void {
        $this->resetAfterTest();
        set_config('blockedhosts', '', 'aivecstore_postgres');

        $instance = new \aivecstore_postgres\instance();
        $instance->set_username('moodle');
        $instance->set_endpoint('postgresql://db.example.com/vectors?sslmode=require&schema=vecstore_intdev');
        $this->assertSame('vecstore_intdev', $instance->get_schema());
        $this->assertSame(
            "host='db.example.com' port='5432' dbname='vectors' user='moodle' sslmode='require'",
            $instance->get_connection_string()
        );

        $instance->set_endpoint('postgresql://db.example.com/vectors?schema=');
        $this->assertNull($instance->get_schema());
        $instance->set_endpoint('postgresql://db.example.com/vectors');
        $this->assertNull($instance->get_schema());
    }

    /**
     * Tests that the Postgres backend applies its own blocked hosts (not the cURL security settings) and pins the
     * connection to the checked address of the host.
     */
    public function test_postgres_blocked_hosts(): void {
        $this->resetAfterTest();
        // The cURL settings must not have any effect.
        set_config('curlsecurityblockedhosts', '127.0.0.0/8');
        set_config('curlsecurityallowedport', "443\n80");
        set_config('blockedhosts', "10.0.0.0/8\nfd00::/8\n*.internal.example", 'aivecstore_postgres');

        $instance = new \aivecstore_postgres\instance();
        $instance->set_username('moodle');
        $instance->set_endpoint('postgresql://localhost:5432/vectors?sslmode=verify-full');
        $this->assertSame(
            "host='localhost' hostaddr='127.0.0.1' port='5432' dbname='vectors' user='moodle' sslmode='verify-full'",
            $instance->get_connection_string()
        );

        $blocked = get_string('formvalidation_endpointblocked', 'aivecstore_postgres');
        $this->assertSame($blocked, $instance->validate_endpoint('postgresql://10.1.2.3/vectors'));
        $this->assertSame($blocked, $instance->validate_endpoint('postgresql://[fd12::1]/vectors'));
        $this->assertSame($blocked, $instance->validate_endpoint('postgresql://db.internal.example/vectors'));
        $this->assertNull($instance->validate_endpoint('postgresql://[2001:db8::1]:6543/vectors'));

        set_config('blockedhosts', '127.0.0.0/8', 'aivecstore_postgres');
        $this->assertSame($blocked, $instance->validate_endpoint('postgresql://localhost/vectors'));
        $this->expectException(\moodle_exception::class);
        $instance->get_connection_string();
    }

    /**
     * Tests the validation of the Postgres endpoint.
     *
     * @param string $endpoint the endpoint to validate
     * @param bool $valid whether the endpoint is expected to be accepted
     */
    #[\PHPUnit\Framework\Attributes\DataProvider('postgres_endpoint_provider')]
    public function test_postgres_validate_endpoint(string $endpoint, bool $valid): void {
        $this->resetAfterTest();
        set_config('blockedhosts', '', 'aivecstore_postgres');

        $instance = new \aivecstore_postgres\instance();
        $this->assertSame($valid, $instance->validate_endpoint($endpoint) === null);
    }

    /**
     * Data provider for {@see self::test_postgres_validate_endpoint()}.
     *
     * @return array the endpoints and whether they are valid
     */
    public static function postgres_endpoint_provider(): array {
        return [
            'plain' => ['postgresql://db.example.com:5432/vectors', true],
            'secure sslmode' => ['postgresql://db.example.com/vectors?sslmode=verify-ca', true],
            'insecure sslmode' => ['postgresql://db.example.com/vectors?sslmode=prefer', false],
            'credentials in url' => ['postgresql://user:pw@db.example.com/vectors', false],
            'other parameter' => ['postgresql://db.example.com/vectors?sslrootcert=/etc/passwd', false],
            'schema' => ['postgresql://db.example.com/vectors?sslmode=require&schema=vecstore_intdev', true],
            'empty schema' => ['postgresql://db.example.com/vectors?schema=', true],
            'schema list' => ['postgresql://db.example.com/vectors?schema[]=a&schema[]=b', false],
            'no database' => ['postgresql://db.example.com', false],
            'wrong scheme' => ['https://db.example.com/vectors', false],
            'no url' => ['db.example.com', false],
        ];
    }

    /**
     * Tests that the Postgres backend requires an endpoint and a user name.
     */
    public function test_postgres_validation_requires_endpoint_and_username(): void {
        $this->resetAfterTest();

        $instance = new \aivecstore_postgres\instance();
        $errors = $instance->validation(['name' => 'PG', 'endpoint' => '', 'username' => ''], []);
        $this->assertArrayHasKey('endpoint', $errors);
        $this->assertArrayHasKey('username', $errors);
    }
}
