<?php declare(strict_types=1);

namespace Danilovl\PageAuditBundle\Tests\Integration\Command;

use Danilovl\PageAuditBundle\DTO\PageAuditSkippedRoute;
use Danilovl\PageAuditBundle\Enum\{
    PageAuditRunStatus,
    PageAuditSkipReason
};
use Danilovl\PageAuditBundle\Tests\Integration\HttpSupport\PageAuditKernelTestCase;
use Generator;
use PHPUnit\Framework\Attributes\DataProvider;
use Symfony\Bundle\FrameworkBundle\Console\Application;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Tester\CommandTester;

class PageAuditCommandTest extends PageAuditKernelTestCase
{
    public function testStatusWithoutRuns(): void
    {
        $commandTester = $this->commandTester('page-audit:status');

        $exitCode = $commandTester->execute([]);

        $this->assertSame(Command::SUCCESS, $exitCode);
        $output = $commandTester->getDisplay();
        $this->assertStringContainsString('Status', $output);
        $this->assertStringContainsString('Not for role', $output);
    }

    public function testStatusListsRuns(): void
    {
        $pages = $this->samplePages();
        $finishedRun = $this->createRun(PageAuditRunStatus::FINISHED, $pages);
        $runningRun = $this->createRun(PageAuditRunStatus::RUNNING);
        $commandTester = $this->commandTester('page-audit:status');

        $commandTester->execute([]);

        $output = $commandTester->getDisplay();
        $finishedShortId = mb_substr($finishedRun->id, 0, 8);
        $runningShortId = mb_substr($runningRun->id, 0, 8);
        $finishedPosition = mb_strpos($output, $finishedShortId);
        $runningPosition = mb_strpos($output, $runningShortId);
        $this->assertIsInt($finishedPosition);
        $this->assertIsInt($runningPosition);
        $this->assertLessThan($runningPosition, $finishedPosition);
        $this->assertStringContainsString('finished', $output);
        $this->assertStringContainsString('4/4', $output);
    }

    public function testStatusLimitsRuns(): void
    {
        $olderRun = $this->createRun();
        $newerRun = $this->createRun();
        $commandTester = $this->commandTester('page-audit:status');

        $commandTester->execute(['--limit' => '1']);

        $output = $commandTester->getDisplay();
        $newerShortId = mb_substr($newerRun->id, 0, 8);
        $olderShortId = mb_substr($olderRun->id, 0, 8);
        $this->assertStringContainsString($newerShortId, $output);
        $this->assertStringNotContainsString($olderShortId, $output);
    }

    public function testStatusListsProblems(): void
    {
        $pages = $this->samplePages();
        $run = $this->createRun(PageAuditRunStatus::FINISHED, $pages);
        $commandTester = $this->commandTester('page-audit:status');

        $commandTester->execute(['--problems' => true]);

        $output = $commandTester->getDisplay();
        $expectedTitle = $run->id . '  (' . self::ADMIN_EMAIL . '): 1 problems';
        $this->assertStringContainsString($expectedTitle, $output);
        $this->assertStringContainsString('/broken', $output);
    }

    public function testStatusListsSkippedRoutes(): void
    {
        $run = $this->createRun();
        $run->skippedRoutes = [
            new PageAuditSkippedRoute('product_show', '/products/{id}', PageAuditSkipReason::NO_RECORDS, 'no product')
        ];
        $this->saveRun($run);
        $commandTester = $this->commandTester('page-audit:status');

        $commandTester->execute(['--skipped' => true]);

        $output = $commandTester->getDisplay();
        $this->assertStringContainsString('1 not opened', $output);
        $this->assertStringContainsString('no_records', $output);
        $this->assertStringContainsString('product_show', $output);
    }

    public function testProcessUnknownRunSucceeds(): void
    {
        $commandTester = $this->commandTester('page-audit:process');

        $exitCode = $commandTester->execute(['run-id' => '0123456789abcdef01234567']);

        $this->assertSame(Command::SUCCESS, $exitCode);
        $listedIds = $this->runStorage()->listIds();
        $this->assertSame([], $listedIds);
    }

    public function testProcessFinishedRunSucceeds(): void
    {
        $run = $this->createRun();
        $commandTester = $this->commandTester('page-audit:process');

        $exitCode = $commandTester->execute(['run-id' => $run->id]);

        $this->assertSame(Command::SUCCESS, $exitCode);
        $storedRun = $this->runStorage()->get($run->id);
        $this->assertNotNull($storedRun);
        $this->assertSame(PageAuditRunStatus::FINISHED, $storedRun->status);
    }

    /**
     * @param array<string, string|bool> $input
     */
    #[DataProvider('provideRunRejectsInputCases')]
    public function testRunRejectsInput(array $input, string $expectedMessage): void
    {
        $commandTester = $this->commandTester('page-audit:run');

        $exitCode = $commandTester->execute($input);

        $this->assertSame(Command::INVALID, $exitCode);
        $output = $commandTester->getDisplay();
        $normalizedOutput = preg_replace('~\s+~', ' ', $output);
        $this->assertStringContainsString($expectedMessage, (string) $normalizedOutput);
        $listedIds = $this->runStorage()->listIds();
        $this->assertSame([], $listedIds);
    }

    public static function provideRunRejectsInputCases(): Generator
    {
        $message = 'Option --user, --role or --all-roles is required.';

        yield 'no options' => [
            [],
            $message
        ];
        yield 'empty user' => [
            ['--user' => ''],
            $message
        ];
        yield 'empty role list' => [
            ['--role' => ' , '],
            $message
        ];
        yield 'base url only' => [
            ['--base-url' => 'http://localhost'],
            $message
        ];
    }

    private function commandTester(string $name): CommandTester
    {
        $kernel = static::$kernel;
        $this->assertNotNull($kernel);
        $application = new Application($kernel);
        $command = $application->find($name);

        return new CommandTester($command);
    }
}
