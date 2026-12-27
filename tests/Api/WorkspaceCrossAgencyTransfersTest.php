<?php
declare(strict_types=1);
namespace App\Tests\Api;
use App\Entity\{ActivityLog,FinancialAccount,FinancialAccountEntry,Utilisateur};
use App\Tests\Support\WorkspaceFixtures;
use PHPUnit\Framework\Attributes\DataProvider;
use Symfony\Component\HttpFoundation\Request;

final class WorkspaceCrossAgencyTransfersTest extends ApiTestCase
{
    use WorkspaceFixtures;
    private function scope(string $role='accountant'): array
    {
        $company=$this->company('Cross agency');$agency=$this->agency($company,'A');$other=$this->agency($company,'B');$unassigned=$this->agency($company,'C');$foreign=$this->agency($this->company('Foreign'),'Outside');
        $user=$this->makeUser('cross-transfer@test.local',['ROLE_USER'],$foreign);$member=$this->member($company,$user);$assignment=$this->assign($member,$agency,[$role]);$targetAssignment=$this->assign($member,$other,[$role]);
        $viewer=$this->makeUser('destination-viewer@test.local',['ROLE_USER'],$foreign);$viewerMember=$this->member($company,$viewer);$this->assign($viewerMember,$other,['manager']);
        $accounts=[];foreach([[$agency,'cash','1000.00'],[$other,'cash','100.00'],[$agency,'bank','500.00'],[$unassigned,'bank','0.00'],[$foreign,'bank','200.00']] as $n=>[$bureau,$kind,$amount]){
            $account=new FinancialAccount($bureau,$bureau->getCompany()->getId(),$user->getId(),['requestKey'=>'cross-fixture-'.$n,'name'=>'Account '.$n,'kind'=>$kind,'openingAmount'=>$amount,'openedAt'=>new \DateTimeImmutable('2026-01-01T00:00:00Z'),'reason'=>'Actual existing funds']);$this->em->persist($account);$this->em->persist(new FinancialAccountEntry($account,$user->getId()));$accounts[]=$account;
        }$this->em->flush();[$source,$target,$bank,$unassignedAccount,$outside]=$accounts;$this->authenticate($this->token($user));$this->httpClient->setServerParameter('HTTP_X_COMPANY_ID',(string)$company->getId());$this->httpClient->setServerParameter('HTTP_X_AGENCY_ID',(string)$agency->getId());return compact('company','agency','other','unassigned','foreign','user','member','assignment','targetAssignment','viewer','source','target','bank','unassignedAccount','outside');
    }
    private function body(): array { return json_decode($this->httpClient->getResponse()->getContent(),true); }
    private function payload(array $s,array $extra=[]): array { return array_replace(['sourceAccountId'=>$s['source']->getId(),'targetAccountId'=>$s['target']->getId(),'amount'=>'300.00','requestKey'=>'cross-agency-transfer','transferredAt'=>'2026-02-01T00:00:00Z','reason'=>'Actual cash delivered to B','confirmedActualTransfer'=>true],$extra); }
    private function transfer(array $s,array $extra=[]): void { $this->httpClient->request('POST','/api/financial-accounts/transfers',server:['CONTENT_TYPE'=>'application/json'],content:json_encode($this->payload($s,$extra))); }
    private function select(array $s,string $agency='agency',string $who='user'): void { $em=self::getContainer()->get('doctrine')->getManager();$this->authenticate($this->token($em->find(Utilisateur::class,$s[$who]->getId())));$this->httpClient->setServerParameter('HTTP_X_AGENCY_ID',(string)$s[$agency]->getId()); }
    public function testActualCrossAgencyTransferKeepsBothAttributionsAndScopedHistories(): void
    {
        $s=$this->scope();$this->transfer($s);$this->assertResponseIsSuccessful();$proof=$this->body();$this->assertSame($s['agency']->getId(),$proof['sourceAgencyId']);$this->assertSame($s['other']->getId(),$proof['targetAgencyId']);
        $this->assertSame([['bureau_id'=>$s['agency']->getId(),'amount'=>'-300.00'],['bureau_id'=>$s['other']->getId(),'amount'=>'300.00']],$this->db()->fetchAllAssociative("SELECT bureau_id,amount FROM financial_account_entry WHERE kind IN ('account_transfer_out','account_transfer_in') ORDER BY id"));
        $this->httpClient->request('GET','/api/financial-accounts/'.$s['source']->getId());$this->assertResponseIsSuccessful();$this->assertSame('700.00',$this->body()['recordedBalance']);
        $this->httpClient->request('GET','/api/financial-accounts/transfers');$this->assertResponseIsSuccessful();$this->assertSame([$proof],$this->body()['data']);
        $this->select($s,'other','viewer');$this->httpClient->request('GET','/api/financial-accounts/'.$s['target']->getId());$this->assertResponseIsSuccessful();$this->assertSame('400.00',$this->body()['recordedBalance']);
        $this->httpClient->request('GET','/api/financial-accounts/transfers');$this->assertResponseIsSuccessful();$row=$this->body()['data'][0];$this->assertSame('destination_transfer',$row['visibility']);$this->assertSame('300.00',$row['amount']);$this->assertFalse($row['sourceExpenseVisible']);$this->assertArrayNotHasKey('bankFeeAmount',$row);
        $this->httpClient->request('GET','/api/financial-accounts/'.$s['source']->getId());$this->assertResponseStatusCodeSame(404);
        foreach(['paiement','depense'] as $table)$this->assertSame(0,(int)$this->db()->fetchOne('SELECT COUNT(*) FROM '.$table));
    }
    public function testFeesStayWithSourceExpenseAndCannotBeSeenInDestinationHistory(): void
    {
        $s=$this->scope();$this->transfer($s,['bankFeeAmount'=>'10.00']);$this->assertResponseIsSuccessful();$proof=$this->body();
        $this->assertSame(['bureau_id'=>$s['agency']->getId(),'montant'=>'10.00','montant_paye'=>'10.00'],$this->db()->fetchAssociative('SELECT bureau_id,montant,montant_paye FROM depense WHERE id=?',[$proof['bankFeeExpenseId']]));
        $this->httpClient->request('GET','/api/expenses');$this->assertResponseIsSuccessful();$this->assertSame(1,$this->body()['meta']['total']);$this->assertSame('10.00',$this->body()['totals']['operatingCost']);
        $this->httpClient->request('GET','/api/expenses/'.$proof['bankFeeExpenseId'].'/vat');$this->assertResponseIsSuccessful();$this->assertSame('10.00',$this->body()['operatingCost']);
        $this->select($s,'other','viewer');$this->httpClient->request('GET','/api/financial-accounts/transfers');$this->assertResponseIsSuccessful();$row=$this->body()['data'][0];foreach(['bankFeeExpenseId','bankFeePaymentId','bankFeeEntryId','bankFeeVatClassificationPath','sourceDebitAmount'] as $field)$this->assertArrayNotHasKey($field,$row);
        $this->httpClient->request('GET','/api/expenses');$this->assertResponseIsSuccessful();$this->assertSame(0,$this->body()['meta']['total']);$this->httpClient->request('GET','/api/expenses/'.$proof['bankFeeExpenseId']);$this->assertResponseStatusCodeSame(404);
    }
    public function testManagerNeedsTransferAuthorityOnBothAgenciesAndLiveDenialBlocksRetry(): void
    {
        $s=$this->scope('manager');$this->transfer($s);$this->assertResponseStatusCodeSame(403);$this->db()->update('agency_membership',['allowed_permissions'=>'["financial.transfer_record"]'],['id'=>$s['assignment']->getId()]);$this->transfer($s);$this->assertResponseStatusCodeSame(403);
        $this->db()->update('agency_membership',['allowed_permissions'=>'["financial.transfer_record"]'],['id'=>$s['targetAssignment']->getId()]);$this->transfer($s);$this->assertResponseIsSuccessful();$this->db()->update('agency_membership',['denied_permissions'=>'["report.financial_view"]'],['id'=>$s['targetAssignment']->getId()]);$this->transfer($s);$this->assertResponseStatusCodeSame(403);$this->assertSame(1,(int)$this->db()->fetchOne('SELECT COUNT(*) FROM financial_account_transfer'));
    }
    public function testUnassignedForeignAndWrongSourceContextCannotTransfer(): void
    {
        $s=$this->scope();foreach([$s['unassignedAccount']->getId(),$s['outside']->getId()] as $id){$this->transfer($s,['targetAccountId'=>$id]);$this->assertResponseStatusCodeSame(404);}
        $this->select($s,'other');$this->transfer($s);$this->assertResponseStatusCodeSame(404);$this->assertSame(0,(int)$this->db()->fetchOne('SELECT COUNT(*) FROM financial_account_transfer'));
    }
    public function testOptionsOnlyContainAuthorizedDestinationsAndNoBalances(): void
    {
        $s=$this->scope();$this->httpClient->request('GET','/api/financial-accounts/transfers/options?sourceAccountId='.$s['source']->getId());$this->assertResponseIsSuccessful();$rows=$this->body()['data'];$this->assertSame([$s['target']->getId(),$s['bank']->getId()],array_column($rows,'id'));foreach($rows as $row){$this->assertArrayNotHasKey('recordedBalance',$row);$this->assertArrayNotHasKey('openingAmount',$row);}
        $this->db()->update('agency_membership',['denied_permissions'=>'["financial.transfer_record"]'],['id'=>$s['targetAssignment']->getId()]);$this->httpClient->request('GET','/api/financial-accounts/transfers/options?sourceAccountId='.$s['source']->getId());$this->assertResponseIsSuccessful();$this->assertSame([$s['bank']->getId()],array_column($this->body()['data'],'id'));
    }
    public function testRetryAfterTargetSpendingDoesNotRepeatTransferOrFee(): void
    {
        $s=$this->scope();$this->transfer($s,['bankFeeAmount'=>'10.00']);$this->assertResponseIsSuccessful();$proof=$this->body();$this->select($s,'other');
        $this->transfer($s,['sourceAccountId'=>$s['target']->getId(),'targetAccountId'=>$s['bank']->getId(),'requestKey'=>'actual-return-from-b','amount'=>'350.00']);$this->assertResponseIsSuccessful();$this->select($s);$this->transfer($s,['bankFeeAmount'=>'10.00']);$this->assertResponseIsSuccessful();$this->assertSame($proof,$this->body());$this->assertSame(2,(int)$this->db()->fetchOne('SELECT COUNT(*) FROM financial_account_transfer'));$this->assertSame(1,(int)$this->db()->fetchOne('SELECT COUNT(*) FROM depense'));
    }
    #[DataProvider('corruptions')]
    public function testCorruptPairBlocksEitherAgencyAndDoesNotMutateHistory(string $kind): void
    {
        $s=$this->scope();$this->transfer($s,['bankFeeAmount'=>'10.00']);$this->assertResponseIsSuccessful();$proof=$this->body();
        if($kind==='attribution')$this->db()->update('financial_account_transfer',['target_bureau_id'=>$s['agency']->getId()],['id'=>$proof['id']]);elseif($kind==='entry')$this->db()->update('financial_account_entry',['bureau_id'=>$s['agency']->getId()],['id'=>$proof['incomingEntryId']]);elseif($kind==='company')$this->db()->update('financial_account',['company_id'=>$s['foreign']->getCompany()->getId()],['id'=>$s['target']->getId()]);else $this->db()->update('depense',['bureau_id'=>$s['other']->getId()],['id'=>$proof['bankFeeExpenseId']]);
        $this->httpClient->request('GET','/api/financial-accounts/'.$s['source']->getId());$this->assertResponseStatusCodeSame(409);$this->select($s,'other');$this->httpClient->request('GET','/api/financial-accounts/'.$s['target']->getId());$this->assertResponseStatusCodeSame($kind==='company'?404:409);
    }
    public static function corruptions(): iterable { foreach(['attribution','entry','company','fee'] as $kind)yield [$kind]; }
    public function testAuditFailureRollsBackBothAgenciesAndBankFee(): void
    {
        $s=$this->scope();$em=self::getContainer()->get('doctrine')->getManager();$user=$em->find(Utilisateur::class,$s['user']->getId());$em->getEventManager()->addEventListener(['onFlush'],new class{public function onFlush(\Doctrine\ORM\Event\OnFlushEventArgs $event):void{foreach($event->getObjectManager()->getUnitOfWork()->getScheduledEntityInsertions() as $x)if($x instanceof ActivityLog&&$x->getEntityType()==='FinancialAccountTransfer')throw new \RuntimeException('Cross agency audit unavailable');}});
        $request=Request::create('/transfer','POST',server:['HTTP_X_COMPANY_ID'=>$s['company']->getId(),'HTTP_X_AGENCY_ID'=>$s['agency']->getId()],content:json_encode($this->payload($s,['bankFeeAmount'=>'10.00'])));
        try{self::getContainer()->get(\App\Service\WorkspaceAccountTransfers::class)->record($user,$request);$this->fail('Audit ignored');}catch(\RuntimeException $e){$this->assertSame('Cross agency audit unavailable',$e->getMessage());}
        $this->assertSame(0,(int)$this->db()->fetchOne('SELECT COUNT(*) FROM financial_account_transfer'));$this->assertSame(0,(int)$this->db()->fetchOne('SELECT COUNT(*) FROM depense'));$this->assertSame(5,(int)$this->db()->fetchOne('SELECT COUNT(*) FROM financial_account_entry'));
    }
    public function testSharedBankToOtherAgencyCashUsesOneGlobalBankAndRejectsInternalBankChannels(): void
    {
        $s=$this->scope();$this->httpClient->request('POST','/api/shared-bank-accounts',server:['CONTENT_TYPE'=>'application/json'],content:json_encode(['requestKey'=>'cross-shared-bank','name'=>'Shared company bank','openingAmount'=>'1200.00','openedAt'=>'2026-01-01T00:00:00Z','reason'=>'Actual bank funds','agencyIds'=>[$s['agency']->getId(),$s['other']->getId()]]));$this->assertResponseIsSuccessful();$bank=$this->body();$channels=$this->db()->fetchAllKeyValue('SELECT bureau_id,id FROM financial_account WHERE shared_bank_id=?',[$bank['id']]);
        $this->transfer($s,['sourceAccountId'=>(int)$channels[$s['agency']->getId()],'targetAccountId'=>(int)$channels[$s['other']->getId()]]);$this->assertResponseStatusCodeSame(409);
        $this->transfer($s,['sourceAccountId'=>(int)$channels[$s['agency']->getId()],'targetAccountId'=>$s['target']->getId(),'bankFeeAmount'=>'10.00']);$this->assertResponseIsSuccessful();
        $this->assertSame('890.00',$this->db()->fetchOne('SELECT SUM(e.amount) FROM financial_account_entry e JOIN financial_account a ON a.id=e.account_id WHERE a.shared_bank_id=?',[$bank['id']]));
        $this->httpClient->request('GET','/api/financial-accounts/transfers/options?sourceAccountId='.$channels[$s['agency']->getId()]);$this->assertResponseIsSuccessful();$this->assertNotContains((int)$channels[$s['other']->getId()],array_column($this->body()['data'],'id'));
        $this->httpClient->request('GET','/api/shared-bank-accounts/'.$bank['id']);$this->assertResponseIsSuccessful();$this->assertFalse($this->body()['balanceVisible']);
        $this->select($s,'other');$this->httpClient->request('GET','/api/financial-accounts/'.$s['target']->getId());$this->assertResponseIsSuccessful();$this->assertSame('400.00',$this->body()['recordedBalance']);
        $this->httpClient->request('GET','/api/shared-bank-accounts/'.$bank['id'].'/entries');$this->assertResponseIsSuccessful();$this->assertSame([],$this->body()['data']);
    }
    #[DataProvider('concurrentChanges')]
    public function testCommittedCrossTransferOrTargetRevocationOverridesOlderSnapshot(string $kind): void
    {
        $s=$this->scope();$first=$this->db();$second=\Doctrine\DBAL\DriverManager::getConnection($first->getParams());\App\Tests\Support\TestDatabaseGuard::assertSafe($second,'test');$em=self::getContainer()->get('doctrine')->getManager();$user=$em->find(Utilisateur::class,$s['user']->getId());$first->beginTransaction();$proof=null;
        try{
            $this->assertSame(0,(int)$first->fetchOne('SELECT COUNT(*) FROM financial_account_transfer'));$second->beginTransaction();
            if($kind==='revocation')$second->update('agency_membership',['denied_permissions'=>'["financial.transfer_record"]'],['id'=>$s['targetAssignment']->getId()]);
            elseif($kind==='scope')$second->update('financial_account',['bureau_id'=>$s['unassigned']->getId()],['id'=>$s['target']->getId()]);
            else{
                $d=$this->payload($s);$amount=$kind==='funds'?'900.00':'300.00';$key=$kind==='retry'?$d['requestKey']:'independent-cross-transfer';$at=gmdate('Y-m-d H:i:s');$entries=[];
                foreach([[$s['source']->getId(),$s['agency']->getId(),'account_transfer_out',':out','-'.$amount],[$s['target']->getId(),$s['other']->getId(),'account_transfer_in',':in',$amount]] as [$account,$agency,$entryKind,$suffix,$signed]){
                    $second->insert('financial_account_entry',['account_id'=>$account,'company_id'=>$s['company']->getId(),'bureau_id'=>$agency,'entry_key'=>'transfer:'.hash('sha256',$key).$suffix,'kind'=>$entryKind,'amount'=>$signed,'occurred_at'=>'2026-02-01 00:00:00','recorded_at'=>$at,'actor_user_id'=>$s['user']->getId(),'reason'=>$d['reason']]);$entries[]=(int)$second->lastInsertId();
                }
                $second->insert('financial_account_transfer',['source_account_id'=>$s['source']->getId(),'target_account_id'=>$s['target']->getId(),'outgoing_entry_id'=>$entries[0],'incoming_entry_id'=>$entries[1],'company_id'=>$s['company']->getId(),'bureau_id'=>$s['agency']->getId(),'target_bureau_id'=>$s['other']->getId(),'actor_user_id'=>$s['user']->getId(),'request_key'=>$key,'reason'=>$d['reason'],'amount'=>$amount,'transferred_at'=>'2026-02-01 00:00:00','recorded_at'=>$at]);$proof=(int)$second->lastInsertId();
            }$second->commit();$this->assertSame(0,(int)$first->fetchOne('SELECT COUNT(*) FROM financial_account_transfer'));
            $request=Request::create('/transfer','POST',server:['HTTP_X_COMPANY_ID'=>$s['company']->getId(),'HTTP_X_AGENCY_ID'=>$s['agency']->getId()],content:json_encode($this->payload($s)));
            try{$result=self::getContainer()->get(\App\Service\WorkspaceAccountTransfers::class)->record($user,$request);if($kind!=='retry')$this->fail('Current target/funds state ignored');$this->assertSame($proof,$result['id']);}
            catch(\Symfony\Component\HttpKernel\Exception\AccessDeniedHttpException $e){if($kind!=='revocation')throw $e;$this->assertNotSame('',$e->getMessage());}
            catch(\Symfony\Component\HttpKernel\Exception\NotFoundHttpException $e){if($kind!=='scope')throw $e;$this->assertNotSame('',$e->getMessage());}
            catch(\Symfony\Component\HttpKernel\Exception\ConflictHttpException $e){if($kind!=='funds')throw $e;$this->assertStringContainsString('available funds',$e->getMessage());}
        }finally{while($first->isTransactionActive())$first->rollBack();$second->close();}$this->assertSame($proof===null?0:1,(int)$first->fetchOne('SELECT COUNT(*) FROM financial_account_transfer'));
    }
    public static function concurrentChanges(): iterable { foreach(['retry','funds','revocation','scope'] as $kind)yield [$kind]; }
    public function testMigrationPreservesLegacySameAgencyTransfersAndRefusesCrossAgencyDowngrade(): void
    {
        $s=$this->scope();$this->transfer($s,['targetAccountId'=>$s['bank']->getId()]);$this->assertResponseIsSuccessful();$before=$this->db()->fetchAllAssociative('SELECT * FROM financial_account_entry ORDER BY id');
        require_once dirname(__DIR__,2).'/src/Migrations/Version20261222140000.php';$db=$this->db();$down=new \DoctrineMigrations\Version20261222140000($db,new \Psr\Log\NullLogger());$down->down(new \Doctrine\DBAL\Schema\Schema());$up=new \DoctrineMigrations\Version20261222140000($db,new \Psr\Log\NullLogger());$up->up(new \Doctrine\DBAL\Schema\Schema());
        foreach($down->getSql() as $sql)$db->executeStatement($sql->getStatement());try{$this->assertSame($before,$db->fetchAllAssociative('SELECT * FROM financial_account_entry ORDER BY id'));}finally{foreach($up->getSql() as $sql)$db->executeStatement($sql->getStatement());}
        $this->assertSame($s['agency']->getId(),(int)$db->fetchOne('SELECT target_bureau_id FROM financial_account_transfer'));$this->transfer($s,['requestKey'=>'new-cross-after-upgrade']);$this->assertResponseIsSuccessful();
        $migration=new \DoctrineMigrations\Version20261222140000($db,new \Psr\Log\NullLogger());$this->expectException(\Doctrine\Migrations\Exception\AbortMigration::class);$migration->down(new \Doctrine\DBAL\Schema\Schema());
    }
    public function testArchivedDestinationAndLaterOpeningCorrectionPreserveCrossTransferProof(): void
    {
        $s=$this->scope();$empty=new FinancialAccount($s['other'],$s['company']->getId(),$s['user']->getId(),['requestKey'=>'empty-target-to-archive','name'=>'Old cash','kind'=>'cash','openingAmount'=>'0.00','openedAt'=>new \DateTimeImmutable('2026-01-01T00:00:00Z'),'reason'=>'No initial funds']);$this->em->persist($empty);$this->em->persist(new FinancialAccountEntry($empty,$s['user']->getId()));$this->em->flush();
        $this->select($s,'other');$this->httpClient->request('POST','/api/financial-accounts/'.$empty->getId().'/archive',server:['CONTENT_TYPE'=>'application/json'],content:json_encode(['expectedVersion'=>1,'requestKey'=>'archive-empty-cross-target','reason'=>'No longer used']));$this->assertResponseIsSuccessful();
        $this->select($s);$this->transfer($s,['targetAccountId'=>$empty->getId()]);$this->assertResponseStatusCodeSame(409);$this->assertSame(6,(int)$this->db()->fetchOne('SELECT COUNT(*) FROM financial_account_entry'));
        $this->transfer($s);$this->assertResponseIsSuccessful();$proof=$this->body();$this->db()->update('agency_membership',['allowed_permissions'=>'["financial.account_correct_opening"]'],['id'=>$s['assignment']->getId()]);
        $this->httpClient->request('POST','/api/financial-accounts/'.$s['source']->getId().'/opening-corrections',server:['CONTENT_TYPE'=>'application/json'],content:json_encode(['expectedVersion'=>1,'requestKey'=>'correct-cross-source-opening','newAmount'=>'900.00','correctedAt'=>'2026-02-02T00:00:00Z','reason'=>'Original opening typo']));$this->assertResponseIsSuccessful();
        $this->httpClient->request('GET','/api/financial-accounts/'.$s['source']->getId());$this->assertResponseIsSuccessful();$this->assertSame('600.00',$this->body()['recordedBalance']);$this->transfer($s);$this->assertResponseIsSuccessful();$this->assertSame($proof,$this->body());
    }
    public function testCompanyMutexSerializesMoneyWritersWithoutAnySharedBank(): void
    {
        $s=$this->scope();$first=$this->db();$second=\Doctrine\DBAL\DriverManager::getConnection($first->getParams());\App\Tests\Support\TestDatabaseGuard::assertSafe($second,'test');$resolver=self::getContainer()->get(\App\Security\Workspace\WorkspaceAccessResolver::class);$access=$resolver->resolve($s['user'],$s['company']->getId(),$s['agency']->getId());
        $first->beginTransaction();try{$resolver->lockSharedBanks($access);$second->executeStatement('SET SESSION innodb_lock_wait_timeout=1');$second->beginTransaction();try{$second->executeStatement('INSERT INTO financial_company_lock (company_id) VALUES (?) ON DUPLICATE KEY UPDATE company_id=VALUES(company_id)',[$s['company']->getId()]);$this->fail('Second writer bypassed company mutex');}catch(\Doctrine\DBAL\Exception\LockWaitTimeoutException $e){$this->assertNotSame('',$e->getMessage());}finally{if($second->isTransactionActive())$second->rollBack();}}finally{while($first->isTransactionActive())$first->rollBack();}
        try{$second->beginTransaction();$second->executeStatement('INSERT INTO financial_company_lock (company_id) VALUES (?) ON DUPLICATE KEY UPDATE company_id=VALUES(company_id)',[$s['company']->getId()]);$second->commit();$this->assertSame(1,(int)$first->fetchOne('SELECT COUNT(*) FROM financial_company_lock'));}finally{$second->close();}
    }
    public function testSourceHistorySurvivesArchivedDestinationAgencyWithoutGrantingNewTransfers(): void
    {
        $s=$this->scope();$this->transfer($s,['bankFeeAmount'=>'10.00']);$this->assertResponseIsSuccessful();$proof=$this->body();
        $this->db()->update('bureau',['deleted_at'=>gmdate('Y-m-d H:i:s'),'statut'=>'inactif'],['id'=>$s['other']->getId()]);
        $this->httpClient->request('GET','/api/financial-accounts/transfers');$this->assertResponseIsSuccessful();$this->assertSame([$proof],$this->body()['data']);
        $this->httpClient->request('GET','/api/expenses/'.$proof['bankFeeExpenseId'].'/vat');$this->assertResponseIsSuccessful();$this->assertSame('10.00',$this->body()['operatingCost']);
        $this->transfer($s,['requestKey'=>'new-transfer-to-archived-agency']);$this->assertResponseStatusCodeSame(404);$this->assertSame(1,(int)$this->db()->fetchOne('SELECT COUNT(*) FROM financial_account_transfer'));
    }
}
