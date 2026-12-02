<?php declare(strict_types=1);

namespace Danilovl\PageAuditBundle\Tests\App\Service;

use Danilovl\PageAuditBundle\Tests\App\Entity\{
    Category,
    Product
};
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpKernel\Exception\BadRequestHttpException;

readonly class ProductImportService
{
    public function __construct(private EntityManagerInterface $entityManager) {}

    public function import(Request $request): Product
    {
        $name = $request->request->getString('title');
        $categoryId = $request->request->getInt('categoryId');
        $category = $this->entityManager->find(Category::class, $categoryId);

        if ($name === '' || $category === null) {
            throw new BadRequestHttpException('title and categoryId are required.');
        }

        $product = new Product;
        $product->setName($name);
        $product->setPrice(1.0);
        $product->setCategory($category);
        $this->entityManager->persist($product);
        $this->entityManager->flush();

        return $product;
    }
}
