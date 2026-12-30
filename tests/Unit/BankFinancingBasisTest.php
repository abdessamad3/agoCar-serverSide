<?php
declare(strict_types=1);
namespace App\Tests\Unit;
use App\Service\BankFinancingBasis;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use Symfony\Component\HttpKernel\Exception\UnprocessableEntityHttpException;
final class BankFinancingBasisTest extends TestCase
{
    public function testFinancedAmountIsPurchaseLessDownPaymentWithoutInferringBankInterest(): void
    {
        $b=BankFinancingBasis::fromInput(['purchaseAmount'=>'150000','downPaymentAmount'=>'30000']);$this->assertSame(['purchaseAmount'=>'150000.00','downPaymentAmount'=>'30000.00','financedAmount'=>'120000.00'],$b);$this->assertSame($b,BankFinancingBasis::checked($b));
        $this->assertNull(BankFinancingBasis::fromInput(null));$this->assertSame('0.01',BankFinancingBasis::fromInput(['purchaseAmount'=>'99999999.99','downPaymentAmount'=>'99999999.98'])['financedAmount']);
    }
    #[DataProvider('invalidBasis')]
    public function testInvalidOrInventedBasisIsRejected(mixed $input): void
    {
        $this->expectException(UnprocessableEntityHttpException::class);BankFinancingBasis::fromInput($input);
    }
    public static function invalidBasis(): iterable
    {
        yield [[]];yield [['purchaseAmount'=>'100']];yield [['downPaymentAmount'=>'20']];yield [['purchaseAmount'=>'0','downPaymentAmount'=>'0']];yield [['purchaseAmount'=>'100','downPaymentAmount'=>'101']];yield [['purchaseAmount'=>'100','downPaymentAmount'=>'100']];yield [['purchaseAmount'=>'100','downPaymentAmount'=>'-1']];yield [['purchaseAmount'=>100.25,'downPaymentAmount'=>'0']];yield [['purchaseAmount'=>'100','downPaymentAmount'=>'0','financedAmount'=>'1']];yield ['invalid'];
    }
    public function testCorruptRecordedPrincipalDoesNotBecomeAValidBankBasis(): void
    {
        $this->expectException(UnprocessableEntityHttpException::class);BankFinancingBasis::checked(['purchaseAmount'=>'150000.00','downPaymentAmount'=>'30000.00','financedAmount'=>'999.00']);
    }
}
