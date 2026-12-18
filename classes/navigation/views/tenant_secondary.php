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
use local_ai_manager\local\tenant_config_output_utils;
use local_ai_manager\local\tenant_factory;

/**
 * Secondary navigation of the tenant config pages, rendered by the theme like the course and activity menus.
 *
 * @package    local_ai_manager
 * @copyright  2026 ISB Bayern
 * @author     Tobias Garske
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class tenant_secondary extends \core\navigation\views\secondary {
    #[\Override]
    public function initialise(): void {
        if ($this->initialised) {
            return;
        }
        $this->id = 'secondary_navigation';
        $this->headertitle = get_string('tenantconfig_heading', 'local_ai_manager');

        // As long as AI is disabled for the tenant, tenant_config.php only shows the switch to enable it,
        // so there is nothing to navigate to.
        if (!\core\di::get(\local_ai_manager\local\config_manager::class)->is_tenant_enabled()) {
            $this->initialised = true;
            return;
        }

        $tenant = \core\di::get(tenant_factory::class)->get();
        $context = $tenant->get_context();
        $params = ['tenant' => $tenant->get_identifier()];

        $this->add_page($this, 'tenant_config.php', get_string('heading_home', 'local_ai_manager'), $params);
        $this->add_page($this, 'purpose_config.php', get_string('heading_purposes', 'local_ai_manager'), $params);

        // Not available for the template tenant.
        if (
            tenant_config_output_utils::is_page_available($tenant, 'quota_config.php')
            && tenant_config_output_utils::is_page_available($tenant, 'rights_config.php')
        ) {
            $userconfig = $this->add_parent('userconfig', get_string('userconfig', 'local_ai_manager'));
            $this->add_page($userconfig, 'quota_config.php', get_string('quotaconfig', 'local_ai_manager'), $params);
            $this->add_page($userconfig, 'rights_config.php', get_string('rightsconfig', 'local_ai_manager'), $params);
        }

        if (
            tenant_config_output_utils::is_page_available($tenant, 'statistics.php')
            && has_capability('local/ai_manager:viewstatistics', $context)
        ) {
            $statistics = $this->add_parent('statistics', get_string('heading_statistics', 'local_ai_manager'));
            $this->add_page(
                $statistics,
                'statistics.php',
                get_string('statisticsoverview', 'local_ai_manager'),
                $params + ['tsort' => 'requestcount', 'tdir' => 3]
            );
            $canviewuserstatistics = has_capability('local/ai_manager:viewuserstatistics', $context);
            if ($canviewuserstatistics) {
                $this->add_page($statistics, 'user_statistics.php', get_string('userstatistics', 'local_ai_manager'), $params);
            }
            if (has_capability('local/ai_manager:viewtenantprompts', $context)) {
                $this->add_page($statistics, 'view_prompts.php', get_string('viewprompts', 'local_ai_manager'), $params);
            }
            if ($canviewuserstatistics) {
                foreach (base_purpose::get_all_purposes() as $purpose) {
                    $this->add_page(
                        $statistics,
                        'purpose_statistics.php',
                        get_string('pluginname', 'aipurpose_' . $purpose),
                        $params + ['purpose' => $purpose],
                        'purpose_statistics.php?purpose=' . $purpose
                    );
                }
            }
        }

        $this->mark_active_page();
        $this->initialised = true;
    }

    #[\Override]
    public function get_overflow_menu_data(): ?\url_select {
        // The dropdowns already list the sub pages; no extra tertiary select below the menu.
        return null;
    }

    /**
     * Add a top level node that only opens a dropdown with its children.
     *
     * @param string $key Node key.
     * @param string $text Visible label.
     * @return \navigation_node The added node.
     */
    private function add_parent(string $key, string $text): \navigation_node {
        $node = $this->add($text, null, self::TYPE_CUSTOM, null, $key);
        $node->showchildreninsubmenu = true;
        return $node;
    }

    /**
     * Add a node linking to a tenant config page.
     *
     * @param \navigation_node $parent Node to add the page to.
     * @param string $path Page path relative to /local/ai_manager/.
     * @param string $text Visible label.
     * @param array $params URL parameters.
     * @param ?string $key Optional node key; defaults to $path.
     * @return \navigation_node The added node.
     */
    private function add_page(
        \navigation_node $parent,
        string $path,
        string $text,
        array $params,
        ?string $key = null
    ): \navigation_node {
        return $parent->add(
            $text,
            new \moodle_url('/local/ai_manager/' . $path, $params),
            self::TYPE_CUSTOM,
            null,
            $key ?? $path
        );
    }

    /**
     * Highlight the node of the current page and, for dropdown items, its parent.
     *
     * Sub pages without a node of their own (edit_instance.php) highlight the node of their parent page.
     */
    private function mark_active_page(): void {
        $key = basename($this->page->url->get_path());
        if ($key === 'purpose_statistics.php') {
            $key .= '?purpose=' . $this->page->url->get_param('purpose');
        } else if ($key === 'edit_instance.php') {
            $key = 'tenant_config.php';
        }
        $node = $this->find($key, self::TYPE_CUSTOM);
        if (!$node) {
            return;
        }
        $node->make_active();
        if ($node->parent !== null && $node->parent !== $this) {
            $node->parent->make_active();
        }
    }
}
