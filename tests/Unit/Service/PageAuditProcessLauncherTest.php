<?php declare(strict_types=1);

namespace Danilovl\PageAuditBundle\Tests\Unit\Service;

use Danilovl\PageAuditBundle\Service\PageAuditProcessLauncher;
use Danilovl\PageAuditBundle\Tests\Unit\Support\{
    PageAuditSettingsTrait,
    PageAuditTemporaryDirectoryTrait
};
use Generator;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

class PageAuditProcessLauncherTest extends TestCase
{
    use PageAuditSettingsTrait;
    use PageAuditTemporaryDirectoryTrait;

    private string $projectDir;

    protected function setUp(): void
    {
        $this->projectDir = $this->createTemporaryDirectory();
    }

    protected function tearDown(): void
    {
        $this->removeTemporaryDirectory();
    }

    #[DataProvider('provideConsolePathCases')]
    public function testConsolePath(?string $consolePath, string $expected): void
    {
        $launcher = $this->createLauncher($consolePath);

        $path = $launcher->getConsolePath();

        $expectedPath = str_replace('%project%', $this->projectDir, $expected);
        $this->assertSame($expectedPath, $path);
    }

    public function testAvailableWithConsoleFile(): void
    {
        $this->writeTemporaryFile('bin/console', '<?php');
        $launcher = $this->createLauncher(null);

        $isAvailable = $launcher->isAvailable();

        $this->assertTrue($isAvailable);
    }

    public function testAvailableWithCustomConsole(): void
    {
        $this->writeTemporaryFile('app/console.php', '<?php');
        $launcher = $this->createLauncher('app/console.php');

        $isAvailable = $launcher->isAvailable();

        $this->assertTrue($isAvailable);
    }

    public function testNotAvailableWithoutConsole(): void
    {
        $launcher = $this->createLauncher(null);

        $isAvailable = $launcher->isAvailable();

        $this->assertFalse($isAvailable);
    }

    public static function provideConsolePathCases(): Generator
    {
        yield 'default' => [null, '%project%/bin/console'];
        yield 'empty' => ['', '%project%/bin/console'];
        yield 'relative' => ['tools/console', '%project%/tools/console'];
        yield 'absolute' => ['/usr/local/bin/console', '/usr/local/bin/console'];
    }

    private function createLauncher(?string $consolePath): PageAuditProcessLauncher
    {
        $settings = $this->createSettings(['console_path' => $consolePath]);

        return new PageAuditProcessLauncher($settings, $this->projectDir, 'test');
    }
}
