<?php

declare(strict_types=1);

namespace Tests\Psalm\LaravelPlugin\Unit;

use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;
use Psalm\LaravelPlugin\Cli\InitCommand;
use Psalm\LaravelPlugin\Config\NewPsalmConfig;
use Psalm\Plugin\InitConfig;
use Symfony\Component\Console\Tester\CommandTester;
use Symfony\Component\Filesystem\Filesystem;

#[CoversClass(NewPsalmConfig::class)]
final class NewPsalmConfigTest extends TestCase
{
    /** What `psalm --init` starts from in a new Laravel app */
    private const PSALM_DEFAULT = <<<'XML'
        <psalm xmlns="https://getpsalm.org/schema/config" errorLevel="4" findUnusedCode="true">
            <projectFiles>
                <directory name="app" />
                <ignoreFiles>
                    <directory name="vendor" />
                </ignoreFiles>
            </projectFiles>
        </psalm>
        XML;

    private string $dir;

    #[\Override]
    protected function setUp(): void
    {
        $this->dir = \sys_get_temp_dir() . '/psalm-laravel-new-config-' . \uniqid('', true);
        foreach (['app', 'bootstrap/cache', 'config', 'public', 'storage', 'vendor'] as $dir) {
            \mkdir($this->dir . '/' . $dir, recursive: true);
        }

        \touch($this->dir . '/public/index.php');
    }

    #[\Override]
    protected function tearDown(): void
    {
        (new Filesystem())->remove($this->dir);
    }

    #[Test]
    public function configures_an_app_like_the_init_command(): void
    {
        \touch($this->dir . '/artisan');
        (new CommandTester(new InitCommand($this->dir)))->execute([]);
        $expected = new \SimpleXMLElement((string) \file_get_contents($this->dir . '/psalm.xml'));

        $psalmXml = new \SimpleXMLElement(self::PSALM_DEFAULT);
        NewPsalmConfig::configure(new InitConfig($psalmXml, $this->dir));

        $this->assertSame($this->settings($expected), $this->settings($psalmXml));
    }

    #[Test]
    public function leaves_the_config_of_other_projects_as_it_is(): void
    {
        $psalmXml = new \SimpleXMLElement(self::PSALM_DEFAULT);
        NewPsalmConfig::configure(new InitConfig($psalmXml, $this->dir));

        $this->assertXmlStringEqualsXmlString(self::PSALM_DEFAULT, (string) $psalmXml->asXML());
    }

    /**
     * @return array<string, mixed>
     */
    private function settings(\SimpleXMLElement $psalmXml): array
    {
        $levels = [];
        foreach ($psalmXml->issueHandlers->children() ?? [] as $handler) {
            $levels[$handler->getName()] = (string) $handler['errorLevel'];
        }

        return [
            'findUnusedCode' => (string) $psalmXml['findUnusedCode'],
            'ensureOverrideAttribute' => (string) $psalmXml['ensureOverrideAttribute'],
            'allowMissingFiles' => (string) $psalmXml->projectFiles->ignoreFiles['allowMissingFiles'],
            'directories' => $this->names($psalmXml->projectFiles->directory),
            'files' => $this->names($psalmXml->projectFiles->file),
            'ignored' => $this->names($psalmXml->projectFiles->ignoreFiles->directory),
            'levels' => $levels,
            'forbidden' => $this->names($psalmXml->forbiddenFunctions->function),
        ];
    }

    /**
     * @return list<string>
     */
    private function names(\SimpleXMLElement $elements): array
    {
        $names = [];
        foreach ($elements as $element) {
            $names[] = (string) $element['name'];
        }

        \sort($names);

        return $names;
    }
}
