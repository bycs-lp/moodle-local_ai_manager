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

use local_ai_manager\base_vecstore_instance;

/**
 * Tests for the vecstore_factory.
 *
 * @package    local_ai_manager
 * @copyright  2026 Exputo Inc.
 * @author     David Pesce <david.pesce@exputo.com>
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
#[\PHPUnit\Framework\Attributes\CoversClass(vecstore_factory::class)]
final class vecstore_factory_test extends \advanced_testcase {
    /**
     * Creates and stores a vector store instance via the generator.
     *
     * @param string $name the name of the instance
     * @param string $tenant the identifier of the tenant the instance belongs to
     * @param bool $isglobal true if the instance should be available for all tenants
     * @param string $vecstore the vector store backend
     * @return base_vecstore_instance the stored instance
     */
    private function create_instance(
        string $name,
        string $tenant,
        bool $isglobal = false,
        string $vecstore = 'qdrant'
    ): base_vecstore_instance {
        /** @var \local_ai_manager_generator $generator */
        $generator = $this->getDataGenerator()->get_plugin_generator('local_ai_manager');
        return $generator->create_vecstore_instance(
            ['name' => $name, 'tenant' => $tenant, 'isglobal' => $isglobal, 'vecstore' => $vecstore]
        );
    }

    /**
     * Tests that the factory resolves the correct per-backend instance class.
     */
    public function test_resolves_backend_class(): void {
        $this->resetAfterTest();

        $factory = \core\di::get(vecstore_factory::class);
        $new = $factory->get_new_instance('qdrant');
        $this->assertInstanceOf(\aivecstore_qdrant\instance::class, $new);
        $this->assertSame('qdrant', $new->get_vecstore());

        $new->set_name('Factory test');
        $new->store();
        $this->assertInstanceOf(\aivecstore_qdrant\instance::class, $factory->get_vecstore_instance_by_id($new->get_id()));
    }

    /**
     * Tests that only the own and the global instances are available for a tenant, as instances of their backends.
     */
    public function test_available_instances(): void {
        $this->resetAfterTest();

        $factory = \core\di::get(vecstore_factory::class);
        $tenantfactory = \core\di::get(tenant_factory::class);
        $a1 = $this->create_instance('A1', 'tenanta');
        $a2 = $this->create_instance('A2', 'tenanta', false, 'postgres');
        $b = $this->create_instance('B', 'tenantb');
        $global = $this->create_instance('Global', 'admintenant', true);

        $tenantfactory->set(new tenant('tenanta'));
        $this->assertSame(
            [
                $a1->get_id() => \aivecstore_qdrant\instance::class,
                $a2->get_id() => \aivecstore_postgres\instance::class,
                $global->get_id() => \aivecstore_qdrant\instance::class,
            ],
            array_combine(
                array_map(fn(base_vecstore_instance $instance): int => $instance->get_id(), $factory->get_available_instances()),
                array_map(fn(base_vecstore_instance $instance): string => get_class($instance), $factory->get_available_instances())
            )
        );
        $this->assertInstanceOf(\aivecstore_postgres\instance::class, $factory->find_available_instance($a2->get_id()));
        $this->assertSame($global->get_id(), $factory->find_available_instance($global->get_id())->get_id());
        $this->assertNull($factory->find_available_instance($b->get_id()));
        $this->assertNull($factory->find_available_instance(0));

        $tenantfactory->set(new tenant('tenantb'));
        $this->assertCount(2, $factory->get_available_instances());
        $this->assertNull($factory->find_available_instance($a1->get_id()));
    }

    /**
     * Tests that deleting an instance removes it with the data depending on it.
     */
    public function test_delete_instance(): void {
        global $DB;
        $this->resetAfterTest();

        \core\di::get(tenant_factory::class)->set(new tenant('tn'));
        $factory = \core\di::get(vecstore_factory::class);
        $instance = $this->create_instance('To delete', 'tn');
        $factory->set_primary($instance->get_id());
        $DB->insert_record('local_ai_manager_collection', ['vecstoreid' => $instance->get_id(), 'embeddingmodel' => 'model',
            'collection' => 'prefix_model', 'dimensions' => 3, 'timecreated' => 0, 'timemodified' => 0]);

        $factory->delete_instance($instance, false);

        $this->assertFalse($DB->record_exists('local_ai_manager_vecstore', ['id' => $instance->get_id()]));
        $this->assertFalse($DB->record_exists('local_ai_manager_collection', ['vecstoreid' => $instance->get_id()]));
        $this->assertFalse($DB->record_exists('local_ai_manager_config', ['configkey' => vecstore_factory::CONFIG_PRIMARY]));
    }

    /**
     * Tests the resolving of the primary vector store of a tenant: none, explicit selection and deletion.
     */
    public function test_primary_selection(): void {
        $this->resetAfterTest();

        \core\di::get(tenant_factory::class)->set(new tenant('tn'));
        $factory = \core\di::get(vecstore_factory::class);
        $configmanager = \core\di::get(config_manager::class);

        // No instances configured yet.
        $this->assertNull($factory->find_primary_instance());

        // Even a single instance is no primary one until a tenant manager actively sets it.
        $a = $this->create_instance('A', 'tn');
        $this->assertNull($factory->find_primary_instance());
        $factory->set_primary($a->get_id());
        $this->assertSame($a->get_id(), $factory->get_primary_instance()->get_id());
        $this->assertSame((string) $a->get_id(), $configmanager->get_config(vecstore_factory::CONFIG_PRIMARY));

        // Adding a second instance does not change the stored primary one.
        $b = $this->create_instance('B', 'tn');
        $this->assertSame($a->get_id(), $factory->get_primary_instance()->get_id());

        // Explicit selection wins.
        $factory->set_primary($b->get_id());
        $this->assertSame($b->get_id(), $factory->get_primary_instance()->get_id());

        // Deleting the primary one removes the config entry, the remaining instance does not become the primary one.
        $factory->delete_instance($b, false);
        $this->assertNull($factory->find_primary_instance());
        $this->expectException(\moodle_exception::class);
        $factory->get_primary_instance();
    }

    /**
     * Tests that global vector stores are available for all tenants and can be their primary vector store.
     */
    public function test_global_instances(): void {
        $this->resetAfterTest();

        $factory = \core\di::get(vecstore_factory::class);
        $tenantfactory = \core\di::get(tenant_factory::class);
        $global = $this->create_instance('Global', 'admintenant', true);
        $local = $this->create_instance('Local', 'tenanta');

        // Global and own instances are available, tenanta can choose the global one as its primary vector store.
        $tenantfactory->set(new tenant('tenanta'));
        $this->assertCount(2, $factory->get_available_instances());
        $this->assertNull($factory->find_primary_instance());
        $factory->set_primary($global->get_id());
        $this->assertSame($global->get_id(), $factory->find_primary_instance()->get_id());

        // The global instance is available for tenantb, but tenantb has not chosen a primary vector store.
        $tenantfactory->set(new tenant('tenantb'));
        $this->assertCount(1, $factory->get_available_instances());
        $this->assertNull($factory->find_primary_instance());

        // An instance of another tenant is no valid config entry.
        $factory->set_primary($local->get_id());
        $this->assertNull($factory->find_primary_instance());

        // Deleting the global instance removes it as primary vector store of all tenants.
        $factory->delete_instance($global, false);
        $tenantfactory->set(new tenant('tenanta'));
        $this->assertNull($factory->find_primary_instance());
    }

    /**
     * Tests that a global primary vector store is forced as primary vector store of all tenants.
     */
    public function test_global_primary(): void {
        $this->resetAfterTest();

        $factory = \core\di::get(vecstore_factory::class);
        $tenantfactory = \core\di::get(tenant_factory::class);
        $global = $this->create_instance('Global', 'admintenant', true, 'postgres');
        $locala1 = $this->create_instance('Local A1', 'tenanta');
        $locala2 = $this->create_instance('Local A2', 'tenanta');
        $tenantfactory->set(new tenant('tenanta'));
        $factory->set_primary($locala1->get_id());

        // Only global instances can be forced as primary vector store of all tenants.
        try {
            $factory->set_global_primary($locala1->get_id());
            $this->fail('Expected coding_exception');
        } catch (\coding_exception $e) {
            $this->assertNull($factory->find_global_primary_instance());
        }

        // The global primary vector store is the primary one of every tenant, even of tenants without own instances.
        $factory->set_global_primary($global->get_id());
        $this->assertTrue($factory->is_global_primary($global));
        $this->assertSame($global->get_id(), $factory->find_primary_instance()->get_id());
        $tenantfactory->set(new tenant('tenantb'));
        $this->assertSame($global->get_id(), $factory->find_primary_instance()->get_id());

        // Tenants cannot set an own primary vector store while the global one is forced.
        $tenantfactory->set(new tenant('tenanta'));
        try {
            $factory->set_primary($locala2->get_id());
            $this->fail('Expected moodle_exception');
        } catch (\moodle_exception $e) {
            $this->assertSame('exception_globalprimaryvecstoreforced', $e->errorcode);
        }

        // Disabling the backend of the global primary leaves the tenant without primary, the former one has been degraded.
        \local_ai_manager\plugininfo\aivecstore::enable_plugin('postgres', 0);
        $this->assertNull($factory->find_global_primary_instance());
        $this->assertNull($factory->find_primary_instance());
        $factory->set_primary($locala2->get_id());
        $this->assertSame($locala2->get_id(), $factory->find_primary_instance()->get_id());

        // Enabling the backend again makes the global primary active again and degrades the tenant primary once more.
        \local_ai_manager\plugininfo\aivecstore::enable_plugin('postgres', 1);
        $this->assertSame($global->get_id(), $factory->find_primary_instance()->get_id());

        // Removing the global flag of the global primary releases it, the tenant has to set its primary again.
        $global->set_global(false);
        $global->store();
        $this->assertFalse($factory->is_global_primary($global));
        $this->assertNull($factory->find_primary_instance());
        $factory->set_primary($locala2->get_id());
        $this->assertSame($locala2->get_id(), $factory->find_primary_instance()->get_id());

        // Deleting the global primary releases it as well.
        $global->set_global(true);
        $global->store();
        $factory->set_global_primary($global->get_id());
        $factory->delete_instance($global, false);
        $this->assertNull($factory->find_global_primary_instance());
        $this->assertNull($factory->find_primary_instance());
    }
}
