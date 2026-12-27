<?php
declare(strict_types=1);
namespace App\Tests\Api;
use App\Entity\{ActivityLog,FinancialAccount,FinancialAccountEntry,FinancialAccountStateChange,Utilisateur};
use App\Tests\Support\WorkspaceFixtures;
use PHPUnit\Framework\Attributes\DataProvider;
use Symfony\Component\HttpFoundation\Request;

final class WorkspaceSharedBankStateTest extends ApiTestCase
{
    use WorkspaceFixtures;
    private function post(string $path,array $data): void { $this->httpClient->request('POST',$path,server:['CONTENT_TYPE'=>'application/json'],content:json_encode((object)$data)); }
    private function body(): array { return json_decode($this->httpClient->getResponse()->getContent(),true); }
    private function scope(string $opening='0.00',bool $full=true,int $agencyCount=2): array
    {
        $company=$this->company('Whole bank state');$agency=$this->agency($company,'A');$other=$this->agency($company,'B');$agencies=[$agency->getId(),$other->getId()];for($n=2;$n<$agencyCount;++$n)$agencies[]=$this->agency($company,'Agency '.$n)->getId();$foreign=$this->agency($this->company('Foreign'),'Outside');
        $user=$this->makeUser('bank-state-owner@test.local',['ROLE_USER'],$foreign);$member=$this->member($company,$user,true);$assignment=$this->assign($member,$agency,['accountant']);$targetAssignment=$this->assign($member,$other,['accountant']);
        $limited=$this->makeUser('bank-state-limited@test.local',['ROLE_USER'],$foreign);$limitedMember=$this->member($company,$limited);$this->assign($limitedMember,$agency,['manager']);$admin=$this->makeUser('bank-state-admin@test.local',['ROLE_PLATFORM_ADMIN'],$foreign);
        $cash=new FinancialAccount($agency,$company->getId(),$user->getId(),['requestKey'=>'bank-state-cash','name'=>'Separate cash','kind'=>'cash','openingAmount'=>'1000.00','openedAt'=>new \DateTimeImmutable('2026-01-01T00:00:00Z'),'reason'=>'Actual cash']);$this->em->persist($cash);$this->em->persist(new FinancialAccountEntry($cash,$user->getId()));$this->em->flush();
        $this->authenticate($this->token($user));$this->httpClient->setServerParameter('HTTP_X_COMPANY_ID',(string)$company->getId());$this->httpClient->setServerParameter('HTTP_X_AGENCY_ID',(string)$agency->getId());
        $definition=['requestKey'=>'whole-bank-state-fixture','name'=>'One actual shared bank','openingAmount'=>$opening,'openedAt'=>'2026-01-01T00:00:00Z','reason'=>'Actual bank funds','agencyIds'=>$agencies];$this->post('/api/shared-bank-accounts',$definition);$this->assertResponseIsSuccessful();$bank=$this->body();$channels=$this->db()->fetchAllKeyValue('SELECT bureau_id,id FROM financial_account WHERE shared_bank_id=?',[$bank['id']]);
        $s=compact('company','agency','other','foreign','user','member','assignment','targetAssignment','limited','limitedMember','admin','cash','bank','channels','definition');
        if($full){$this->login($s,'admin');$this->httpClient->request('PUT','/api/platform/companies/'.$company->getId().'/shared-bank-accounts/'.$bank['id'].'/members/'.$member->getId(),server:['CONTENT_TYPE'=>'application/json'],content:json_encode(['enabled'=>true,'expectedVersion'=>0,'reason'=>'Explicit whole bank visibility']));$this->assertResponseIsSuccessful();$this->login($s);}
        return $s;
    }
    private function login(array $s,string $who='user',string $agency='agency'): void { $em=self::getContainer()->get('doctrine')->getManager();$this->authenticate($this->token($em->find(Utilisateur::class,$s[$who]->getId())));$this->httpClient->setServerParameter('HTTP_X_AGENCY_ID',(string)$s[$agency]->getId()); }
    private function payload(array $extra=[]): array { return array_replace(['expectedVersion'=>1,'requestKey'=>'archive-whole-bank','reason'=>'All actual bank funds settled'],$extra); }
    private function change(array $s,string $action='archive',array $extra=[]): void { $this->post('/api/shared-bank-accounts/'.$s['bank']['id'].'/'.$action,$this->payload($extra)); }
    private function deposit(array $s,string $key='deposit-into-shared-bank'): void { $this->post('/api/financial-accounts/transfers',['sourceAccountId'=>$s['cash']->getId(),'targetAccountId'=>(int)$s['channels'][$s['agency']->getId()],'requestKey'=>$key,'amount'=>'200.00','transferredAt'=>'2026-02-01T00:00:00Z','reason'=>'Actual bank deposit','confirmedActualTransfer'=>true]); }
    public function testArchiveReactivationHistoryAndOldRetryPreserveMoneyAndAllChannels(): void
    {
        $s=$this->scope();$entries=$this->db()->fetchAllAssociative('SELECT * FROM financial_account_entry ORDER BY id');$this->change($s);$this->assertResponseIsSuccessful();$archive=$this->body();$this->assertSame('archived',$archive['status']);$this->assertSame('0.00',$archive['newCashMovement']);$this->assertCount(2,$archive['channelStateIds']);
        $this->assertSame($entries,$this->db()->fetchAllAssociative('SELECT * FROM financial_account_entry ORDER BY id'));$this->assertSame(2,(int)$this->db()->fetchOne('SELECT COUNT(*) FROM financial_account WHERE shared_bank_id=? AND archived_at IS NOT NULL AND state_version=2',[$s['bank']['id']]));
        $this->httpClient->request('GET','/api/shared-bank-accounts/'.$s['bank']['id']);$this->assertResponseIsSuccessful();$this->assertSame('0.00',$this->body()['recordedBankBalance']);$this->assertSame(2,$this->body()['bankVersion']);
        $this->httpClient->request('GET','/api/shared-bank-accounts');$this->assertResponseIsSuccessful();$this->assertSame([],$this->body()['data']);$this->httpClient->request('GET','/api/shared-bank-accounts?status=archived');$this->assertResponseIsSuccessful();$this->assertSame('archived',$this->body()['data'][0]['status']);
        $this->httpClient->request('GET','/api/financial-accounts/receiving-options');$this->assertResponseIsSuccessful();$this->assertSame([$s['cash']->getId()],array_column($this->body()['data'],'id'));
        $this->deposit($s);$this->assertResponseStatusCodeSame(409);$this->assertSame($entries,$this->db()->fetchAllAssociative('SELECT * FROM financial_account_entry ORDER BY id'));
        $this->change($s,'reactivate',['expectedVersion'=>2,'requestKey'=>'reactivate-whole-bank']);$this->assertResponseIsSuccessful();$this->deposit($s);$this->assertResponseIsSuccessful();$this->change($s);$this->assertResponseIsSuccessful();$this->assertSame($archive,$this->body());
        $this->httpClient->request('GET','/api/shared-bank-accounts/'.$s['bank']['id']);$this->assertResponseIsSuccessful();$this->assertSame('active',$this->body()['status']);$this->assertSame(3,$this->body()['bankVersion']);$this->assertSame('200.00',$this->body()['recordedBankBalance']);
        $this->change($s,'archive',['expectedVersion'=>3,'requestKey'=>'try-archive-funded-bank']);$this->assertResponseStatusCodeSame(409);
        $this->httpClient->request('GET','/api/shared-bank-accounts/'.$s['bank']['id'].'/state-history?limit=1');$this->assertResponseIsSuccessful();$this->assertSame(2,$this->body()['meta']['total']);$this->assertCount(1,$this->body()['data']);$this->assertSame('reactivate',$this->body()['data'][0]['action']);
    }
    public function testNonzeroAgencySubtotalsCanArchiveAtTrueZeroGlobalBalanceWithoutFakeMovements(): void
    {
        $s=$this->scope('1200.00');$this->login($s,'user','other');$this->post('/api/expenses',['requestKey'=>'drain-bank-expense','amount'=>'1200.00','category'=>'repair','incurredAt'=>'2026-02-01T00:00:00Z']);$this->assertResponseIsSuccessful();$expense=$this->body()['expenseId'];$payment=['expectedVersion'=>1,'requestKey'=>'actual-whole-bank-drain','accountId'=>(int)$s['channels'][$s['other']->getId()],'amount'=>'1200.00','paidAt'=>'2026-02-02T00:00:00Z','reason'=>'Actual supplier payment','confirmedActualPayment'=>true];$this->post('/api/expenses/'.$expense.'/payments',$payment);$this->assertResponseIsSuccessful();$receipt=$this->body();$entries=$this->db()->fetchAllAssociative('SELECT * FROM financial_account_entry ORDER BY id');
        $this->login($s);$this->change($s);$this->assertResponseIsSuccessful();$state=$this->body();$this->assertSame($entries,$this->db()->fetchAllAssociative('SELECT * FROM financial_account_entry ORDER BY id'));$this->httpClient->request('GET','/api/shared-bank-accounts/'.$s['bank']['id']);$this->assertResponseIsSuccessful();$this->assertSame('archived',$this->body()['status']);$this->assertSame('0.00',$this->body()['recordedBankBalance']);
        $em=self::getContainer()->get('doctrine')->getManager();$child=$em->find(FinancialAccountStateChange::class,$state['channelStateIds'][$s['channels'][$s['agency']->getId()]]);$this->assertArrayNotHasKey('recordedBalanceAtChange',$child->data());$this->assertSame('whole_shared_bank',$child->data()['balanceScope']);
        $this->login($s,'user','other');$this->post('/api/expenses/'.$expense.'/payments',$payment);$this->assertResponseIsSuccessful();$this->assertSame($receipt,$this->body());$this->httpClient->request('GET','/api/financial-accounts/'.$s['channels'][$s['other']->getId()].'/entries');$this->assertResponseIsSuccessful();$this->assertSame('-1200.00',$this->body()['data'][0]['amount']);
    }
    public function testFundedOrFuturePendingBankCannotArchive(): void
    {
        $s=$this->scope('100.00');$this->change($s);$this->assertResponseStatusCodeSame(409);$this->assertSame(0,(int)$this->db()->fetchOne('SELECT COUNT(*) FROM shared_bank_state_change'));
    }
    public function testZeroBankWithFutureDatedOpeningStillCannotArchive(): void
    {
        $s=$this->scope();$d=json_decode($this->db()->fetchOne('SELECT definition FROM shared_bank_account WHERE id=?',[$s['bank']['id']]),true);$d['openedAt']='2099-01-01T00:00:00+00:00';$this->db()->update('shared_bank_account',['definition'=>json_encode($d)],['id'=>$s['bank']['id']]);$this->db()->executeStatement('UPDATE financial_account SET opened_at=? WHERE shared_bank_id=?',['2099-01-01 00:00:00',$s['bank']['id']]);$this->db()->executeStatement('UPDATE financial_account_entry e JOIN financial_account a ON a.id=e.account_id SET e.occurred_at=? WHERE a.shared_bank_id=?',['2099-01-01 00:00:00',$s['bank']['id']]);$this->change($s);$this->assertResponseStatusCodeSame(409);$this->assertSame(0,(int)$this->db()->fetchOne('SELECT COUNT(*) FROM shared_bank_state_change'));
    }
    public function testOwnerNeedsExplicitFullGrantAndLimitedReaderOnlySeesBankStatus(): void
    {
        $s=$this->scope('0.00',false);$this->change($s);$this->assertResponseStatusCodeSame(403);$this->login($s,'limited');$this->httpClient->request('GET','/api/shared-bank-accounts/'.$s['bank']['id']);$this->assertResponseIsSuccessful();$this->assertSame('active',$this->body()['status']);$this->assertArrayNotHasKey('recordedBankBalance',$this->body());$this->httpClient->request('GET','/api/shared-bank-accounts/'.$s['bank']['id'].'/state-history');$this->assertResponseStatusCodeSame(403);
    }
    public function testManagerNeedsExplicitStateAuthorityInEveryAgencyAndCurrentRevocationBlocksRetry(): void
    {
        $s=$this->scope();$this->db()->update('company_membership',['owner'=>0],['id'=>$s['member']->getId()]);foreach([$s['assignment'],$s['targetAssignment']] as $a)$this->db()->update('agency_membership',['roles'=>'["manager"]','allowed_permissions'=>'[]'],['id'=>$a->getId()]);$this->change($s);$this->assertResponseStatusCodeSame(403);
        $this->db()->update('agency_membership',['allowed_permissions'=>'["financial.account_manage_state"]'],['id'=>$s['assignment']->getId()]);$this->change($s);$this->assertResponseStatusCodeSame(403);$this->db()->update('agency_membership',['allowed_permissions'=>'["financial.account_manage_state"]'],['id'=>$s['targetAssignment']->getId()]);$this->change($s);$this->assertResponseIsSuccessful();
        $this->db()->update('agency_membership',['denied_permissions'=>'["financial.account_manage_state"]'],['id'=>$s['targetAssignment']->getId()]);$this->change($s);$this->assertResponseStatusCodeSame(403);$this->assertSame(1,(int)$this->db()->fetchOne('SELECT COUNT(*) FROM shared_bank_state_change'));
    }
    #[DataProvider('invalidInputs')]
    public function testStrictInputAndVersionConflictDoNotChangeAnyChannel(array $extra,int $status): void
    {
        $s=$this->scope();$this->change($s,'archive',$extra);$this->assertResponseStatusCodeSame($status);$this->assertSame(0,(int)$this->db()->fetchOne('SELECT COUNT(*) FROM financial_account_state_change'));
    }
    public static function invalidInputs(): iterable { foreach([['expectedVersion'=>'1'],['expectedVersion'=>0],['reason'=>' '],['requestKey'=>'x'],['bankBalance'=>'0.00'],['companyId'=>1],['agencyIds'=>[]]] as $extra)yield [$extra,422];yield [['expectedVersion'=>2],409]; }
    #[DataProvider('corruptions')]
    public function testCorruptWholeBankOrChannelEvidenceBlocksReadsAndNewMoney(string $kind): void
    {
        $s=$this->scope();$this->change($s);$this->assertResponseIsSuccessful();$event=$this->body();$child=array_values($event['channelStateIds'])[0];
        if($kind==='parent')$this->db()->delete('shared_bank_state_change',['id'=>$event['id']]);elseif($kind==='child')$this->db()->delete('financial_account_state_change',['id'=>$child]);elseif($kind==='cache')$this->db()->update('financial_account',['archived_at'=>null,'state_version'=>1],['id'=>$s['channels'][$s['other']->getId()]]);elseif($kind==='mapping')$this->db()->update('shared_bank_state_change',['channel_state_ids'=>'{}'],['id'=>$event['id']]);else $this->db()->update('financial_account_state_change',['actor_user_id'=>9999],['id'=>$child]);
        $this->httpClient->request('GET','/api/shared-bank-accounts/'.$s['bank']['id']);$this->assertResponseStatusCodeSame(409);$this->deposit($s);$this->assertResponseStatusCodeSame(409);$this->assertSame(3,(int)$this->db()->fetchOne('SELECT COUNT(*) FROM financial_account_entry'));
    }
    public static function corruptions(): iterable { foreach(['parent','child','cache','mapping','actor'] as $kind)yield [$kind]; }
    public function testAuditFailureRollsBackEveryChannelAndBothLayersOfEvidence(): void
    {
        $s=$this->scope();$em=self::getContainer()->get('doctrine')->getManager();$user=$em->find(Utilisateur::class,$s['user']->getId());$em->getEventManager()->addEventListener(['onFlush'],new class{public function onFlush(\Doctrine\ORM\Event\OnFlushEventArgs $event):void{foreach($event->getObjectManager()->getUnitOfWork()->getScheduledEntityInsertions() as $x)if($x instanceof ActivityLog&&$x->getEntityType()==='SharedBankStateChange')throw new \RuntimeException('Whole bank audit unavailable');}});
        $request=Request::create('/archive','POST',server:['HTTP_X_COMPANY_ID'=>$s['company']->getId(),'HTTP_X_AGENCY_ID'=>$s['agency']->getId()],content:json_encode($this->payload()));try{self::getContainer()->get(\App\Service\WorkspaceSharedBankState::class)->record($user,$request,$s['bank']['id'],'archive');$this->fail('Audit ignored');}catch(\RuntimeException $e){$this->assertSame('Whole bank audit unavailable',$e->getMessage());}
        $this->assertSame(0,(int)$this->db()->fetchOne('SELECT COUNT(*) FROM shared_bank_state_change'));$this->assertSame(0,(int)$this->db()->fetchOne('SELECT COUNT(*) FROM financial_account_state_change'));$this->assertSame(0,(int)$this->db()->fetchOne('SELECT COUNT(*) FROM financial_account WHERE archived_at IS NOT NULL'));
    }
    public function testMissingVersionAndChangedKeyCannotArchiveAgain(): void
    {
        $s=$this->scope();$data=$this->payload();unset($data['expectedVersion']);$this->post('/api/shared-bank-accounts/'.$s['bank']['id'].'/archive',$data);$this->assertResponseStatusCodeSame(428);$this->change($s);$this->assertResponseIsSuccessful();$this->change($s,'archive',['reason'=>'Changed reason']);$this->assertResponseStatusCodeSame(409);$this->change($s,'archive',['expectedVersion'=>2,'requestKey'=>'archive-already-closed']);$this->assertResponseStatusCodeSame(409);
    }
    #[DataProvider('committedChanges')]
    public function testCurrentWholeBankStateAndAuthorityOverrideOlderTransactionSnapshot(string $kind): void
    {
        $s=$this->scope();$first=$this->db();$second=\Doctrine\DBAL\DriverManager::getConnection($first->getParams());\App\Tests\Support\TestDatabaseGuard::assertSafe($second,'test');$em=self::getContainer()->get('doctrine')->getManager();$user=$em->find(Utilisateur::class,$s['user']->getId());$cached=$em->find(FinancialAccount::class,$s['channels'][$s['agency']->getId()]);$this->assertFalse($cached->isArchived());$first->beginTransaction();$proof=null;
        try{
            $this->assertSame(0,(int)$first->fetchOne('SELECT COUNT(*) FROM shared_bank_state_change'));$second->beginTransaction();
            if($kind==='grant_revoked')$second->executeStatement('UPDATE shared_bank_access SET enabled=0,version=version+1 WHERE bank_id=? AND membership_id=?',[$s['bank']['id'],$s['member']->getId()]);
            elseif($kind==='permission_revoked')$second->update('agency_membership',['denied_permissions'=>'["financial.account_manage_state"]'],['id'=>$s['targetAssignment']->getId()]);
            else{
                $at=gmdate('Y-m-d H:i:s');$data=$this->payload();$map=[];
                foreach($s['channels'] as $agencyId=>$accountId){$second->insert('financial_account_state_change',['account_id'=>$accountId,'company_id'=>$s['company']->getId(),'bureau_id'=>$agencyId,'actor_user_id'=>$s['user']->getId(),'source_version'=>1,'action'=>'archive','request_key'=>'sb:'.hash('sha256',$s['bank']['id'].':'.$data['requestKey']),'reason'=>$data['reason'],'recorded_at'=>$at]);$map[$accountId]=(int)$second->lastInsertId();$second->update('financial_account',['archived_at'=>$at,'state_version'=>2],['id'=>$accountId]);}
                $second->insert('shared_bank_state_change',['bank_id'=>$s['bank']['id'],'company_id'=>$s['company']->getId(),'actor_user_id'=>$s['user']->getId(),'source_version'=>1,'action'=>'archive','request_key'=>$data['requestKey'],'reason'=>$data['reason'],'channel_state_ids'=>json_encode($map),'recorded_at'=>$at]);$proof=(int)$second->lastInsertId();
            }$second->commit();$this->assertSame(0,(int)$first->fetchOne('SELECT COUNT(*) FROM shared_bank_state_change'));
            $data=$kind==='money_write'?['sourceAccountId'=>$s['cash']->getId(),'targetAccountId'=>(int)$s['channels'][$s['agency']->getId()],'amount'=>'200.00','requestKey'=>'current-archived-bank-deposit','transferredAt'=>'2026-02-01T00:00:00Z','reason'=>'Actual deposit','confirmedActualTransfer'=>true]:$this->payload($kind==='stale'?['requestKey'=>'new-stale-archive-request']:[]);
            $request=Request::create('/bank-state','POST',server:['HTTP_X_COMPANY_ID'=>$s['company']->getId(),'HTTP_X_AGENCY_ID'=>$s['agency']->getId()],content:json_encode($data));
            try{$result=$kind==='money_write'?self::getContainer()->get(\App\Service\WorkspaceAccountTransfers::class)->record($user,$request):self::getContainer()->get(\App\Service\WorkspaceSharedBankState::class)->record($user,$request,$s['bank']['id'],'archive');if($kind!=='retry')$this->fail('Current committed whole-bank state ignored');$this->assertSame($proof,$result['id']);}
            catch(\Symfony\Component\HttpKernel\Exception\ConflictHttpException $e){if(!in_array($kind,['stale','money_write'],true))throw $e;$this->assertNotSame('',$e->getMessage());}
            catch(\Symfony\Component\HttpKernel\Exception\AccessDeniedHttpException $e){if(!in_array($kind,['grant_revoked','permission_revoked'],true))throw $e;$this->assertNotSame('',$e->getMessage());}
        }finally{while($first->isTransactionActive())$first->rollBack();$second->close();}$this->assertSame($proof===null?0:1,(int)$first->fetchOne('SELECT COUNT(*) FROM shared_bank_state_change'));$this->assertSame(3,(int)$first->fetchOne('SELECT COUNT(*) FROM financial_account_entry'));
    }
    public static function committedChanges(): iterable { foreach(['retry','stale','money_write','grant_revoked','permission_revoked'] as $kind)yield [$kind]; }
    public function testReactivationAuditFailureKeepsEveryChannelArchived(): void
    {
        $s=$this->scope();$this->change($s);$this->assertResponseIsSuccessful();$before=$this->db()->fetchAllAssociative('SELECT id,archived_at,state_version FROM financial_account WHERE shared_bank_id=? ORDER BY id',[$s['bank']['id']]);$em=self::getContainer()->get('doctrine')->getManager();$user=$em->find(Utilisateur::class,$s['user']->getId());$em->getEventManager()->addEventListener(['onFlush'],new class{public function onFlush(\Doctrine\ORM\Event\OnFlushEventArgs $event):void{foreach($event->getObjectManager()->getUnitOfWork()->getScheduledEntityInsertions() as $x)if($x instanceof ActivityLog&&$x->getEntityType()==='SharedBankStateChange')throw new \RuntimeException('Reactivation audit unavailable');}});
        $request=Request::create('/reactivate','POST',server:['HTTP_X_COMPANY_ID'=>$s['company']->getId(),'HTTP_X_AGENCY_ID'=>$s['agency']->getId()],content:json_encode($this->payload(['expectedVersion'=>2,'requestKey'=>'failed-whole-bank-reactivation'])));try{self::getContainer()->get(\App\Service\WorkspaceSharedBankState::class)->record($user,$request,$s['bank']['id'],'reactivate');$this->fail('Audit ignored');}catch(\RuntimeException $e){$this->assertSame('Reactivation audit unavailable',$e->getMessage());}
        $this->assertSame($before,$this->db()->fetchAllAssociative('SELECT id,archived_at,state_version FROM financial_account WHERE shared_bank_id=? ORDER BY id',[$s['bank']['id']]));$this->assertSame(1,(int)$this->db()->fetchOne('SELECT COUNT(*) FROM shared_bank_state_change'));$this->assertSame(2,(int)$this->db()->fetchOne('SELECT COUNT(*) FROM financial_account_state_change'));
    }
    #[DataProvider('retainedEvidence')]
    public function testMigrationCannotDiscardGroupOrOrphanChannelState(bool $orphan): void
    {
        $s=$this->scope();$this->change($s);$this->assertResponseIsSuccessful();if($orphan)$this->db()->executeStatement('DELETE FROM shared_bank_state_change');require_once dirname(__DIR__,2).'/src/Migrations/Version20261222150000.php';$migration=new \DoctrineMigrations\Version20261222150000($this->db(),new \Psr\Log\NullLogger());$this->expectException(\Doctrine\Migrations\Exception\AbortMigration::class);$migration->down(new \Doctrine\DBAL\Schema\Schema());
    }
    public static function retainedEvidence(): iterable { yield [false];yield [true]; }
    public function testEmptyStateMigrationReplayDoesNotChangeExistingBanksOrEntries(): void
    {
        $s=$this->scope();$before=$this->db()->fetchAllAssociative('SELECT * FROM financial_account_entry ORDER BY id');require_once dirname(__DIR__,2).'/src/Migrations/Version20261222150000.php';$db=$this->db();$down=new \DoctrineMigrations\Version20261222150000($db,new \Psr\Log\NullLogger());$down->down(new \Doctrine\DBAL\Schema\Schema());$up=new \DoctrineMigrations\Version20261222150000($db,new \Psr\Log\NullLogger());$up->up(new \Doctrine\DBAL\Schema\Schema());foreach($down->getSql() as $sql)$db->executeStatement($sql->getStatement());try{$this->assertSame($before,$db->fetchAllAssociative('SELECT * FROM financial_account_entry ORDER BY id'));}finally{foreach($up->getSql() as $sql)$db->executeStatement($sql->getStatement());}
        $this->httpClient->request('GET','/api/shared-bank-accounts/'.$s['bank']['id']);$this->assertResponseIsSuccessful();$this->assertSame(1,$this->body()['bankVersion']);$this->assertSame('active',$this->body()['status']);
    }
    public function testAccountantDefaultsWithFullGrantAllowStateButPlatformHasNoImplicitTenantAccess(): void
    {
        $s=$this->scope();$this->db()->update('company_membership',['owner'=>0],['id'=>$s['member']->getId()]);$this->change($s);$this->assertResponseIsSuccessful();$this->login($s,'admin');$this->change($s,'reactivate',['expectedVersion'=>2,'requestKey'=>'platform-cannot-reactivate']);$this->assertResponseStatusCodeSame(404);
    }
    public function testWholeBankStateIsReviewedOnceAcrossThirtyAgencyBalanceRead(): void
    {
        $s=$this->scope('0.00',true,30);$before=(int)$this->db()->fetchAssociative("SHOW GLOBAL STATUS LIKE 'Questions'")['Value'];$this->httpClient->request('GET','/api/shared-bank-accounts/'.$s['bank']['id']);$this->assertResponseIsSuccessful();$after=(int)$this->db()->fetchAssociative("SHOW GLOBAL STATUS LIKE 'Questions'")['Value'];
        $this->assertCount(30,$this->body()['agencyIds']);$this->assertSame('0.00',$this->body()['recordedBankBalance']);$this->assertSame('active',$this->body()['status']);fwrite(STDERR,"\n>>> [shared bank state perf] 30 agencies: ~".($after-$before)." SQL statements\n");$this->assertLessThan(200,$after-$before,'Whole-bank state should not be reread separately for every agency channel.');
    }
}
