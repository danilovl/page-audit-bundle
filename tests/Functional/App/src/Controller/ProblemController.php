<?php declare(strict_types=1);

namespace Danilovl\PageAuditBundle\Tests\App\Controller;

use RuntimeException;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Contracts\HttpClient\Exception\TransportExceptionInterface;
use Symfony\Contracts\HttpClient\HttpClientInterface;

class ProblemController extends AbstractController
{
    #[Route('/weather', name: 'weather', methods: ['GET'])]
    public function weather(HttpClientInterface $httpClient): Response
    {
        try {
            $response = $httpClient->request('GET', 'https://api.example.com/weather');
            $text = $response->getContent();
        } catch (TransportExceptionInterface) {
            $text = 'unavailable';
        }

        $html = '<html><body>Weather: ' . htmlspecialchars($text) . '</body></html>';

        return new Response($html);
    }

    #[Route('/broken', name: 'broken', methods: ['GET'])]
    public function broken(): Response
    {
        throw new RuntimeException('Broken on purpose.');
    }
}
