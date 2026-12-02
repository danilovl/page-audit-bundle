<?php declare(strict_types=1);

use Danilovl\PageAuditBundle\Tests\App\Kernel;

require __DIR__ . '/bootstrap.php';

$kernel = new Kernel('dev', true);
$kernel->boot();

$doctrine = $kernel->getContainer()->get('doctrine');
if (!$doctrine instanceof Doctrine\Persistence\ManagerRegistry) {
    throw new RuntimeException('Doctrine is not available.');
}

return $doctrine->getManager();
