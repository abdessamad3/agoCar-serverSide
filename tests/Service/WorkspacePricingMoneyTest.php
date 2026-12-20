<?php

declare(strict_types=1);
namespace App\Tests\Service;
use App\Service\WorkspacePricingMoney as Money;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
final class WorkspacePricingMoneyTest extends TestCase
{
    #[DataProvider('prices')]
    public function testExactAdjustment(string $base, string $adjustment, string $type, string $expected): void
    {
        $this->assertSame($expected, Money::format(Money::adjusted(Money::cents($base, false), Money::cents($adjustment), $type)));
    }
    public static function prices(): iterable
    {
        yield ['19.99', '10.00', 'percentage', '21.99']; yield ['19.99', '-10.00', 'percentage', '17.99'];
        yield ['0.05', '10.00', 'percentage', '0.06']; yield ['0.05', '-10.00', 'percentage', '0.05'];
        yield ['250.00', '-300.00', 'fixed', '0.00']; yield ['250.00', '20.01', 'fixed', '270.01'];
        yield ['99999999.99', '-99999999.99', 'percentage', '0.00'];
    }
    public function testLargePercentageIsRejectedWithoutOverflow(): void
    {
        $this->expectException(\Symfony\Component\HttpKernel\Exception\UnprocessableEntityHttpException::class);
        Money::adjusted(Money::cents('99999999.99'), Money::cents('99999999.99'), 'percentage');
    }
}
