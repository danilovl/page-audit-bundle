<?php declare(strict_types=1);

$autoloadPaths = [
    dirname(__DIR__) . '/vendor/autoload.php',
    dirname(__DIR__, 3) . '/vendor/autoload.php'
];

foreach ($autoloadPaths as $autoloadPath) {
    if (is_file($autoloadPath)) {
        $loader = require $autoloadPath;
        $appSourceDirectory = __DIR__ . '/Functional/App/src/';
        $loader->addPsr4('Danilovl\\PageAuditBundle\\Tests\\App\\', $appSourceDirectory);
        $bundleSourceDirectory = dirname(__DIR__) . '/src/';
        $loader->addPsr4('Danilovl\\PageAuditBundle\\', $bundleSourceDirectory);

        return;
    }
}

throw new RuntimeException('Composer autoload.php was not found, run composer install.');
