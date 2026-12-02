<?php declare(strict_types=1);

use Danilovl\PageAuditBundle\Tests\App\Kernel;

require __DIR__ . '/bootstrap.php';

$kernel = new Kernel(getenv('APP_ENV') ?: 'dev', true);
$kernel->boot();
$container = $kernel->getContainer();
$doctrine = $container->get('doctrine');
if (!$doctrine instanceof Doctrine\Persistence\ManagerRegistry) {
    throw new RuntimeException('Doctrine is not available.');
}

$connection = $doctrine->getConnection();
if (!$connection instanceof Doctrine\DBAL\Connection) {
    throw new RuntimeException('The DBAL connection is not available.');
}

$hasherFactory = new Symfony\Component\PasswordHasher\Hasher\PasswordHasherFactory([
    'common' => ['algorithm' => 'auto']
]);
$hasher = $hasherFactory->getPasswordHasher('common');
$passwordHash = $hasher->hash('secret');
$connection->insert('app_user', [
    'email' => 'admin@example.com',
    'password' => $passwordHash,
    'roles' => '["ROLE_ADMIN"]'
]);
$connection->insert('app_user', [
    'email' => 'other@example.com',
    'password' => $passwordHash,
    'roles' => '[]'
]);
foreach (['Food', 'Drinks'] as $name) {
    $connection->insert('category', ['name' => $name]);
}

$connection->insert('product', [
    'name' => 'Apple',
    'price' => 1.5,
    'archived' => 0,
    'category_id' => 1,
    'owner_id' => 1
]);
$connection->insert('product', [
    'name' => 'Water',
    'price' => 0.8,
    'archived' => 0,
    'category_id' => 2,
    'owner_id' => 2
]);
echo "seeded\n";
