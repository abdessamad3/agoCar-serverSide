<?php
declare(strict_types=1);
namespace App\Tests\Api;
use App\Command\CheckStorageAlertsCommand;
use App\Entity\{Notification,Utilisateur};
use App\Service\{NativeStorageCapacityReader,PlatformStorageAlerts};
use App\Tests\Support\{WorkspaceFixtures,FakeStorageCapacityReader};
use Symfony\Component\Console\Tester\CommandTester;
use Symfony\Component\HttpKernel\Exception\{AccessDeniedHttpException,NotFoundHttpException};
final class PlatformStorageAlertsTest extends ApiTestCase
{
    use WorkspaceFixtures;
    private function scope(int $free=200): array
    {
        $c=$this->company('Storage alerts');$a=$this->agency($c,'Local');$owner=$this->makeUser('alert-owner@test.local',['ROLE_USER'],$a);$m=$this->member($c,$owner,true);$this->assign($m,$a,['manager']);$admin=$this->makeUser('storage-admin-one@test.local',['ROLE_PLATFORM_ADMIN'],$a);$other=$this->makeUser('storage-admin-two@test.local',['ROLE_PLATFORM_ADMIN'],$a);$this->em->flush();$reader=new FakeStorageCapacityReader(['device'=>'alert-test-volume','totalBytes'=>1000,'freeBytes'=>$free]);self::getContainer()->set(NativeStorageCapacityReader::class,$reader);$service=self::getContainer()->get(PlatformStorageAlerts::class);return compact('c','a','owner','admin','other','reader','service');
    }
    public function test80PercentCreatesPlatformOnlyAlertsOnceAndReadDoesNotClearCapacityWarning(): void
    {
        $s=$this->scope();$result=$s['service']->check($s['admin']);$this->assertSame(1,$result['activeAlerts']);$this->assertSame(2,$result['notificationsCreated']);$this->assertSame(2,(int)$this->db()->fetchOne('SELECT COUNT(*) FROM platform_storage_notification'));$this->assertSame(0,(int)$this->db()->fetchOne('SELECT COUNT(*) FROM notification'));$own=$s['service']->inbox($s['admin']);$this->assertSame(1,$own['total']);$this->assertSame(1,$own['unreadCount']);$this->assertSame('storage_usage_warning',$own['items'][0]['type']);$id=$own['items'][0]['id'];$s['service']->read($s['admin'],$id);$again=$s['service']->check($s['admin']);$this->assertSame(0,$again['notificationsCreated']);$this->assertSame(0,$again['notificationsReactivated']);$own=$s['service']->inbox($s['admin']);$this->assertSame(0,$own['unreadCount']);$this->assertTrue($own['items'][0]['active']);$this->assertTrue($own['items'][0]['isRead']);$this->assertSame(1,$s['service']->inbox($s['other'])['unreadCount']);$this->assertSame(0,(int)$this->db()->fetchOne('SELECT COUNT(*) FROM platform_storage_notification WHERE user_id=?',[$s['owner']->getId()]));
    }
    public function testRecoveryAndNewThresholdCrossingReactivateSameNotificationWithoutGrowingRows(): void
    {
        $s=$this->scope();$s['service']->check($s['admin']);$id=$s['service']->inbox($s['admin'])['items'][0]['id'];$s['service']->read($s['admin'],$id);$s['reader']->sample['freeBytes']=300;$s['service']->check($s['admin']);$this->assertSame(0,$s['service']->inbox($s['admin'])['total']);$resolved=$s['service']->inbox($s['admin'],['includeResolved'=>'1']);$this->assertFalse($resolved['items'][0]['active']);$s['reader']->sample['freeBytes']=100;$r=$s['service']->check($s['admin']);$this->assertSame(0,$r['notificationsCreated']);$this->assertSame(2,$r['notificationsReactivated']);$active=$s['service']->inbox($s['admin']);$this->assertSame($id,$active['items'][0]['id']);$this->assertSame(2,$active['items'][0]['episode']);$this->assertSame(1,$active['unreadCount']);$this->assertSame(2,(int)$this->db()->fetchOne('SELECT COUNT(*) FROM platform_storage_notification'));
    }
    public function testProbeFailureWarnsWithoutFalselyResolvingPreviouslyHighVolume(): void
    {
        $s=$this->scope();$s['service']->check($s['admin']);$s['reader']->sample=['device'=>'alert-test-volume','totalBytes'=>0,'freeBytes'=>0];$result=$s['service']->check($s['admin']);$this->assertFalse($result['report']['allVolumesMeasured']);$this->assertSame(2,$result['activeAlerts']);$this->assertSame(2,$result['notificationsCreated']);$items=$s['service']->inbox($s['admin'])['items'];$this->assertCount(2,$items);$this->assertContains('storage_probe_failure',array_column($items,'type'));$this->assertContains('storage_usage_warning',array_column($items,'type'));$s['reader']->sample=['device'=>'alert-test-volume','totalBytes'=>1000,'freeBytes'=>400];$s['service']->check($s['admin']);$this->assertSame(0,$s['service']->inbox($s['admin'])['total']);$this->assertSame(4,(int)$this->db()->fetchOne('SELECT COUNT(*) FROM platform_storage_notification'));
    }
    public function testOnlyRecipientCanReadAndLegacyTenantNotificationsNeverEnterStorageInbox(): void
    {
        $s=$this->scope();$s['service']->check($s['admin']);$other=$s['service']->inbox($s['other'])['items'][0]['id'];
        $n=(new Notification())->setUser($s['admin'])->setType('credit_due')->setSourceType('credit')->setSourceId(1)->setTitle('PRIVATE COMPANY CREDIT')->setMessage('SENSITIVE TENANT DETAILS');$this->em->persist($n);$this->em->flush();$inbox=$s['service']->inbox($s['admin']);$this->assertSame(1,$inbox['total']);$this->assertStringNotContainsString('SENSITIVE',json_encode($inbox));
        try{$s['service']->read($s['admin'],$other);$this->fail('Other recipient notification changed');}catch(NotFoundHttpException){$this->assertNull($this->db()->fetchOne('SELECT read_at FROM platform_storage_notification WHERE id=?',[$other]));}
    }
    public function testCompanyOwnerAndRevokedPlatformRoleCannotReadOrSyncServerAlerts(): void
    {
        $s=$this->scope();try{$s['service']->check($s['owner']);$this->fail('Tenant owner started server monitor');}catch(AccessDeniedHttpException){}$s['service']->check($s['admin']);$this->db()->update('utilisateur',['roles'=>json_encode(['ROLE_USER'])],['id'=>$s['admin']->getId()]);try{$s['service']->inbox($s['admin']);$this->fail('Revoked platform read allowed');}catch(AccessDeniedHttpException){$this->assertSame(2,(int)$this->db()->fetchOne('SELECT COUNT(*) FROM platform_storage_notification'));}
    }
    public function testNewPlatformAdministratorReceivesExistingActiveWarningWithoutResendingToOthers(): void
    {
        $s=$this->scope();$s['service']->check($s['admin']);$new=$this->makeUser('storage-admin-new@test.local',['ROLE_PLATFORM_ADMIN'],$s['a']);$this->em->flush();$r=$s['service']->check($s['admin']);$this->assertSame(1,$r['notificationsCreated']);$this->assertSame(0,$r['notificationsReactivated']);$this->assertSame(1,$s['service']->inbox($new)['total']);$this->assertSame(3,(int)$this->db()->fetchOne('SELECT COUNT(*) FROM platform_storage_notification'));
    }
    public function testLocalCheckerUsesSameDeduplicationAndReportsProbeFailureExitStatus(): void
    {
        $s=$this->scope();$command=new CommandTester(new CheckStorageAlertsCommand($s['service']));$this->assertSame(0,$command->execute([]));$this->assertSame(2,json_decode($command->getDisplay(),true)['notificationsCreated']);$this->assertSame(0,$command->execute([]));$this->assertSame(0,json_decode($command->getDisplay(),true)['notificationsCreated']);$s['reader']->sample['totalBytes']=0;$this->assertSame(1,$command->execute([]));$this->assertFalse(json_decode($command->getDisplay(),true)['report']['allVolumesMeasured']);
    }
    public function testPlatformInboxHttpBoundaryRejectsRecipientInjectionAndTenantAccess(): void
    {
        $s=$this->scope();$s['service']->check($s['admin']);$id=$s['service']->inbox($s['admin'])['items'][0]['id'];$this->authenticate($this->token($s['admin']));$this->httpClient->request('GET','/api/platform/storage-alerts');$this->assertResponseIsSuccessful();$this->assertSame(1,json_decode($this->httpClient->getResponse()->getContent(),true)['total']);$this->httpClient->request('POST','/api/platform/storage-alerts/'.$id.'/read',server:['CONTENT_TYPE'=>'application/json'],content:json_encode(['userId'=>$s['other']->getId()]));$this->assertResponseStatusCodeSame(422);$this->httpClient->request('POST','/api/platform/storage-alerts/'.$id.'/read',server:['CONTENT_TYPE'=>'application/json'],content:'{}');$this->assertResponseIsSuccessful();$this->authenticate($this->token($s['owner']));$this->httpClient->request('GET','/api/platform/storage-alerts');$this->assertResponseStatusCodeSame(403);
    }
    public function testStorageInboxBoundsAndDeliveredWarningDowngradeProtection(): void
    {
        $s=$this->scope();$s['service']->check($s['admin']);try{$s['service']->inbox($s['admin'],['limit'=>'51']);$this->fail('Unbounded inbox accepted');}catch(\Symfony\Component\HttpKernel\Exception\UnprocessableEntityHttpException){}require_once dirname(__DIR__,2).'/src/Migrations/Version20261230181519.php';$m=new \DoctrineMigrations\Version20261230181519($this->db(),new \Psr\Log\NullLogger());$this->expectException(\Doctrine\Migrations\Exception\AbortMigration::class);$m->down(new \Doctrine\DBAL\Schema\Schema());
    }

