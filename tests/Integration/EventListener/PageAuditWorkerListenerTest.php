<?php declare(strict_types=1);

namespace Danilovl\PageAuditBundle\Tests\Integration\EventListener;

use Danilovl\PageAuditBundle\EventListener\PageAuditWorkerListener;
use Danilovl\PageAuditBundle\Service\PageAuditWorkerMonitor;
use Danilovl\PageAuditBundle\Tests\Integration\HttpSupport\RecordingMessageBus;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Cache\Adapter\ArrayAdapter;
use Symfony\Component\Messenger\Event\{
    WorkerRunningEvent,
    WorkerStartedEvent
};
use Symfony\Component\Messenger\Transport\Receiver\ReceiverInterface;
use Symfony\Component\Messenger\Worker;

class PageAuditWorkerListenerTest extends TestCase
{
    private PageAuditWorkerMonitor $monitor;

    private PageAuditWorkerListener $listener;

    private Worker $worker;

    protected function setUp(): void
    {
        $cachePool = new ArrayAdapter;
        $this->monitor = new PageAuditWorkerMonitor($cachePool);
        $this->listener = new PageAuditWorkerListener($this->monitor);
        $receivers = [
            'async' => $this->createStub(ReceiverInterface::class),
            'mail' => $this->createStub(ReceiverInterface::class)
        ];
        $this->worker = new Worker($receivers, new RecordingMessageBus);
    }

    public function testStartedWorkerWritesHeartbeat(): void
    {
        $event = new WorkerStartedEvent($this->worker);

        $this->listener->onStarted($event);

        $this->assertTrue($this->monitor->isAlive('async'));
        $this->assertTrue($this->monitor->isAlive('mail'));
        $this->assertFalse($this->monitor->isAlive('failed'));
        $lastSeen = $this->monitor->lastSeen('async');
        $this->assertNotNull($lastSeen);
        $this->assertEqualsWithDelta(time(), $lastSeen, 2);
    }

    public function testRunningWorkerWritesHeartbeat(): void
    {
        $event = new WorkerRunningEvent($this->worker, true);

        $this->listener->onRunning($event);

        $this->assertTrue($this->monitor->isAlive('async'));
    }

    public function testWithoutEventsNoHeartbeat(): void
    {
        $lastSeen = $this->monitor->lastSeen('async');

        $this->assertNull($lastSeen);
        $this->assertFalse($this->monitor->isAlive('async'));
    }
}
