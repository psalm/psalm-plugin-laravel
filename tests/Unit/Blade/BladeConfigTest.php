<?php

declare(strict_types=1);

namespace Tests\Psalm\LaravelPlugin\Unit\Blade;

use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;
use Psalm\LaravelPlugin\Config\PluginConfig;
use Psalm\LaravelPlugin\Config\PluginOverrides;

#[CoversClass(PluginConfig::class)]
final class BladeConfigTest extends TestCase
{
    #[Test]
    public function blade_is_disabled_when_the_element_is_absent(): void
    {
        $config = PluginConfig::fromXml(new \SimpleXMLElement('<pluginClass />'));

        $this->assertFalse($config->bladeEnabled);
    }

    #[Test]
    public function blade_is_disabled_without_any_xml(): void
    {
        $this->assertFalse(PluginConfig::fromXml(null)->bladeEnabled);
    }

    #[Test]
    public function blade_is_enabled_by_the_bare_element(): void
    {
        $config = PluginConfig::fromXml(new \SimpleXMLElement('<pluginClass><blade /></pluginClass>'));

        $this->assertTrue($config->bladeEnabled);
    }

    #[Test]
    public function blade_is_enabled_by_an_element_carrying_only_settings(): void
    {
        $config = PluginConfig::fromXml(new \SimpleXMLElement('<pluginClass><blade cacheDir="tmp/shadows" /></pluginClass>'));

        $this->assertTrue($config->bladeEnabled);
    }

    #[Test]
    public function blade_value_true_is_accepted(): void
    {
        $config = PluginConfig::fromXml(new \SimpleXMLElement('<pluginClass><blade value="true" /></pluginClass>'));

        $this->assertTrue($config->bladeEnabled);
    }

    #[Test]
    public function blade_value_false_switches_the_present_element_off(): void
    {
        $config = PluginConfig::fromXml(
            new \SimpleXMLElement('<pluginClass><blade value="false" /></pluginClass>'),
        );

        $this->assertFalse($config->bladeEnabled);
    }

    #[Test]
    public function blade_value_rejects_a_non_boolean_value(): void
    {
        $this->expectException(\InvalidArgumentException::class);
        $this->expectExceptionMessageMatches("/Invalid blade value 'yes'/");

        PluginConfig::fromXml(new \SimpleXMLElement('<pluginClass><blade value="yes" /></pluginClass>'));
    }

    #[Test]
    public function blade_cache_dir_defaults_to_a_subdirectory_of_the_plugin_cache(): void
    {
        $config = PluginConfig::fromXml(new \SimpleXMLElement('<pluginClass><blade /></pluginClass>'));

        $this->assertSame($config->cachePath . \DIRECTORY_SEPARATOR . 'blade', $config->bladeCacheDir);
    }

    #[Test]
    public function blade_cache_dir_attribute_wins_over_the_default(): void
    {
        $config = PluginConfig::fromXml(
            new \SimpleXMLElement('<pluginClass><blade cacheDir="build/blade-shadows/" /></pluginClass>'),
        );

        $this->assertSame('build/blade-shadows', $config->bladeCacheDir);
    }

    #[Test]
    public function blade_reads_plain_text_view_selectors_from_xml(): void
    {
        $config = PluginConfig::fromXml(new \SimpleXMLElement(
            '<pluginClass><blade><plainTextView name="emails.welcome-text" />'
            . '<plainTextView name="prompts/*" /><plainTextView name="emails.*-text" />'
            . "<plainTextView name=\"pkg::notices.*\"> \n\t </plainTextView></blade></pluginClass>",
        ));

        $this->assertSame(['emails.welcome-text', 'prompts/*', 'emails.*-text', 'pkg::notices.*'], $config->bladePlainTextViews);
    }

    /** @return iterable<string, array{string, string}> */
    public static function invalidPlainTextViews(): iterable
    {
        yield 'unknown child while disabled' => [
            '<blade value="false"><plainTextViews /></blade>',
            "<blade>: unknown element 'plainTextViews'. Supported elements: plainTextView.",
        ];

        yield 'unknown attribute' => [
            '<blade><plainTextView name="prompts.*" view="prompts.*" /></blade>',
            "<plainTextView>: unknown attribute 'view'. Supported attributes: name.",
        ];

        yield 'unknown namespaced element' => [
            '<blade xmlns:other="urn:other"><other:textView name="prompts.*" /></blade>',
            "<blade>: unknown element 'textView'. Supported elements: plainTextView.",
        ];

        yield 'unknown namespaced attribute' => [
            '<blade xmlns:other="urn:other"><plainTextView other:view="prompts.*" /></blade>',
            "<plainTextView>: unknown attribute 'view'. Supported attributes: name.",
        ];

        foreach (['missing' => '', 'empty' => ' name=""', 'blank' => ' name=" "', 'padded' => ' name=" prompts.* "'] as $label => $attribute) {
            yield $label => [
                "<blade><plainTextView{$attribute} /></blade>",
                "<plainTextView> requires a non-empty 'name' attribute, e.g. <plainTextView name=\"prompts.*\" />.",
            ];
        }

        yield 'multiple namespace separators' => [
            '<blade><plainTextView name="pkg::*::unexpected" /></blade>',
            "<plainTextView>: invalid name 'pkg::*::unexpected'. A view name has at most one '::' namespace separator.",
        ];

        foreach (['<nested />', '<other:nested />', 'unexpected text', '<![CDATA[unexpected text]]>'] as $content) {
            yield "selector contains {$content}" => [
                '<blade xmlns:other="urn:other"><plainTextView name="prompts.*">' . $content . '</plainTextView></blade>',
                '<plainTextView> does not accept child elements or text.',
            ];
        }

        yield 'namespaced Blade attribute' => [
            '<blade xmlns:other="urn:other" other:cacheDir="tmp/shadows" />',
            "<blade>: unknown attribute 'cacheDir'. Supported attributes: value, cacheDir.",
        ];

        yield 'selector in a later blade element' => [
            '<blade /><blade><plainTextView name="prompts.*" /></blade>',
            '<plainTextView> must be declared in the first <blade> element.',
        ];

        yield 'unknown child in a later blade element' => [
            '<blade /><blade><typo /></blade>',
            "<blade>: unknown element 'typo'. Supported elements: plainTextView.",
        ];
    }

    #[Test]
    #[DataProvider('invalidPlainTextViews')]
    public function invalid_plain_text_views_fail_even_with_blade_forced_off(string $blade, string $message): void
    {
        $this->expectException(\InvalidArgumentException::class);
        $this->expectExceptionMessageMatches('/^' . \preg_quote($message, '/') . '$/D');

        PluginConfig::fromXml(new \SimpleXMLElement("<pluginClass>{$blade}</pluginClass>"), PluginOverrides::parse('blade=false'));
    }
}
