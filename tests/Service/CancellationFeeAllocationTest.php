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
    public function testSourceProposalKeepsSeparateCreditBalancesAndAllowsZeroRestoration(): void
    {
        $original=[['creditUseId'=>1,'creditId'=>10,'amount'=>'60.00','creditVersion'=>3,'availableAfterRestoration'=>'60.00'],['creditUseId'=>2,'creditId'=>10,'amount'=>'40.00','creditVersion'=>4,'availableAfterRestoration'=>'100.00'],['creditUseId'=>3,'creditId'=>20,'amount'=>'100.00','creditVersion'=>2,'availableAfterRestoration'=>'100.00']];$p=(new CancellationFeeAllocation())->sources($original,[['creditUseId'=>1,'amount'=>'50.00'],['creditUseId'=>2,'amount'=>'40.00'],['creditUseId'=>3,'amount'=>'20.00']],'110.00');$this->assertSame(['10.00','0.00','80.00'],array_column($p,'restoredAmount'));$this->assertSame(['10.00','10.00','80.00'],array_column($p,'proposedAvailableCredit'));$this->assertSame([3,4,2],array_column($p,'sourceCreditVersion'));$this->assertSame([4,5,3],array_column($p,'proposedCreditVersion'));
    }
    #[DataProvider('invalidSources')]
    public function testSourceProposalRejectsForeignDuplicateOrUnbalancedUses(array $requested): void
    {
        $this->expectException(UnprocessableEntityHttpException::class);(new CancellationFeeAllocation())->sources([['creditUseId'=>1,'creditId'=>10,'amount'=>'100.00','creditVersion'=>2,'availableAfterRestoration'=>'100.00']],$requested,'20.00');
    }
    public static function invalidSources(): iterable{yield [[]];yield [[['creditUseId'=>99,'amount'=>'20.00']]];yield [[['creditUseId'=>1,'amount'=>'19.00']]];yield [[['creditUseId'=>1,'amount'=>'101.00']]];yield [[['creditUseId'=>1,'amount'=>'10.00'],['creditUseId'=>1,'amount'=>'10.00']]];yield [[['creditUseId'=>1,'amount'=>'20.00','actorUserId'=>3]]];}
    #[DataProvider('invalidAllocations')]
    public function testUnsupportedAllocationIsRejected(array $args): void{$this->expectException(UnprocessableEntityHttpException::class);(new CancellationFeeAllocation())->preview(...$args);}
    public static function invalidAllocations(): iterable{yield [['0.00','100.00','50.00','50.01']];yield [['0.00','10.00','50.00','10.01']];yield [['0.00','100.00','0.00','0.00']];yield [['1.00','0.00','1.00','0.00']];yield [['99999999.99','0.01','1.00','0.00']];}
}
