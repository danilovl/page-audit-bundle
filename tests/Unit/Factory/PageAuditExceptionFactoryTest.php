<?php declare(strict_types=1);

namespace Danilovl\PageAuditBundle\Tests\Unit\Factory;

use Danilovl\PageAuditBundle\Factory\PageAuditExceptionFactory;
use LogicException;
use PHPUnit\Framework\TestCase;
use RuntimeException;
use Throwable;

class PageAuditExceptionFactoryTest extends TestCase
{
    private const string TEST_FILE = 'tests/Unit/Factory/PageAuditExceptionFactoryTest.php';

    private PageAuditExceptionFactory $factory;

    protected function setUp(): void
    {
        $projectDir = dirname(__DIR__, 3);
        $this->factory = new PageAuditExceptionFactory($projectDir);
    }

    public function testCreatesRelativeLocation(): void
    {
        $throwable = $this->createException('Broken page');

        $exception = $this->factory->create($throwable);

        $this->assertSame(RuntimeException::class, $exception->class);
        $this->assertSame('Broken page', $exception->message);
        $this->assertSame(self::TEST_FILE, $exception->file);
        $this->assertSame($throwable->getLine(), $exception->line);
        $this->assertNull($exception->previous);
    }

    public function testTraceFrameFormat(): void
    {
        $throwable = $this->createException('Broken page');

        $exception = $this->factory->create($throwable);

        $firstFrame = $exception->trace[0];
        $expectedPrefix = self::TEST_FILE . ':';
        $expectedSuffix = '  ' . self::class . '->createException()';
        $this->assertStringStartsWith($expectedPrefix, $firstFrame);
        $this->assertStringEndsWith($expectedSuffix, $firstFrame);
    }

    public function testInternalFrameWithoutFile(): void
    {
        $throwable = null;

        try {
            array_map(static fn (int $value): int => throw new LogicException('Inside callback'), [1]);
        } catch (LogicException $exception) {
            $throwable = $exception;
        }

        $this->assertInstanceOf(LogicException::class, $throwable);
        $exception = $this->factory->create($throwable);

        $this->assertStringStartsWith('[internal]:0  ', $exception->trace[0]);
    }

    public function testTraceIsLimited(): void
    {
        $throwable = $this->createDeepException(40);

        $exception = $this->factory->create($throwable);

        $this->assertCount(25, $exception->trace);
    }

    public function testMessageIsTruncated(): void
    {
        $message = str_repeat('é', 2_500);
        $throwable = $this->createException($message);

        $exception = $this->factory->create($throwable);

        $messageLength = mb_strlen($exception->message);
        $this->assertSame(2_000, $messageLength);
    }

    public function testPreviousMessage(): void
    {
        $previous = new LogicException('Root cause');
        $throwable = new RuntimeException('Wrapper', 0, $previous);

        $exception = $this->factory->create($throwable);

        $this->assertSame('LogicException: Root cause', $exception->previous);
    }

    public function testForeignPathStaysAbsolute(): void
    {
        $factory = new PageAuditExceptionFactory('/not/the/project');
        $throwable = $this->createException('Broken page');

        $exception = $factory->create($throwable);

        $this->assertSame(__FILE__, $exception->file);
    }

    private function createException(string $message): Throwable
    {
        return new RuntimeException($message);
    }

    private function createDeepException(int $depth): Throwable
    {
        if ($depth === 0) {
            return new RuntimeException('Deep');
        }

        $nextDepth = $depth - 1;

        return $this->createDeepException($nextDepth);
    }
}
