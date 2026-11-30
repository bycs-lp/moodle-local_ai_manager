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
 * Checks whether a PostgreSQL database provides everything the vector store backend aivecstore_postgres needs.
 *
 * The script only uses Moodle core and the PHP extension pgsql, not the code of local_ai_manager, so it can be run on
 * any Moodle site (e.g. before installing the vector store backend). It runs the same statements as the driver
 * (pgvector extension, collection table and index, inserting embeddings in a transaction, similarity search with
 * filters, reading and deleting documents) on a temporary table which is dropped afterwards.
 *
 * Copy the script to any directory of a Moodle site and pass the path of config.php with --config if it is not located
 * in the default location of local/ai_manager/vectorstores/postgres/cli.
 *
 * @package    aivecstore_postgres
 * @copyright  2026 ISB Bayern
 * @author     Philipp Memmel
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

define('CLI_SCRIPT', true);

// The config path has to be known before Moodle (and its CLI library) is loaded.
$configpath = __DIR__ . '/../../../../../config.php';
foreach ($argv as $arg) {
    if (str_starts_with($arg, '--config=')) {
        $configpath = substr($arg, strlen('--config='));
    }
}
require($configpath);
require_once($CFG->libdir . '/clilib.php');

[$options, $unrecognized] = cli_get_params(
    [
        'help' => false,
        'config' => '',
        'host' => '',
        'port' => 5432,
        'dbname' => '',
        'user' => '',
        'password' => '',
        'sslmode' => 'require',
        'schema' => '',
        'dimensions' => 1024,
        'benchmark' => 0,
        'keep' => false,
    ],
    ['h' => 'help']
);

if ($unrecognized) {
    cli_error(get_string('cliunknowoption', 'admin', implode(PHP_EOL . '  ', $unrecognized)));
}

$help = <<<EOT
Checks whether a PostgreSQL database can be used as vector database by the backend aivecstore_postgres.

The checks run the statements of the backend on a temporary table (dropped afterwards): pgvector extension, collection
table and index, inserting embeddings in a transaction, similarity search with filters, reading and deleting documents.

Options:
--host=HOST          Host of the database server (required).
--port=PORT          Port of the database server (default 5432).
--dbname=NAME        Name of the database (required).
--user=USER          Database user (required).
--password=PASSWORD  Password. If empty, libpq uses the environment variable PGPASSWORD or ~/.pgpass.
--sslmode=MODE       libpq sslmode (default require, as enforced by the backend unless insecure connections are allowed).
--schema=SCHEMA      Schema of the tables, as the parameter schema in the endpoint of the vector database
                     (?sslmode=require&schema=SCHEMA). The schema of the pgvector extension is added to the search_path.
                     Without it the default schema (search_path) of the user is used.
--dimensions=N       Dimensions of the test vectors (default 1024 = BAAI/bge-m3, e.g. 1536/3072 for OpenAI models).
--benchmark=N        Additionally insert N vectors and measure the similarity search (default 0 = no benchmark).
--keep               Do not drop the test table.
--config=PATH        Path of the config.php of the Moodle site, if the script is not in its default location.
-h, --help           Print this help.

Example:
\$ php check_database.php --host=db.example.org --dbname=vectors --user=moodle --dimensions=1024

EOT;

if ($options['help']) {
    cli_writeln($help);
    exit(0);
}
foreach (['host', 'dbname', 'user'] as $required) {
    if ($options[$required] === '') {
        cli_writeln($help);
        cli_error("Option --{$required} is required.");
    }
}
$dimensions = (int) $options['dimensions'];
if ($dimensions < 3) {
    cli_error('Option --dimensions has to be at least 3.');
}

$failures = 0;
$warnings = 0;

/**
 * Prints the result of a check.
 *
 * @param string $status OK, WARN or FAIL.
 * @param string $label The check.
 * @param string $details Details of the result.
 */
$report = static function (string $status, string $label, string $details = '') use (&$failures, &$warnings): void {
    if ($status === 'FAIL') {
        $failures++;
    } else if ($status === 'WARN') {
        $warnings++;
    }
    cli_writeln(str_pad("[{$status}]", 7) . $label . ($details !== '' ? ': ' . $details : ''));
};

/**
 * Builds a test vector: a peak at a position derived from the seed, all other components small.
 *
 * @param int $seed The seed, equal seeds give equal vectors.
 * @return float[] The vector.
 */
