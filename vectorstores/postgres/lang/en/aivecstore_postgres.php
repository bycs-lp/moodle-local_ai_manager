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
 * Lang strings for aivecstore_postgres - EN.
 *
 * @package    aivecstore_postgres
 * @copyright  2026 ISB Bayern
 * @author     Philipp Memmel
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

$string['blockedhosts'] = 'Blocked database hosts';
$string['blockedhosts_desc'] = 'PostgreSQL vector databases on these hosts cannot be used. Same syntax as the cURL blocked hosts list: one IPv4 or IPv6 address, range (CIDR or last-group range), host name or wildcard host name (*.example.com) per line. Host names are also blocked if they resolve to a blocked IP address. Ports are not restricted. This list is independent of the Moodle cURL security settings. An empty list allows all hosts.';
$string['connectionrefused'] = 'The connection settings are not allowed: {$a}';
$string['endpoint'] = 'Database server';
$string['endpointdescription'] = 'Server, port and database of your pgvector database as URL, for example postgresql://your-db-host:5432/dbname. Without the parameter sslmode an encrypted connection (sslmode=require) is used unless insecure connections are allowed in the settings. With the parameter schema (e.g. ?sslmode=require&schema=vectors) the tables are created and searched in this schema, otherwise in the default schema of the database user. The collection name below is used as the table name.';
$string['endpointplaceholder'] = 'postgresql://your-db-host:5432/dbname';
$string['error_authenticationfailed'] = 'The authentication at the PostgreSQL database failed. Check the user name and the password.';
$string['error_connectionsettingsnotallowed'] = 'The connection settings of the PostgreSQL database are not allowed.';
$string['error_extensionmissing'] = 'The pgvector extension is not installed in the PostgreSQL database. Ask the database administrator to run "CREATE EXTENSION vector;" in the database (requires superuser privileges).';
$string['error_extensionschemanousage'] = 'The database user has no USAGE privilege on the schema "{$a}" of the pgvector extension. Ask the database administrator to grant USAGE on this schema to the database user.';
$string['formvalidation_endpoint'] = 'Please enter the database server';
$string['formvalidation_endpointblocked'] = 'This database host is blocked by the site administration (setting "Blocked database hosts" of the PostgreSQL vector store).';
$string['formvalidation_endpointformat'] = 'Please enter the database server as postgresql://host:port/database. The user name and the password have their own fields, "sslmode" and "schema" are the only allowed parameters.';
$string['formvalidation_endpointsslmode'] = 'For security and data privacy reasons only encrypted connections are allowed: use sslmode=require, verify-ca or verify-full.';
$string['formvalidation_username'] = 'Please enter the user name';
$string['password'] = 'Password';
$string['pluginname'] = 'PostgreSQL (pgvector)';
$string['privacy:metadata:postgres'] = 'Text content of other plugins (e.g. course contents to be searched with AI) is sent to the configured PostgreSQL (pgvector) database and stored there together with its embedding vector. The stored content is not linked to users.';
$string['privacy:metadata:postgres:content'] = 'The text content (excerpt of a document), which may contain personal data.';
$string['privacy:metadata:postgres:documentid'] = 'The id of the document the excerpt belongs to.';
$string['privacy:metadata:postgres:metadata'] = 'Additional technical data of the excerpt defined by the calling plugin, e.g. the position of the excerpt in the document.';
