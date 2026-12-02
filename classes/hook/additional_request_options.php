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

namespace local_ai_manager\hook;

use local_ai_manager\base_purpose;

/**
 * Hook for registering additional request options of other plugins.
 *
 * Dispatched once per purpose object when its available options are determined (see
 * {@see base_purpose::get_available_purpose_options()}). Plugins register the options they evaluate themselves, typically
 * in a listener of the {@see additional_prompt_context} hook, for example the ids of the sources to retrieve content from.
 * Registered options are sanitized according to their type like the options of the purpose, validated by the validator of
 * the registering plugin and passed on unchanged in the request options. Invalid values lead to the rejection of the
 * request (HTTP 400).
 *
 * @package    local_ai_manager
 * @copyright  2026 ISB Bayern
 * @author     Philipp Memmel
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
#[\core\attribute\label('Allows plugins to register additional request options for AI requests.')]
#[\core\attribute\tags('local_ai_manager')]
final class additional_request_options {
    /** @var string[] The types of the registered options, indexed by option name. */
    private array $optiontypes = [];

    /** @var \Closure[] The validators of the registered options, indexed by option name. */
    private array $validators = [];

    /**
     * Constructor.
     */
    public function __construct(
        /** @var base_purpose The purpose the options are registered for. */
        public readonly base_purpose $purpose,
    ) {
    }

    /**
     * Registers a request option.
     *
     * @param string $name The name of the option, must not be used by the base purpose, the purpose or another plugin.
     * @param string $type The type of the option: a moodle param type (for example PARAM_INT) or
     *  {@see base_purpose::PARAM_ARRAY}, whose content is not sanitized.
     * @param \Closure|null $validator Validator called with the sanitized value if the option is submitted, has to throw a
     *  \coding_exception if the value is not valid. Null if the sanitizing is sufficient.
     * @throws \coding_exception if the option has already been registered by another plugin
     */
    public function add_option(string $name, string $type, ?\Closure $validator = null): void {
        if (array_key_exists($name, $this->optiontypes)) {
            throw new \coding_exception('Request option ' . $name . ' has already been registered');
        }
        $this->optiontypes[$name] = $type;
        if ($validator !== null) {
            $this->validators[$name] = $validator;
        }
    }

    /**
     * Returns the types of the registered options.
     *
     * @return string[] The types of the registered options, indexed by option name.
     */
    public function get_option_types(): array {
        return $this->optiontypes;
    }

    /**
     * Returns the validators of the registered options.
     *
     * @return \Closure[] The validators of the registered options having one, indexed by option name.
     */
    public function get_validators(): array {
        return $this->validators;
    }
}
