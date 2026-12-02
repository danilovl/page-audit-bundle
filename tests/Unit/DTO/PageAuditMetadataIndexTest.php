<?php declare(strict_types=1);

namespace Danilovl\PageAuditBundle\Tests\Unit\DTO;

use Danilovl\PageAuditBundle\DTO\PageAuditMetadataIndex;
use Doctrine\ORM\Mapping\ClassMetadata;
use PHPUnit\Framework\TestCase;
use stdClass;

class PageAuditMetadataIndexTest extends TestCase
{
    public function testFirstMetadataWins(): void
    {
        $first = new ClassMetadata(stdClass::class);
        $second = new ClassMetadata(stdClass::class);
        $index = new PageAuditMetadataIndex;
        $index->add('product', $first);
        $index->add('product', $second);

        $this->assertSame($first, $index->find('product'));
        $this->assertSame([$first], $index->all());
    }

    public function testFindMissingIsNull(): void
    {
        $index = new PageAuditMetadataIndex;

        $this->assertNull($index->find('product'));
        $this->assertSame([], $index->all());
    }

    public function testAllReturnsList(): void
    {
        $product = new ClassMetadata(stdClass::class);
        $shop = new ClassMetadata(stdClass::class);
        $index = new PageAuditMetadataIndex;
        $index->add('product', $product);
        $index->add('shop', $shop);

        $this->assertSame([$product, $shop], $index->all());
    }
}
