<?php declare(strict_types=1);

namespace Danilovl\PageAuditBundle\Tests\Unit\DTO;

use Danilovl\PageAuditBundle\DTO\PageAuditException;
use Generator;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

class PageAuditExceptionTest extends TestCase
{
    public function testShortClassAndLocation(): void
    {
        $exception = $this->createException('src/Controller/ProductController.php', []);

        $this->assertSame('NotFoundHttpException', $exception->getShortClass());
        $this->assertSame('src/Controller/ProductController.php:42', $exception->getLocation());
    }

    public function testShortClassWithoutNamespace(): void
    {
        $exception = new PageAuditException(
            class: 'RuntimeException',
            message: 'Failed',
            file: 'src/a.php',
            line: 1
        );

        $this->assertSame('RuntimeException', $exception->getShortClass());
    }

    /**
     * @param list<string> $trace
     */
    #[DataProvider('provideApplicationFrameCases')]
    public function testApplicationFrame(
        string $file,
        array $trace,
        ?string $expected
    ): void {
        $exception = $this->createException($file, $trace);

        $this->assertSame($expected, $exception->getApplicationFrame());
    }

    public static function provideApplicationFrameCases(): Generator
    {
        yield 'application file' => [
            'src/Controller/ProductController.php',
            ['src/Service/ProductService.php:10'],
            null
        ];
        yield 'first application frame' => [
            'vendor/symfony/http-kernel/HttpKernel.php',
            [
                'vendor/symfony/http-kernel/Kernel.php:12',
                '[internal]:0',
                '/usr/share/php/Foo.php:1',
                'src/Controller/ProductController.php:42',
                'src/Kernel.php:5'
            ],
            'src/Controller/ProductController.php:42'
        ];
        yield 'only vendor frames' => [
            'vendor/doctrine/orm/EntityManager.php',
            ['vendor/symfony/http-kernel/Kernel.php:12'],
            null
        ];
    }

    /**
     * @param list<string> $trace
     */
    private function createException(string $file, array $trace): PageAuditException
    {
        return new PageAuditException(
            class: 'Symfony\Component\HttpKernel\Exception\NotFoundHttpException',
            message: 'Not found',
            file: $file,
            line: 42,
            trace: $trace
        );
    }
}
