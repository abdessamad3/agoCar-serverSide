<?php
declare(strict_types=1);
namespace App\Tests\Unit;
use App\Service\BankInstallmentSchedule;
use PHPUnit\Framework\TestCase;
use PHPUnit\Framework\Attributes\DataProvider;
use Symfony\Component\HttpKernel\Exception\UnprocessableEntityHttpException;
final class BankConfirmedZeroScheduleTest extends TestCase
{
    public function testExplicitZeroBankTableDoesNotInventInstallmentsOrPayments(): void
    {
        $r=(new BankInstallmentSchedule())->preview(['bankConfirmedZero'=>true]);$this->assertSame('bank_confirmed_zero',$r['inputMode']);$this->assertSame(0,$r['installmentCount']);$this->assertSame([],$r['installments']);$this->assertSame('0.00',$r['totalScheduledAmount']);$this->assertFalse($r['paymentRecorded']);$this->assertTrue($r['advisoryOnly']);
    }
    #[DataProvider('badZeroTables')]
    public function testZeroBankTableCannotMixOrdinaryRowsOrImplicitConfirmation(array $d): void{$this->expectException(UnprocessableEntityHttpException::class);(new BankInstallmentSchedule())->preview($d);}
    public static function badZeroTables(): iterable{yield [['bankConfirmedZero'=>false]];yield [['bankConfirmedZero'=>'true']];yield [['bankConfirmedZero'=>true,'rows'=>[]]];}
}
