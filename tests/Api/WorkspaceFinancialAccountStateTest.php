<?php
declare(strict_types=1);
namespace App\Tests\Api;
use App\Entity\{ActivityLog,FinancialAccount,FinancialAccountEntry,Utilisateur};
use App\Tests\Support\WorkspaceFixtures;
use PHPUnit\Framework\Attributes\DataProvider;
use Symfony\Component\HttpFoundation\Request;

final class WorkspaceFinancialAccountStateTest extends ApiTestCase
{
    use WorkspaceFixtures;
    private function scope(string $role='accountant',bool $owner=false): array
    {
        $company=$this->company('Account state');$agency=$this->agency($company,'Local');$otherAgency=$this->agency($company,'Other');$foreign=$this->agency($this->company('Foreign'),'Foreign');$user=$this->makeUser('account-state@test.local',['ROLE_USER'],$foreign);$member=$this->member($company,$user,$owner);$assignment=$this->assign($member,$agency,[$role]);$this->assign($member,$otherAgency,['accountant']);
        $accounts=[];foreach([[$agency,'bank','0.00'],[$agency,'cash','1000.00'],[$otherAgency,'bank','0.00'],[$foreign,'bank','0.00']] as $n=>[$bureau,$kind,$amount]){
            $account=new FinancialAccount($bureau,$bureau->getCompany()->getId(),$user->getId(),['requestKey'=>'state-fixture-'.$n,'name'=>'Account '.$n,'kind'=>$kind,'openingAmount'=>$amount,'openedAt'=>new \DateTimeImmutable('2026-01-01T00:00:00Z'),'reason'=>'Existing funds']);$this->em->persist($account);$this->em->persist(new FinancialAccountEntry($account,$user->getId()));$accounts[]=$account;
        }$this->em->flush();[$empty,$funded,$other,$outside]=$accounts;$this->authenticate($this->token($user));$this->httpClient->setServerParameter('HTTP_X_COMPANY_ID',(string)$company->getId());$this->httpClient->setServerParameter('HTTP_X_AGENCY_ID',(string)$agency->getId());return compact('company','agency','otherAgency','foreign','user','member','assignment','empty','funded','other','outside');
    }
    private function body(): array{return json_decode($this->httpClient->getResponse()->getContent(),true);}
    private function payload(array $extra=[]): array{return array_replace(['expectedVersion'=>1,'requestKey'=>'archive-empty-account','reason'=>'No longer used; all movements settled'],$extra);}
    private function change(array $s,string $action='archive',array $extra=[]): void{$this->httpClient->request('POST','/api/financial-accounts/'.$s['empty']->getId().'/'.$action,server:['CONTENT_TYPE'=>'application/json'],content:json_encode((object)$this->payload($extra)));}
    private function transfer(array $s): void{$this->httpClient->request('POST','/api/financial-accounts/transfers',server:['CONTENT_TYPE'=>'application/json'],content:json_encode(['sourceAccountId'=>$s['funded']->getId(),'targetAccountId'=>$s['empty']->getId(),'amount'=>'100.00','requestKey'=>'transfer-to-state-account','transferredAt'=>'2026-02-01T00:00:00Z','reason'=>'Actual transfer','confirmedActualTransfer'=>true]));}

