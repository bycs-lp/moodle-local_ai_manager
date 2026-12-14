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

namespace aivecstore_postgres;

use local_ai_manager\local\vector_record;

/**
 * Integration tests for the PostgreSQL/pgvector vector store driver.
 *
 * These talk to a real pgvector-enabled PostgreSQL and are skipped automatically when none is
 * reachable, so they are a no-op in CI. Locally, the 5.3 docker stack provides one; override the
 * connection string with the PGVECTOR_TEST_DSN environment variable.
 *
 * @package    aivecstore_postgres
 * @copyright  2026 Exputo Inc.
 * @author     David Pesce <david.pesce@exputo.com>
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
#[\PHPUnit\Framework\Attributes\CoversClass(vecstore::class)]
final class vecstore_test extends \advanced_testcase {
    /** @var vecstore the driver under test */
    private vecstore $driver;

    /** @var string Name of the embedding model the test vectors belong to. */
    private const MODEL = 'test-model';

    /** @var string the unique collection (table) name prefix used for this test run */
    private string $collection;

    /** @var string the connection string of the test database */
    private string $dsn;

    #[\Override]
    protected function setUp(): void {
        parent::setUp();
        $this->resetAfterTest();

        $this->dsn = getenv('PGVECTOR_TEST_DSN') ?: 'postgresql://vectors:vectors@pgvector:5432/vectors';
        $url = parse_url($this->dsn);
        // The test database is a local, unencrypted server.
        set_config('allowinsecurevecstore', 1, 'local_ai_manager');
        set_config('blockedhosts', '', 'aivecstore_postgres');
        $this->collection = 'moodle_test_' . uniqid();
        $instance = new instance();
        $instance->set_vecstore('postgres');
        $instance->set_endpoint("postgresql://{$url['host']}:" . ($url['port'] ?? 5432) . $url['path']);
        $instance->set_username(rawurldecode($url['user'] ?? ''));
        $instance->set_secret(rawurldecode($url['pass'] ?? ''));
        // Every embedding model gets its own collection named after this prefix.
        $instance->set_collection($this->collection);
        $instance->store();
        $this->driver = new vecstore($instance);

        if ($this->driver->is_available()->get_code() !== 200) {
            $this->markTestSkipped('No reachable pgvector PostgreSQL for the configured DSN');
        }
    }

    #[\Override]
    protected function tearDown(): void {
        if (isset($this->driver)) {
            foreach (array_keys($this->driver->get_collections()) as $model) {
                $this->driver->drop_collection($model);
            }
        }
        parent::tearDown();
    }

    /**
     * Exercises the full lifecycle: insert (creating the table of the model), query, drop table.
     */
    public function test_full_lifecycle(): void {
        $this->assertSame(200, $this->driver->insert_embeddings(self::MODEL, [
            new vector_record(json_encode([1.0, 0.0, 0.0, 0.0]), 'x', 101),
            new vector_record(json_encode([0.0, 1.0, 0.0, 0.0]), 'y', 102, ['chunk' => 2, 'locator' => 'p. 3']),
            new vector_record(json_encode([0.0, 0.0, 1.0, 0.0]), 'z', 103),
        ])->get_code());
        $collection = $this->driver->get_collections()[self::MODEL];
        $this->assertSame($this->collection . '_test_model', $collection);

        // A query near the second vector should return it as the closest match.
        $queryresponse = $this->driver->query(self::MODEL, [0.0, 0.9, 0.1, 0.0], 2);
        $this->assertSame(200, $queryresponse->get_code());
        $matches = $queryresponse->get_queryresponse()->get_matches();
        $this->assertNotEmpty($matches);
        $this->assertInstanceOf(vector_record::class, $matches[0]);
        $this->assertSame('y', $matches[0]->get_content());
        $this->assertSame(102, $matches[0]->get_documentid());
        $this->assertEquals(['chunk' => 2, 'locator' => 'p. 3'], $matches[0]->get_metadata());
        // Search matches carry no vector.
        $this->assertSame('', $matches[0]->get_vector());
        // The score is the cosine similarity, the closest match comes first.
        $this->assertEqualsWithDelta(0.9 / sqrt(0.82), $matches[0]->get_score(), 0.0001);
        $this->assertGreaterThan($matches[1]->get_score(), $matches[0]->get_score());

        // Reading a document returns its stored embeddings without score.
        $documentresponse = $this->driver->get_document(self::MODEL, 101);
        $this->assertSame(200, $documentresponse->get_code());
        $this->assertCount(1, $documentresponse->get_queryresponse()->get_matches());
        $this->assertNull($documentresponse->get_queryresponse()->get_matches()[0]->get_score());

        $this->assertSame(200, $this->driver->drop_collection(self::MODEL)->get_code());
        $this->assertSame([], $this->driver->get_collections());
    }

    /**
     * Filtered queries should only return rows whose payload contains the filter.
     */
    public function test_query_with_filter(): void {
        $this->driver->insert_embeddings(self::MODEL, [
            new vector_record(json_encode([1.0, 0.0, 0.0, 0.0]), 'seven', 7),
            new vector_record(json_encode([0.9, 0.1, 0.0, 0.0]), 'nine', 9),
        ]);

        $matches = $this->driver->query(self::MODEL, [1.0, 0.0, 0.0, 0.0], 5, ['documentid' => 9])
            ->get_queryresponse()->get_matches();
        $contents = array_map(static fn($match) => $match->get_content(), $matches);
        $this->assertContains('nine', $contents);
        $this->assertNotContains('seven', $contents);
    }

    /**
     * A filter with an array of values matches any of them (IN semantics).
     */
    public function test_query_with_multivalue_filter(): void {
        $this->driver->insert_embeddings(self::MODEL, [
            new vector_record(json_encode([1.0, 0.0, 0.0, 0.0]), 'seven', 7),
            new vector_record(json_encode([0.0, 1.0, 0.0, 0.0]), 'eight', 8),
            new vector_record(json_encode([0.0, 0.0, 1.0, 0.0]), 'nine', 9),
        ]);

        // Restrict to document ids 7 and 9 (excluding 8) via an array value = IN semantics.
        $matches = $this->driver->query(self::MODEL, [1.0, 1.0, 1.0, 1.0], 10, ['documentid' => [7, 9]])
            ->get_queryresponse()->get_matches();
        $documentids = array_map(static fn($match) => $match->get_documentid(), $matches);
        sort($documentids);
        $this->assertSame([7, 9], $documentids);
    }

    /**
     * Deleting by document id must remove all rows carrying that document id and keep the rest.
     */
    public function test_delete_embeddings_by_documentid(): void {
        $this->driver->insert_embeddings(self::MODEL, [
            new vector_record(json_encode([1.0, 0.0, 0.0, 0.0]), 'keep', 101),
            new vector_record(json_encode([0.0, 1.0, 0.0, 0.0]), 'gone-a', 102),
            new vector_record(json_encode([0.0, 0.0, 1.0, 0.0]), 'gone-b', 102),
        ]);

        $this->assertSame(200, $this->driver->delete_embeddings(null, 102)->get_code());

        $matches = $this->driver->query(self::MODEL, [1.0, 1.0, 1.0, 1.0], 10)->get_queryresponse()->get_matches();
        $documentids = array_map(static fn($match) => $match->get_documentid(), $matches);
        $this->assertContains(101, $documentids);
        $this->assertNotContains(102, $documentids);
    }

    /**
     * Inserting for a document id must first remove the existing vectors of that document (replace semantics).
     */
    public function test_insert_replaces_existing_context(): void {
        $this->driver->insert_embeddings(self::MODEL, [
            new vector_record(json_encode([1.0, 0.0, 0.0, 0.0]), 'old', 200),
        ]);
        // Re-inserting for the same document id must replace the previous vectors.
        $this->driver->insert_embeddings(self::MODEL, [
            new vector_record(json_encode([0.0, 1.0, 0.0, 0.0]), 'new', 200),
        ]);

        $contents = array_map(
            static fn($vector) => $vector->get_content(),
            $this->driver->get_document(self::MODEL, 200)->get_queryresponse()->get_matches()
        );
        $this->assertContains('new', $contents);
        $this->assertNotContains('old', $contents);
        $this->assertCount(1, $contents);
    }

    /**
     * If replacing the vectors of a document fails, its previous vectors are kept.
     */
    public function test_insert_keeps_existing_vectors_on_failure(): void {
        $this->driver->insert_embeddings(self::MODEL, [
            new vector_record(json_encode([1.0, 0.0, 0.0, 0.0]), 'old', 200),
        ]);
        // The second vector does not fit the dimensionality of the table, so inserting it fails after the deletion.
        $response = $this->driver->insert_embeddings(self::MODEL, [
            new vector_record(json_encode([0.0, 1.0, 0.0, 0.0]), 'new', 200),
            new vector_record(json_encode([0.0, 1.0, 0.0]), 'broken', 200),
        ]);

        $this->assertSame(500, $response->get_code());
        $contents = array_map(
            static fn($vector) => $vector->get_content(),
            $this->driver->get_document(self::MODEL, 200)->get_queryresponse()->get_matches()
        );
        $this->assertSame(['old'], $contents);
    }

    /**
     * Querying a model without collection returns an empty result, inserting creates the collection.
     */
    public function test_missing_collection_is_created_on_insert(): void {
        $queryresponse = $this->driver->query(self::MODEL, [1.0, 0.0, 0.0, 0.0], 5);
        $this->assertSame(200, $queryresponse->get_code());
        $this->assertSame([], $queryresponse->get_queryresponse()->get_matches());

        $this->assertSame(200, $this->driver->insert_embeddings(self::MODEL, [
            new vector_record(json_encode([1.0, 0.0, 0.0, 0.0]), 'hello', 55),
        ])->get_code());
        $matches = $this->driver->query(self::MODEL, [1.0, 0.0, 0.0, 0.0], 5)->get_queryresponse()->get_matches();
        $this->assertNotEmpty($matches);
        $this->assertSame('hello', $matches[0]->get_content());
    }

    /**
     * Querying a collection which does not exist in the backend returns an empty result.
     */
    public function test_query_collection_missing_returns_empty_result(): void {
        $queryresponse = $this->driver->query_collection($this->collection . '_external', [1.0, 0.0, 0.0, 0.0], 5);
        $this->assertSame(200, $queryresponse->get_code());
        $this->assertSame([], $queryresponse->get_queryresponse()->get_matches());
    }

    /**
     * The connection of a driver is closed as soon as the driver is released, not only at the end of the request.
     */
    public function test_connection_is_closed_when_driver_is_released(): void {
        $monitor = pg_connect($this->dsn, PGSQL_CONNECT_FORCE_NEW);
        $countconnections = static fn(): int => (int) pg_fetch_result(pg_query(
            $monitor,
            "SELECT count(*) FROM pg_stat_activity WHERE usename = current_user AND backend_type = 'client backend' "
            . 'AND pid <> pg_backend_pid()'
        ), 0, 0);
        $before = $countconnections();

        $driver = new vecstore($this->driver->get_instance());
        $this->assertSame(200, $driver->is_available()->get_code());
        $this->assertSame($before + 1, $countconnections());

        unset($driver);
        // The backend process of the closed connection ends asynchronously.
        for ($i = 0; $i < 50 && $countconnections() > $before; $i++) {
            usleep(20000);
        }
        $this->assertSame($before, $countconnections());
        pg_close($monitor);
    }

    /**
     * The document id of Moodle managed collections is stored in its own column and not duplicated in the payload.
     */
    public function test_documentid_is_stored_in_column(): void {
        $this->driver->insert_embeddings(self::MODEL, [
            new vector_record(json_encode([1.0, 0.0, 0.0, 0.0]), 'x', 101, ['chunk' => 1]),
        ]);

        $connection = pg_connect($this->dsn, PGSQL_CONNECT_FORCE_NEW);
        $table = pg_escape_identifier($connection, $this->driver->get_collections()[self::MODEL]);
        $row = pg_fetch_assoc(pg_query($connection, "SELECT documentid, payload FROM {$table}"));
        pg_close($connection);
        $this->assertSame('101', $row['documentid']);
        $this->assertSame(['chunk' => 1, 'content' => 'x'], json_decode($row['payload'], true));
    }

    /**
     * Tables written outside of Moodle keep the document id in the payload and can be filtered by it.
     */
    public function test_query_external_collection_filters_payload(): void {
        $external = $this->collection . '_external';
        $connection = pg_connect($this->dsn, PGSQL_CONNECT_FORCE_NEW);
        $table = pg_escape_identifier($connection, $external);
        pg_query($connection, "CREATE TABLE {$table} (id text PRIMARY KEY, embedding vector(4), payload jsonb)");
        try {
            pg_query($connection, "INSERT INTO {$table} VALUES "
                . "('a', '[1,0,0,0]', '{\"content\": \"seven\", \"documentid\": 7}'), "
                . "('b', '[0.9,0.1,0,0]', '{\"content\": \"nine\", \"documentid\": 9}')");

            $matches = $this->driver->query_collection($external, [1.0, 0.0, 0.0, 0.0], 5, ['documentid' => [9]])
                ->get_queryresponse()->get_matches();
            $this->assertCount(1, $matches);
            $this->assertSame('nine', $matches[0]->get_content());
            $this->assertSame(9, $matches[0]->get_documentid());
        } finally {
            pg_query($connection, "DROP TABLE {$table}");
            pg_close($connection);
        }
    }

    /**
     * With a schema in the endpoint the collections are created and searched in this schema, the vector type of the
     * extension in another schema is still found.
     */
    public function test_schema_of_endpoint_is_used(): void {
        $schema = $this->collection . '_schema';
        $connection = pg_connect($this->dsn, PGSQL_CONNECT_FORCE_NEW);
        pg_query($connection, 'CREATE SCHEMA ' . pg_escape_identifier($connection, $schema));
        try {
            $instance = $this->driver->get_instance();
            $instance->set_endpoint($instance->get_endpoint() . '?schema=' . rawurlencode($schema));
            $instance->set_collection($this->collection . '_inschema');
            $instance->store();
            $driver = new vecstore($instance);

            $this->assertSame(200, $driver->insert_embeddings(self::MODEL, [
                new vector_record(json_encode([1.0, 0.0, 0.0, 0.0]), 'x', 101),
                new vector_record(json_encode([0.0, 1.0, 0.0, 0.0]), 'y', 102),
            ])->get_code());
            $table = $driver->get_collections()[self::MODEL];
            $schemas = pg_fetch_all_columns(pg_query_params(
                $connection,
                'SELECT schemaname FROM pg_tables WHERE tablename = $1',
                [$table]
            ));
            $this->assertSame([$schema], $schemas);

            $matches = $driver->query(self::MODEL, [0.0, 1.0, 0.0, 0.0], 1)->get_queryresponse()->get_matches();
            $this->assertSame('y', $matches[0]->get_content());
            $this->assertSame(200, $driver->delete_embeddings(self::MODEL, 101)->get_code());
            unset($driver);
        } finally {
            pg_query($connection, 'DROP SCHEMA ' . pg_escape_identifier($connection, $schema) . ' CASCADE');
            pg_close($connection);
        }
    }

    /**
     * The connection test fails if the database user has no usage on the schema of the pgvector extension.
     */
    public function test_is_available_requires_usage_on_extension_schema(): void {
        $role = $this->collection . '_role';
        $connection = pg_connect($this->dsn, PGSQL_CONNECT_FORCE_NEW);
        $extensionschema = pg_fetch_result(pg_query(
            $connection,
            "SELECT n.nspname FROM pg_extension e JOIN pg_namespace n ON n.oid = e.extnamespace WHERE e.extname = 'vector'"
        ), 0, 0);
        $quotedschema = pg_escape_identifier($connection, $extensionschema);
        $quotedrole = pg_escape_identifier($connection, $role);
        // A grant to PUBLIC cannot be revoked for a single role, so it is revoked for all roles during the test.
        $publicusage = pg_fetch_result(pg_query_params(
            $connection,
            "SELECT has_schema_privilege('public', $1, 'USAGE')",
            [$extensionschema]
        ), 0, 0) === 't';
        pg_query($connection, "CREATE ROLE {$quotedrole} LOGIN PASSWORD 'secret'");
        try {
            pg_query($connection, "REVOKE USAGE ON SCHEMA {$quotedschema} FROM PUBLIC");
            $instance = $this->driver->get_instance();
            $instance->set_username($role);
            $instance->set_secret('secret');
            $driver = new vecstore($instance);

            $response = $driver->is_available();
            unset($driver);

            $this->assertSame(500, $response->get_code());
            $this->assertSame(
                get_string('error_extensionschemanousage', 'aivecstore_postgres', $extensionschema),
                $response->get_errormessage()
            );
        } finally {
            if ($publicusage) {
                pg_query($connection, "GRANT USAGE ON SCHEMA {$quotedschema} TO PUBLIC");
            }
            pg_query($connection, "DROP ROLE {$quotedrole}");
            pg_close($connection);
        }
    }
}
