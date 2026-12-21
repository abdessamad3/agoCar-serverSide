<?php

declare(strict_types=1);
namespace App\Tests\Service;
use App\Service\RentalCancellationFees;
use App\Service\RentalPolicyDefinition;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use Symfony\Component\HttpKernel\Exception\UnprocessableEntityHttpException;

final class RentalCancellationFeesTest extends TestCase
{
    #[DataProvider('fees')]
    public function testOnlyFrozenAgreedPolicyCalculatesAnUnpostedReviewAmount(array $policy, string $total, string $party, string $fee): void
    {
        $r = (new RentalCancellationFees())->assess(['policySnapshot' => ['effective' => $policy], 'quote' => ['estimatedTotal' => $total]], $party);
        $this->assertSame($fee, $r['calculatedFee']); $this->assertSame($fee !== '0.00', $r['financialReviewRequired']);
    }
    public static function fees(): iterable
    {
        yield [[], '600.00', 'customer', '0.00'];
        yield [['cancellationRulesEnabled' => false, 'cancellationFeeValue' => '100.00'], '600.00', 'customer', '0.00'];
        yield [['cancellationRulesEnabled' => true, 'cancellationFeeValue' => '100.00'], '600.00', 'customer', '100.00'];
        yield [['cancellationRulesEnabled' => true, 'cancellationFeeValue' => '100.00'], '600.00', 'company', '0.00'];
        yield [['cancellationRulesEnabled' => true, 'cancellationFeeType' => 'percentage', 'cancellationFeeValue' => '12.50'], '999.99', 'customer', '125.00'];
        yield [['cancellationRulesEnabled' => true, 'cancellationFeeType' => 'percentage', 'cancellationFeeValue' => '50.00'], '0.01', 'customer', '0.01'];
        yield [['cancellationRulesEnabled' => true, 'cancellationFeeType' => 'percentage', 'cancellationFeeValue' => '100.00'], '99999999.99', 'customer', '99999999.99'];
    }
    public function testVeryLargePercentagesRejectStorageOverflowWithoutFloatMath(): void
    {
        $this->expectException(UnprocessableEntityHttpException::class);
        (new RentalCancellationFees())->assess(['policySnapshot' => ['effective' => ['cancellationRulesEnabled' => true, 'cancellationFeeType' => 'percentage', 'cancellationFeeValue' => '99999999.99']], 'quote' => ['estimatedTotal' => '99999999.99']], 'customer');
    }
    public function testFeeValueDelegationUsesExactMonetaryBounds(): void
    {
        $bounds = RentalPolicyDefinition::bounds(['cancellationFeeValue' => ['min' => '10.00', 'max' => '20.00']]);
        $this->assertTrue(RentalPolicyDefinition::permitted('cancellationFeeValue', '15.00', $bounds)); $this->assertFalse(RentalPolicyDefinition::permitted('cancellationFeeValue', '20.01', $bounds));
    }
}
