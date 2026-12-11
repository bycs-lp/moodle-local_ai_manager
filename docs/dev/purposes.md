# 2 aipurpose subplugins

## 2.1 General information (also for non-developers)

Whenever a call to an external AI system is being made, you need to specify which purpose you want to use. A purpose basically acts as a proxy between the frontend plugins and the connector plugins.

Currently implemented purposes are *agent*, *chat*, *feedback*, *imggen* (image generation), *itt* (image to text), *questiongeneration*, *singleprompt*, *translate*, *tts* (text to speech) and the internal purposes *embedding* and *searchquery* (see 2.3). Every interaction with an external AI system needs to define which purpose it wants to use.

- *Option definitions*: The purpose is responsible for defining, validating and providing additional options that are allowed to be sent along the prompt. The submitted options are being sanitized according to these definitions by the AI manager.
  For example, when using the purpose *itt* the purpose plugin defines that an option 'image' can be passed to the *perform_request* method that contains the base64 encoded image that should be passed to the external AI system. It also provides the option *allowed_mimetypes* to the "frontend" plugin so that the plugin sees what mimetypes are supported by the currently used external AI system.
- *Manipulating output*: The formatting of the output is also dependent from the used purpose. For example, the purpose *questiongeneration* takes care of formatting the output in a way that only the bare XML of a generated moodle question is being returned in the correct formatting (stripping additional blah blah of the LLM as well as for example markdown formatting, fixing encoding etc.).
- *Quota*: The user quota is bound to a certain purpose. That means for the basic role a quota of 50 *chat* requests per hour can be defined, for purpose *itt* it's just 10 requests per hour and purpose *imggen* is set to 0 requests per hour which means usage of this purpose is completely disabled for the role.
- *Access control*: By using an additional plugin *block_ai_control* (https://moodle.org/plugins/block_ai_control | https://github.com/bycs-lp/moodle-block_ai_control) you can allow teachers in a course to enable and disable the different purposes in their courses.
- *Statistics*: Statistics are being provided grouped by purposes, so you can tell for which the external AI systems are being used for.

## 2.2 Write your own aipurpose subplugin

The subplugins of type *aipurpose* are located in the *local/ai_manager/purposes/* directory. You can copy one of the existing subplugins and adapt it to your needs.

### 2.2.1 Plugin structure

The following files should be self-explanatory:
- classes/privacy/provider.php (in most cases a null provider should be fine)
- lang/en/aipurpose_YOURAIPURPOSEPLUGINNAME.php
- version.php

Besides that, you only need to implement the following class:
- classes/purpose.php

### 2.2.2 Required lang strings:
- `'purposedescription'`: If you do not overwrite the method `::get_description` in your purpose class, the default implementation will try to get the string definition `'purposedescription'`. The purpose description will be shown to all the users in small info icons whenever a purpose is being shown (when assigning AI tools for a purpose, on the general `ai_info.php` page etc.). Put the description of your AI purpose in this string, especially what the purpose is for and when it is being used.
- `'requestcount'`: The string definition `'requestcount'` is used in the usage quota widget which basically display text like "5 chat, 3 image generation, 5 feedback requests". In this case "feedback requests" would be the lang string stored in the key `'requestcount'`.
- `'requestcount_shortened'`. Having a look at the example before, "chat" would be the lang string stored in the key `'requestcount_shortened'`.

### 2.2.3 The purpose class

The class `\aipurpose_YOURAIPURPOSEPLUGINNAME` has to extend `\local_ai_manager\base_purpose`. That's basically it, you don't need to do anything else, but of course you can and probably want to overwrite some methods of the base class. Here comes a description of the most important methods that could be overwritten:

- `get_additional_purpose_options(): array`

  In this method your purpose can define allowed options that plugins using the local_ai_manager can pass along the prompt. It returns an associative array with the option name as key and a type as value. The type can be something like the constant `PARAM_TEXT` (or other moodle param types), `base_purpose::PARAM_ARRAY` (content is not cleaned, see `validate_purpose_options` below) or an array of possible values that can be handled in the frontend. As an example, have a look at `\aipurpose_itt\purpose::get_additional_purpose_options` or `\aipurpose_imggen\purpose::get_additional_purpose_options`.

  Often, the values of these options depend on the currently used connector. In this case you can fetch possible option values from the connector plugin. In this case you need to fetch possible options from the `::get_available_options` API function of the connector class of the connector plugin. As an example, see `\aipurpose_imggen\purpose::get_additional_purpose_options` in combination with `\aitool_dalle\connector::get_available_options` and `aitool_imagen\connector::get_available_options`.

- `get_additional_request_options(array $options): array`

  You can overwrite this method to manipulate the options that are being passed along the prompt. The method receives the options after they have been sanitized and validated (see `validate_purpose_options` below). As an example see `\aipurpose_imggen\purpose::get_additional_request_options` where a free itemid is being passed to the options if the frontend plugin did not provide one.

- `validate_purpose_options(array $options): void`

  When a request is being created, the submitted options are first being sanitized according to the types defined in `get_additional_purpose_options`: Options not defined by your purpose are rejected, options with a moodle param type are cleaned, options with a list of possible values are checked against this list and options of type `base_purpose::PARAM_ARRAY` have to be arrays. The content of options of type `base_purpose::PARAM_ARRAY` is intentionally not cleaned, because it is raw input for the AI tool which legitimately can contain code, markup or XML (just like the prompt itself). So never output them without escaping.

  Afterwards `validate_purpose_options` is being called with these sanitized options (the general options like `itemid` as well as the purpose specific ones) as associative array keyed by option name, BEFORE they are being processed by `get_additional_request_options`. So your purpose can rely on valid options when processing them. Overwrite this method for additional (for example domain specific) validations, especially to validate the structure of your array options. **If an option is not valid, your implementation has to throw a `\coding_exception`.** The request will then be rejected with an HTTP 400 error. Options your purpose adds itself in `get_additional_request_options` are not being validated. Options registered by other plugins via the hook `\local_ai_manager\hook\additional_request_options` (for example `sourceids` and `maxretrievedchars` of local_ai_content) are available for all purposes, are validated by the registering plugin before (final method `base_purpose::validate_registered_options`) and must not be defined by your purpose.

  If your purpose supports a conversation history, use the class `\local_ai_manager\local\requestoptions\conversationcontext`: It provides the option definition (`get_option_definition()`) for `get_additional_purpose_options` and validates the structure the connectors rely on (`validate()`). As an example see `\aipurpose_chat\purpose::get_additional_purpose_options` and `\aipurpose_chat\purpose::validate_purpose_options`.

- `format_output(string $output): string`

  If your purpose wants to apply some additional formatting of the output of the LLM you can overwrite this function, sanitize/manipulate/format the output accordingly and return the changed output. As an example see `\aipurpose_questiongeneration\purpose::format_output`. The default formats the output as Markdown; purposes returning data (like *embedding*) must return the output unchanged.

- `format_prompt_text(string $prompttext, request_options $requestoptions): string`

  Overwrite to change the prompt text before it is sent, based on the sanitized options. The default returns the prompt text unchanged.

- `add_prompt_contexts(string $prompttext, request_options $requestoptions, array $contexts): string`

  Adds the contexts of listeners of the hook `\local_ai_manager\hook\additional_prompt_context` (for example retrieved content of sources, see [../plugindev/index_plugindev.md](../plugindev/index_plugindev.md#6-adding-context-to-ai-requests)). Only used for purposes without the `conversationcontext` option, the others get the contexts appended to their system message. The default puts the contexts in front of the prompt text; overwrite it if your purpose has another dedicated place for context.

- `is_internal(): bool`

  Return true if your purpose is only used internally by other plugins or purposes on the server side, see 2.3.

- `requires_same_model_for_all_roles(): bool`

  Return true if the results of different models must not be mixed. The purpose configuration form then rejects AI tools with different models for the basic and the extended role (example: *embedding*, as vectors of different models cannot be compared).

## 2.3 Internal purposes

Internal purposes (`is_internal()` returns true) are not used directly by users, but by server side code of other plugins or purposes:
- They are shown in a separate section "Internal purposes" of the purpose configuration and the limits configuration and are hidden where users would have to understand or control them (for example the course AI control center).
- They cannot be called by clients: the external function `local_ai_manager_post_query` (and so `makeRequest`) rejects them with HTTP 403. Call them from PHP with `\local_ai_manager\manager`.
- They have no request limit by default (a tenant manager can still configure one).
- `base_purpose::get_all_purposes(?bool $internal)` lists all, only internal or only non-internal purposes.

Current internal purposes:
- *embedding*: returns embedding vectors as JSON (output unchanged). One text: `perform_request($text, ...)` returns one vector. Several texts in one request: pass an empty prompt text and the option `prompttexts` (`\aipurpose_embedding\purpose::OPTION_PROMPTTEXTS`, non-empty list of non-empty strings), the result is a list of vectors in the order of the texts. Requires the same model for all roles. Connectors: `aitool_openaiembedding` (OpenAI/Azure) and `aitool_telli` (wraps `aitool_openaiembedding` for its embedding models). Models need the capability flag `embedding`.
- *searchquery*: rewrites the latest message of a conversation (option `conversationcontext`) into a self-contained search query, used by `local_ai_content` for searching sources. Besides the history it takes the system messages of the caller (system prompt, persona, agent instructions) into account, so materials required by them (e.g. a curriculum) are combined with the topic of the message. Everything is passed as data in one system message (system messages of the caller after `═════ ASSISTANT INSTRUCTIONS ═════`, history after `═════ CONVERSATION HISTORY ═════`), the latest message is the only user message. `format_output()` returns an empty string if the result is longer than `purpose::MAX_QUERY_LENGTH` (500 characters).