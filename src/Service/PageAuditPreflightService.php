<?php declare(strict_types=1);

namespace Danilovl\PageAuditBundle\Service;

use Danilovl\PageAuditBundle\DTO\{
    PageAuditPreflight,
    PageAuditPreflightCheck,
    PageAuditSettings,
    PageAuditSetupStep
};
use Danilovl\PageAuditBundle\Enum\{
    PageAuditCheckStatus,
    PageAuditRunDriver
};
use Symfony\Component\Messenger\MessageBusInterface;

readonly class PageAuditPreflightService
{
    private const string DEFAULT_TRANSPORT = 'async';

    private const string MESSENGER_CONFIG_FILE = 'config/packages/messenger.yaml';

    public function __construct(
        private PageAuditSettings $settings,
        private PageAuditWorkerMonitor $pageAuditWorkerMonitor,
        private PageAuditIsolationService $pageAuditIsolationService,
        private PageAuditProcessLauncher $pageAuditProcessLauncher
    ) {}

    public function check(): PageAuditPreflight
    {
        $isCacheWritable = $this->pageAuditWorkerMonitor->isCacheWritable();
        $cacheCheck = new PageAuditPreflightCheck(
            key: 'cache',
            status: $isCacheWritable ? PageAuditCheckStatus::OK : PageAuditCheckStatus::ERROR,
            messageKey: $isCacheWritable ? 'page_audit.preflight.cache_ok' : 'page_audit.preflight.cache_error',
            summaryKey: $isCacheWritable ? 'page_audit.preflight.cache_short_ok' : 'page_audit.preflight.cache_short_error'
        );

        $isMessengerInstalled = interface_exists(MessageBusInterface::class);
        $configuredTransport = $this->settings->transport;
        $candidates = $configuredTransport === null ? $this->candidateTransports() : [$configuredTransport];
        $liveTransport = $isMessengerInstalled ? $this->liveTransport($candidates) : null;
        $isProcessAvailable = $this->pageAuditProcessLauncher->isAvailable();
        $driver = match (true) {
            $liveTransport !== null => PageAuditRunDriver::WORKER,
            $isProcessAvailable => PageAuditRunDriver::PROCESS,
            default => PageAuditRunDriver::PAGE
        };

        $runMessageKey = 'page_audit.preflight.run.' . $driver->value;
        $runCheck = new PageAuditPreflightCheck(
            key: 'run',
            status: $driver->isPage() ? PageAuditCheckStatus::WARNING : PageAuditCheckStatus::OK,
            messageKey: $runMessageKey,
            summaryKey: $driver->transKey(),
            parameters: [
                '%transport%' => $liveTransport ?? '',
                '%console%' => $this->pageAuditProcessLauncher->getConsolePath()
            ]
        );

        $messengerCheck = $this->messengerCheck($isMessengerInstalled, $configuredTransport, $candidates, $liveTransport);
        $checks = [$cacheCheck, $runCheck, $messengerCheck];

        return new PageAuditPreflight($checks, $driver, $liveTransport);
    }

    /**
     * @param list<string> $candidates
     */
    private function messengerCheck(
        bool $isMessengerInstalled,
        ?string $configuredTransport,
        array $candidates,
        ?string $liveTransport
    ): PageAuditPreflightCheck {
        $transportName = $liveTransport ?? $candidates[0] ?? self::DEFAULT_TRANSPORT;
        $isKnownTransport = $candidates !== [] && $this->isKnownTransport($transportName);
        $lastSeen = $isKnownTransport ? $this->pageAuditWorkerMonitor->lastSeen($transportName) : null;
        $state = match (true) {
            !$isMessengerInstalled => 'not_installed',
            $liveTransport !== null => 'running',
            $configuredTransport !== null && !$isKnownTransport => 'unknown_transport',
            !$isKnownTransport => 'no_transport',
            $lastSeen === null => 'no_worker',
            default => 'stale_worker'
        };
        $isRunning = $liveTransport !== null;
        $parameters = [
            '%transport%' => $transportName,
            '%seconds%' => $lastSeen === null ? 0 : time() - $lastSeen
        ];
        $messageKey = 'page_audit.preflight.messenger.' . $state;
        $summaryState = match (true) {
            $isRunning => 'running',
            $isMessengerInstalled => 'not_used',
            default => 'not_installed'
        };
        $summaryKey = 'page_audit.preflight.messenger.short_' . $summaryState;

        return new PageAuditPreflightCheck(
            key: 'messenger',
            status: $isRunning ? PageAuditCheckStatus::OK : PageAuditCheckStatus::INFO,
            messageKey: $messageKey,
            summaryKey: $summaryKey,
            parameters: $parameters,
            setupSteps: $isRunning ? [] : $this->setupSteps($transportName, $isKnownTransport, $isMessengerInstalled),
            isOptional: true
        );
    }

    /**
     * @return list<PageAuditSetupStep>
     */
    private function setupSteps(
        string $transportName,
        bool $isKnownTransport,
        bool $isMessengerInstalled
    ): array {
        $steps = [];

        if (!$isMessengerInstalled) {
            $steps[] = new PageAuditSetupStep(
                textKey: 'page_audit.preflight.setup.install',
                snippet: 'composer require symfony/messenger'
            );
        }

        if (!$isKnownTransport) {
            $messengerSnippet = "framework:\n    messenger:\n        transports:\n            " . $transportName . ": '%env(MESSENGER_TRANSPORT_DSN)%'";
            $steps[] = new PageAuditSetupStep(
                textKey: 'page_audit.preflight.setup.messenger_config',
                parameters: [
                    '%file%' => self::MESSENGER_CONFIG_FILE,
                    '%transport%' => $transportName
                ],
                snippet: $messengerSnippet
            );
        }

        $workerSnippet = 'php bin/console messenger:consume ' . $transportName;
        $steps[] = new PageAuditSetupStep(
            textKey: 'page_audit.preflight.setup.worker',
            parameters: ['%transport%' => $transportName],
            snippet: $workerSnippet
        );
        $steps[] = new PageAuditSetupStep(textKey: 'page_audit.preflight.setup.reload');

        return $steps;
    }

    /**
     * @return list<string>
     */
    private function candidateTransports(): array
    {
        $heuristics = $this->settings->heuristics;
        $transportNames = $this->pageAuditIsolationService->transportNames();
        $candidates = [];
        foreach ($transportNames as $transportName) {
            $isExcluded = $heuristics->workerTransportExcludePattern !== '' && preg_match($heuristics->workerTransportExcludePattern, $transportName) === 1;
            if (!$isExcluded) {
                $candidates[] = $transportName;
            }
        }

        if ($heuristics->workerTransports === []) {
            return $candidates;
        }

        $preferred = array_intersect($heuristics->workerTransports, $candidates);

        return array_values($preferred);
    }

    /**
     * @param list<string> $candidates
     */
    private function liveTransport(array $candidates): ?string
    {
        foreach ($candidates as $candidate) {
            $isKnownTransport = $this->isKnownTransport($candidate);
            $isAlive = $isKnownTransport && $this->pageAuditWorkerMonitor->isAlive($candidate);
            if ($isAlive) {
                return $candidate;
            }
        }

        return null;
    }

    private function isKnownTransport(string $transport): bool
    {
        $transportNames = $this->pageAuditIsolationService->transportNames();

        return $transportNames === [] || in_array($transport, $transportNames, true);
    }
}
