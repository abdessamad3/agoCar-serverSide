<?php
declare(strict_types=1);
namespace App\Tests\Unit;
use App\Service\JsonSnapshotEquality;
use PHPUnit\Framework\TestCase;

final class JsonSnapshotEqualityTest extends TestCase
{
    public function testEquivalentStoredObjectsMatchRegardlessOfNestedFieldOrder(): void
    {
        $a=['amount'=>'20.00','consent'=>['approved'=>true,'reason'=>'Called customer'],'sources'=>[['creditId'=>1,'amount'=>'20.00']]];
        $b=['sources'=>[['amount'=>'20.00','creditId'=>1]],'consent'=>['reason'=>'Called customer','approved'=>true],'amount'=>'20.00'];
        $this->assertTrue(JsonSnapshotEquality::same($a,$b));
    }
    public function testChangedConsentOrMoneyTypeIsNotAnIdenticalRequest(): void
    {
        $this->assertFalse(JsonSnapshotEquality::same(['approved'=>true],['approved'=>1]));
        $this->assertFalse(JsonSnapshotEquality::same(['amount'=>'20.00'],['amount'=>20]));
        $this->assertFalse(JsonSnapshotEquality::same(['reason'=>null],[]));
    }
    public function testBankRowsAndAllocationSourcesKeepTheirOrder(): void
    {
        $a=['rows'=>[['dueDate'=>'2027-01-31','amount'=>'2500.00'],['dueDate'=>'2027-02-28','amount'=>'2300.00']]];
        $this->assertFalse(JsonSnapshotEquality::same($a,['rows'=>array_reverse($a['rows'])]));
    }
}
