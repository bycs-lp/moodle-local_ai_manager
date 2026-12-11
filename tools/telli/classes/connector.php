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

namespace aitool_telli;

use aitool_telli\local\modelinfo;
use local_ai_manager\base_connector;
use local_ai_manager\base_instance;
use local_ai_manager\local\connector_factory;
use local_ai_manager\local\prompt_response;
use local_ai_manager\local\unit;
use local_ai_manager\request_options;
use moodle_exception;
use Psr\Http\Client\ClientExceptionInterface;
use Psr\Http\Message\StreamInterface;

/**
 * Connector for the AIS API.
 *
 * @package    aitool_telli
 * @copyright  2025 ISB Bayern
 * @author     Philipp Memmel
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class connector extends base_connector {
    /** @var base_connector The wrapped connector this connector is passing everything to. */
    private base_connector $wrappedconnector;

    /** @var bool Whether the current model is a text-to-speech (TTS) model. */
    private bool $istts = false;

    /** @var bool Whether the current model is an embedding model. */
    private bool $isembedding = false;

    /**
     * Set up the wrapper connector and inject all necessary information.
     *
     * @param base_instance $instance the telli instance
     */
    public function __construct(base_instance $instance) {
        parent::__construct($instance);
        $this->setup_wrapped_connector($instance);
    }

    #[\Override]
    public function get_unit(): unit {
        return $this->get_wrapped_connector()->get_unit();
    }

    #[\Override]
    protected function get_api_key(): string {
        // We intentionally override the default behavior and also handle the use of "globalapikey" admin setting differently,
        // see self::setup_wrapped_connector.
        // Without any API key the wrapped instance returns null, which would cause a TypeError here. The empty string lets the
        // request fail with a proper error message instead (e.g. err_ttsnotconfigured or the authentication error of the API).
        return $this->get_wrapped_connector()->instance->get_apikey() ?? '';
    }

    #[\Override]
    protected function get_endpoint_url(): string {
        $wrappedconnector = $this->get_wrapped_connector();
        // Never fall back to a default endpoint of the wrapped connector, otherwise the global API key could be sent there.
        if (empty($wrappedconnector->instance->get_endpoint())) {
            throw new moodle_exception('err_noendpoint', 'aitool_telli');
        }
        return $wrappedconnector->get_endpoint_url();
    }

    #[\Override]
    public function has_customvalue1(): bool {
        $modelid = $this->instance->get_model_id();
        $modelids = $this->get_model_ids_by_purpose();
        $isimggen = in_array($modelid, $modelids['imggen']);
        return !($isimggen || $this->istts || $this->isembedding);
    }

    #[\Override]
    public function get_prompt_data(string $prompttext, request_options $requestoptions): array {
        $promptdata = $this->get_wrapped_connector()->get_prompt_data($prompttext, $requestoptions);
        if ($this->istts) {
            $apikey = $this->get_api_key();
            $baseurl = $this->get_baseurl();
            if (empty($apikey) || empty($baseurl)) {
                throw new moodle_exception('err_ttsnotconfigured', 'aitool_telli');
            }
            $calloptions = $requestoptions->get_options();
            $voices = $this->get_available_options()['voices'];
            $novoiceselected = empty($calloptions['voices']);
            $novoicesavailable = empty($voices);
            if ($novoiceselected && $novoicesavailable) {
                throw new moodle_exception('err_novoices', 'aitool_telli');
            }
            if ($novoiceselected) {
                $promptdata['voice'] = $voices[0]['key'];
            }
        }
        return $promptdata;
    }

    #[\Override]
    public function execute_prompt_completion(StreamInterface $result, request_options $requestoptions): prompt_response {
        return $this->get_wrapped_connector()->execute_prompt_completion($result, $requestoptions);
    }

    #[\Override]
    public function get_available_options(): array {
        // The Telli endpoints v1/chat/completions and v1/images/generations do not support any options (e.g. image sizes like
        // the OpenAI endpoint does). For TTS the voices come from the Telli model info, because every model has its own voices.
        $options = [];
        if ($this->istts) {
            $modelinfo = \core\di::get(modelinfo::class);
            $apikey = $this->get_api_key();
            $baseurl = $this->get_baseurl();
            $modelname = $this->instance->get_model_name();
            $options['voices'] = $modelinfo->get_voices($apikey, $baseurl, $modelname);
        }
        return $options;
    }

    /**
     * Returns the base URL of the Telli API for text to speech.
     *
     * The base URL is derived from the endpoint of the wrapped connector, so the rules of
     * {@see self::setup_wrapped_connector} for endpoint and API key also apply here.
     *
     * @return string the base URL, empty if the endpoint does not end with the text to speech endpoint suffix (a trailing
     *     slash of the endpoint is ignored)
     * @throws moodle_exception if the wrapped connector has not been initialized
     */
    private function get_baseurl(): string {
        $suffix = 'v1/audio/speech';
        $endpoint = rtrim($this->get_wrapped_connector()->instance->get_endpoint() ?? '', '/');
        $baseurl = '';
        if ($endpoint && str_ends_with($endpoint, $suffix)) {
            $baseurl = substr($endpoint, 0, -strlen($suffix));
        }
        return $baseurl;
    }

    #[\Override]
    protected function get_custom_error_message(int $code, ?ClientExceptionInterface $exception = null): string {
        $message = '';

        // Get the response body once to avoid consuming the stream multiple times.
        $responsebody = null;
        if (
            $exception !== null &&
            method_exists($exception, 'getResponse') &&
            ($response = $exception->getResponse()) !== null
        ) {
            $responsebody = json_decode($response->getBody()->getContents());
        }

        switch ($code) {
            case 400:
                // For 400 errors: Check only "error" attribute (e.g. Google Imagen content filter).
                if (
                    !empty($responsebody) &&
                    property_exists($responsebody, 'error') &&
                    is_string($responsebody->error) &&
                    $this->is_content_filter_error($responsebody->error)
                ) {
                    $message = get_string('err_contentfilter', 'aitool_telli');
                }
                break;
            case 500:
                // The Telli API behaves in a non-ideal way if an image cannot be generated when using
                // certain models (Google Imagen for example). It returns with error code 500 and a badly
                // parseable error message.
                // To not confront the users with a general 500 internal server error message, we have to check
                // for parts of the exception message and re-wrap the error in a way the user can understand.
                if (str_contains($exception->getMessage(), 'No image data received')) {
                    $message = get_string('err_noimagedata', 'aitool_telli');
                    break;
                }

                // For 500 errors: Check both "error" and "details" attributes.
                // The content filter message might be in either attribute.
                if (!empty($responsebody)) {
                    // First check "error" attribute.
                    if (
                        property_exists($responsebody, 'error') &&
                        is_string($responsebody->error) &&
                        $this->is_content_filter_error($responsebody->error)
                    ) {
                        $message = get_string('err_contentfilter', 'aitool_telli');
                    } else if (
                        // Then check "details" attribute.
                        property_exists($responsebody, 'details') &&
                        is_string($responsebody->details) &&
                        $this->is_content_filter_error($responsebody->details)
                    ) {
                        $message = get_string('err_contentfilter', 'aitool_telli');
                    }
                }
                break;
        }
        return $message;
    }

    /**
     * Checks if an error message indicates a content filter rejection.
     *
     * Due to the wrapper nature of the Telli API, content filter messages may come in different
     * languages (German from Telli itself, English from Azure/OpenAI backends) and formats.
     *
     * @param string $errormessage The error message to check.
     * @return bool True if the error indicates content filter rejection.
     */
    private function is_content_filter_error(string $errormessage): bool {
        $errormessage = mb_strtolower($errormessage);
        // German keywords (Telli/Imagen).
        // English keywords (Azure/OpenAI backends).
        return str_contains($errormessage, 'unangemessen') ||
            str_contains($errormessage, 'blockiert') ||
            str_contains($errormessage, 'safety') ||
            str_contains($errormessage, 'content policy') ||
            str_contains($errormessage, 'blocked') ||
            str_contains($errormessage, 'inappropriate') ||
            str_contains($errormessage, 'violates');
    }

    #[\Override]
    public function get_selectable_model_ids(): array {
        $selectableids = parent::get_selectable_model_ids();
        $disabledmodels = get_config('aitool_telli', 'disabledmodels');
        if (empty($disabledmodels)) {
            return $selectableids;
        }
        $disabledids = array_map('intval', explode(',', $disabledmodels));
        return array_values(array_diff($selectableids, $disabledids));
    }

    #[\Override]
    public function allowed_mimetypes(): array {
        return $this->get_wrapped_connector()->allowed_mimetypes();
    }

    /**
     * Returns the wrapped connector if it is initialized.
     *
     * @return base_connector
     * @throws moodle_exception if wrapped connector has not been initialized
     */
    public function get_wrapped_connector(): base_connector {
        if (!isset($this->wrappedconnector)) {
            throw new moodle_exception('err_modelnotavailable', 'aitool_telli');
        }

        return $this->wrappedconnector;
    }

    /**
     * Sets up the wrapped connector object.
     *
     * To be called from the constructor.
     *
     * Further explanation of this pattern: The Telli API is basically using OpenAI endpoints and API structure.
     * That's why we are using the following pattern here to avoid code duplication and stability.
     * Depending on the endpoint being used (LLM, image generation, ...), we are using the corresponding OpenAI connector and
     * use the aitool_telli connector purely as a wrapper for it.
     * When creating the connector object $wrappedconnector an empty instance is also being created by
     * \local_ai_manager\local\connector_factory::get_connector_by_connectorname which can be accessed by
     * $wrappedconnector->instance. We pass all the information of the aitool_telli instance to this wrapped instance
     * (which is never being persisted) and implement most of the functions in the aitool_telli connector in that way that they
     * only pass the call to the wrapped connector.
     *
     * @param base_instance $instance the telli instance
     */
    private function setup_wrapped_connector(base_instance $instance): void {
        // We have to be very careful. The connector should also basically work when we only have a model set and
        // - besides that - are working with a fake instance.
        $connectorfactory = \core\di::get(connector_factory::class);
        if (is_null($instance->get_model_id()) || !in_array($instance->get_model_id(), $this->get_model_ids())) {
            return;
        }
        if (in_array($instance->get_model_id(), $this->get_model_ids_by_purpose()['imggen'])) {
            $this->wrappedconnector = $connectorfactory->get_connector_by_connectorname('dalle');
            $endpointsuffix = 'v1/images/generations';
        } else if (in_array($instance->get_model_id(), $this->get_model_ids_by_purpose()['tts'])) {
            $this->wrappedconnector = $connectorfactory->get_connector_by_connectorname('openaitts');
            $this->istts = true;
            $endpointsuffix = 'v1/audio/speech';
        } else if (in_array($instance->get_model_id(), $this->get_model_ids_by_purpose()['embedding'])) {
            $this->wrappedconnector = $connectorfactory->get_connector_by_connectorname('openaiembedding');
            $this->isembedding = true;
            $endpointsuffix = 'v1/embeddings';
        } else {
            $this->wrappedconnector = $connectorfactory->get_connector_by_connectorname('chatgpt');
            $endpointsuffix = 'v1/chat/completions';
            // If there is a temperature parameter, pass it.
            $currentcustomfield1 = $this->instance->get_customfield1();
            if (!empty($currentcustomfield1)) {
                $this->wrappedconnector->instance->set_customfield1($currentcustomfield1);
            }
        }
        // Pass the model to the wrapped instance.
        $this->wrappedconnector->instance->set_model_id($instance->get_model_id());
        // Set the endpoint.
        $baseurl = get_config('aitool_telli', 'baseurl');
        if (!empty($baseurl)) {
            if (!str_ends_with($baseurl, '/')) {
                $baseurl .= '/';
            }
            $this->wrappedconnector->instance->set_endpoint($baseurl . $endpointsuffix);
        } else {
            if (empty(get_config('aitool_telli', 'globalapikey'))) {
                $currentendpoint = $this->instance->get_endpoint();
                if (!empty($currentendpoint)) {
                    $this->wrappedconnector->instance->set_endpoint($currentendpoint);
                }
            }
        }
        // Set the api key.
        $globalapikey = get_config('aitool_telli', 'globalapikey');
        $currentapikey = $this->instance->get_apikey();
        $this->wrappedconnector->instance->set_apikey(!empty($globalapikey) ? $globalapikey : $currentapikey);
    }
}
