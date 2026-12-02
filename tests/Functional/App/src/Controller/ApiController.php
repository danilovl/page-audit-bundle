<?php declare(strict_types=1);

namespace Danilovl\PageAuditBundle\Tests\App\Controller;

use Danilovl\PageAuditBundle\Tests\App\Entity\{
    Category,
    Product
};
use Danilovl\PageAuditBundle\Tests\App\Model\CreateProductInput;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\{
    JsonResponse,
    Request
};
use Symfony\Component\HttpKernel\Attribute\MapRequestPayload;
use Symfony\Component\Routing\Attribute\Route;

#[Route('/api')]
class ApiController extends AbstractController
{
    public function __construct(private readonly EntityManagerInterface $entityManager) {}

    #[Route('/products', name: 'api_product_list', methods: ['GET'])]
    public function list(): JsonResponse
    {
        $rows = [];
        $products = $this->entityManager->getRepository(Product::class)->findAll();
        foreach ($products as $product) {
            $rows[] = [
                'id' => $product->getId(),
                'name' => $product->getName(),
                'categoryId' => $product->getCategory()?->getId()
            ];
        }

        return new JsonResponse($rows);
    }

    #[Route('/products', name: 'api_product_create', methods: ['POST'])]
    public function create(#[MapRequestPayload] CreateProductInput $input): JsonResponse
    {
        $category = $this->entityManager->find(Category::class, $input->categoryId);
        if ($category === null) {
            $errors = [
                'errors' => [
                    'categoryId' => ['Unknown category.']
                ]
            ];

            return new JsonResponse($errors, 422);
        }

        $product = new Product;
        $product->setName($input->name);
        $product->setPrice($input->price);
        $product->setCategory($category);
        $this->entityManager->persist($product);
        $this->entityManager->flush();

        return new JsonResponse(['id' => $product->getId()], 201);
    }

    #[Route('/stats', name: 'api_stats', methods: ['GET'])]
    public function stats(Request $request): JsonResponse
    {
        $metric = $request->query->getString('metric');
        if (!in_array($metric, ['sales', 'visits'], true)) {
            return new JsonResponse(['message' => 'Unknown metric.'], 400);
        }

        return new JsonResponse(['metric' => $metric, 'value' => 42]);
    }

    #[Route('/products/{id}/archive', name: 'api_product_archive', requirements: ['id' => '\d+'], methods: ['PATCH'])]
    public function archive(Request $request, Product $product): JsonResponse
    {
        $isArchived = $request->getPayload()->getBoolean('archived');
        $product->setArchived($isArchived);
        $this->entityManager->flush();

        return new JsonResponse(['archived' => $product->isArchived()]);
    }
}
