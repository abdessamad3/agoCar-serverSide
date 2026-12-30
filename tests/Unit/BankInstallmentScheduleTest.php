<?php
declare(strict_types=1);
namespace App\Tests\Unit;
use App\Service\BankInstallmentSchedule;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

final class BankInstallmentScheduleTest extends TestCase
{
    #[DataProvider('periods')]
    public function testExplicitBankPeriodsKeepOriginalDayWithoutMonthEndDrift(string $first,array $frequency,array $dates): void
    {
        $r=(new BankInstallmentSchedule())->preview(['installmentCount'=>count($dates),'regularAmount'=>'2500.00','firstDueDate'=>$first,'frequency'=>$frequency]);
        $this->assertSame($dates,array_column($r['installments'],'dueDate'));$this->assertSame('2500.00',$r['installments'][array_key_last($dates)]['amount']);$this->assertFalse($r['paymentRecorded']);
    }
    public static function periods(): iterable
    {
        yield ['2028-01-31',['unit'=>'months','interval'=>1],['2028-01-31','2028-02-29','2028-03-31']];
        yield ['2027-01-31',['unit'=>'months','interval'=>3],['2027-01-31','2027-04-30','2027-07-31']];
        yield ['2027-01-31',['unit'=>'weeks','interval'=>2],['2027-01-31','2027-02-14','2027-02-28']];
        yield ['2027-01-25',['unit'=>'days','interval'=>10],['2027-01-25','2027-02-04']];
    }
}
