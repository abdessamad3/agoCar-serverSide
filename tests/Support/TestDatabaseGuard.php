<?php

declare(strict_types=1);

namespace App\Tests\Support;

use Doctrine\DBAL\Connection;

/** Protects every fixture reset before any destructive statement is executed. */
final class TestDatabaseGuard
{
    public static function assertSafe(Connection $connection, string $environment): void
    {
        $expected = $_SERVER['TEST_DATABASE_NAME'] ?? $_ENV['TEST_DATABASE_NAME'] ?? getenv('TEST_DATABASE_NAME');
        self::assertConfiguration($environment, $connection->getDatabase(), is_string($expected) ? $expected : '');
    }

    public static function assertConfiguration(string $environment, ?string $database, string $expected): void
    {
        if ($environment !== 'test'
            || $expected === ''
            || !preg_match('/\A[a-zA-Z0-9_]+_test[0-9]*\z/', $expected)
            || $database !== $expected
        ) {
            throw new \RuntimeException(
                'Refusing database reset: APP_ENV must be test and TEST_DATABASE_NAME must explicitly '
                .'match the connected database, ending in _test (optionally followed by a worker number).'
            );
        }
    }
}
