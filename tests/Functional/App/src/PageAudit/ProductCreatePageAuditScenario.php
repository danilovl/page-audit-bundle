<?php declare(strict_types=1);

namespace Danilovl\PageAuditBundle\Tests\App\PageAudit;

use Danilovl\PageAuditBundle\Scenario\{
    PageAuditScenarioContext,
    PageAuditScenarioInterface,
    PageAuditScenarioRequest
};
use Danilovl\PageAuditBundle\Tests\App\Entity\Category;
use Doctrine\ORM\EntityManagerInterface;

readonly class ProductCreatePageAuditScenario implements PageAuditScenarioInterface
{
    public const string NAME = 'Scenario product';

    public function __construct(private EntityManagerInterface $entityManager) {}

    public function getRoute(): string
    {
        return 'api_product_create';
    }

    public function create(PageAuditScenarioContext $context): ?PageAuditScenarioRequest
    {
        $category = $this->entityManager->getRepository(Category::class)->findOneBy([], ['id' => 'DESC']);
        $categoryId = $category?->getId();
        if ($categoryId === null) {
            return null;
        }

        $json = [
            'name' => self::NAME,
            'price' => 2.5,
            'categoryId' => $categoryId
        ];

        return new PageAuditScenarioRequest(json: $json);
    }
}
