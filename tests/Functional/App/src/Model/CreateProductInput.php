<?php declare(strict_types=1);

namespace Danilovl\PageAuditBundle\Tests\App\Model;

use Symfony\Component\Validator\Constraints as Assert;

readonly class CreateProductInput
{
    public function __construct(
        #[Assert\NotBlank]
        public string $name,
        #[Assert\Positive]
        public float $price,
        #[Assert\Positive]
        public int $categoryId
    ) {}
}
