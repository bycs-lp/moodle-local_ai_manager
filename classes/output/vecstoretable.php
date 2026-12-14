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

namespace local_ai_manager\output;

use html_writer;
use local_ai_manager\local\access_manager;
use local_ai_manager\local\tenant_factory;
use local_ai_manager\local\vecstore_factory;
use local_ai_manager\plugininfo\aivecstore;
use moodle_url;
use renderable;
use renderer_base;
use stdClass;
use templatable;

/**
 * Vector database table widget shown on the tenant_config.php page.
 *
 * @package    local_ai_manager
 * @copyright  2026 Exputo Inc.
 * @author     David Pesce <david.pesce@exputo.com>
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class vecstoretable implements renderable, templatable {
    #[\Override]
    public function export_for_template(renderer_base $output): stdClass {
        $tenant = \core\di::get(tenant_factory::class)->get();

        // Build the "add" menu from the enabled vector store backends.
        $addoptions = [];
        foreach (aivecstore::get_enabled_plugins() as $vecstorename) {
            $addoptions[] = [
                'label' => get_string('pluginname', 'aivecstore_' . $vecstorename),
                'addurl' => (new moodle_url(
                    '/local/ai_manager/edit_vecstore.php',
                    ['vecstorename' => $vecstorename, 'tenant' => $tenant->get_identifier()]
                ))->out(false),
            ];
        }

        $factory = new vecstore_factory();
        $accessmanager = \core\di::get(access_manager::class);
        $primaryinstance = $factory->find_primary_instance();
        $primaryid = $primaryinstance ? $primaryinstance->get_id() : 0;
        $globalprimary = $factory->find_global_primary_instance();
        $canmanageglobal = has_capability('local/ai_manager:manageglobalvecstores', \context_system::instance());

        $instances = $factory->get_available_instances();
        $vecstores = [];
        foreach ($instances as $instance) {
            $isprimary = $instance->get_id() === $primaryid;
            // While a global primary is forced, only site administrators can switch it to another global vector store.
            $cansetprimary = !$isprimary && $instance->is_enabled()
                && ($globalprimary === null || ($canmanageglobal && $instance->is_global()));
            // Site administrators setting a global vector store as primary force it as primary of all tenants.
            $setsglobalprimary = $cansetprimary && $canmanageglobal && $instance->is_global();
            $instancename = format_string($instance->get_name());
            // Users not allowed to manage an instance (e.g. tenant managers for global ones) must not see its connection data.
            $canmanage = $accessmanager->can_manage_vecstoreinstance($instance);
            $linkedname = ($canmanage && $instance->is_enabled())
                ? html_writer::link(
                    new moodle_url(
                        '/local/ai_manager/edit_vecstore.php',
                        ['id' => $instance->get_id(), 'tenant' => $tenant->get_identifier()]
                    ),
                    s($instance->get_name())
                )
                : s($instance->get_name());

            $vecstores[] = [
                'name' => $linkedname,
                'backendname' => get_string('pluginname', 'aivecstore_' . $instance->get_vecstore()),
                'endpoint' => $canmanage ? $instance->get_endpoint() : null,
                'collection' => $canmanage ? $instance->get_collection() : null,
                'enabled' => $instance->is_enabled(),
                'isprimary' => $isprimary,
                'isglobal' => $instance->is_global(),
                'testurl' => ($canmanage && $instance->is_enabled())
                    ? (new moodle_url(
                        '/local/ai_manager/test_vecstore.php',
                        ['id' => $instance->get_id(), 'sesskey' => sesskey()]
                    ))->out(false)
                    : null,
                'setprimaryurl' => $cansetprimary
                    ? (new moodle_url(
                        '/local/ai_manager/set_primary_vecstore.php',
                        ['id' => $instance->get_id(), 'tenant' => $tenant->get_identifier(), 'sesskey' => sesskey()]
                    ))->out(false)
                    : null,
                // Site administrators setting a global vector store as primary force it as primary of all tenants.
                'setsglobalprimary' => $setsglobalprimary,
                'globalprimaryconfirmtitle' => $setsglobalprimary
                    ? get_string('vecstoreglobalprimaryheading', 'local_ai_manager')
                    : null,
                'globalprimaryconfirmcontent' => $setsglobalprimary
                    ? get_string('vecstoreglobalprimaryconfirm', 'local_ai_manager', $instancename)
                    : null,
            ];
        }

        $globalprimaryinfo = null;
        if ($globalprimary) {
            $globalprimaryinfo = get_string(
                $canmanageglobal ? 'vecstoreglobalprimaryinfo_admin' : 'vecstoreglobalprimaryinfo',
                'local_ai_manager',
                format_string($globalprimary->get_name())
            );
        }

        return (object) [
            'tenant' => $tenant->get_identifier(),
            'cancreate' => $accessmanager->can_create_vecstoreinstance($tenant),
            'hasbackends' => !empty($addoptions),
            'addoptions' => $addoptions,
            'vecstores' => $vecstores,
            'noprimary' => !empty($instances) && $primaryinstance === null,
            'globalprimaryinfo' => $globalprimaryinfo,
        ];
    }
}