    public function testPrivateStorageInboxMigrationCannotDiscardRecipientReadState(): void
    {
        $s=$this->scope();$s['service']->check($s['admin']);require_once dirname(__DIR__,2).'/src/Migrations/Version20261230182116.php';$m=new \DoctrineMigrations\Version20261230182116($this->db(),new \Psr\Log\NullLogger());$this->expectException(\Doctrine\Migrations\Exception\AbortMigration::class);$m->down(new \Doctrine\DBAL\Schema\Schema());
    }

    public function testManualHttpStorageCheckCreatesPrivateWarningsAndRejectsCustomRecipients(): void
    {
        $s=$this->scope();$this->authenticate($this->token($s['admin']));$this->httpClient->request('POST','/api/platform/storage-alerts/check',server:['CONTENT_TYPE'=>'application/json'],content:'{}');$this->assertResponseIsSuccessful();$result=json_decode($this->httpClient->getResponse()->getContent(),true);$this->assertSame(2,$result['notificationsCreated']);$this->assertTrue($result['report']['requiresAttention']);$this->httpClient->request('POST','/api/platform/storage-alerts/check',server:['CONTENT_TYPE'=>'application/json'],content:json_encode(['userId'=>$s['owner']->getId()]));$this->assertResponseStatusCodeSame(422);$this->assertSame(2,(int)$this->db()->fetchOne('SELECT COUNT(*) FROM platform_storage_notification'));$this->assertSame(0,(int)$this->db()->fetchOne('SELECT COUNT(*) FROM notification'));
    }
    public function testMovingBackendStorageVolumeResolvesPreviousWarningAndKeepsItsHistory(): void
    {
        $s=$this->scope();$s['service']->check($s['admin']);$old=$s['service']->inbox($s['admin'])['items'][0]['id'];$s['reader']->sample=['device'=>'replacement-volume','totalBytes'=>1000,'freeBytes'=>190];$r=$s['service']->check($s['admin']);$this->assertSame(2,$r['notificationsCreated']);$active=$s['service']->inbox($s['admin']);$this->assertSame(1,$active['total']);$this->assertNotSame($old,$active['items'][0]['id']);$all=$s['service']->inbox($s['admin'],['includeResolved'=>'1']);$this->assertSame(2,$all['total']);$oldItems=array_values(array_filter($all['items'],fn(array $item):bool=>$item['id']===$old));$this->assertFalse($oldItems[0]['active']);$this->assertSame(4,(int)$this->db()->fetchOne('SELECT COUNT(*) FROM platform_storage_notification'));
    }
}
