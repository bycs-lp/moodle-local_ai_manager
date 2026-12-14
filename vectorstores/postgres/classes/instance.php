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

use aivecstore_postgres\local\host_security_helper;
use local_ai_manager\base_vecstore_instance;

/**
 * Vector store instance class for the PostgreSQL/pgvector backend.
 *
 * PostgreSQL uses the shared connection fields of {@see base_vecstore_instance} like Qdrant: the endpoint is the
 * database server as URL (postgresql://host:port/database, optionally with the parameter sslmode), the user name has its
 * own field and the password is stored in the (masked) secret field. The libpq connection string is built from these
 * values when connecting, so no credentials are part of a visible or stored connection string.
 *
 * @package    aivecstore_postgres
 * @copyright  2026 Exputo Inc.
 * @author     David Pesce <david.pesce@exputo.com>
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class instance extends base_vecstore_instance {
    /** @var string[] The ssl modes which guarantee an encrypted connection. */
    private const SECURE_SSLMODES = ['require', 'verify-ca', 'verify-full'];

    /** @var int The port of PostgreSQL servers if the endpoint does not contain one. */
    private const DEFAULT_PORT = 5432;

    #[\Override]
    protected function extend_form_definition(\MoodleQuickForm $mform): void {
        // Adapt the shared endpoint field: it is not an HTTP URL.
        $endpointelement = $mform->getElement('endpoint');
        $endpointelement->setLabel(get_string('endpoint', 'aivecstore_postgres'));
        $endpointelement->updateAttributes(['placeholder' => get_string('endpointplaceholder', 'aivecstore_postgres')]);
        $mform->setType('endpoint', PARAM_RAW_TRIMMED);
        $mform->getElement('endpointdescription')->setText(get_string('endpointdescription', 'aivecstore_postgres'));
    }

    #[\Override]
    protected function uses_username(): bool {
        return true;
    }

    #[\Override]
    protected function get_secret_label(): string {
        return get_string('password', 'aivecstore_postgres');
    }

    #[\Override]
    protected function extend_validation(array $data, array $files): array {
        $errors = [];
        if (empty($data['endpoint'])) {
            $errors['endpoint'] = get_string('formvalidation_endpoint', 'aivecstore_postgres');
        }
        if (empty($data['username'])) {
            $errors['username'] = get_string('formvalidation_username', 'aivecstore_postgres');
        }
        return $errors;
    }

    #[\Override]
    public function validate_endpoint(string $endpoint): ?string {
        $parts = $this->parse_endpoint($endpoint);
        if ($parts === null) {
            return get_string('formvalidation_endpointformat', 'aivecstore_postgres');
        }
        if (
            $parts['sslmode'] !== null
            && !in_array($parts['sslmode'], self::SECURE_SSLMODES)
            && !$this->is_insecure_allowed()
        ) {
            return get_string('formvalidation_endpointsslmode', 'aivecstore_postgres');
        }
        // Apply the blocked hosts of the PostgreSQL vector store (same syntax and checks as the cURL blocked hosts).
        if ((new host_security_helper())->get_allowed_addresses($parts['host']) === null) {
            return get_string('formvalidation_endpointblocked', 'aivecstore_postgres');
        }
        return null;
    }

    /**
     * Builds the libpq connection string from the endpoint, the user name and the password of the instance.
     *
     * The endpoint is validated again, so a connection is never opened with values that would not pass the form validation.
     * If insecure connections are not allowed, an encrypted connection is required even if the endpoint does not
     * specify an ssl mode. The connection is pinned to a checked address of the host (hostaddr), libpq still uses the host
     * name for the verification of the server certificate.
     *
     * @return string the libpq connection string
     * @throws \moodle_exception if the endpoint must not be used
     */
    public function get_connection_string(): string {
        $endpoint = trim((string) $this->get_endpoint());
        $error = $this->validate_endpoint($endpoint);
        if ($error !== null) {
            throw new \moodle_exception('connectionrefused', 'aivecstore_postgres', '', $error);
        }
        $parts = $this->parse_endpoint($endpoint);
        if ($parts['sslmode'] === null && !$this->is_insecure_allowed()) {
            $parts['sslmode'] = 'require';
        }
        // The host is resolved again, it may resolve to another address than during the validation.
        $addresses = (new host_security_helper())->get_allowed_addresses($parts['host']);
        if ($addresses === null) {
            throw new \moodle_exception(
                'connectionrefused',
                'aivecstore_postgres',
                '',
                get_string('formvalidation_endpointblocked', 'aivecstore_postgres')
            );
        }

        $values = [
            'host' => $parts['host'],
            // Nothing to pin if the host is an IP address or no IP addresses are blocked.
            'hostaddr' => $addresses[0] ?? null,
            'port' => $parts['port'],
            'dbname' => $parts['dbname'],
            'user' => $this->get_username(),
            'password' => $this->get_secret(),
            'sslmode' => $parts['sslmode'],
        ];
        $pairs = [];
        foreach ($values as $key => $value) {
            if ($value !== null && $value !== '') {
                $pairs[] = $key . "='" . addcslashes((string) $value, "'\\") . "'";
            }
        }
        return implode(' ', $pairs);
    }

    /**
     * Returns the schema of the endpoint the collection tables are created and searched in.
     *
     * @return ?string the schema, null if the endpoint has no (or an empty) schema, then the default search_path of the
     *  database user is used
     */
    public function get_schema(): ?string {
        $parts = $this->parse_endpoint(trim((string) $this->get_endpoint()));
        return $parts === null || $parts['schema'] === '' ? null : $parts['schema'];
    }

    /**
     * Returns whether the admin allows insecure (unencrypted) vector database connections.
     *
     * @return bool true if insecure connections are allowed
     */
    protected function is_insecure_allowed(): bool {
        return !empty(get_config('local_ai_manager', 'allowinsecurevecstore'));
    }

    /**
     * Splits an endpoint of the form postgresql://host[:port]/dbname[?sslmode=mode][&schema=schema] into its parts.
     *
     * Credentials and all other parameters are rejected: they have own fields or could redirect the connection
     * (e.g. host, service, sslrootcert).
     *
     * @param string $endpoint the endpoint
     * @return ?array the parts (host, port, dbname, sslmode and schema, which are null if not specified), null if the format
     *  is invalid
     */
    protected function parse_endpoint(string $endpoint): ?array {
        $url = parse_url($endpoint);
        if (
            $url === false
            || !in_array($url['scheme'] ?? '', ['postgresql', 'postgres'])
            || empty($url['host'])
            || isset($url['user'])
            || isset($url['pass'])
            || isset($url['fragment'])
        ) {
            return null;
        }
        $dbname = trim($url['path'] ?? '', '/');
        if ($dbname === '' || str_contains($dbname, '/')) {
            return null;
        }
        $query = [];
        parse_str($url['query'] ?? '', $query);
        if (
            array_diff(array_keys($query), ['sslmode', 'schema'])
            || !is_string($query['sslmode'] ?? '')
            || !is_string($query['schema'] ?? '')
        ) {
            return null;
        }
        return [
            'host' => trim($url['host'], '[]'),
            'port' => $url['port'] ?? self::DEFAULT_PORT,
            'dbname' => rawurldecode($dbname),
            'sslmode' => $query['sslmode'] ?? null,
            'schema' => $query['schema'] ?? null,
        ];
    }
}
