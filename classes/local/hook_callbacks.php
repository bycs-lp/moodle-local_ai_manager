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

namespace local_ai_manager\local;

use core\exception\invalid_parameter_exception;
use core\hook\di_configuration;
use core\hook\navigation\primary_extend;
use moodle_url;
use navigation_node;

/**
 * Hook listener callbacks.
 *
 * @package    local_ai_manager
 * @copyright  2024 ISB Bayern
 * @author     Philipp Memmel
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class hook_callbacks {
    /**
     * Hook callback function to extend the primary navigation.
     *
     * @param primary_extend $hook the primary_extend hook object
     */
    public static function extend_primary_navigation(primary_extend $hook): void {
        if (empty(get_config('local_ai_manager', 'addnavigationentry'))) {
            return;
        }

        $node = navigation_node::create(
            get_string('aiadministrationlink', 'local_ai_manager'),
            new moodle_url('/local/ai_manager/tenant_config.php'),
            key: 'local_ai_manager'
        );

        try {
            $accessmanager = \core\di::get(access_manager::class);
            $tenant = \core\di::get(tenant_factory::class)->get();
            if (!$accessmanager->is_tenant_manager() || !$tenant->is_tenant_allowed()) {
                return;
            }
            $hook->get_primaryview()->add_node($node);
        } catch (invalid_parameter_exception) {
            if (has_capability('local/ai_manager:managetenants', \context_system::instance())) {
                $hook->get_primaryview()->add_node($node);
            } else {
                return;
            }
        }
    }

    /**
     * Hook callback function to configure the DI container.
     *
     * The current tenant must only be retrieved via {@see tenant_factory}. Retrieving the tenant directly from the DI container
     * would return a tenant which does not respect a tenant set via {@see tenant_factory::set()}, so this is being prohibited.
     *
     * @param di_configuration $hook the di_configuration hook object
     */
    public static function configure_di(di_configuration $hook): void {
        $hook->add_definition(tenant::class, function (): never {
            throw new \coding_exception('Do not retrieve the tenant from the DI container, use '
                . tenant_factory::class . ' instead.');
        });
    }
}