$buildvector = static function (int $seed) use ($dimensions): array {
    $vector = array_fill(0, $dimensions, 0.01);
    $vector[($seed * 7) % $dimensions] = 1.0;
    $vector[($seed * 13 + 1) % $dimensions] = 0.5;
    return $vector;
};

/**
 * Converts a vector to the text literal of pgvector, as the backend does.
 *
 * @param float[] $vector The vector.
 * @return string The literal, e.g. "[1,0.5,0]".
 */
$toliteral = static fn(array $vector): string =>
    '[' . implode(',', array_map(static fn($value): string => (string) (float) $value, $vector)) . ']';

/**
 * Runs a parameterised statement and fails with the error of the database.
 *
 * @param string $sql The statement.
 * @param array $params The parameters.
 * @return \PgSql\Result The result.
 */
$query = static function (string $sql, array $params = []) use (&$connection): \PgSql\Result {
    $result = @pg_query_params($connection, $sql, $params);
    if ($result === false) {
        throw new \RuntimeException(pg_last_error($connection));
    }
    return $result;
};

cli_heading('Checking PostgreSQL vector database ' . $options['host'] . ':' . $options['port'] . '/' . $options['dbname']);

// PHP and Moodle prerequisites.
if (!function_exists('pg_connect')) {
    $report('FAIL', 'PHP extension pgsql', 'not loaded, the backend cannot connect to PostgreSQL');
    exit(1);
}
$report('OK', 'PHP extension pgsql', 'loaded');

$urlhost = str_contains($options['host'], ':') ? '[' . $options['host'] . ']' : $options['host'];
$curlhelper = new \core\files\curl_security_helper();
if ($curlhelper->url_is_blocked('http://' . $urlhost . ':' . (int) $options['port'] . '/')) {
    $report('FAIL', 'Moodle cURL security settings',
        'host or port blocked (curlsecurityblockedhosts / curlsecurityallowedport), the backend refuses to connect');
} else {
    $report('OK', 'Moodle cURL security settings', 'host and port allowed');
}
if (!in_array($options['sslmode'], ['require', 'verify-ca', 'verify-full'], true)) {
    $report('WARN', 'Encryption', "sslmode '{$options['sslmode']}' is only accepted by the backend with the setting "
        . 'local_ai_manager/allowinsecurevecstore');
}

// Connection, built like instance::get_connection_string() of the backend.
$pairs = [];
foreach (['host', 'port', 'dbname', 'user', 'password', 'sslmode'] as $key) {
    $value = (string) $options[$key];
    if ($value !== '') {
        $pairs[] = $key . "='" . addcslashes($value, "'\\") . "'";
    }
}
$connection = @pg_connect(implode(' ', $pairs), PGSQL_CONNECT_FORCE_NEW);
if ($connection === false) {
    $error = error_get_last()['message'] ?? 'unknown error';
    $report('FAIL', 'Connection', $error);
    exit(1);
}
$report('OK', 'Connection', 'established as user ' . $options['user']);

$table = 'moodle_check_' . substr(sha1(random_string(20)), 0, 12);
$tableidentifier = pg_escape_identifier($connection, $table);
$tablecreated = false;

