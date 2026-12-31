<?php
declare(strict_types=1);
namespace App\Tests\Api;
use App\Entity\{ActivityLog,Utilisateur};
use App\Service\WorkspacePasswordChange;
use App\Tests\Support\WorkspaceFixtures;
use PHPUnit\Framework\Attributes\DataProvider;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\PasswordHasher\Hasher\UserPasswordHasherInterface;

final class WorkspacePasswordChangeTest extends ApiTestCase
{
    use WorkspaceFixtures;
    private function scope(array $roles=['ROLE_USER']): array
    {
        $company=$this->company('Password company');$agency=$this->agency($company,'Local');$foreign=$this->agency($this->company('Other company'),'Other');$user=$this->makeUser('password-scope@test.local',$roles,$foreign);$member=$this->member($company,$user);$this->assign($member,$agency,['employee']);$other=$this->makeUser('password-other@test.local',['ROLE_ADMIN'],$foreign);$user->setMustChangePassword(true);$this->em->flush();$this->authenticate($this->token($user));return compact('company','agency','foreign','user','other');
    }
    private function post(array $data): void{$this->httpClient->request('POST','/api/password/change',server:['CONTENT_TYPE'=>'application/json'],content:json_encode($data));}
    private function fresh(int $id): Utilisateur{$registry=self::getContainer()->get('doctrine');if(!$registry->getManager()->isOpen())$registry->resetManager();$em=$registry->getManager();$em->clear();return $em->find(Utilisateur::class,$id);}
    public function testBaseRoleCanCompleteForcedOwnPasswordChangeWithoutSelectingTenant(): void
    {
        $s=$this->scope();$otherHash=$this->db()->fetchOne('SELECT password FROM utilisateur WHERE id=?',[$s['other']->getId()]);$this->post(['currentPassword'=>'test-password','newPassword'=>'DifferentPass8!']);$this->assertResponseIsSuccessful();$user=$this->fresh($s['user']->getId());$hasher=self::getContainer()->get(UserPasswordHasherInterface::class);$this->assertTrue($hasher->isPasswordValid($user,'DifferentPass8!'));$this->assertFalse($user->isMustChangePassword());$this->assertNotNull($user->getLastPasswordChangeAt());$this->assertSame(0,$user->getFailedPasswordAttempts());$this->assertSame($otherHash,$this->db()->fetchOne('SELECT password FROM utilisateur WHERE id=?',[$s['other']->getId()]));$this->assertTrue($this->httpClient->getResponse()->headers->hasCacheControlDirective('no-store'));
        $log=$this->db()->fetchAssociative("SELECT user_id,bureau_id,new_data FROM activity_log WHERE entity_type='UserPasswordChange'");$this->assertSame($user->getId(),(int)$log['user_id']);$this->assertNull($log['bureau_id']);$this->assertStringNotContainsString('DifferentPass8!',$log['new_data']);$this->assertStringNotContainsString('test-password',$log['new_data']);$this->assertStringNotContainsString($user->getPassword(),$log['new_data']);$this->assertTrue(json_decode($log['new_data'],true)['forcedChangeCleared']);
    }
    public function testWrongCurrentPasswordKeepsCredentialAndForcedFlagButCommitsAttemptCount(): void
    {
        $s=$this->scope();$hash=$s['user']->getPassword();$this->post(['currentPassword'=>'incorrect-password','newPassword'=>'DifferentPass8!']);$this->assertResponseStatusCodeSame(400);$user=$this->fresh($s['user']->getId());$this->assertSame($hash,$user->getPassword());$this->assertTrue($user->isMustChangePassword());$this->assertSame(1,$user->getFailedPasswordAttempts());$this->assertSame(0,(int)$this->db()->fetchOne("SELECT COUNT(*) FROM activity_log WHERE entity_type='UserPasswordChange'"));
    }
    public static function invalidInputs(): iterable
    {
        yield [['currentPassword'=>['invalid'],'newPassword'=>'DifferentPass8!'],400];yield [['currentPassword'=>'test-password','newPassword'=>'short'],400];yield [['currentPassword'=>'test-password','newPassword'=>'lowercase8!'],400];yield [['currentPassword'=>'test-password','newPassword'=>str_repeat('A',72).'1!'],400];yield [['currentPassword'=>'test-password','newPassword'=>"NewPass8!\0extra"],400];yield [['currentPassword'=>'test-password','newPassword'=>'DifferentPass8!','id'=>2],422];yield [['currentPassword'=>'test-password','newPassword'=>'DifferentPass8!','roles'=>['ROLE_ADMIN']],422];
    }
    #[DataProvider('invalidInputs')]
    public function testStrictPasswordInputCannotTargetOtherFieldsOrPersistPartialChange(array $data,int $status): void
    {
        $s=$this->scope();$hash=$s['user']->getPassword();$this->post($data);$this->assertResponseStatusCodeSame($status);$user=$this->fresh($s['user']->getId());$this->assertSame($hash,$user->getPassword());$this->assertTrue($user->isMustChangePassword());$this->assertSame(0,(int)$this->db()->fetchOne("SELECT COUNT(*) FROM activity_log WHERE entity_type='UserPasswordChange'"));
    }
    public function testReusingTheSamePasswordCannotClearForcedChange(): void
    {
        $s=$this->scope();$hasher=self::getContainer()->get(UserPasswordHasherInterface::class);$s['user']->setPassword($hasher->hashPassword($s['user'],'TemporaryPass8!'));$this->em->flush();$this->post(['currentPassword'=>'TemporaryPass8!','newPassword'=>'TemporaryPass8!']);$this->assertResponseStatusCodeSame(400);$this->assertTrue($this->fresh($s['user']->getId())->isMustChangePassword());
    }
    public function testCompanyHeadersCannotSelectAnotherPasswordTargetAndAdminResetStaysClosed(): void
    {
        $s=$this->scope(['ROLE_ADMIN']);$otherHash=$s['other']->getPassword();$this->httpClient->setServerParameter('HTTP_X_COMPANY_ID',(string)$s['foreign']->getCompany()->getId());$this->httpClient->setServerParameter('HTTP_X_AGENCY_ID',(string)$s['foreign']->getId());$this->post(['currentPassword'=>'test-password','newPassword'=>'DifferentPass8!']);$this->assertResponseIsSuccessful();$this->assertSame($otherHash,$this->db()->fetchOne('SELECT password FROM utilisateur WHERE id=?',[$s['other']->getId()]));$this->httpClient->request('POST','/api/password/admin/reset/'.$s['other']->getId(),server:['CONTENT_TYPE'=>'application/json'],content:json_encode(['newPassword'=>'TargetAttempt8!']));$this->assertResponseStatusCodeSame(403);
    }
    public function testAuditFailureRollsBackPasswordFlagsAndTimestamp(): void
    {
        $s=$this->scope();$hash=$s['user']->getPassword();$em=self::getContainer()->get('doctrine')->getManager();$em->getEventManager()->addEventListener(['onFlush'],new class{public function onFlush(\Doctrine\ORM\Event\OnFlushEventArgs $event):void{foreach($event->getObjectManager()->getUnitOfWork()->getScheduledEntityInsertions() as $row)if($row instanceof ActivityLog&&$row->getEntityType()==='UserPasswordChange')throw new \RuntimeException('Password audit unavailable');}});$request=Request::create('/api/password/change','POST',server:['CONTENT_TYPE'=>'application/json'],content:json_encode(['currentPassword'=>'test-password','newPassword'=>'DifferentPass8!']));try{self::getContainer()->get(WorkspacePasswordChange::class)->change($s['user'],$request);$this->fail('Password audit ignored');}catch(\RuntimeException $error){$this->assertSame('Password audit unavailable',$error->getMessage());}$row=$this->db()->fetchAssociative('SELECT password,must_change_password,last_password_change_at FROM utilisateur WHERE id=?',[$s['user']->getId()]);$this->assertSame($hash,$row['password']);$this->assertTrue((bool)$row['must_change_password']);$this->assertNull($row['last_password_change_at']);
    }
    public function testFreshUserLockObservesPasswordChangedAfterAnOlderSnapshot(): void
    {
        $s=$this->scope();$first=$this->db();$second=\Doctrine\DBAL\DriverManager::getConnection($first->getParams());\App\Tests\Support\TestDatabaseGuard::assertSafe($second,'test');$hasher=self::getContainer()->get(UserPasswordHasherInterface::class);$changed=$hasher->hashPassword($s['user'],'AlreadyChanged8!');$first->beginTransaction();try{$this->assertSame($s['user']->getPassword(),$first->fetchOne('SELECT password FROM utilisateur WHERE id=?',[$s['user']->getId()]));$second->update('utilisateur',['password'=>$changed],['id'=>$s['user']->getId()]);$request=Request::create('/api/password/change','POST',server:['CONTENT_TYPE'=>'application/json'],content:json_encode(['currentPassword'=>'test-password','newPassword'=>'DifferentPass8!']));try{self::getContainer()->get(WorkspacePasswordChange::class)->change($s['user'],$request);$this->fail('Older password snapshot accepted');}catch(\Symfony\Component\HttpKernel\Exception\BadRequestHttpException $error){$this->assertSame('Current password is incorrect.',$error->getMessage());}$this->assertSame($changed,$second->fetchOne('SELECT password FROM utilisateur WHERE id=?',[$s['user']->getId()]));}finally{if($first->isTransactionActive())$first->rollBack();$second->close();}
    }
    public function testForcedChangeBlocksTenantUseButAllowsOwnProfileAndRequiredChange(): void
    {
        $s=$this->scope();$this->makeVoiture($s['agency'],'FORCED-PASSWORD-CAR');$this->httpClient->setServerParameter('HTTP_X_COMPANY_ID',(string)$s['company']->getId());$this->httpClient->setServerParameter('HTTP_X_AGENCY_ID',(string)$s['agency']->getId());
        foreach(['/api/workspaces','/api/voiture'] as $url){$this->httpClient->request('GET',$url);$this->assertResponseStatusCodeSame(403);}$this->httpClient->request('POST','/api/client',server:['CONTENT_TYPE'=>'application/json'],content:json_encode(['nom'=>'Must not be saved']));$this->assertResponseStatusCodeSame(403);$this->assertSame(0,(int)$this->db()->fetchOne('SELECT COUNT(*) FROM client'));
        $this->httpClient->request('GET','/api/auth/me');$this->assertResponseIsSuccessful();$this->post(['currentPassword'=>'test-password','newPassword'=>'DifferentPass8!']);$this->assertResponseIsSuccessful();$this->httpClient->request('GET','/api/voiture');$this->assertResponseIsSuccessful();$this->assertCount(1,$this->data());
    }
    public function testFreshUserLockObservesDisableCommittedAfterAnOlderSnapshot(): void
    {
        $s=$this->scope();$first=$this->db();$second=\Doctrine\DBAL\DriverManager::getConnection($first->getParams());\App\Tests\Support\TestDatabaseGuard::assertSafe($second,'test');$first->beginTransaction();try{$this->assertTrue((bool)$first->fetchOne('SELECT actif FROM utilisateur WHERE id=?',[$s['user']->getId()]));$second->update('utilisateur',['actif'=>0],['id'=>$s['user']->getId()]);$request=Request::create('/api/password/change','POST',server:['CONTENT_TYPE'=>'application/json'],content:json_encode(['currentPassword'=>'test-password','newPassword'=>'DifferentPass8!']));try{self::getContainer()->get(WorkspacePasswordChange::class)->change($s['user'],$request);$this->fail('Disabled actor accepted');}catch(\Symfony\Component\HttpKernel\Exception\AccessDeniedHttpException $error){$this->assertSame('An active account is required.',$error->getMessage());}$this->assertSame(0,(int)$second->fetchOne("SELECT COUNT(*) FROM activity_log WHERE entity_type='UserPasswordChange'"));}finally{if($first->isTransactionActive())$first->rollBack();$second->close();}
    }
    public function testMalformedAndExcessivePasswordJsonNeverChangesCredentials(): void
    {
        $s=$this->scope();foreach([['{invalid',400],[str_repeat('x',32769),413],['[]',422]] as [$body,$status]){$this->httpClient->request('POST','/api/password/change',server:['CONTENT_TYPE'=>'application/json'],content:$body);$this->assertResponseStatusCodeSame($status);}$this->assertTrue($this->fresh($s['user']->getId())->isMustChangePassword());$this->assertSame(0,(int)$this->db()->fetchOne("SELECT COUNT(*) FROM activity_log WHERE entity_type='UserPasswordChange'"));
    }