    public function testArchivePreservesEvidenceAndHistoryAndFiltersOptionsAndAllowsReactivation(): void
    {
        $s=$this->scope();$entries=$this->db()->fetchAllAssociative('SELECT * FROM financial_account_entry ORDER BY id');$this->change($s);$this->assertResponseIsSuccessful();$archive=$this->body();$this->assertSame('archived',$archive['status']);$this->assertSame('0.00',$archive['newCashMovement']);$this->assertSame(2,$archive['requestVersion']);
        $this->httpClient->request('GET','/api/financial-accounts/'.$s['empty']->getId());$this->assertResponseIsSuccessful();$this->assertSame('archived',$this->body()['status']);$this->assertSame('0.00',$this->body()['recordedBalance']);$this->assertSame(2,$this->body()['version']);
        $this->httpClient->request('GET','/api/financial-accounts');$this->assertResponseIsSuccessful();$this->assertSame([$s['funded']->getId()],array_column($this->data(),'id'));
        $this->httpClient->request('GET','/api/financial-accounts?status=archived');$this->assertResponseIsSuccessful();$this->assertSame([$s['empty']->getId()],array_column($this->data(),'id'));
        $this->httpClient->request('GET','/api/financial-accounts?status=all');$this->assertResponseIsSuccessful();$this->assertCount(2,$this->data());
        $this->httpClient->request('GET','/api/financial-accounts/receiving-options');$this->assertResponseIsSuccessful();$this->assertSame([$s['funded']->getId()],array_column($this->data(),'id'));
        $this->db()->update('company_membership',['owner'=>1],['id'=>$s['member']->getId()]);$this->httpClient->request('GET','/api/financial-accounts/refund-options');$this->assertResponseIsSuccessful();$this->assertSame([$s['funded']->getId()],array_column($this->data(),'id'));
        $this->httpClient->request('GET','/api/financial-accounts/'.$s['empty']->getId().'/entries');$this->assertResponseIsSuccessful();$this->assertSame('opening_balance',$this->data()[0]['kind']);
        $this->assertSame($entries,$this->db()->fetchAllAssociative('SELECT * FROM financial_account_entry ORDER BY id'));
        $this->change($s,'reactivate',['expectedVersion'=>2,'requestKey'=>'reactivate-closed-account']);$this->assertResponseIsSuccessful();$this->assertSame('active',$this->body()['status']);
        $this->httpClient->request('GET','/api/financial-accounts/'.$s['empty']->getId().'/state-history?limit=1');$this->assertResponseIsSuccessful();$this->assertSame(2,$this->body()['meta']['total']);$this->assertSame(3,$this->body()['account']['version']);$this->assertSame('reactivate',$this->data()[0]['action']);
        $this->change($s);$this->assertResponseIsSuccessful();$this->assertSame($archive,$this->body());$this->assertSame(2,(int)$this->db()->fetchOne('SELECT COUNT(*) FROM financial_account_state_change'));
    }
    public function testArchivedAccountRejectsTransferWithRollbackAndOldRetryDoesNotArchiveReactivatedFundedAccount(): void
    {
        $s=$this->scope();$this->change($s);$this->assertResponseIsSuccessful();$archive=$this->body();$this->transfer($s);$this->assertResponseStatusCodeSame(409);$this->assertSame(0,(int)$this->db()->fetchOne('SELECT COUNT(*) FROM financial_account_transfer'));$this->assertSame(4,(int)$this->db()->fetchOne('SELECT COUNT(*) FROM financial_account_entry'));
        $this->change($s,'reactivate',['expectedVersion'=>2,'requestKey'=>'reactivate-to-receive']);$this->assertResponseIsSuccessful();$this->transfer($s);$this->assertResponseIsSuccessful();$this->change($s);$this->assertResponseIsSuccessful();$this->assertSame($archive,$this->body());
        $this->change($s,'archive',['expectedVersion'=>3,'requestKey'=>'archive-now-funded']);$this->assertResponseStatusCodeSame(409);$this->httpClient->request('GET','/api/financial-accounts/'.$s['empty']->getId());$this->assertResponseIsSuccessful();$this->assertSame('active',$this->body()['status']);$this->assertSame('100.00',$this->body()['recordedBalance']);
    }
    public function testNonzeroOrFuturePendingOpeningCannotBeArchivedOrSilentlyZeroed(): void
    {
        $s=$this->scope();$funded=$s;$funded['empty']=$s['funded'];$this->change($funded);$this->assertResponseStatusCodeSame(409);$this->assertSame('1000.00',$this->db()->fetchOne('SELECT opening_amount FROM financial_account WHERE id=?',[$s['funded']->getId()]));
        $at='2099-01-01 00:00:00';$this->db()->update('financial_account',['opened_at'=>$at],['id'=>$s['empty']->getId()]);$this->db()->update('financial_account_entry',['occurred_at'=>$at],['account_id'=>$s['empty']->getId()]);$this->change($s);$this->assertResponseStatusCodeSame(409);$this->assertSame(0,(int)$this->db()->fetchOne('SELECT COUNT(*) FROM financial_account_state_change'));
    }
    public function testManagerNeedsExplicitGrantAndDenialBlocksRetry(): void
    {
        $s=$this->scope('manager');$this->change($s);$this->assertResponseStatusCodeSame(403);$this->db()->update('agency_membership',['allowed_permissions'=>json_encode(['financial.account_manage_state'])],['id'=>$s['assignment']->getId()]);$this->change($s);$this->assertResponseIsSuccessful();$this->db()->update('agency_membership',['denied_permissions'=>json_encode(['financial.account_manage_state'])],['id'=>$s['assignment']->getId()]);$this->change($s);$this->assertResponseStatusCodeSame(403);
    }
    public function testEmployeeNeedsBothExplicitPermissionsAndOwnerHasApprovedDefault(): void
    {
        $s=$this->scope('employee',true);$this->change($s);$this->assertResponseIsSuccessful();$this->db()->update('company_membership',['owner'=>0],['id'=>$s['member']->getId()]);$this->db()->update('agency_membership',['allowed_permissions'=>json_encode(['financial.account_manage_state'])],['id'=>$s['assignment']->getId()]);$this->change($s);$this->assertResponseStatusCodeSame(403);$this->db()->update('agency_membership',['allowed_permissions'=>json_encode(['financial.account_manage_state','report.financial_view'])],['id'=>$s['assignment']->getId()]);$this->change($s,'reactivate',['expectedVersion'=>2,'requestKey'=>'employee-reactivation']);$this->assertResponseIsSuccessful();
    }
    #[DataProvider('invalidStates')]
    public function testStrictArchivePayloadAndStateConflicts(array $extra,int $status): void{$s=$this->scope();$this->change($s,'archive',$extra);$this->assertResponseStatusCodeSame($status);$this->assertSame(0,(int)$this->db()->fetchOne('SELECT COUNT(*) FROM financial_account_state_change'));}
    public static function invalidStates(): iterable{foreach([['expectedVersion'=>'1'],['expectedVersion'=>0],['requestKey'=>'x'],['reason'=>''],['balance'=>'0.00'],['companyId'=>1],['archivedAt'=>'2026-01-01T00:00:00Z']] as $d)yield [$d,422];yield [['expectedVersion'=>2],409];}
    public function testMissingVersionWrongActionAndForeignAccountsCannotChange(): void
    {
        $s=$this->scope();$d=$this->payload();unset($d['expectedVersion']);$this->httpClient->request('POST','/api/financial-accounts/'.$s['empty']->getId().'/archive',server:['CONTENT_TYPE'=>'application/json'],content:json_encode($d));$this->assertResponseStatusCodeSame(428);
        $this->change($s,'reactivate');$this->assertResponseStatusCodeSame(409);foreach([$s['other'],$s['outside']] as $account){$x=$s;$x['empty']=$account;$this->change($x);$this->assertResponseStatusCodeSame(404);}
        $this->change($s);$this->assertResponseIsSuccessful();$this->change($s,'archive',['expectedVersion'=>2,'requestKey'=>'archive-already-closed']);$this->assertResponseStatusCodeSame(409);$this->change($s,'archive',['reason'=>'Changed old key']);$this->assertResponseStatusCodeSame(409);
    }
    #[DataProvider('stateCorruptions')]
    public function testStateCacheOrHistoryCorruptionBlocksReadsAndMoneyWrites(string $kind): void
    {
        $s=$this->scope();$this->change($s);$this->assertResponseIsSuccessful();if($kind==='cache')$this->db()->update('financial_account',['archived_at'=>null],['id'=>$s['empty']->getId()]);elseif($kind==='version')$this->db()->update('financial_account',['state_version'=>1],['id'=>$s['empty']->getId()]);elseif($kind==='balance'){$this->db()->update('financial_account',['opening_amount'=>'100.00'],['id'=>$s['empty']->getId()]);$this->db()->update('financial_account_entry',['amount'=>'100.00'],['account_id'=>$s['empty']->getId(),'entry_key'=>'opening']);}elseif($kind==='missing')$this->db()->delete('financial_account_state_change',['account_id'=>$s['empty']->getId()]);else $this->db()->update('financial_account_state_change',['bureau_id'=>$s['otherAgency']->getId()],['account_id'=>$s['empty']->getId()]);
        $this->httpClient->request('GET','/api/financial-accounts/'.$s['empty']->getId());$this->assertResponseStatusCodeSame(409);$this->transfer($s);$this->assertResponseStatusCodeSame(409);$this->assertSame(0,(int)$this->db()->fetchOne('SELECT COUNT(*) FROM financial_account_transfer'));
    }
    public static function stateCorruptions(): iterable{foreach(['cache','version','missing','scope','balance'] as $kind)yield [$kind];}
    public function testAuditFailureRollsBackArchiveAndEvidence(): void
    {
        $s=$this->scope();$em=self::getContainer()->get('doctrine')->getManager();$user=$em->find(Utilisateur::class,$s['user']->getId());$em->getEventManager()->addEventListener(['onFlush'],new class{public function onFlush(\Doctrine\ORM\Event\OnFlushEventArgs $e):void{foreach($e->getObjectManager()->getUnitOfWork()->getScheduledEntityInsertions() as $x)if($x instanceof ActivityLog&&$x->getEntityType()==='FinancialAccountStateChange')throw new \RuntimeException('State audit unavailable');}});$request=Request::create('/archive','POST',server:['HTTP_X_COMPANY_ID'=>$s['company']->getId(),'HTTP_X_AGENCY_ID'=>$s['agency']->getId()],content:json_encode($this->payload()));try{self::getContainer()->get(\App\Service\WorkspaceFinancialAccountState::class)->record($user,$request,$s['empty']->getId(),'archive');$this->fail('Audit ignored');}catch(\RuntimeException $e){$this->assertSame('State audit unavailable',$e->getMessage());}$this->assertSame(0,(int)$this->db()->fetchOne('SELECT COUNT(*) FROM financial_account_state_change'));$this->assertSame(['archived_at'=>null,'state_version'=>1],$this->db()->fetchAssociative('SELECT archived_at,state_version FROM financial_account WHERE id=?',[$s['empty']->getId()]));
    }

