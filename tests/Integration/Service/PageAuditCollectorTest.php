<?php declare(strict_types=1);

namespace Danilovl\PageAuditBundle\Tests\Integration\Service;

use Danilovl\PageAuditBundle\DTO\{
    PageAuditConnectionParams,
    PageAuditException,
    PageAuditIsolationModes,
    PageAuditQuery
};
use Danilovl\PageAuditBundle\Enum\PageAuditIsolationKey;
use Danilovl\PageAuditBundle\Service\PageAuditCollector;
use Danilovl\PageAuditBundle\Tests\Integration\Support\PageAuditKernelTestCase;

class PageAuditCollectorTest extends PageAuditKernelTestCase
{
    private PageAuditCollector $collector;

    protected function setUp(): void
    {
        parent::setUp();
        $this->collector = $this->service(PageAuditCollector::class);
    }

    public function testInactiveCollectorIgnoresData(): void
    {
        $exception = $this->createException();
        $this->collector->addQuery('SELECT 1', 5.0);
        $this->collector->addFormError('Invalid');
        $this->collector->addExternalCall('GET', 'https://example.com');
        $this->collector->addSimulatedEffect('mail', 'Welcome');
        $this->collector->setException($exception);
        $this->collector->markController();

        $this->collector->start('request', microtime(true), null, null);
        $metrics = $this->collector->finish(null, null);

        $this->assertFalse($this->collector->isSandbox());
        $this->assertSame(0, $metrics->queryCount);
        $this->assertSame([], $metrics->formErrors);
        $this->assertSame([], $metrics->externalCalls);
        $this->assertSame([], $metrics->simulatedEffects);
        $this->assertNull($metrics->exception);
    }

    public function testStartActivatesCollector(): void
    {
        $sandboxParams = new PageAuditConnectionParams(['path' => '/tmp/sandbox.db']);
        $isolationData = [
            PageAuditIsolationKey::MAILER->value => PageAuditIsolationKey::MODE_REAL
        ];
        $isolation = new PageAuditIsolationModes($isolationData);

        $this->collector->start('request-id', microtime(true), $sandboxParams, self::ADMIN_EMAIL, $isolation);
        $mailerMode = $this->collector->mode(PageAuditIsolationKey::MAILER);

        $this->assertTrue($this->collector->isActive());
        $this->assertTrue($this->collector->isSandbox());
        $this->assertSame('request-id', $this->collector->getRequestId());
        $this->assertSame($sandboxParams, $this->collector->getSandboxParams());
        $this->assertSame(self::ADMIN_EMAIL, $this->collector->getUsername());
        $this->assertSame(PageAuditIsolationKey::MODE_REAL, $mailerMode);
        $this->assertFalse($this->collector->isFinished());
    }

    public function testFinishCollectsMetrics(): void
    {
        $exception = $this->createException();
        $this->collector->start('request', microtime(true), null, null);
        $this->collector->markController();
        $this->collector->addQuery('SELECT * FROM product WHERE id = 1', 2.0);
        $this->collector->addQuery('SELECT * FROM product WHERE id = 2', 4.0);
        $this->collector->addQuery('SELECT * FROM category', 1.0);
        $this->collector->addFormError('Name is required.');
        $this->collector->addExternalCall('GET', 'https://api.example.com/weather');
        $this->collector->addSimulatedEffect('mail', 'Welcome');
        $this->collector->setException($exception);

        $metrics = $this->collector->finish('product_show', 'ProductController::show');

        $expectedQueries = [
            new PageAuditQuery(sql: 'SELECT * FROM product WHERE id = ?', count: 2, totalMs: 6.0, maxMs: 4.0),
            new PageAuditQuery(sql: 'SELECT * FROM category', count: 1, totalMs: 1.0, maxMs: 1.0)
        ];
        $this->assertSame('product_show', $metrics->route);
        $this->assertSame('ProductController::show', $metrics->controller);
        $this->assertSame(3, $metrics->queryCount);
        $this->assertSame(7.0, $metrics->queryTimeMs);
        $this->assertEquals($expectedQueries, $metrics->queries);
        $this->assertSame(1, $metrics->repeatedQueryCount());
        $this->assertSame(2, $metrics->maxQueryRepeat());
        $this->assertSame(['Name is required.'], $metrics->formErrors);
        $this->assertSame(['GET https://api.example.com/weather'], $metrics->externalCalls);
        $this->assertSame(['mail: Welcome'], $metrics->simulatedEffects);
        $this->assertSame($exception, $metrics->exception);
        $this->assertGreaterThan(0, $metrics->memoryPeakBytes);
        $this->assertTrue($this->collector->isFinished());
    }

    public function testFinishClearsCollectedData(): void
    {
        $this->collector->start('request', microtime(true), null, null);
        $this->collector->addFormError('Invalid');
        $this->collector->addQuery('SELECT 1', 1.0);
        $this->collector->finish(null, null);

        $metrics = $this->collector->finish(null, null);

        $this->assertSame([], $metrics->formErrors);
        $this->assertSame([], $metrics->queries);
        $this->assertTrue($this->collector->isActive());
    }

    public function testStartResetsCounters(): void
    {
        $this->collector->start('first', microtime(true), null, null);
        $this->collector->addQuery('SELECT 1', 1.0);
        $this->collector->start('second', microtime(true), null, null);

        $metrics = $this->collector->finish(null, null);

        $this->assertSame(0, $metrics->queryCount);
        $this->assertSame(0.0, $metrics->queryTimeMs);
        $this->assertSame('second', $this->collector->getRequestId());
    }

    public function testQueriesAreLimited(): void
    {
        $this->collector->start('request', microtime(true), null, null);
        for ($index = 0; $index < 120; $index++) {
            $sql = 'SELECT * FROM table_' . str_repeat('x', $index);
            $this->collector->addQuery($sql, 1.0);
        }

        $metrics = $this->collector->finish(null, null);

        $this->assertSame(120, $metrics->queryCount);
        $this->assertCount(100, $metrics->queries);
    }

    public function testTimingsArePositive(): void
    {
        $requestStartedAt = microtime(true) - 0.5;
        $this->collector->start('request', $requestStartedAt, null, null);
        $this->collector->markController();

        $metrics = $this->collector->finish(null, null);

        $this->assertGreaterThanOrEqual(500.0, $metrics->totalMs);
        $this->assertGreaterThanOrEqual(500.0, $metrics->bootMs);
        $this->assertGreaterThanOrEqual(0.0, $metrics->controllerMs);
        $this->assertGreaterThanOrEqual(0.0, $metrics->beforeControllerMs);
    }

    public function testStopResetsState(): void
    {
        $sandboxParams = new PageAuditConnectionParams(['path' => '/tmp/sandbox.db']);
        $this->collector->start('request', microtime(true), $sandboxParams, self::ADMIN_EMAIL);
        $this->collector->finish(null, null);

        $this->collector->stop();
        $doctrineMode = $this->collector->mode(PageAuditIsolationKey::DOCTRINE_CACHE);

        $this->assertFalse($this->collector->isActive());
        $this->assertFalse($this->collector->isSandbox());
        $this->assertFalse($this->collector->isFinished());
        $this->assertNull($this->collector->getRequestId());
        $this->assertNull($this->collector->getUsername());
        $this->assertSame(PageAuditIsolationKey::DOCTRINE_CACHE->autoMode(), $doctrineMode);
    }

    private function createException(): PageAuditException
    {
        return new PageAuditException(
            class: 'RuntimeException',
            message: 'Broken',
            file: 'src/Controller.php',
            line: 10
        );
    }
}
