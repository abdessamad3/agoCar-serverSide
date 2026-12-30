<?php
declare(strict_types=1);
namespace App\Tests\Unit;
use App\Command\StorageUsageCommand;
use App\Service\BackendStorageProbe;
use App\Tests\Support\FakeStorageCapacityReader;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Console\Tester\CommandTester;
final class StorageUsageCommandTest extends TestCase
{
    public function testOperatorCommandOutputsReadOnlyCapacityWarningAsJson(): void
    {
        $root=dirname(__DIR__,2);$probe=new BackendStorageProbe(['bank'=>$root.'/var/test-bank-documents'],$root.'/public',new FakeStorageCapacityReader());$test=new CommandTester(new StorageUsageCommand($probe));$this->assertSame(0,$test->execute([]));$r=json_decode($test->getDisplay(),true,512,JSON_THROW_ON_ERROR);$this->assertTrue($r['readOnly']);$this->assertTrue($r['volumes'][0]['warningReached']);
    }
    public function testProbeFailureIsReportedInsteadOfClaimingSuccessfulCapacityCheck(): void
    {
        $root=dirname(__DIR__,2);$probe=new BackendStorageProbe(['bank'=>'relative-directory'],$root.'/public',new FakeStorageCapacityReader());$test=new CommandTester(new StorageUsageCommand($probe));$this->assertSame(1,$test->execute([]));$this->assertFalse(json_decode($test->getDisplay(),true)['allVolumesMeasured']);
    }
}
