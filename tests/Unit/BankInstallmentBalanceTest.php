<?php
declare(strict_types=1);
namespace App\Tests\Unit;
use App\Service\BankInstallmentBalance;
use PHPUnit\Framework\TestCase;
final class BankInstallmentBalanceTest extends TestCase
{
    public function testOnlyPaymentsAfterBankCheckpointRemainToSubtractAcrossSparseSequences(): void
    {
        $events=[['sequence'=>1,'paidCents'=>100000],['sequence'=>4,'paidCents'=>150000],['sequence'=>8,'paidCents'=>170000]];
        $this->assertSame(170000,BankInstallmentBalance::after($events,0));$this->assertSame(70000,BankInstallmentBalance::after($events,1));$this->assertSame(70000,BankInstallmentBalance::after($events,3));$this->assertSame(20000,BankInstallmentBalance::after($events,4));$this->assertSame(20000,BankInstallmentBalance::after($events,7));$this->assertSame(0,BankInstallmentBalance::after($events,8));$this->assertSame(0,BankInstallmentBalance::after($events,20));$this->assertSame(0,BankInstallmentBalance::after([],0));
    }
}