    #[DataProvider('committedStateChanges')]
    public function testCurrentAccountArchiveFundsAndAuthorityOverrideOlderSnapshot(string $kind): void
    {
        $s=$this->scope();$first=$this->db();$second=\Doctrine\DBAL\DriverManager::getConnection($first->getParams());\App\Tests\Support\TestDatabaseGuard::assertSafe($second,'test');$em=self::getContainer()->get('doctrine')->getManager();$user=$em->find(Utilisateur::class,$s['user']->getId());$first->beginTransaction();$proof=null;
        try{
            $this->assertNull($first->fetchOne('SELECT archived_at FROM financial_account WHERE id=?',[$s['empty']->getId()]));$this->assertSame(0,(int)$first->fetchOne('SELECT COUNT(*) FROM financial_account_state_change'));$second->beginTransaction();
            if(in_array($kind,['retry','stale','money_write'],true)){
                $at=gmdate('Y-m-d H:i:s');$second->insert('financial_account_state_change',['account_id'=>$s['empty']->getId(),'company_id'=>$s['company']->getId(),'bureau_id'=>$s['agency']->getId(),'actor_user_id'=>$s['user']->getId(),'source_version'=>1,'action'=>'archive','request_key'=>$kind==='retry'?'archive-empty-account':'other-committed-archive','reason'=>$this->payload()['reason'],'recorded_at'=>$at]);$proof=(int)$second->lastInsertId();$second->update('financial_account',['archived_at'=>$at,'state_version'=>2],['id'=>$s['empty']->getId()]);
            }elseif($kind==='revocation')$second->update('agency_membership',['denied_permissions'=>json_encode(['financial.account_manage_state'])],['id'=>$s['assignment']->getId()]);
            elseif($kind==='scope')$second->update('financial_account',['bureau_id'=>$s['otherAgency']->getId()],['id'=>$s['empty']->getId()]);
            else{
                $at=gmdate('Y-m-d H:i:s');$key='other-committed-deposit';$entries=[];
                foreach([[$s['funded']->getId(),'account_transfer_out',':out','-100.00'],[$s['empty']->getId(),'account_transfer_in',':in','100.00']] as [$account,$entryKind,$suffix,$signed]){$second->insert('financial_account_entry',['account_id'=>$account,'company_id'=>$s['company']->getId(),'bureau_id'=>$s['agency']->getId(),'entry_key'=>'transfer:'.hash('sha256',$key).$suffix,'kind'=>$entryKind,'amount'=>$signed,'occurred_at'=>'2026-02-01 00:00:00','recorded_at'=>$at,'actor_user_id'=>$s['user']->getId(),'reason'=>'Actual transfer']);$entries[]=(int)$second->lastInsertId();}
                $second->insert('financial_account_transfer',['source_account_id'=>$s['funded']->getId(),'target_account_id'=>$s['empty']->getId(),'outgoing_entry_id'=>$entries[0],'incoming_entry_id'=>$entries[1],'company_id'=>$s['company']->getId(),'bureau_id'=>$s['agency']->getId(),'actor_user_id'=>$s['user']->getId(),'request_key'=>$key,'reason'=>'Actual transfer','amount'=>'100.00','transferred_at'=>'2026-02-01 00:00:00','recorded_at'=>$at]);
            }$second->commit();$this->assertSame(0,(int)$first->fetchOne('SELECT COUNT(*) FROM financial_account_state_change'));
            $d=$kind==='money_write'?['sourceAccountId'=>$s['funded']->getId(),'targetAccountId'=>$s['empty']->getId(),'amount'=>'100.00','requestKey'=>'archived-snapshot-transfer','transferredAt'=>'2026-02-01T00:00:00Z','reason'=>'Actual transfer','confirmedActualTransfer'=>true]:$this->payload();
            $request=Request::create('/state','POST',server:['HTTP_X_COMPANY_ID'=>$s['company']->getId(),'HTTP_X_AGENCY_ID'=>$s['agency']->getId()],content:json_encode($d));
            try{$result=$kind==='money_write'?self::getContainer()->get(\App\Service\WorkspaceAccountTransfers::class)->record($user,$request):self::getContainer()->get(\App\Service\WorkspaceFinancialAccountState::class)->record($user,$request,$s['empty']->getId(),'archive');if($kind!=='retry')$this->fail('Current account state ignored');$this->assertSame($proof,$result['id']);}
            catch(\Symfony\Component\HttpKernel\Exception\ConflictHttpException $e){if(!in_array($kind,['stale','money_write','funds'],true))throw $e;$this->assertNotSame('',$e->getMessage());}
            catch(\Symfony\Component\HttpKernel\Exception\AccessDeniedHttpException $e){if($kind!=='revocation')throw $e;$this->assertNotSame('',$e->getMessage());}
            catch(\Symfony\Component\HttpKernel\Exception\NotFoundHttpException $e){if($kind!=='scope')throw $e;$this->assertNotSame('',$e->getMessage());}
        }finally{while($first->isTransactionActive())$first->rollBack();$second->close();}$this->assertSame($proof===null?0:1,(int)$first->fetchOne('SELECT COUNT(*) FROM financial_account_state_change'));
    }
    public static function committedStateChanges(): iterable{foreach(['retry','stale','money_write','funds','revocation','scope'] as $kind)yield [$kind];}
    public function testStateMigrationBackfillsExistingAccountsAndPreservesLedger(): void
    {
        $s=$this->scope();$entries=$this->db()->fetchAllAssociative('SELECT * FROM financial_account_entry ORDER BY id');require_once dirname(__DIR__,2).'/src/Migrations/Version20261222100000.php';$db=$this->db();$down=new \DoctrineMigrations\Version20261222100000($db,new \Psr\Log\NullLogger());$down->down(new \Doctrine\DBAL\Schema\Schema());$up=new \DoctrineMigrations\Version20261222100000($db,new \Psr\Log\NullLogger());$up->up(new \Doctrine\DBAL\Schema\Schema());foreach($down->getSql() as $sql)$db->executeStatement($sql->getStatement());try{$this->assertSame(4,(int)$db->fetchOne('SELECT COUNT(*) FROM financial_account'));}finally{foreach($up->getSql() as $sql)$db->executeStatement($sql->getStatement());}$this->assertSame($entries,$db->fetchAllAssociative('SELECT * FROM financial_account_entry ORDER BY id'));$this->httpClient->request('GET','/api/financial-accounts/'.$s['empty']->getId());$this->assertResponseIsSuccessful();$this->assertSame('active',$this->body()['status']);$this->assertSame(1,$this->body()['version']);
    }
    public function testPersistedStateProofCannotApplyTwiceAndDowngradeCannotDiscardIt(): void
    {
        $s=$this->scope();$this->change($s);$this->assertResponseIsSuccessful();$id=$this->body()['id'];$em=self::getContainer()->get('doctrine')->getManager();$account=$em->find(FinancialAccount::class,$s['empty']->getId());$proof=$em->find(\App\Entity\FinancialAccountStateChange::class,$id);try{$account->recordStateChange($proof);$this->fail('Proof applied twice');}catch(\LogicException $e){$this->assertStringContainsString('persisted current',$e->getMessage());}
        require_once dirname(__DIR__,2).'/src/Migrations/Version20261222100000.php';$migration=new \DoctrineMigrations\Version20261222100000($this->db(),new \Psr\Log\NullLogger());$this->expectException(\Doctrine\Migrations\Exception\AbortMigration::class);$migration->down(new \Doctrine\DBAL\Schema\Schema());
    }
    public function testReactivationAuditFailureRestoresPriorArchiveAndHistory(): void
    {
        $s=$this->scope();$this->change($s);$this->assertResponseIsSuccessful();$before=$this->db()->fetchAssociative('SELECT archived_at,state_version FROM financial_account WHERE id=?',[$s['empty']->getId()]);$em=self::getContainer()->get('doctrine')->getManager();$user=$em->find(Utilisateur::class,$s['user']->getId());$em->getEventManager()->addEventListener(['onFlush'],new class{public function onFlush(\Doctrine\ORM\Event\OnFlushEventArgs $e):void{foreach($e->getObjectManager()->getUnitOfWork()->getScheduledEntityInsertions() as $x)if($x instanceof ActivityLog&&$x->getEntityType()==='FinancialAccountStateChange')throw new \RuntimeException('Reactivation audit unavailable');}});
        $request=Request::create('/reactivate','POST',server:['HTTP_X_COMPANY_ID'=>$s['company']->getId(),'HTTP_X_AGENCY_ID'=>$s['agency']->getId()],content:json_encode($this->payload(['expectedVersion'=>2,'requestKey'=>'failed-reactivation'])));try{self::getContainer()->get(\App\Service\WorkspaceFinancialAccountState::class)->record($user,$request,$s['empty']->getId(),'reactivate');$this->fail('Audit ignored');}catch(\RuntimeException $e){$this->assertSame('Reactivation audit unavailable',$e->getMessage());}$this->assertSame(1,(int)$this->db()->fetchOne('SELECT COUNT(*) FROM financial_account_state_change'));$this->assertSame($before,$this->db()->fetchAssociative('SELECT archived_at,state_version FROM financial_account WHERE id=?',[$s['empty']->getId()]));
    }

}
