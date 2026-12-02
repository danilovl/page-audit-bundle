<?php declare(strict_types=1);

namespace Danilovl\PageAuditBundle\Tests\Unit\Enum;

use Danilovl\PageAuditBundle\Enum\PageAuditRunStatus;
use Generator;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

class PageAuditRunStatusTest extends TestCase
{
    #[DataProvider('provideStatusValuesCases')]
    public function testStatusValues(
        PageAuditRunStatus $status,
        string $transKey,
        string $tone,
        bool $isActive
    ): void {
        $actualTransKey = $status->transKey();
        $actualTone = $status->tone();
        $actualIsActive = $status->isActive();

        $this->assertSame($transKey, $actualTransKey);
        $this->assertSame($tone, $actualTone);
        $this->assertSame($isActive, $actualIsActive);
    }

    public static function provideStatusValuesCases(): Generator
    {
        yield 'queued' => [PageAuditRunStatus::QUEUED, 'page_audit.status.queued', 'run', true];
        yield 'running' => [PageAuditRunStatus::RUNNING, 'page_audit.status.running', 'run', true];
        yield 'finished' => [PageAuditRunStatus::FINISHED, 'page_audit.status.finished', 'ok', false];
        yield 'cancelled' => [PageAuditRunStatus::CANCELLED, 'page_audit.status.cancelled', 'muted', false];
        yield 'failed' => [PageAuditRunStatus::FAILED, 'page_audit.status.failed', 'bad', false];
    }
}