try {
    // Server.
    $row = pg_fetch_assoc($query("SELECT current_setting('server_version_num')::int AS num,
                                         current_setting('server_version') AS version, current_schema() AS schemaname,
                                         current_setting('search_path') AS searchpath"));
    if ((int) $row['num'] < 130000) {
        $report('WARN', 'PostgreSQL version', $row['version'] . ' (current pgvector releases require PostgreSQL 13 or later)');
    } else {
        $report('OK', 'PostgreSQL version', $row['version']);
    }

    // Schema: the backend uses the parameter schema of the endpoint, otherwise the default schema of the user.
    $defaultschema = $row['schemaname'];
    if ($options['schema'] !== '') {
        $schema = $options['schema'];
        if (!pg_fetch_result($query('SELECT COUNT(*) FROM pg_namespace WHERE nspname = $1', [$schema]), 0, 0)) {
            throw new \RuntimeException("schema {$schema} does not exist");
        }
        // As vecstore::set_search_path(): the schema, followed by the schema of the pgvector extension.
        $schemas = [$schema];
        $result = $query("SELECT n.nspname FROM pg_extension e JOIN pg_namespace n ON n.oid = e.extnamespace
                           WHERE e.extname = 'vector'");
        $extensionschema = pg_fetch_result($result, 0, 0);
        if ($extensionschema !== false && $extensionschema !== $schema) {
            $schemas[] = $extensionschema;
        }
        $query('SET search_path TO ' . implode(', ', array_map(
            static fn(string $name): string => pg_escape_identifier($connection, $name), $schemas)));
        $schemasource = 'from --schema, use the parameter schema in the endpoint: ?sslmode=require&schema=' . rawurlencode($schema);
    } else if ($defaultschema === null) {
        throw new \RuntimeException("the user has no default schema (search_path: {$row['searchpath']}). Pass the schema with "
            . '--schema and use the parameter schema in the endpoint of the vector database, '
            . 'e.g. ?sslmode=require&schema=<schema>');
    } else {
        $schema = $defaultschema;
        $schemasource = 'default schema of the user';
    }
    if (pg_fetch_result($query("SELECT has_schema_privilege($1, 'CREATE')", [$schema]), 0, 0) !== 't') {
        throw new \RuntimeException("user {$options['user']} has no CREATE privilege on schema {$schema}, needed to create the "
            . 'tables of the embedding models: GRANT USAGE, CREATE ON SCHEMA ' . pg_escape_identifier($connection, $schema)
            . ' TO ' . pg_escape_identifier($connection, $options['user']));
    }
    $report('OK', 'Schema', "{$schema} ({$schemasource}), CREATE allowed");

    $ssl = pg_fetch_assoc($query('SELECT ssl, version FROM pg_stat_ssl WHERE pid = pg_backend_pid()'));
    if ($ssl && $ssl['ssl'] === 't') {
        $report('OK', 'Encryption', 'TLS ' . $ssl['version']);
    } else {
        $report('WARN', 'Encryption', 'connection is not encrypted');
    }

    // The pgvector extension, created by the backend if missing.
    $available = pg_fetch_assoc($query("SELECT default_version, installed_version FROM pg_available_extensions
                                         WHERE name = 'vector'"));
    if (!$available) {
        throw new \RuntimeException('pgvector is not available on the server (extension "vector" missing)');
    }
    if ($available['installed_version'] === null) {
        try {
            $query('CREATE EXTENSION IF NOT EXISTS vector');
            $report('OK', 'pgvector extension', 'created, version ' . $available['default_version']);
        } catch (\RuntimeException $exception) {
            throw new \RuntimeException('pgvector is available but not installed in the database and cannot be created by '
                . 'the user (has to be done by a database administrator: CREATE EXTENSION vector): ' . $exception->getMessage());
        }
    } else {
        $report('OK', 'pgvector extension', 'installed, version ' . $available['installed_version']);
    }
    $installedversion = pg_fetch_result($query("SELECT extversion FROM pg_extension WHERE extname = 'vector'"), 0, 0);
    if (version_compare($installedversion, '0.5.0', '<')) {
        $report('WARN', 'pgvector version', "{$installedversion} is old, 0.5.0 or later is recommended (HNSW indexes)");
    }
    // The type vector and its operators need the USAGE privilege on the schema of the extension and have to be on the
    // search_path, which the backend ensures if the endpoint has the parameter schema.
    $extension = pg_fetch_assoc($query("SELECT n.nspname, n.nspname = ANY (current_schemas(true)) AS onpath,
                                               has_schema_privilege(n.nspname, 'USAGE') AS canuse
                                          FROM pg_extension e
                                          JOIN pg_namespace n ON n.oid = e.extnamespace
                                         WHERE e.extname = 'vector'"));
    if ($extension['canuse'] !== 't') {
        throw new \RuntimeException("user {$options['user']} has no USAGE privilege on schema {$extension['nspname']} of the "
            . 'pgvector extension, needed for the type vector and its operators (no access to tables): GRANT USAGE ON SCHEMA '
            . pg_escape_identifier($connection, $extension['nspname']) . ' TO '
            . pg_escape_identifier($connection, $options['user']));
    }
    if ($extension['onpath'] !== 't') {
        throw new \RuntimeException("pgvector is installed in schema {$extension['nspname']}, which is not on the search_path "
            . 'of the user, so the type vector is not found. Pass the schema of the tables with --schema and use the parameter '
            . 'schema in the endpoint, then the backend adds the schema of the extension to the search_path');
    }
    $report('OK', 'pgvector schema', "{$extension['nspname']} (USAGE allowed)");

    // Collection table and index, as vecstore::create_collection().
    $query("CREATE TABLE IF NOT EXISTS {$tableidentifier} "
        . "(id text PRIMARY KEY, documentid bigint NOT NULL, embedding vector({$dimensions}), payload jsonb)");
    $tablecreated = true;
    $index = pg_escape_identifier($connection, 'documentid_' . substr(sha1($table), 0, 20));
    $query("CREATE INDEX IF NOT EXISTS {$index} ON {$tableidentifier} (documentid)");
    $exists = pg_fetch_result($query('SELECT to_regclass($1) AS oid', [$tableidentifier]), 0, 0);
    if ($exists === null || $exists === '') {
        throw new \RuntimeException('the created table is not found by to_regclass()');
    }
    $report('OK', 'Create collection', "table {$schema}.{$table} with vector({$dimensions}) and document id index");

    // Inserting embeddings in a transaction, as vecstore::store_embeddings(): 2 documents with 3 chunks each.
    $insert = "INSERT INTO {$tableidentifier} (id, documentid, embedding, payload) VALUES ($1, $2, $3::vector, $4::jsonb)";
    $query('BEGIN');
    foreach ([101, 102] as $documentid) {
        for ($chunk = 1; $chunk <= 3; $chunk++) {
            $query($insert, [
                \core\uuid::generate(),
                $documentid,
                $toliteral($buildvector($documentid * 10 + $chunk)),
                json_encode(['chunk' => $chunk, 'maxchunks' => 3, 'content' => "Document {$documentid} chunk {$chunk}"]),
            ]);
        }
    }
    $query('COMMIT');
    $count = (int) pg_fetch_result($query("SELECT COUNT(*) FROM {$tableidentifier}"), 0, 0);
    if ($count !== 6) {
        throw new \RuntimeException("expected 6 rows after inserting, found {$count}");
    }
    $report('OK', 'Store embeddings', '6 vectors inserted in a transaction');

    // A failing statement rolls back the whole batch.
    $query('BEGIN');
    $query($insert, [\core\uuid::generate(), 103, $toliteral($buildvector(1)), '{}']);
    $rolledback = false;
    try {
        $query($insert, [\core\uuid::generate(), 103, '[1,2]', '{}']);
    } catch (\RuntimeException $exception) {
        $rolledback = true;
    }
    $query('ROLLBACK');
    $count = (int) pg_fetch_result($query("SELECT COUNT(*) FROM {$tableidentifier} WHERE documentid = 103"), 0, 0);
    if (!$rolledback || $count !== 0) {
        throw new \RuntimeException('a vector with wrong dimensions was accepted or the transaction was not rolled back');
    }
    $report('OK', 'Transaction rollback', 'vectors with wrong dimensions are rejected, the batch is rolled back');

    // Similarity search with filters, as vecstore::query_collection().
    $search = static function (array $vector, int $topk, string $where, array $params) use ($query, $tableidentifier, $toliteral) {
        $sql = 'SELECT id, documentid, payload, embedding::text AS vector, 1 - (embedding <=> $1::vector) AS score '
            . "FROM (SELECT id, documentid, payload, embedding FROM {$tableidentifier} {$where} "
            . 'ORDER BY embedding <=> $1::vector ASC LIMIT ' . $topk . ') AS nearest '
            . 'ORDER BY embedding <=> $1::vector ASC';
        return pg_fetch_all($query($sql, array_merge([$toliteral($vector)], $params)));
    };
    $rows = $search($buildvector(102 * 10 + 2), 3, 'WHERE documentid IN ($2, $3)', ['101', '102']);
    $first = $rows[0] ?? null;
    $payload = $first ? json_decode($first['payload'], true, flags: JSON_THROW_ON_ERROR) : [];
    if (
        count($rows) !== 3
        || (int) $first['documentid'] !== 102
        || ($payload['chunk'] ?? null) !== 2
        || abs((float) $first['score'] - 1.0) > 1e-5
    ) {
        throw new \RuntimeException('the nearest neighbour of a stored vector is not the vector itself: '
            . json_encode($rows ? array_map(static fn($row) => [$row['documentid'], $row['payload'], $row['score']], $rows) : []));
    }
    $scores = array_map(static fn(array $row): float => (float) $row['score'], $rows);
    $sorted = $scores;
    rsort($sorted);
    if ($scores !== $sorted) {
        throw new \RuntimeException('the matches are not sorted by cosine similarity');
    }
    $report('OK', 'Similarity search', 'cosine distance operator <=>, top 3 sorted, exact match with score ' .
        round((float) $first['score'], 6));

    $rows = $search($buildvector(102 * 10 + 2), 5, 'WHERE documentid = $2 AND payload->>\'chunk\' = $3', ['101', '3']);
    if (count($rows) !== 1 || (int) $rows[0]['documentid'] !== 101) {
        throw new \RuntimeException('the filters on the document id and the payload do not restrict the matches');
    }
    $report('OK', 'Search filters', 'document id column and payload (jsonb ->>) filters');

    // Reading a document, as vecstore::get_document_from_collection().
    $rows = pg_fetch_all($query("SELECT id, documentid, payload, '' AS vector FROM {$tableidentifier} "
        . "WHERE documentid = $1 AND payload->>'chunk' IN ($2, $3)", ['101', '1', '2']));
    if (count($rows) !== 2) {
        throw new \RuntimeException('expected 2 chunks of document 101, found ' . count($rows));
    }
    $vector = pg_fetch_result($query("SELECT embedding::text FROM {$tableidentifier} LIMIT 1"), 0, 0);
    if (count(json_decode($vector, true, flags: JSON_THROW_ON_ERROR)) !== $dimensions) {
        throw new \RuntimeException('the text representation of a vector cannot be read');
    }
    $report('OK', 'Read documents', 'chunks of a document by payload filter, vectors as text');

    // Deleting documents, as vecstore::delete_from_collection().
    $query("DELETE FROM {$tableidentifier} WHERE documentid IN ($1, $2)", ['101', '999']);
    $count = (int) pg_fetch_result($query("SELECT COUNT(*) FROM {$tableidentifier}"), 0, 0);
    if ($count !== 3) {
        throw new \RuntimeException("expected 3 rows after deleting document 101, found {$count}");
    }
    $report('OK', 'Delete documents', 'by document id');

    // Optional benchmark of the similarity search on a larger collection.
    $benchmark = (int) $options['benchmark'];
    if ($benchmark > 0) {
        $start = microtime(true);
        $query('BEGIN');
        for ($i = 0; $i < $benchmark; $i++) {
            $query($insert, [\core\uuid::generate(), 1000 + intdiv($i, 100), $toliteral($buildvector($i + 1000)),
                json_encode(['chunk' => $i % 100 + 1, 'content' => str_repeat('x', 1000)])]);
        }
        $query('COMMIT');
        $inserttime = microtime(true) - $start;
        $query("ANALYZE {$tableidentifier}");
        $start = microtime(true);
        $search($buildvector(1500), 30, '', []);
        $searchtime = microtime(true) - $start;
        $start = microtime(true);
        $search($buildvector(1500), 30, 'WHERE documentid IN ($2, $3, $4)', ['1000', '1001', '1002']);
        $filteredtime = microtime(true) - $start;
        $report('OK', 'Benchmark', sprintf('%d vectors inserted in %.1f s, search over all %.0f ms, over 3 documents %.0f ms',
            $benchmark, $inserttime, $searchtime * 1000, $filteredtime * 1000));
    }
} catch (\Throwable $exception) {
    // Leave an aborted transaction, otherwise the cleanup fails as well.
    @pg_query($connection, 'ROLLBACK');
    $report('FAIL', 'Check aborted', $exception->getMessage());
} finally {
    // Dropping the collection, as vecstore::delete_collection().
    if ($tablecreated && !$options['keep']) {
        if (@pg_query($connection, "DROP TABLE IF EXISTS {$tableidentifier}") === false) {
            $report('FAIL', 'Delete collection', pg_last_error($connection));
        } else {
            $report('OK', 'Delete collection', "table {$table} dropped");
        }
    } else if ($tablecreated) {
        $report('WARN', 'Delete collection', "table {$table} kept (--keep)");
    }
    pg_close($connection);
}

cli_writeln('');
if ($failures > 0) {
    cli_writeln("The database cannot be used as vector database: {$failures} check(s) failed, {$warnings} warning(s).");
    exit(1);
}
cli_writeln('The database can be used as vector database' . ($warnings > 0 ? " ({$warnings} warning(s))." : '.'));
exit(0);
















