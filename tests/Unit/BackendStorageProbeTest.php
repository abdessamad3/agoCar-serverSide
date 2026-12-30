<?php
declare(strict_types=1);
namespace App\Tests\Unit;
use App\Service\{BackendStorageProbe,StorageCapacityThreshold};
use App\Tests\Support\FakeStorageCapacityReader;
use PHPUnit\Framework\TestCase;
use PHPUnit\Framework\Attributes\DataProvider;
final class BackendStorageProbeTest extends TestCase
{
    public function test80PercentWarningDoesNotUseRoundedPresentationValue(): void
    {
        $below=StorageCapacityThreshold::summarize(1001,201);$this->assertFalse($below['warningReached']);$this->assertTrue(StorageCapacityThreshold::summarize(1001,200)['warningReached']);$this->assertFalse(StorageCapacityThreshold::summarize(1000000,200001)['warningReached']);$this->assertSame(80.0,StorageCapacityThreshold::summarize(1000000,200001)['usagePercent']);$this->assertTrue(StorageCapacityThreshold::summarize(1000,200)['warningReached']);$this->assertSame(80,StorageCapacityThreshold::summarize(1000,200)['warningThresholdPercent']);
    }
    public function testVeryLargeCapacitiesDoNotOverflowThresholdCalculation(): void
    {
        $this->assertTrue(StorageCapacityThreshold::summarize(9223372036854775805,1844674407370955161)['warningReached']);$this->assertFalse(StorageCapacityThreshold::summarize(9223372036854775805,1844674407370955162)['warningReached']);
    }
    public function testThreePrivateCategoriesOnSameVolumeAreCountedOnceWithoutCreatingFolders(): void
    {
        $root=dirname(__DIR__,2);$missing=$root.'/var/nonexistent-storage-probe-'.bin2hex(random_bytes(5));$probe=new BackendStorageProbe(['customers'=>$missing.'/customers','expenses'=>$missing.'/expenses','banks'=>$missing.'/banks'],$root.'/public',new FakeStorageCapacityReader());$r=$probe->report();$this->assertCount(1,$r['volumes']);$this->assertCount(3,$r['volumes'][0]['categories']);$this->assertSame(1000,$r['volumes'][0]['totalBytes']);$this->assertSame(800,$r['volumes'][0]['usedBytes']);$this->assertCount(1,$r['warnings']);$this->assertTrue($r['allVolumesMeasured']);$this->assertTrue($r['requiresAttention']);$this->assertFalse($r['companyFileQuotasIncluded']);$this->assertDirectoryDoesNotExist($missing);$this->assertStringNotContainsString($root,json_encode($r));
    }
    public function testUnavailableOrPublicLocationsCannotAppearAsHealthyZeroUsage(): void
    {
        $root=dirname(__DIR__,2);$probe=new BackendStorageProbe(['public'=>$root.'/public/must-not-create','relative'=>'relative-bank-dir'],$root.'/public',new FakeStorageCapacityReader());$r=$probe->report();$this->assertFalse($r['allVolumesMeasured']);$this->assertTrue($r['requiresAttention']);$this->assertSame([],$r['volumes']);$this->assertCount(2,$r['warnings']);
    }
    #[DataProvider('invalidCapacities')]
    public function testInvalidCapacitySamplesAreNotConvertedToUsablePercentages(int $total,int $free): void{$this->expectException(\RuntimeException::class);StorageCapacityThreshold::summarize($total,$free);}
    public static function invalidCapacities(): iterable{yield [0,0];yield [100,-1];yield [100,101];}
}
