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

namespace local_ai_manager\navigation\views;

use local_ai_manager\base_purpose;
use local_ai_manager\local\config_manager;
use local_ai_manager\local\tenant;
use local_ai_manager\local\tenant_factory;

/**
 * Tests for the tenant_secondary navigation view.
 *
 * @package    local_ai_manager
 * @copyright  2026 ISB Bayern
 * @author     Tobias Garske
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
#[\PHPUnit\Framework\Attributes\CoversClass(tenant_secondary::class)]
final class tenant_secondary_test extends \advanced_testcase {
    /**
     * Tests initialise() for a regular enabled tenant with varying statistics capabilities.
     *
     * @param string[] $capabilities Capabilities granted to the user in the tenant context.
     * @param bool $expectstatistics Whether the statistics dropdown should be present.
     * @param bool $expectuserstats Whether user_statistics and purpose_statistics nodes should be present.
     * @param bool $expectviewprompts Whether view_prompts node should be present.
     */
    #[\PHPUnit\Framework\Attributes\DataProvider('capabilities_provider')]
    public function test_initialise_capabilities(
        array $capabilities,
        bool $expectstatistics,
        bool $expectuserstats,
        bool $expectviewprompts,
    ): void {
        $this->resetAfterTest();
        $this->redirectHook(\local_ai_manager\hook\custom_tenant::class, fn() => null);

        $tenant = new tenant('tenanta');
        \core\di::get(tenant_factory::class)->set($tenant);
        \core\di::get(config_manager::class)->set_config('tenantenabled', '1');

        $user = $this->getDataGenerator()->create_user(['institution' => 'tenanta']);
        $roleid = $this->getDataGenerator()->create_role();
        $context = $tenant->get_context();
        foreach ($capabilities as $capability) {
            assign_capability($capability, CAP_ALLOW, $roleid, $context->id);
        }
        $this->getDataGenerator()->role_assign($roleid, $user->id, $context->id);
        $this->setUser($user);

        $page = new \moodle_page();
        $page->set_url(new \moodle_url('/local/ai_manager/tenant_config.php', ['tenant' => 'tenanta']));
        $page->set_context($context);

        $secondary = new tenant_secondary($page);
        $secondary->initialise();

        $expectedtop = ['tenant_config.php', 'purpose_config.php', 'userconfig'];
        if ($expectstatistics) {
            $expectedtop[] = 'statistics';
        }
        $this->assertSame($expectedtop, $secondary->get_children_key_list());

        $userconfig = $secondary->get('userconfig');
        $this->assertSame(['quota_config.php', 'rights_config.php'], $userconfig->get_children_key_list());

        if (!$expectstatistics) {
            $this->assertFalse($secondary->get('statistics'));
            return;
        }

        $expectedstats = ['statistics.php'];
        if ($expectuserstats) {
            $expectedstats[] = 'user_statistics.php';
        }
        if ($expectviewprompts) {
            $expectedstats[] = 'view_prompts.php';
        }
        if ($expectuserstats) {
            foreach (base_purpose::get_all_purposes() as $purpose) {
                $expectedstats[] = 'purpose_statistics.php?purpose=' . $purpose;
            }
        }
        $statistics = $secondary->get('statistics');
        $this->assertSame($expectedstats, $statistics->get_children_key_list());
    }

    /**
     * Data provider for {@see self::test_initialise_capabilities()}.
     *
     * @return array Datasets with capabilities and expected navigation structure.
     */
    public static function capabilities_provider(): array {
        return [
            'all_statistics_capabilities' => [
                'capabilities' => [
                    'local/ai_manager:manage',
                    'local/ai_manager:viewstatistics',
                    'local/ai_manager:viewuserstatistics',
                    'local/ai_manager:viewtenantprompts',
                ],
                'expectstatistics' => true,
                'expectuserstats' => true,
                'expectviewprompts' => true,
            ],
            'without_viewstatistics' => [
                'capabilities' => [
                    'local/ai_manager:manage',
                    'local/ai_manager:viewuserstatistics',
                    'local/ai_manager:viewtenantprompts',
                ],
                'expectstatistics' => false,
                'expectuserstats' => false,
                'expectviewprompts' => false,
            ],
            'without_viewuserstatistics' => [
                'capabilities' => [
                    'local/ai_manager:manage',
                    'local/ai_manager:viewstatistics',
                    'local/ai_manager:viewtenantprompts',
                ],
                'expectstatistics' => true,
                'expectuserstats' => false,
                'expectviewprompts' => true,
            ],
            'without_viewtenantprompts' => [
                'capabilities' => [
                    'local/ai_manager:manage',
                    'local/ai_manager:viewstatistics',
                    'local/ai_manager:viewuserstatistics',
                ],
                'expectstatistics' => true,
                'expectuserstats' => true,
                'expectviewprompts' => false,
            ],
        ];
    }

    /**
     * Tests that the template tenant only shows home and purpose configuration nodes.
     */
    public function test_initialise_template_tenant(): void {
        $this->resetAfterTest();
        $this->redirectHook(\local_ai_manager\hook\custom_tenant::class, fn() => null);
        $this->setAdminUser();

        $tenant = new tenant(tenant::TEMPLATE_IDENTIFIER);
        \core\di::get(tenant_factory::class)->set($tenant);
        \core\di::get(config_manager::class)->set_config('tenantenabled', '1');

        $page = new \moodle_page();
        $page->set_url(new \moodle_url('/local/ai_manager/tenant_config.php', ['tenant' => tenant::TEMPLATE_IDENTIFIER]));
        $page->set_context($tenant->get_context());

        $secondary = new tenant_secondary($page);
        $secondary->initialise();

        $this->assertSame(['tenant_config.php', 'purpose_config.php'], $secondary->get_children_key_list());
    }

    /**
     * Tests that a disabled tenant adds no navigation nodes.
     */
    public function test_initialise_disabled_tenant(): void {
        $this->resetAfterTest();
        $this->redirectHook(\local_ai_manager\hook\custom_tenant::class, fn() => null);
        $this->setAdminUser();

        $tenant = new tenant('tenanta');
        \core\di::get(tenant_factory::class)->set($tenant);
        \core\di::get(config_manager::class)->set_config('tenantenabled', '0');

        $page = new \moodle_page();
        $page->set_url(new \moodle_url('/local/ai_manager/tenant_config.php', ['tenant' => 'tenanta']));
        $page->set_context($tenant->get_context());

        $secondary = new tenant_secondary($page);
        $secondary->initialise();

        $this->assertSame([], $secondary->get_children_key_list());
    }

    /**
     * Tests that a purpose statistics page marks both the purpose node and the statistics parent as active.
     */
    public function test_initialise_marks_active_dropdown_page(): void {
        $this->resetAfterTest();
        $this->redirectHook(\local_ai_manager\hook\custom_tenant::class, fn() => null);
        $this->setAdminUser();

        $tenant = new tenant('tenanta');
        \core\di::get(tenant_factory::class)->set($tenant);
        \core\di::get(config_manager::class)->set_config('tenantenabled', '1');

        $purposes = base_purpose::get_all_purposes();
        $purpose = reset($purposes);

        $page = new \moodle_page();
        $page->set_url(new \moodle_url(
            '/local/ai_manager/purpose_statistics.php',
            ['tenant' => 'tenanta', 'purpose' => $purpose]
        ));
        $page->set_context($tenant->get_context());

        $secondary = new tenant_secondary($page);
        $secondary->initialise();

        $statistics = $secondary->get('statistics');
        $purposenode = $statistics->get('purpose_statistics.php?purpose=' . $purpose);
        $this->assertTrue($purposenode->isactive);
        $this->assertTrue($statistics->isactive);
        $this->assertFalse($secondary->get('tenant_config.php')->isactive);
    }

    /**
     * Tests that edit_instance.php marks the home node as active.
     */
    public function test_initialise_marks_home_active_for_edit_instance(): void {
        $this->resetAfterTest();
        $this->redirectHook(\local_ai_manager\hook\custom_tenant::class, fn() => null);
        $this->setAdminUser();

        $tenant = new tenant('tenanta');
        \core\di::get(tenant_factory::class)->set($tenant);
        \core\di::get(config_manager::class)->set_config('tenantenabled', '1');

        $page = new \moodle_page();
        $page->set_url(new \moodle_url('/local/ai_manager/edit_instance.php', ['tenant' => 'tenanta']));
        $page->set_context($tenant->get_context());

        $secondary = new tenant_secondary($page);
        $secondary->initialise();

        $this->assertTrue($secondary->get('tenant_config.php')->isactive);
        $this->assertFalse($secondary->get('purpose_config.php')->isactive);
    }
}
