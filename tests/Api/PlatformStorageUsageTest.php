<?php
declare(strict_types=1);
namespace App\Tests\Api;
use App\Service\NativeStorageCapacityReader;
use App\Tests\Support\{WorkspaceFixtures,FakeStorageCapacityReader};
final class PlatformStorageUsageTest extends ApiTestCase
{
    use WorkspaceFixtures;
    private function scope(): array
    {
        $c=$this->company('Capacity');$a=$this->agency($c,'Local');$owner=$this->makeUser('capacity-owner@test.local',['ROLE_USER'],$a);$member=$this->member($c,$owner,true);$this->assign($member,$a,['manager']);$admin=$this->makeUser('capacity-platform@test.local',['ROLE_PLATFORM_ADMIN'],$a);$this->em->flush();return compact('c','a','owner','admin');
    }
    public function testOnlyPlatformCanReadActualVolumeWarningsWithoutTenantFilesOrWrites(): void
    {
        $s=$this->scope();$this->authenticate($this->token($s['admin']));self::getContainer()->set(NativeStorageCapacityReader::class,new FakeStorageCapacityReader(['device'=>'only-test-volume','totalBytes'=>1000,'freeBytes'=>180]));$before=$this->db()->fetchOne('SELECT COUNT(*) FROM activity_log');$this->httpClient->request('GET','/api/platform/storage-usage');$this->assertResponseIsSuccessful();$r=json_decode($this->httpClient->getResponse()->getContent(),true);$this->assertSame('filesystem_capacity',$r['measurement']);$this->assertEquals(82.0,$r['volumes'][0]['usagePercent']);$this->assertTrue($r['requiresAttention']);$this->assertCount(1,$r['volumes']);$this->assertSame(80,$r['warnings'][0]['thresholdPercent']);$this->assertStringNotContainsString(dirname(__DIR__,2),$this->httpClient->getResponse()->getContent());$this->assertTrue($this->httpClient->getResponse()->headers->hasCacheControlDirective('no-store'));$this->assertSame($before,$this->db()->fetchOne('SELECT COUNT(*) FROM activity_log'));$this->authenticate($this->token($s['owner']));$this->httpClient->request('GET','/api/platform/storage-usage');$this->assertResponseStatusCodeSame(403);
    }
    public function testFreshRevokedPlatformRoleAndArbitraryPathRequestsAreRejected(): void
    {
        $s=$this->scope();$this->authenticate($this->token($s['admin']));$this->httpClient->request('GET','/api/platform/storage-usage?path=/etc');$this->assertResponseStatusCodeSame(422);$this->db()->update('utilisateur',['roles'=>json_encode(['ROLE_USER'])],['id'=>$s['admin']->getId()]);$this->httpClient->request('GET','/api/platform/storage-usage');$this->assertResponseStatusCodeSame(403);
    }
}