    public function testForcedFirstPasswordWorksBeforeAnyCompanyOrWorkspaceActivation(): void
    {
        $user=$this->makeUser('legacy-first-password@test.local',['ROLE_ADMIN'],null);$hasher=self::getContainer()->get(UserPasswordHasherInterface::class);$user->setPassword($hasher->hashPassword($user,'TemporaryPass8!'));$user->setMustChangePassword(true);$this->em->flush();$this->authenticate($this->token($user));$this->httpClient->request('GET','/api/voiture');$this->assertResponseStatusCodeSame(403);
        $this->post(['currentPassword'=>'TemporaryPass8!','newPassword'=>'TemporaryPass8!']);$this->assertResponseStatusCodeSame(400);$this->assertTrue($this->fresh($user->getId())->isMustChangePassword());$this->post(['currentPassword'=>'TemporaryPass8!','newPassword'=>'DifferentPass8!']);$this->assertResponseIsSuccessful();$this->httpClient->request('GET','/api/voiture');$this->assertResponseIsSuccessful();
    }

    public function testPlatformAdministratorCanChangeOwnPasswordWithoutAnyCompanyAndGetsNoTenantAuthority(): void
    {
        $user=$this->makeUser('platform-password@test.local',['ROLE_PLATFORM_ADMIN'],null);$user->setMustChangePassword(true);$this->em->flush();$this->authenticate($this->token($user));$this->post(['currentPassword'=>'test-password','newPassword'=>'DifferentPass8!']);$this->assertResponseIsSuccessful();$this->httpClient->request('GET','/api/auth/me');$this->assertResponseIsSuccessful();$this->assertFalse(json_decode($this->httpClient->getResponse()->getContent(),true)['data']['mustChangePassword']);$this->httpClient->request('GET','/api/workspaces');$this->assertResponseIsSuccessful();$this->assertSame([],$this->data());$this->httpClient->request('GET','/api/voiture');$this->assertResponseStatusCodeSame(400);
    }

}
