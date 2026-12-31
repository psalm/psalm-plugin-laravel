<?php

declare(strict_types=1);

namespace Tests\Psalm\LaravelPlugin\Unit;

use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;
use Psalm\LaravelPlugin\Config\NewPsalmConfig;
use Psalm\Plugin\InitConfig;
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
    public function configures_an_app(): void
    {
        \touch($this->dir . '/artisan');
        $psalmXml = new \SimpleXMLElement(self::PSALM_DEFAULT);
        NewPsalmConfig::configure(new InitConfig($psalmXml, $this->dir));

        $this->assertXmlStringEqualsXmlString(<<<'XML'
            <psalm xmlns="https://getpsalm.org/schema/config" errorLevel="4" findUnusedCode="true">
                <projectFiles>
                    <directory name="app" />
                    <ignoreFiles allowMissingFiles="true">
                        <directory name="vendor" />
                        <directory name="bootstrap/cache" />
                        <directory name="storage" />
                    </ignoreFiles>
                    <directory name="bootstrap" />
                    <directory name="config" />
                    <file name="public/index.php" />
                    <file name="artisan" />
                </projectFiles>
                <issueHandlers>
                    <ClassMustBeFinal errorLevel="info" />
                    <ImplicitToStringCast errorLevel="info" />
                    <MissingClosureReturnType errorLevel="info" />
                    <MissingAbstractPureAnnotation errorLevel="info" />
                    <MissingImmutableAnnotation errorLevel="info" />
                    <MissingInterfaceImmutableAnnotation errorLevel="info" />
                    <MissingPureAnnotation errorLevel="info" />
                    <RedundantCast errorLevel="info" />
                    <RedundantCondition errorLevel="info" />
                    <UnnecessaryVarAnnotation errorLevel="info" />
                </issueHandlers>
                <forbiddenFunctions>
                    <function name="var_dump" />
                    <function name="dd" />
                </forbiddenFunctions>
            </psalm>
            XML, (string) $psalmXml->asXML());
    }

    #[Test]
    public function configures_a_package(): void
    {
        \file_put_contents($this->dir . '/composer.json', '{"require": {"illuminate/support": "^13"}}');
        $psalmXml = new \SimpleXMLElement(self::PSALM_DEFAULT);
        NewPsalmConfig::configure(new InitConfig($psalmXml, $this->dir));

        $this->assertSame('info', (string) $psalmXml->issueHandlers->RedundantCast['errorLevel']);
        $this->assertContains('config', $this->directories($psalmXml));
        // an app has these, not a package
        $this->assertStringNotContainsString('storage', (string) $psalmXml->asXML());
    }

    #[Test]
    public function adds_the_autoload_directories(): void
    {
        \touch($this->dir . '/artisan');
        \mkdir($this->dir . '/modules');
        \mkdir($this->dir . '/packages/pay/src', recursive: true);
        \mkdir($this->dir . '/tests');
        \file_put_contents($this->dir . '/composer.json', <<<'JSON'
            {"autoload": {"psr-4": {
                "App\\": "app/",
                "Modules\\": ["./modules/", "missing/"],
                "Acme\\Pay\\": "packages/pay/src",
                "Tests\\": "tests/"
            }}}
            JSON);
        $psalmXml = new \SimpleXMLElement(self::PSALM_DEFAULT);
        NewPsalmConfig::configure(new InitConfig($psalmXml, $this->dir));

        $this->assertSame(['app', 'modules', 'packages/pay/src', 'bootstrap', 'config'], $this->directories($psalmXml));
    }

    /**
     * @return list<string>
     */
    private function directories(\SimpleXMLElement $psalmXml): array
    {
        $names = [];
        foreach ($psalmXml->projectFiles->directory as $directory) {
            $names[] = (string) $directory['name'];
        }

        return $names;
    }

    #[Test]
    public function leaves_the_config_of_other_projects_as_it_is(): void
    {
        \file_put_contents($this->dir . '/composer.json', '{"require": {"symfony/console": "^8"}}');
        $psalmXml = new \SimpleXMLElement(self::PSALM_DEFAULT);
        NewPsalmConfig::configure(new InitConfig($psalmXml, $this->dir));

        $this->assertXmlStringEqualsXmlString(self::PSALM_DEFAULT, (string) $psalmXml->asXML());
    }
}
