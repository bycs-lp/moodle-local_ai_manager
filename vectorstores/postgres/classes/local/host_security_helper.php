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

namespace aivecstore_postgres\local;

/**
 * Checks database servers against the blocked hosts of the PostgreSQL vector store.
 *
 * Reuses the host checks of the core cURL security helper (IPv4/IPv6 addresses and ranges, domains and wildcard domains),
 * but reads the entries from the setting aivecstore_postgres/blockedhosts instead of the cURL settings. Ports are not
 * restricted.
 *
 * @package    aivecstore_postgres
 * @copyright  2026 ISB Bayern
 * @author     Philipp Memmel
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class host_security_helper extends \core\files\curl_security_helper {
    /**
     * Checks a host against the blocked hosts and returns the checked addresses the connection has to use.
     *
     * A connection must only use the returned addresses: resolving the host name again when connecting could return
     * another (blocked) address (DNS rebinding).
     *
     * @param string $host the host name or IP address of the database server
     * @return ?string[] null if the host is blocked, otherwise the checked IP addresses of the host name; empty if there is
     *  nothing to pin (the host is an IP address or no IP addresses are blocked)
     */
    public function get_allowed_addresses(string $host): ?array {
        $this->allowedips = [];
        if ($this->host_is_blocked($host)) {
            return null;
        }
        return $this->allowedips;
    }

    #[\Override]
    protected function get_blocked_hosts() {
        $blockedhosts = (string) get_config('aivecstore_postgres', 'blockedhosts');
        return array_filter(array_map('trim', explode("\n", $blockedhosts)));
    }

    #[\Override]
    protected function get_allowed_ports() {
        return [];
    }
}
