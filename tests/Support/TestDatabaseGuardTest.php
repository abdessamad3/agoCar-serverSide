<?php

declare(strict_types=1);

namespace App\Tests\Support;

use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

final class TestDatabaseGuardTest extends TestCase
{
    #[DataProvider('unsafeConfigurations')]
    public function testRefusesUnsafeReset(string $environment, ?string $actual, string $expected): void
    {
        $this->expectException(\RuntimeException::class);
        TestDatabaseGuard::assertConfiguration($environment, $actual, $expected);
    }

    public static function unsafeConfigurations(): iterable
    {
        yield 'production environment' => ['prod', 'agocar_test', 'agocar_test'];
        yield 'development environment' => ['dev', 'agocar_test', 'agocar_test'];
        yield 'no explicit opt-in' => ['test', 'agocar_test', ''];
        yield 'wrong database' => ['test', 'agocar_dev', 'agocar_test'];
        yield 'double suffix is a different database' => ['test', 'agocar_test_test', 'agocar_test'];
        yield 'production opted in' => ['test', 'agocar_prod', 'agocar_prod'];
        yield 'test only in middle of name' => ['test', 'agocar_test_live', 'agocar_test_live'];
        yield 'no database selected' => ['test', null, 'agocar_test'];
        yield 'case must match exactly' => ['test', 'AGOCAR_test', 'agocar_test'];
    }

    public function testAcceptsExplicitDedicatedTestDatabase(): void
    {
        TestDatabaseGuard::assertConfiguration('test', 'agocar_test', 'agocar_test');
        $this->addToAssertionCount(1);
    }

    public function testAcceptsExplicitWorkerDatabase(): void
    {
        TestDatabaseGuard::assertConfiguration('test', 'agocar_test2', 'agocar_test2');
        $this->addToAssertionCount(1);
    }
}
