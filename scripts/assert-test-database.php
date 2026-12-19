<?php

declare(strict_types=1);

use App\Kernel;
use App\Tests\Support\TestDatabaseGuard;
use Doctrine\DBAL\Connection;

require dirname(__DIR__).'/tests/bootstrap.php';

$kernel = new Kernel($_SERVER['APP_ENV'], (bool) $_SERVER['APP_DEBUG']);
$kernel->boot();
try {
    TestDatabaseGuard::assertSafe($kernel->getContainer()->get('doctrine')->getConnection(), $kernel->getEnvironment());
    echo "Dedicated test database verified.\n";
} finally {
    $kernel->shutdown();
}
