<?php

declare(strict_types=1);
namespace App\Tests\Api;

use App\Entity\{ActivityLog, Utilisateur};
use App\Service\{BackupSettings, PlatformBackupSettings};
use App\Tests\Support\WorkspaceFixtures;
use Symfony\Component\HttpFoundation\Request;

final class PlatformBackupSettingsTest extends ApiTestCase
{
    use WorkspaceFixtures;
    private const URL = '/api/platform/backup-settings';
    private function scope(): array
    {
        $company=$this->company('Backup settings');$agency=$this->agency($company,'Local');
        $owner=$this->makeUser('backup-owner@test.local',['ROLE_USER'],$agency);$this->member($company,$owner,true);
        $admin=$this->makeUser('backup-platform@test.local',['ROLE_PLATFORM_ADMIN'],$agency);$this->em->flush();
        $this->authenticate($this->token($admin));return compact('company','agency','owner','admin');
    }
    private function put(int $version,array $settings): void
    {
        $this->httpClient->request('PUT',self::URL,server:['CONTENT_TYPE'=>'application/json'],content:json_encode(['expectedVersion'=>$version,'settings'=>$settings,'reason'=>'Reviewed backup settings']));
    }
    private function body(): array { return json_decode($this->httpClient->getResponse()->getContent(),true); }
    public function testApprovedDefaultsReadDoesNotPretendDestinationOrSchedulerIsConnected(): void
    {
        $this->scope();$this->httpClient->request('GET',self::URL);$this->assertResponseIsSuccessful();$r=$this->body();
        $this->assertSame(BackupSettings::DEFAULTS,$r['effective']);$this->assertSame(0,$r['policy']['version']);
        $this->assertTrue($r['lastSuccessfulCopyProtected']);$this->assertTrue($r['retainedSnapshotFilesProtected']);
        $this->assertTrue($r['firstFailureAlertRequired']);$this->assertFalse($r['schedulerConnected']);$this->assertFalse($r['destinationConnected']);
        $this->assertSame('settings_only',$r['executionStatus']);$this->assertTrue($r['changesDoNotDeleteExistingCopies']);
        $this->assertSame(0,(int)$this->db()->fetchOne('SELECT COUNT(*) FROM activity_log'));
        $this->assertTrue($this->httpClient->getResponse()->headers->hasCacheControlDirective('no-store'));
    }
    public function testVersionedSettingsAndAuditPersistWeeklyMonthlyAndTimezoneChanges(): void
    {
        $s=$this->scope();$settings=BackupSettings::DEFAULTS;
        $settings['frequency']='weekly';$settings['timezone']='Europe/Paris';$settings['time']='21:45';$settings['dailyRetentionDays']=45;$settings['successfulCopiesToKeep']=5;$settings['additionalRetries']=0;$settings['retryIntervalMinutes']=10;
        $this->put(0,$settings);$this->assertResponseIsSuccessful();$this->assertSame($settings,$this->body()['effective']);
        $this->assertSame(1,$this->body()['policy']['version']);$this->assertSame($s['admin']->getId(),$this->body()['policy']['actorUserId']);
        $settings['frequency']='monthly';$this->put(1,$settings);$this->assertResponseIsSuccessful();
        $this->httpClient->request('GET',self::URL);$this->assertResponseIsSuccessful();$this->assertSame($settings,$this->body()['effective']);
        $this->assertSame(2,(int)$this->db()->fetchOne("SELECT COUNT(*) FROM activity_log WHERE entity_type='BackupPolicy'"));
        $this->put(1,BackupSettings::DEFAULTS);$this->assertResponseStatusCodeSame(409);
        $this->assertSame(2,(int)$this->db()->fetchOne('SELECT version FROM backup_policy'));
    }
    public function testOwnersAndRevokedPlatformAccountsCannotReadOrChangeBackupPolicy(): void
    {
        $s=$this->scope();$token=$this->token($s['admin']);$this->authenticate($this->token($s['owner']));
        $this->httpClient->request('GET',self::URL);$this->assertResponseStatusCodeSame(403);$this->put(0,BackupSettings::DEFAULTS);$this->assertResponseStatusCodeSame(403);
        $this->authenticate($token);$this->httpClient->request('GET',self::URL);$this->assertResponseIsSuccessful();
        $this->db()->update('utilisateur',['roles'=>'["ROLE_USER"]'],['id'=>$s['admin']->getId()]);
        $this->httpClient->request('GET',self::URL);$this->assertResponseStatusCodeSame(403);$this->put(0,BackupSettings::DEFAULTS);$this->assertResponseStatusCodeSame(403);
        $this->assertSame(0,(int)$this->db()->fetchOne('SELECT version FROM backup_policy'));
    }
    public function testUnsafePartialAndMistypedInputDoesNotChangeSettings(): void
    {
        $this->scope();
        foreach ([['frequency'=>'hourly'],['time'=>'24:00'],['timezone'=>'../UTC'],['dailyRetentionDays'=>0],['successfulCopiesToKeep'=>0],['additionalRetries'=>-1],['additionalRetries'=>'3'],['retryIntervalMinutes'=>0],['target'=>'/tmp/backup']] as $change) {
            $this->put(0,array_replace(BackupSettings::DEFAULTS,$change));$this->assertResponseStatusCodeSame(422);
        }
        $this->put(0,['frequency'=>'daily']);$this->assertResponseStatusCodeSame(422);
        $this->httpClient->request('GET',self::URL.'?target=/etc');$this->assertResponseStatusCodeSame(422);
        $this->httpClient->request('PUT',self::URL,server:['CONTENT_TYPE'=>'application/json'],content:'{');$this->assertResponseStatusCodeSame(400);
        $this->assertSame(0,(int)$this->db()->fetchOne('SELECT version FROM backup_policy'));
        $this->assertSame(0,(int)$this->db()->fetchOne("SELECT COUNT(*) FROM activity_log WHERE entity_type='BackupPolicy'"));
    }
    public function testAuditFailureRollsBackSettingsAtomically(): void
    {
        $s=$this->scope();$this->httpClient->request('GET',self::URL);$this->assertResponseIsSuccessful();
        $em=self::getContainer()->get('doctrine')->getManager();$admin=$em->find(Utilisateur::class,$s['admin']->getId());
        $em->getEventManager()->addEventListener(['onFlush'],new class {public function onFlush(\Doctrine\ORM\Event\OnFlushEventArgs $event):void {foreach($event->getObjectManager()->getUnitOfWork()->getScheduledEntityInsertions() as $entity)if($entity instanceof ActivityLog&&$entity->getEntityType()==='BackupPolicy')throw new \RuntimeException('Backup audit unavailable');}});
        $settings=BackupSettings::DEFAULTS;$settings['frequency']='monthly';
        $request=Request::create('/settings','PUT',content:json_encode(['expectedVersion'=>0,'settings'=>$settings,'reason'=>'Reviewed backup settings']));
        try {self::getContainer()->get(PlatformBackupSettings::class)->update($admin,$request);$this->fail('Audit failure was ignored');}
        catch(\RuntimeException $e){$this->assertSame('Backup audit unavailable',$e->getMessage());}
        $this->assertSame(0,(int)$this->db()->fetchOne('SELECT version FROM backup_policy'));
        $this->assertSame('[]',$this->db()->fetchOne('SELECT settings FROM backup_policy'));
    }
    public function testConfiguredSettingsCannotBeDiscardedByDowngrade(): void
    {
        $this->scope();$this->put(0,BackupSettings::DEFAULTS);$this->assertResponseIsSuccessful();
        require_once dirname(__DIR__,2).'/src/Migrations/Version20261230184717.php';
        $migration=new \DoctrineMigrations\Version20261230184717($this->db(),new \Psr\Log\NullLogger());
        $this->expectException(\Doctrine\Migrations\Exception\AbortMigration::class);$migration->down(new \Doctrine\DBAL\Schema\Schema());
    }
}
