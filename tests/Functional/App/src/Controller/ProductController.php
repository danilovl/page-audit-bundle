<?php declare(strict_types=1);

namespace Danilovl\PageAuditBundle\Tests\App\Controller;

use Danilovl\PageAuditBundle\Tests\App\Entity\Product;
use Danilovl\PageAuditBundle\Tests\App\Form\ProductType;
use Danilovl\PageAuditBundle\Tests\App\Service\ProductImportService;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\{
    Request,
    Response
};
use Symfony\Component\Routing\Attribute\Route;

#[Route('/products')]
class ProductController extends AbstractController
{
    public function __construct(
        private readonly EntityManagerInterface $entityManager,
        private readonly ProductImportService $productImportService
    ) {}

    #[Route('/', name: 'product_list', methods: ['GET'])]
    public function list(): Response
    {
        $products = $this->entityManager->getRepository(Product::class)->findAll();

        return $this->render('product/list.html.twig', ['products' => $products]);
    }

    #[Route('/new', name: 'product_new', methods: ['GET', 'POST'])]
    public function new(Request $request): Response
    {
        $product = new Product;
        $form = $this->createForm(ProductType::class, $product);
        $form->handleRequest($request);

        if ($form->isSubmitted() && $form->isValid()) {
            $this->entityManager->persist($product);
            $this->entityManager->flush();

            return $this->redirectToRoute('product_show', ['id' => $product->getId()]);
        }

        return $this->render('product/form.html.twig', ['form' => $form]);
    }

    #[Route('/{id}', name: 'product_show', requirements: ['id' => '\d+'], methods: ['GET'])]
    public function show(Product $product): Response
    {
        return $this->render('product/show.html.twig', ['product' => $product]);
    }

    #[Route('/{id}/edit', name: 'product_edit', requirements: ['id' => '\d+'], methods: ['GET', 'POST'])]
    public function edit(Request $request, Product $product): Response
    {
        $form = $this->createForm(ProductType::class, $product);
        $form->handleRequest($request);

        if ($form->isSubmitted() && $form->isValid()) {
            $this->entityManager->flush();

            return $this->redirectToRoute('product_show', ['id' => $product->getId()]);
        }

        return $this->render('product/form.html.twig', ['form' => $form]);
    }

    #[Route('/{id}/delete', name: 'product_delete', requirements: ['id' => '\d+'], methods: ['POST'])]
    public function delete(Request $request, Product $product): Response
    {
        $token = $request->request->getString('_token');
        $tokenId = 'delete' . $product->getId();
        $isTokenValid = $this->isCsrfTokenValid($tokenId, $token);
        if (!$isTokenValid) {
            return new Response('Invalid token.', Response::HTTP_FORBIDDEN);
        }

        $this->entityManager->remove($product);
        $this->entityManager->flush();

        return $this->redirectToRoute('product_list');
    }

    #[Route('/import', name: 'product_import', methods: ['POST'])]
    public function import(Request $request): Response
    {
        $product = $this->productImportService->import($request);

        return $this->redirectToRoute('product_show', ['id' => $product->getId()]);
    }
}
