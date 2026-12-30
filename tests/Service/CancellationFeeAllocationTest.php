<?php
declare(strict_types=1);
namespace App\Tests\Service;
use App\Service\CancellationFeeAllocation;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use Symfony\Component\HttpKernel\Exception\UnprocessableEntityHttpException;
final class CancellationFeeAllocationTest extends TestCase
{
    #[DataProvider('allocations')]
    public function testExplicitAllocationPreservesEverySource(string $cash,string $credit,string $fee,string $retained,array $expected): void
    {
        $r=(new CancellationFeeAllocation())->preview($cash,$credit,$fee,$retained);$this->assertSame($expected,[$r['retainedFromAdvance'],$r['retainedFromCredit'],$r['creditRestorationAmount'],$r['amountToRefund'],$r['feeDifferencePendingReview']]);$this->assertSame('MAD',$r['currency']);
    }
    public static function allocations(): iterable
    {
        yield ['200.00','100.00','50.00','20.00',['30.00','20.00','80.00','170.00','0.00']];
        yield ['200.00','100.00','300.00','20.00',['200.00','20.00','80.00','0.00','80.00']];
        yield ['0.00','100.00','50.00','50.00',['0.00','50.00','50.00','0.00','0.00']];
        yield ['0.00','100.00','50.00','0.00',['0.00','0.00','100.00','0.00','50.00']];
        yield ['0.02','0.03','0.04','0.01',['0.02','0.01','0.02','0.00','0.01']];
    }
    #[DataProvider('invalidAllocations')]
    public function testUnsupportedAllocationIsRejected(array $args): void{$this->expectException(UnprocessableEntityHttpException::class);(new CancellationFeeAllocation())->preview(...$args);}
    public static function invalidAllocations(): iterable{yield [['0.00','100.00','50.00','50.01']];yield [['0.00','10.00','50.00','10.01']];yield [['0.00','100.00','0.00','0.00']];yield [['1.00','0.00','1.00','0.00']];yield [['99999999.99','0.01','1.00','0.00']];}
}
