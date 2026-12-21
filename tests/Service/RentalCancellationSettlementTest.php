<?php

declare(strict_types=1);
namespace App\Tests\Service;

use App\Service\RentalCancellationSettlement;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

final class RentalCancellationSettlementTest extends TestCase
{
    #[DataProvider('balances')]
    public function testExactAdvisoryBalances(string $paid, string $fee, array $amounts, string $refund, string $retained, string $difference): void
    {
        $rows = array_map(fn($v) => ['montant'=>$v,'statut'=>'payee','deleted_at'=>null], $amounts);
        $r = (new RentalCancellationSettlement())->review($paid, ['calculatedFee'=>$fee], $rows);
        self::assertSame('ready_for_financial_review', $r['reviewStatus']);
        self::assertSame($refund, $r['refundableAmount']); self::assertSame($retained, $r['retainedFromAdvance']);
        self::assertSame($difference, $r['feeDifferencePendingReview']); self::assertTrue($r['financialReviewRequired']);
    }
    public static function balances(): iterable
    {
        yield ['300.00','0.00',['300.00'],'300.00','0.00','0.00'];
        yield ['300.00','100.00',['100.00','200.00'],'200.00','100.00','0.00'];
        yield ['300.00','500.00',['300.00'],'0.00','300.00','200.00'];
        yield ['300.00','300.00',['300.00'],'0.00','300.00','0.00'];
        yield ['0.00','500.00',[],'0.00','0.00','500.00'];
        yield ['0.00','0.00',[],'0.00','0.00','0.00'];
        yield ['0.03','0.01',['0.01','0.02'],'0.02','0.01','0.00'];
        yield ['99999999.99','0.00',['99999999.99'],'99999999.99','0.00','0.00'];
    }
    #[DataProvider('unreconciled')]
    public function testUnknownHistoryDoesNotInventRefundEntitlement(string $paid, array $rows, string $issue): void
    {
        $r = (new RentalCancellationSettlement())->review($paid,['calculatedFee'=>'100.00'],$rows);
        self::assertSame('payment_reconciliation_required',$r['reviewStatus']); self::assertContains($issue,$r['reconciliationIssues']);
        foreach(['reconciledCollectedAmount','refundableAmount','retainedFromAdvance','feeDifferencePendingReview'] as $key) self::assertNull($r[$key]);
    }
    public static function unreconciled(): iterable
    {
        $row = ['montant'=>'300.00','statut'=>'payee','deleted_at'=>null];
        yield ['300.00',[], 'paid_total_does_not_match_payment_history'];
        yield ['200.00',[$row], 'paid_total_does_not_match_payment_history'];
        yield ['0.00',[array_replace($row,['statut'=>'pending'])], 'archived_or_unsettled_payment_history'];
        yield ['0.00',[array_replace($row,['deleted_at'=>'2026-01-01'])], 'archived_or_unsettled_payment_history'];
        yield ['0.00',[array_replace($row,['montant'=>'-100.00'])], 'unsupported_payment_amount'];
        yield ['0.00',[array_replace($row,['montant'=>'0.001'])], 'unsupported_payment_amount'];
        yield ['99999999.99',[array_replace($row,['montant'=>'99999999.99']),$row], 'payment_sum_exceeds_supported_limit'];
    }
}
