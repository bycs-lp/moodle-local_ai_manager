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

namespace local_ai_manager;

use core_plugin_manager;
use local_ai_manager\local\connector_factory;

/**
 * Test class for the base_purpose class.
 *
 * @package    local_ai_manager
 * @copyright  2025 ISB Bayern
 * @author     Philipp Memmel
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
#[\PHPUnit\Framework\Attributes\CoversClass(base_purpose::class)]
final class base_purpose_test extends \advanced_testcase {
    /**
     * Test if all purpose plugins have a proper description.
     *
     * A purpose plugin either has to define the lang string 'purposedescription' in its lang file or customize its description
     * by overwriting base_purpose::get_description.
     *
     * @param string $purpose The purpose to check as string
     */
    #[\PHPUnit\Framework\Attributes\DataProvider('get_description_provider')]
    public function test_get_description(string $purpose): void {
        $connectorfactory = \core\di::get(connector_factory::class);
        $purposeinstance = $connectorfactory->get_purpose_by_purpose_string($purpose);
        $reflector = new \ReflectionMethod($purposeinstance, 'get_description');
        $ismethodoverwritten = $reflector->getDeclaringClass()->getName() === get_class($purposeinstance);
        if (!$ismethodoverwritten) {
            $stringmanager = get_string_manager();
            $this->assertTrue($stringmanager->string_exists('purposedescription', 'aipurpose_' . $purpose));
            $this->assertEquals(
                get_string('purposedescription', 'aipurpose_' . $purpose),
                $purposeinstance->get_description()
            );
        } else {
            $this->assertNotEmpty($purposeinstance->get_description());
        }
    }

    /**
     * Data provider providing an array of all installed purposes.
     *
     * @return array array of names (strings) of installed purpose plugins
     */
    public static function get_description_provider(): array {
        $testcases = [];
        foreach (array_keys(core_plugin_manager::instance()->get_installed_plugins('aipurpose')) as $purposestring) {
            $testcases['test_get_description_of_purpose_' . $purposestring] = ['purpose' => $purposestring];
        }
        return $testcases;
    }

    /**
     * Data provider for HTML escaping tests in code blocks.
     *
     * @return array test cases for HTML escaping
     */
    public static function format_output_html_escaping_provider(): array {
        $codeblock = "\x60\x60\x60";
        $backtick = "\x60";

        return [
            'html_in_fenced_code_block' => [
                'input' => 'Here is HTML:' . "\n\n"
                    . $codeblock . 'html' . "\n"
                    . '<div class="test"><p>Hello</p></div>' . "\n"
                    . $codeblock,
                'mustcontain' => ['&lt;div', '&lt;p&gt;', '<pre class="language-', '<code'],
                'mustnotcontain' => ['<div class="test">'],
            ],
            'javascript_in_code_block' => [
                'input' => 'Example:' . "\n\n"
                    . $codeblock . 'javascript' . "\n"
                    . '<script>alert(\'XSS\');</script>' . "\n"
                    . 'document.cookie;' . "\n"
                    . $codeblock,
                'mustcontain' => ['alert(', '&lt;script&gt;'],
                'mustnotcontain' => ['<script>alert'],
            ],
            'script_tags_in_code_block' => [
                'input' => 'Code:' . "\n\n"
                    . $codeblock . 'html' . "\n"
                    . '<script>alert(\'evil\')</script>' . "\n"
                    . $codeblock,
                'mustcontain' => ['&lt;script&gt;', '<pre class="language-', '<code'],
                'mustnotcontain' => ['<script>alert'],
            ],
            'inline_code_html' => [
                'input' => 'Use the ' . $backtick . '<div>' . $backtick . ' element for containers.',
                'mustcontain' => ['&lt;div&gt;', '<code>'],
                'mustnotcontain' => [],
            ],
            'inline_code_script' => [
                'input' => 'Never use ' . $backtick . '<script>alert(\'xss\')</script>' . $backtick . ' inline.',
                'mustcontain' => ['&lt;script&gt;'],
                'mustnotcontain' => ['<script>alert'],
            ],
            'event_handlers_in_code' => [
                'input' => 'Example:' . "\n\n"
                    . $codeblock . 'html' . "\n"
                    . '<img src="x" onerror="alert(\'xss\')">' . "\n"
                    . '<button onclick="evil()">Click</button>' . "\n"
                    . $codeblock,
                'mustcontain' => ['onerror=', 'onclick=', '&lt;img', '&lt;button'],
                'mustnotcontain' => [],
            ],
            'multiple_code_blocks' => [
                'input' => 'HTML:' . "\n\n"
                    . $codeblock . 'html' . "\n"
                    . '<div>Test</div>' . "\n"
                    . $codeblock . "\n\n"
                    . 'JS:' . "\n\n"
                    . $codeblock . 'javascript' . "\n"
                    . 'alert(\'hi\');' . "\n"
                    . $codeblock,
                'mustcontain' => ['&lt;div&gt;', 'alert('],
                'mustnotcontain' => ['<div>Test</div>'],
            ],
            'special_characters_in_code' => [
                'input' => 'Example:' . "\n\n"
                    . $codeblock . "\n"
                    . '<>&"\'' . "\n"
                    . $codeblock,
                'mustcontain' => ['&lt;&gt;&amp;'],
                'mustnotcontain' => [],
            ],
            'windows_line_endings' => [
                'input' => "Code:\r\n\r\n" . $codeblock . "html\r\n<div>Test</div>\r\n" . $codeblock,
                'mustcontain' => ['&lt;div&gt;'],
                'mustnotcontain' => [],
            ],
            'mixed_content' => [
                'input' => '# Tutorial' . "\n\n"
                    . 'Here\'s how:' . "\n\n"
                    . '1. Write HTML' . "\n"
                    . '2. Add CSS' . "\n\n"
                    . $codeblock . 'html' . "\n"
                    . '<p>Hello</p>' . "\n"
                    . $codeblock . "\n\n"
                    . 'That\'s **all**!',
                'mustcontain' => ['<h1>', '<ol>', '&lt;p&gt;Hello&lt;/p&gt;', '<strong>all</strong>'],
                'mustnotcontain' => [],
            ],
        ];
    }

    /**
     * Test that HTML in code blocks is escaped and displayed as text.
     *
     * @param string $input The markdown input
     * @param array $mustcontain Strings that must be in the output
     * @param array $mustnotcontain Strings that must not be in the output
     */
    #[\PHPUnit\Framework\Attributes\DataProvider('format_output_html_escaping_provider')]
    public function test_format_output_html_escaping(string $input, array $mustcontain, array $mustnotcontain): void {
        $purpose = new base_purpose();
        $output = $purpose->format_output($input);

        foreach ($mustcontain as $expected) {
            $this->assertStringContainsString($expected, $output);
        }
        foreach ($mustnotcontain as $notexpected) {
            $this->assertStringNotContainsString($notexpected, $output);
        }
    }

    /**
     * Data provider for XSS sanitization tests outside code blocks.
     *
     * @return array test cases for XSS sanitization
     */
    public static function format_output_xss_sanitization_provider(): array {
        return [
            'raw_script_outside_code_block' => [
                'input' => 'Hello <script>alert(\'xss\')</script> world',
                'mustcontain' => ['Hello', 'world'],
                'mustnotcontain' => ['<script>', '&lt;script&gt;', 'alert('],
            ],
            'svg_script_payload' => [
                'input' => 'Image: <svg onload="alert(\'xss\')"><circle r="50"/></svg>',
                'mustcontain' => ['Image:'],
                'mustnotcontain' => ['<svg', '&lt;svg', 'onload'],
            ],
        ];
    }

    /**
     * Test that XSS payloads outside code blocks are sanitized.
     *
     * @param string $input The input with potential XSS
     * @param array $mustcontain Strings that must be in the output
     * @param array $mustnotcontain Strings that must not be in the output
     */
    #[\PHPUnit\Framework\Attributes\DataProvider('format_output_xss_sanitization_provider')]
    public function test_format_output_xss_sanitization(string $input, array $mustcontain, array $mustnotcontain): void {
        $purpose = new base_purpose();
        $output = $purpose->format_output($input);

        foreach ($mustcontain as $expected) {
            $this->assertStringContainsString($expected, $output);
        }
        foreach ($mustnotcontain as $notexpected) {
            $this->assertStringNotContainsString($notexpected, $output);
        }
    }

    /**
     * Data provider for markdown formatting tests.
     *
     * @return array test cases for markdown formatting
     */
    public static function format_output_markdown_formatting_provider(): array {
        $codeblock = "\x60\x60\x60";

        return [
            'bold_text' => [
                'input' => 'This is **bold** text.',
                'mustcontain' => ['<strong>bold</strong>'],
            ],
            'italic_text' => [
                'input' => 'This is *italic* text.',
                'mustcontain' => ['<em>italic</em>'],
            ],
            'unordered_list' => [
                'input' => 'List:' . "\n" . "\n" . '- Item 1' . "\n" . '- Item 2' . "\n" . '- Item 3',
                'mustcontain' => ['<ul>', '<li>'],
            ],
            'ordered_list' => [
                'input' => 'Steps:' . "\n" . "\n" . '1. First' . "\n" . '2. Second' . "\n" . '3. Third',
                'mustcontain' => ['<ol>', '<li>'],
            ],
            'headings' => [
                'input' => '# Heading 1' . "\n" . "\n" . '## Heading 2' . "\n" . "\n" . '### Heading 3',
                'mustcontain' => ['<h1>', '<h2>', '<h3>'],
            ],
            'link' => [
                'input' => 'Visit [Moodle](https://moodle.org) for more info.',
                'mustcontain' => ['href="https://moodle.org"', '>Moodle</a>'],
            ],
            'blockquote' => [
                'input' => '> This is a quote.',
                'mustcontain' => ['<blockquote>'],
            ],
            'code_block_structure' => [
                'input' => $codeblock . 'php' . "\n" . 'echo \'Hello\';' . "\n" . $codeblock,
                'mustcontain' => ['<pre class="language-', '<code'],
            ],
            'empty_input' => [
                'input' => '',
                'mustcontain' => [],
            ],
            'plain_text' => [
                'input' => 'Just plain text without any formatting.',
                'mustcontain' => ['Just plain text'],
            ],
        ];
    }

    /**
     * Test that markdown formatting produces expected HTML.
     *
     * @param string $input The markdown input
     * @param array $mustcontain Strings that must be in the output
     */
    #[\PHPUnit\Framework\Attributes\DataProvider('format_output_markdown_formatting_provider')]
    public function test_format_output_markdown_formatting(string $input, array $mustcontain): void {
        $purpose = new base_purpose();
        $output = $purpose->format_output($input);

        foreach ($mustcontain as $expected) {
            $this->assertStringContainsString($expected, $output);
        }
    }

    /**
     * Data provider for format_ai_markdown_output tests.
     *
     * Provides test cases for typical code blocks in various languages, ensuring that
     * HTML and potentially dangerous content inside code blocks is properly escaped,
     * while the surrounding markdown structure is correctly converted.
     *
     * @return array test cases with markdown input, mustcontain and mustnotcontain arrays
     */
    public static function format_ai_markdown_output_provider(): array {
        $codeblock = "\x60\x60\x60";
        $backtick = "\x60";

        return [
            'html_with_js_in_code_block' => [
                'input' => 'Here is some HTML with JavaScript:' . "\n\n"
                    . $codeblock . 'html' . "\n"
                    . '<!DOCTYPE html>' . "\n"
                    . '<html>' . "\n"
                    . '<head>' . "\n"
                    . '    <script>' . "\n"
                    . '        document.getElementById("demo").innerHTML = "Hello";' . "\n"
                    . '        alert("test");' . "\n"
                    . '    </script>' . "\n"
                    . '</head>' . "\n"
                    . '<body>' . "\n"
                    . '    <div class="container">' . "\n"
                    . '        <p onclick="evil()">Click me</p>' . "\n"
                    . '    </div>' . "\n"
                    . '</body>' . "\n"
                    . '</html>' . "\n"
                    . $codeblock,
                'mustcontain' => [
                    '<pre class="language-',
                    '<code',
                    '&lt;html&gt;',
                    '&lt;script&gt;',
                    '&lt;/script&gt;',
                    '&lt;div class=',
                    '&lt;p onclick=',
                    'alert("test")',
                ],
                'mustnotcontain' => [
                    '<script>',
                    '<div class="container">',
                ],
            ],
            'python_code_in_code_block' => [
                'input' => 'A Python example:' . "\n\n"
                    . $codeblock . 'python' . "\n"
                    . 'import os' . "\n"
                    . '' . "\n"
                    . 'def greet(name: str) -> str:' . "\n"
                    . '    """Return a greeting."""' . "\n"
                    . '    return f"Hello, {name}!"' . "\n"
                    . '' . "\n"
                    . 'if __name__ == "__main__":' . "\n"
                    . '    print(greet("World"))' . "\n"
                    . $codeblock,
                'mustcontain' => [
                    '<pre class="language-',
                    'language-python"><code>',
                    'import os',
                    'def greet(name: str)',
                    'print(greet(',
                ],
                'mustnotcontain' => [],
            ],
            'java_code_in_code_block' => [
                'input' => 'A Java example:' . "\n\n"
                    . $codeblock . 'java' . "\n"
                    . 'public class HelloWorld {' . "\n"
                    . '    public static void main(String[] args) {' . "\n"
                    . '        System.out.println("Hello, World!");' . "\n"
                    . '    }' . "\n"
                    . '}' . "\n"
                    . $codeblock,
                'mustcontain' => [
                    '<pre class="language-',
                    'language-java"><code>',
                    'public class HelloWorld',
                    'System.out.println',
                ],
                'mustnotcontain' => [],
            ],
            'html_with_style_and_script_tags_in_code_block' => [
                'input' => 'Full HTML page:' . "\n\n"
                    . $codeblock . 'html' . "\n"
                    . '<style>' . "\n"
                    . '    .red { color: red; }' . "\n"
                    . '</style>' . "\n"
                    . '<div class="red">Styled</div>' . "\n"
                    . '<script src="https://evil.com/xss.js"></script>' . "\n"
                    . $codeblock,
                'mustcontain' => [
                    '&lt;style&gt;',
                    '&lt;div class=',
                    '&lt;script src=',
                    '<pre class="language-',
                    '<code',
                ],
                'mustnotcontain' => [
                    '<style>',
                    '<script src=',
                    '<div class="red">',
                ],
            ],
            'plain_markdown_without_code_blocks' => [
                'input' => '# Title' . "\n\n"
                    . 'Some **bold** and *italic* text.' . "\n\n"
                    . '- Item 1' . "\n"
                    . '- Item 2',
                'mustcontain' => [
                    '<h1>',
                    '<strong>bold</strong>',
                    '<em>italic</em>',
                    '<ul>',
                    '<li>',
                ],
                'mustnotcontain' => [],
            ],
            'mixed_markdown_and_code_blocks' => [
                'input' => '## Setup' . "\n\n"
                    . 'Install the package:' . "\n\n"
                    . $codeblock . 'python' . "\n"
                    . 'pip install moodle-client' . "\n"
                    . $codeblock . "\n\n"
                    . 'Then create a **config file**:' . "\n\n"
                    . $codeblock . 'html' . "\n"
                    . '<form action="/submit" method="post">' . "\n"
                    . '    <input type="text" name="user">' . "\n"
                    . '</form>' . "\n"
                    . $codeblock,
                'mustcontain' => [
                    '<h2>',
                    '<strong>config file</strong>',
                    'language-python"><code>',
                    'pip install moodle-client',
                    '&lt;form action=',
                    '&lt;input type=',
                ],
                'mustnotcontain' => [
                    '<form action=',
                    '<input type=',
                ],
            ],
            'options_are_passed_through' => [
                'input' => '**Bold** text.',
                'mustcontain' => ['<strong>Bold</strong>'],
                'mustnotcontain' => [],
                'options' => ['noclean' => true],
            ],
            'empty_input' => [
                'input' => '',
                'mustcontain' => [],
                'mustnotcontain' => [],
            ],
            'single_quotes_in_html_attributes_in_code_block' => [
                'input' => 'Example with single quotes:' . "\n\n"
                    . $codeblock . 'html' . "\n"
                    . '<div class=\'container\'>' . "\n"
                    . '    <a href=\'https://example.com\' title=\'It\\\'s a link\'>Click</a>' . "\n"
                    . '    <input type=\'text\' value=\'Hello World\'>' . "\n"
                    . '    <button onclick=\'alert("test")\'>Submit</button>' . "\n"
                    . '</div>' . "\n"
                    . $codeblock,
                'mustcontain' => [
                    '<pre class="language-',
                    '<code',
                    '&lt;div class=',
                    '&lt;a href=',
                    '&lt;input type=',
                    '&lt;button onclick=',
                ],
                'mustnotcontain' => [
                    '<div class=',
                    '<button onclick=',
                ],
            ],
            'fenced_code_block_with_lang_in_list_loose' => [
                'input' => '*   **HTML:**' . "\n"
                    . '    ' . $codeblock . 'html' . "\n"
                    . '    <div>hello</div>' . "\n"
                    . '    ' . $codeblock . "\n"
                    . "\n"
                    . '*   **Python:**' . "\n"
                    . '    ' . $codeblock . 'python' . "\n"
                    . '    print("hi")' . "\n"
                    . '    ' . $codeblock,
                'mustcontain' => [
                    '<pre class="language-',
                    'language-html"><code>',
                    '&lt;div&gt;hello&lt;/div&gt;',
                    'language-python"><code>',
                    'print("hi")',
                ],
                'mustnotcontain' => [
                    '<div>hello</div>',
                    $codeblock . 'html',
                    $codeblock . 'python',
                ],
            ],
            'fenced_code_block_with_lang_in_list_tight' => [
                'input' => '*   **HTML:**' . "\n"
                    . '    ' . $codeblock . 'html' . "\n"
                    . '    <div>hello</div>' . "\n"
                    . '    ' . $codeblock . "\n"
                    . '*   **Python:**' . "\n"
                    . '    ' . $codeblock . 'python' . "\n"
                    . '    print("hi")' . "\n"
                    . '    ' . $codeblock,
                'mustcontain' => [
                    '<pre class="language-',
                    'language-html"><code>',
                    '&lt;div&gt;hello&lt;/div&gt;',
                    'language-python"><code>',
                    'print("hi")',
                ],
                'mustnotcontain' => [
                    '<div>hello</div>',
                    $codeblock . 'html',
                    $codeblock . 'python',
                ],
            ],
            'fenced_code_block_without_lang_in_list_tight' => [
                'input' => '* Item 1:' . "\n"
                    . '    ' . $codeblock . "\n"
                    . '    echo "hello";' . "\n"
                    . '    ' . $codeblock . "\n"
                    . '* Item 2:' . "\n"
                    . '    ' . $codeblock . "\n"
                    . '    print("world")' . "\n"
                    . '    ' . $codeblock,
                'mustcontain' => [
                    '<pre class="language-',
                    '<code>',
                    'echo "hello";',
                    'print("world")',
                ],
                'mustnotcontain' => [
                    $codeblock,
                ],
            ],
            'inline_code_not_wrapped_in_pre' => [
                'input' => 'Use ' . $backtick . 'echo "hello"' . $backtick
                    . ' to print and ' . $backtick . 'print("world")' . $backtick . ' in Python.',
                'mustcontain' => [
                    '<code>echo "hello"</code>',
                    '<code>print("world")</code>',
                ],
                'mustnotcontain' => [
                    '><code>echo',
                    '><code>print',
                ],
            ],
            'mixed_list_code_blocks_and_inline_code' => [
                'input' => 'Run ' . $backtick . 'npm install' . $backtick . ' first, then:' . "\n\n"
                    . '*   **JavaScript:**' . "\n"
                    . '    ' . $codeblock . 'javascript' . "\n"
                    . '    console.log("Hello");' . "\n"
                    . '    ' . $codeblock . "\n"
                    . '*   **Python:**' . "\n"
                    . '    ' . $codeblock . 'python' . "\n"
                    . '    print("Hello")' . "\n"
                    . '    ' . $codeblock . "\n\n"
                    . 'Use ' . $backtick . 'node app.js' . $backtick . ' to start.',
                'mustcontain' => [
                    '<code>npm install</code>',
                    '<code>node app.js</code>',
                    'language-javascript"><code>',
                    'console.log("Hello")',
                    'language-python"><code>',
                    'print("Hello")',
                    '<pre class="language-',
                ],
                'mustnotcontain' => [
                    '><code>npm install',
                    '><code>node app.js',
                    $codeblock . 'javascript',
                    $codeblock . 'python',
                ],
            ],
            'html_tag_outside_code_block_renders_as_html' => [
                'input' => 'Use <strong>emphasis</strong> for containers',
                'mustcontain' => [
                    '<strong>emphasis</strong>',
                ],
                'mustnotcontain' => [
                    '&lt;strong&gt;',
                ],
            ],
            'multiple_html_tags_outside_code_block_render_as_html' => [
                'input' => 'Use <strong>bold</strong> and <em>italic</em> and <span class="test">marked</span> elements',
                'mustcontain' => [
                    '<strong>bold</strong>',
                    '<em>italic</em>',
                    '<span class="test">marked</span>',
                ],
                'mustnotcontain' => [
                    '&lt;strong&gt;',
                    '&lt;em&gt;',
                    '&lt;span class=',
                ],
            ],
            'html_tags_outside_code_block_mixed_with_markdown' => [
                'input' => '## Heading' . "\n\n"
                    . 'Use <div> for layout and **bold** text.' . "\n\n"
                    . $codeblock . 'html' . "\n"
                    . '<div>inside code block</div>' . "\n"
                    . $codeblock,
                'mustcontain' => [
                    '<h2>',
                    '&lt;div&gt;',
                    '<strong>bold</strong>',
                    '<pre class="language-',
                    '<code',
                ],
                'mustnotcontain' => [],
            ],
            'html_tags_outside_code_block_with_blockquote' => [
                'input' => '> A blockquote' . "\n\n" . 'Use <strong>bold text</strong> for layout',
                'mustcontain' => [
                    '<blockquote>',
                    '<strong>bold text</strong>',
                ],
                'mustnotcontain' => [
                    '&lt;strong&gt;',
                ],
            ],
            'nested_blockquotes' => [
                'input' => '> Level 1' . "\n" . '>> Level 2' . "\n" . '>>> Level 3',
                'mustcontain' => [
                    '<blockquote>',
                    'Level 1',
                    'Level 2',
                    'Level 3',
                ],
                'mustnotcontain' => [],
            ],
            'blockquote_with_html_tag' => [
                'input' => '> Use <strong>bold</strong> for layout' . "\n" . '>> And <em>italic</em> for inline',
                'mustcontain' => [
                    '<blockquote>',
                    '<strong>bold</strong>',
                    '<em>italic</em>',
                ],
                'mustnotcontain' => [
                    '&lt;strong&gt;',
                    '&lt;em&gt;',
                ],
            ],
            'display_math_with_matrix_preserved' => [
                'input' => 'Consider $$\begin{pmatrix} a & b \\ c & d \end{pmatrix}$$ here.',
                'mustcontain' => [
                    '$$\begin{pmatrix} a &amp; b \\ c &amp; d \end{pmatrix}$$',
                ],
                'mustnotcontain' => [],
            ],
            'inline_math_parens_preserved' => [
                'input' => 'The formula \(x_1 + y_2 = z\) holds.',
                'mustcontain' => [
                    '\(x_1 + y_2 = z\)',
                ],
                'mustnotcontain' => [],
            ],
            'display_math_brackets_preserved' => [
                'input' => 'Display: \[ \frac{a}{b} \]',
                'mustcontain' => [
                    '\[ \frac{a}{b} \]',
                ],
                'mustnotcontain' => [],
            ],
            'bare_latex_environment_preserved' => [
                'input' => '\begin{align} x &= 1 \\ y &= 2 \end{align}',
                'mustcontain' => [
                    '\begin{align} x &amp;= 1 \\ y &amp;= 2 \end{align}',
                ],
                'mustnotcontain' => [],
            ],
            'nested_math_in_environment_no_placeholder_leak' => [
                'input' => 'Cases:' . "\n\n"
                    . '\begin{itemize}' . "\n"
                    . '\item \(D>0\): two solutions' . "\n"
                    . '\item \(D=0\): one solution' . "\n"
                    . '\end{itemize}',
                'mustcontain' => [
                    '\(D&gt;0\)',
                    '\(D=0\)',
                ],
                'mustnotcontain' => ['AIMATHMASK'],
            ],
            'math_inside_fence_stays_code' => [
                'input' => 'Example:' . "\n\n"
                    . $codeblock . 'latex' . "\n"
                    . '$$x^2$$' . "\n"
                    . $codeblock,
                'mustcontain' => [
                    '<pre class="language-',
                    '<code',
                    '$$x^2$$',
                ],
                'mustnotcontain' => [],
            ],
        ];
    }

    /**
     * Test that format_ai_markdown_output correctly converts markdown with code blocks.
     *
     * @param string $input The markdown input
     * @param array $mustcontain Strings that must be in the output
     * @param array $mustnotcontain Strings that must not be in the output
     * @param array $options Optional format_text options to pass
     */
    #[\PHPUnit\Framework\Attributes\DataProvider('format_ai_markdown_output_provider')]
    public function test_format_ai_markdown_output(
        string $input,
        array $mustcontain,
        array $mustnotcontain,
        array $options = []
    ): void {
        $purpose = new base_purpose();
        $output = $purpose->format_ai_markdown_output($input, $options);

        foreach ($mustcontain as $expected) {
            $this->assertStringContainsString($expected, $output);
        }
        foreach ($mustnotcontain as $notexpected) {
            $this->assertStringNotContainsString($notexpected, $output);
        }
    }

    /**
     * Data provider for full-pipeline MathJax/LaTeX preservation tests.
     *
     * Tests that the format_output pipeline preserves LaTeX/MathJax delimiters and bare
     * \begin/\end environments both inside and outside code blocks.
     *
     * @return array test cases
     */
    public static function format_output_mathjax_provider(): array {
        $codeblock = "\x60\x60\x60";

        return [
            'dollar_math_passes_through' => [
                'input' => 'The formula $$x^2 + y^2 = z^2$$ is important.',
                'mustcontain' => [
                    '$$x^2 + y^2 = z^2$$',
                ],
                'mustnotcontain' => [
                    'mathjax_ignore',
                ],
            ],
        ];
    }

    /**
     * Test the full format_output pipeline with MathJax environment patterns.
     *
     * @param string $input The markdown input
     * @param array $mustcontain Strings that must be in the output
     * @param array $mustnotcontain Strings that must not be in the output
     */
    #[\PHPUnit\Framework\Attributes\DataProvider('format_output_mathjax_provider')]
    public function test_format_output_mathjax(
        string $input,
        array $mustcontain,
        array $mustnotcontain,
    ): void {
        $purpose = new base_purpose();
        $output = $purpose->format_output($input);

        foreach ($mustcontain as $expected) {
            $this->assertStringContainsString($expected, $output);
        }
        foreach ($mustnotcontain as $notexpected) {
            $this->assertStringNotContainsString($notexpected, $output);
        }
    }

    /**
     * Test that options registered via the additional_request_options hook are available for every purpose and passed on as
     * request options, also if 0.
     */
    public function test_registered_options_are_available(): void {
        global $CFG;
        \core\di::set(
            \core\hook\manager::class,
            \core\hook\manager::phpunit_get_instance([
                'local_ai_manager' => $CFG->dirroot . '/local/ai_manager/tests/fixtures/request_option_hooks.php',
            ]),
        );
        $purpose = new base_purpose();

        $availableoptions = $purpose->get_available_purpose_options();
        $this->assertSame(PARAM_SEQUENCE, $availableoptions['ids']);
        $this->assertSame(PARAM_INT, $availableoptions['limit']);
        $this->assertSame(
            ['ids' => '3,5', 'limit' => 0],
            $purpose->get_request_options(['ids' => '3,5', 'limit' => 0])
        );
    }

    /**
     * Test that registering an option already defined by the base purpose via the additional_request_options hook fails.
     */
    public function test_registered_option_conflicting_with_base_option(): void {
        global $CFG;
        \core\di::set(
            \core\hook\manager::class,
            \core\hook\manager::phpunit_get_instance([
                'local_ai_manager' => $CFG->dirroot . '/local/ai_manager/tests/fixtures/conflicting_request_option_hooks.php',
            ]),
        );

        $this->expectException(\coding_exception::class);
        (new base_purpose())->get_available_purpose_options();
    }

    /**
     * Test that get_all_purposes can be filtered by internal and not internal purposes.
     */
    public function test_get_all_purposes_internal_filter(): void {
        $all = base_purpose::get_all_purposes();
        $internal = base_purpose::get_all_purposes(true);
        $notinternal = base_purpose::get_all_purposes(false);

        $this->assertContains('embedding', $internal);
        $this->assertContains('searchquery', $internal);
        $this->assertNotContains('chat', $internal);
        $this->assertContains('chat', $notinternal);
        $this->assertEmpty(array_intersect($internal, $notinternal));
        $this->assertEqualsCanonicalizing($all, array_merge($internal, $notinternal));
    }
}
