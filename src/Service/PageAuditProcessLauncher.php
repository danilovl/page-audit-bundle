<?php declare(strict_types=1);

namespace Danilovl\PageAuditBundle\Service;

use Danilovl\PageAuditBundle\DTO\PageAuditSettings;
use Symfony\Component\DependencyInjection\Attribute\Autowire;
use Symfony\Component\Process\{
    PhpExecutableFinder,
    Process
};
use Throwable;

readonly class PageAuditProcessLauncher
{
    private const string DEFAULT_CONSOLE = '/bin/console';

    private const string COMMAND = 'page-audit:process';

    public function __construct(
        private PageAuditSettings $settings,
        #[Autowire('%kernel.project_dir%')]
        private string $projectDir,
        #[Autowire('%kernel.environment%')]
        private string $environment
    ) {}

    public function isAvailable(): bool
    {
        $isWindows = DIRECTORY_SEPARATOR === '\\';
        $canOpenProcess = function_exists('proc_open');
        $phpBinary = $this->phpBinary();
        $console = $this->consolePath();

        return !$isWindows && $canOpenProcess && $phpBinary !== null && is_file($console);
    }

    public function getConsolePath(): string
    {
        return $this->consolePath();
    }

    public function launch(string $runId): bool
    {
        $phpBinary = $this->phpBinary();
        if ($phpBinary === null) {
            return false;
        }

        $arguments = [
            $phpBinary,
            $this->consolePath(),
            self::COMMAND,
            $runId,
            '--env=' . $this->environment
        ];
        $escapedArguments = array_map(escapeshellarg(...), $arguments);
        $commandLine = 'nohup ' . implode(' ', $escapedArguments) . ' > /dev/null 2>&1 &';

        try {
            $process = Process::fromShellCommandline($commandLine, $this->projectDir);
            $process->run();
        } catch (Throwable) {
            return false;
        }

        return $process->isSuccessful();
    }

    private function phpBinary(): ?string
    {
        $finder = new PhpExecutableFinder;
        $binary = $finder->find(false);

        return $binary === false ? null : $binary;
    }

    private function consolePath(): string
    {
        $consolePath = $this->settings->consolePath;
        if ($consolePath === null || $consolePath === '') {
            return $this->projectDir . self::DEFAULT_CONSOLE;
        }

        $isAbsolute = str_starts_with($consolePath, '/');

        return $isAbsolute ? $consolePath : $this->projectDir . '/' . $consolePath;
    }
}
