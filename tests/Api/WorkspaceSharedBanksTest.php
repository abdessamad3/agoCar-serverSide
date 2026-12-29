<?php
declare(strict_types=1);
namespace App\Tests\Api;
use App\Entity\{ActivityLog,FinancialAccount,FinancialAccountEntry,Utilisateur};
use App\Tests\Support\WorkspaceFixtures;
use PHPUnit\Framework\Attributes\DataProvider;
use Symfony\Component\HttpFoundation\Request;

final class WorkspaceSharedBanksTest extends ApiTestCase
{
    use WorkspaceFixtures;
    private function scope(): array
    {
        $company=$this->company('Shared bank');$agency=$this->agency($company,'A');$other=$this->agency($company,'B');$foreign=$this->agency($this->company('Foreign'),'Outside');
        $user=$this->makeUser('bank-owner@test.local',['ROLE_USER'],$foreign);$member=$this->member($company,$user,true);
        $manager=$this->makeUser('bank-manager@test.local',['ROLE_USER'],$foreign);$managerMember=$this->member($company,$manager);$assignment=$this->assign($managerMember,$agency,['manager']);
        $admin=$this->makeUser('bank-platform@test.local',['ROLE_PLATFORM_ADMIN'],$foreign);
        $cash=new FinancialAccount($agency,$company->getId(),$user->getId(),['requestKey'=>'agency-cash-start','name'=>'Cash A','kind'=>'cash','openingAmount'=>'0.00','openedAt'=>new \DateTimeImmutable('2026-01-01T00:00:00Z'),'reason'=>'No cash']);$this->em->persist($cash);$this->em->persist(new FinancialAccountEntry($cash,$user->getId()));$this->em->flush();
        $this->authenticate($this->token($user));$this->httpClient->setServerParameter('HTTP_X_COMPANY_ID',(string)$company->getId());$this->httpClient->setServerParameter('HTTP_X_AGENCY_ID',(string)$agency->getId());return compact('company','agency','other','foreign','user','member','manager','managerMember','assignment','admin','cash');
    }
    private function body(): array { return json_decode($this->httpClient->getResponse()->getContent(),true); }
    private function post(string $path,array $data): void { $this->httpClient->request('POST',$path,server:['CONTENT_TYPE'=>'application/json'],content:json_encode((object)$data)); }
    private function definition(array $s,array $extra=[]): array { return array_replace(['requestKey'=>'create-shared-bank','name'=>'One company bank','openingAmount'=>'1200.00','openedAt'=>'2026-01-01T00:00:00Z','reason'=>'Actual existing bank funds','agencyIds'=>[$s['agency']->getId(),$s['other']->getId()]],$extra); }
    private function create(array $s,array $extra=[]): array
    {
        $this->post('/api/shared-bank-accounts',$this->definition($s,$extra));$this->assertResponseIsSuccessful();$bank=$this->body();
        $channels=$this->db()->fetchAllKeyValue('SELECT bureau_id,id FROM financial_account WHERE shared_bank_id=?',[$bank['id']]);return $s+['bank'=>$bank,'channels'=>$channels];
    }
    private function login(array $s,string $who='user',string $agency='agency'): void
    {
        $em=self::getContainer()->get('doctrine')->getManager();$this->authenticate($this->token($em->find(Utilisateur::class,$s[$who]->getId())));$this->httpClient->setServerParameter('HTTP_X_AGENCY_ID',(string)$s[$agency]->getId());
    }
    private function grant(array $s,int $version=0,bool $enabled=true,?int $bankId=null): void
    {
        $this->login($s,'admin');$this->httpClient->request('PUT','/api/platform/companies/'.$s['company']->getId().'/shared-bank-accounts/'.($bankId??$s['bank']['id']).'/members/'.$s['managerMember']->getId(),server:['CONTENT_TYPE'=>'application/json'],content:json_encode(['enabled'=>$enabled,'expectedVersion'=>$version,'reason'=>'Explicit full bank visibility review']));
    }
    private function spend(array $s,string $agency='other',string $amount='300.00',string $key='expense-from-bank'): void
    {
        $this->login($s,'user',$agency);$this->post('/api/expenses',['requestKey'=>$key,'amount'=>'800.00','category'=>'repair','incurredAt'=>'2026-02-01T00:00:00Z']);$this->assertResponseIsSuccessful();$expense=$this->body()['expenseId'];
        $this->post('/api/expenses/'.$expense.'/payments',['expectedVersion'=>1,'requestKey'=>$key.'-payment','accountId'=>(int)$s['channels'][$s[$agency]->getId()],'amount'=>$amount,'paidAt'=>'2026-02-02T00:00:00Z','reason'=>'Actual supplier payment','confirmedActualPayment'=>true]);
    }
    public function testAccountDirectoryExportDoesNotLeakGlobalSharedBankBalance(): void
    {
        $s=$this->create($this->scope());$this->login($s,'manager');$this->httpClient->request('GET','/api/financial-accounts/export/excel');$this->assertResponseIsSuccessful();$xml=$this->httpClient->getResponse()->getContent();$this->assertStringContainsString('One company bank',$xml);$this->assertStringNotContainsString('1200.00',$xml);$this->assertStringContainsString('Non affiché (banque partagée)',$xml);$this->httpClient->request('GET','/api/financial-accounts/export/pdf');$this->assertResponseIsSuccessful();$this->assertStringStartsWith('%PDF-',$this->httpClient->getResponse()->getContent());
    }
    public function testOneOpeningAndSharedFundsWhileManagerOnlySeesAgencyMovements(): void
    {
        $s=$this->create($this->scope());$this->assertSame('1200.00',$this->db()->fetchOne('SELECT SUM(opening_amount) FROM financial_account WHERE shared_bank_id=?',[$s['bank']['id']]));
        $this->spend($s);$this->assertResponseIsSuccessful();$this->login($s);
        $this->post('/api/financial-accounts/transfers',['sourceAccountId'=>(int)$s['channels'][$s['agency']->getId()],'targetAccountId'=>$s['cash']->getId(),'amount'=>'200.00','transferredAt'=>'2026-02-03T00:00:00Z','requestKey'=>'bank-to-local-cash','reason'=>'Actual transfer','confirmedActualTransfer'=>true]);$this->assertResponseIsSuccessful();
        $this->login($s,'manager');$this->httpClient->request('GET','/api/shared-bank-accounts/'.$s['bank']['id']);$this->assertResponseIsSuccessful();$this->assertSame('agency_movements',$this->body()['visibility']);$this->assertFalse($this->body()['balanceVisible']);$this->assertArrayNotHasKey('recordedBankBalance',$this->body());$this->assertArrayNotHasKey('agencyIds',$this->body());
        $this->httpClient->request('GET','/api/shared-bank-accounts/'.$s['bank']['id'].'/entries');$this->assertResponseIsSuccessful();$this->assertCount(1,$this->body()['data']);$this->assertSame('-200.00',$this->body()['data'][0]['amount']);$this->assertSame($s['agency']->getId(),$this->body()['data'][0]['agencyId']);
        $this->httpClient->request('GET','/api/financial-accounts/'.$s['channels'][$s['agency']->getId()]);$this->assertResponseIsSuccessful();foreach(['recordedBalance','openingAmount','currentOpeningAmount','openingVersion'] as $field)$this->assertArrayNotHasKey($field,$this->body());
        $this->httpClient->request('GET','/api/financial-accounts/'.$s['channels'][$s['agency']->getId()].'/entries');$this->assertResponseIsSuccessful();$this->assertCount(1,$this->body()['data']);
        $this->grant($s);$this->assertResponseIsSuccessful();$this->login($s,'manager');$this->httpClient->request('GET','/api/shared-bank-accounts/'.$s['bank']['id']);$this->assertResponseIsSuccessful();$this->assertSame('700.00',$this->body()['recordedBankBalance']);$this->assertSame('full_bank',$this->body()['visibility']);
        $this->httpClient->request('GET','/api/shared-bank-accounts/'.$s['bank']['id'].'/entries?limit=2');$this->assertResponseIsSuccessful();$this->assertSame(4,$this->body()['meta']['total']);$this->assertCount(2,$this->body()['data']);
        $this->grant($s,1,false);$this->assertResponseIsSuccessful();$this->login($s,'manager');$this->httpClient->request('GET','/api/shared-bank-accounts/'.$s['bank']['id']);$this->assertResponseIsSuccessful();$this->assertFalse($this->body()['balanceVisible']);
    }
    public function testFullGrantIsPerBankAndOwnerOrPlatformHasNoImplicitTenantBankView(): void
    {
        $s=$this->create($this->scope());$other=$this->create($s,['requestKey'=>'another-company-bank']);$otherId=(int)$this->db()->fetchOne('SELECT MAX(id) FROM shared_bank_account');$this->grant($s);$this->assertResponseIsSuccessful();
        $this->login($s,'manager');$this->httpClient->request('GET','/api/shared-bank-accounts/'.$otherId);$this->assertResponseIsSuccessful();$this->assertFalse($this->body()['balanceVisible']);
        $this->login($s);$this->httpClient->request('GET','/api/shared-bank-accounts/'.$s['bank']['id']);$this->assertResponseIsSuccessful();$this->assertFalse($this->body()['balanceVisible']);
        $this->login($s,'admin');$this->httpClient->request('GET','/api/shared-bank-accounts/'.$s['bank']['id']);$this->assertResponseStatusCodeSame(404);
    }
    public function testScopedOptionsSearchAndHistoryDoNotExposeOtherAgenciesOrOpening(): void
    {
        $s=$this->create($this->scope());$this->login($s,'manager');$this->httpClient->request('GET','/api/shared-bank-accounts');$this->assertResponseIsSuccessful();$this->assertSame(1,$this->body()['meta']['total']);$this->assertFalse($this->body()['data'][0]['fullVisibility']);
        $this->httpClient->request('GET','/api/financial-accounts');$this->assertResponseIsSuccessful();foreach($this->body()['data'] as $row)if($row['shared'])$this->assertArrayNotHasKey('recordedBalance',$row);
        $this->httpClient->request('GET','/api/financial-accounts/receiving-options');$this->assertResponseIsSuccessful();$this->assertContains($s['bank']['id'],array_column($this->body()['data'],'sharedBankId'));
        $this->httpClient->request('GET','/api/financial-accounts/'.$s['channels'][$s['other']->getId()]);$this->assertResponseStatusCodeSame(404);
        $this->httpClient->setServerParameter('HTTP_X_AGENCY_ID',(string)$s['other']->getId());$this->httpClient->request('GET','/api/shared-bank-accounts');$this->assertResponseStatusCodeSame(404);
    }
    public function testCreationRetryAndConflictingReuseDoNotDuplicateOpening(): void
    {
        $s=$this->create($this->scope());$before=$this->db()->fetchAllAssociative('SELECT * FROM financial_account_entry ORDER BY id');$this->post('/api/shared-bank-accounts',$this->definition($s));$this->assertResponseIsSuccessful();$this->assertSame($s['bank'],$this->body());$this->assertSame($before,$this->db()->fetchAllAssociative('SELECT * FROM financial_account_entry ORDER BY id'));
        $this->post('/api/shared-bank-accounts',$this->definition($s,['openingAmount'=>'1300.00']));$this->assertResponseStatusCodeSame(409);
    }
    #[DataProvider('invalidDefinitions')]
    public function testStrictCreationRejectsInvalidOrCrossCompanyDefinition(string $kind): void
    {
        $s=$this->scope();$extra=match($kind){'foreign'=>['agencyIds'=>[$s['agency']->getId(),$s['foreign']->getId()]],'duplicate'=>['agencyIds'=>[$s['agency']->getId(),$s['agency']->getId()]],'single'=>['agencyIds'=>[$s['agency']->getId()]],'negative'=>['openingAmount'=>'-1.00'],'kind'=>['kind'=>'cash'],'injected'=>['companyId'=>1],'future'=>['openedAt'=>'2099-01-01T00:00:00Z']};
        $this->post('/api/shared-bank-accounts',$this->definition($s,$extra));$this->assertResponseStatusCodeSame($kind==='foreign'?404:422);$this->assertSame(0,(int)$this->db()->fetchOne('SELECT COUNT(*) FROM shared_bank_account'));
    }
    public static function invalidDefinitions(): iterable { foreach(['foreign','duplicate','single','negative','kind','injected','future'] as $kind)yield [$kind]; }
    public function testCreationRequiresAccountAuthorityInEveryAgencyAndCannotBeDelegatedByOwner(): void
    {
        $s=$this->scope();$this->login($s,'manager');$this->post('/api/shared-bank-accounts',$this->definition($s));$this->assertResponseStatusCodeSame(403);
        $this->login($s);$this->httpClient->request('PUT','/api/platform/companies/'.$s['company']->getId().'/shared-bank-accounts/1/members/'.$s['member']->getId(),server:['CONTENT_TYPE'=>'application/json'],content:json_encode(['enabled'=>true,'expectedVersion'=>0,'reason'=>'Owner attempt']));$this->assertResponseStatusCodeSame(403);
    }
    public function testSharedFundsAreNotDuplicatedAndInsufficientGlobalFundsRollBack(): void
    {
        $s=$this->create($this->scope());$this->spend($s,'other','800.00','first-expense');$this->assertResponseIsSuccessful();$this->spend($s,'agency','500.00','second-expense');$this->assertResponseStatusCodeSame(409);$this->assertSame(1,(int)$this->db()->fetchOne('SELECT COUNT(*) FROM expense_payment_receipt'));
    }
    public function testSharedBankCannotBeArchivedOrOpeningCorrectedThroughOneAgency(): void
    {
        $s=$this->create($this->scope());$id=$s['channels'][$s['agency']->getId()];$this->post('/api/financial-accounts/'.$id.'/archive',['requestKey'=>'archive-one-channel','expectedVersion'=>1,'reason'=>'Wrong scope']);$this->assertResponseStatusCodeSame(409);
        $this->db()->executeStatement('INSERT INTO agency_membership (membership_id,bureau_id,roles,allowed_permissions,denied_permissions,active) VALUES (?,?,?, ?,?,1)',[$s['member']->getId(),$s['agency']->getId(),'[]','["financial.account_correct_opening"]','[]']);
        $this->post('/api/financial-accounts/'.$id.'/opening-corrections',['requestKey'=>'correct-one-channel','expectedVersion'=>1,'newAmount'=>'0.00','correctedAt'=>'2026-02-01T00:00:00Z','reason'=>'Wrong scope']);$this->assertResponseStatusCodeSame(409);
    }
    public function testGrantStaleVersionForeignMembershipAndFinancialDenialRemainEnforced(): void
    {
        $s=$this->create($this->scope());$this->grant($s);$this->assertResponseIsSuccessful();$this->grant($s,0,false);$this->assertResponseStatusCodeSame(409);
        $this->db()->update('agency_membership',['denied_permissions'=>'["report.financial_view"]'],['id'=>$s['assignment']->getId()]);$this->login($s,'manager');$this->httpClient->request('GET','/api/shared-bank-accounts/'.$s['bank']['id']);$this->assertResponseStatusCodeSame(403);
        $this->db()->update('company_membership',['company_id'=>$s['foreign']->getCompany()->getId()],['id'=>$s['managerMember']->getId()]);$this->grant($s,1,false);$this->assertResponseStatusCodeSame(404);$this->assertSame(1,(int)$this->db()->fetchOne('SELECT enabled FROM shared_bank_access'));
    }
    #[DataProvider('corruptions')]
    public function testBrokenOtherAgencyChannelBlocksGlobalReadsAndSpending(string $kind): void
    {
        $s=$this->create($this->scope());$this->grant($s);$this->assertResponseIsSuccessful();$id=$s['channels'][$s['other']->getId()];
        if($kind==='opening'){$this->db()->update('financial_account',['opening_amount'=>'100.00'],['id'=>$id]);$this->db()->update('financial_account_entry',['amount'=>'100.00'],['account_id'=>$id]);}
        elseif($kind==='missing')$this->db()->update('financial_account',['shared_bank_id'=>null],['id'=>$id]);
        elseif($kind==='company')$this->db()->update('financial_account',['company_id'=>$s['foreign']->getCompany()->getId()],['id'=>$id]);
        else $this->db()->update('financial_account_entry',['bureau_id'=>$s['agency']->getId()],['account_id'=>$id]);
        $this->login($s,'manager');$this->httpClient->request('GET','/api/shared-bank-accounts/'.$s['bank']['id']);$this->assertResponseStatusCodeSame(409);
        $this->spend($s,'agency','100.00','broken-bank-expense');$this->assertResponseStatusCodeSame(409);$this->assertSame(0,(int)$this->db()->fetchOne('SELECT COUNT(*) FROM expense_payment_receipt'));
    }
    public static function corruptions(): iterable { foreach(['opening','missing','company','entry'] as $kind)yield [$kind]; }
    public function testCreationAuditFailureRollsBackBankChannelsAndOpening(): void
    {
        $s=$this->scope();$em=self::getContainer()->get('doctrine')->getManager();$user=$em->find(Utilisateur::class,$s['user']->getId());$em->getEventManager()->addEventListener(['onFlush'],new class{
            public function onFlush(\Doctrine\ORM\Event\OnFlushEventArgs $event):void{foreach($event->getObjectManager()->getUnitOfWork()->getScheduledEntityInsertions() as $x)if($x instanceof ActivityLog&&$x->getEntityType()==='SharedBankAccount')throw new \RuntimeException('Bank audit unavailable');}
        });
        $request=Request::create('/shared-bank','POST',server:['HTTP_X_COMPANY_ID'=>$s['company']->getId(),'HTTP_X_AGENCY_ID'=>$s['agency']->getId()],content:json_encode($this->definition($s)));
        try{self::getContainer()->get(\App\Service\WorkspaceSharedBanks::class)->create($user,$request);$this->fail('Audit ignored');}catch(\RuntimeException $e){$this->assertSame('Bank audit unavailable',$e->getMessage());}
        $this->assertSame(0,(int)$this->db()->fetchOne('SELECT COUNT(*) FROM shared_bank_account'));$this->assertSame(1,(int)$this->db()->fetchOne('SELECT COUNT(*) FROM financial_account'));$this->assertSame(1,(int)$this->db()->fetchOne('SELECT COUNT(*) FROM financial_account_entry'));
    }
    public function testGrantAuditFailureRollsBackVisibility(): void
    {
        $s=$this->create($this->scope());$this->login($s,'admin');$em=self::getContainer()->get('doctrine')->getManager();$actor=$em->find(Utilisateur::class,$s['admin']->getId());$em->getEventManager()->addEventListener(['onFlush'],new class{
            public function onFlush(\Doctrine\ORM\Event\OnFlushEventArgs $event):void{foreach($event->getObjectManager()->getUnitOfWork()->getScheduledEntityInsertions() as $x)if($x instanceof ActivityLog&&$x->getEntityType()==='SharedBankAccess')throw new \RuntimeException('Grant audit unavailable');}
        });$request=Request::create('/grant','PUT',content:json_encode(['enabled'=>true,'expectedVersion'=>0,'reason'=>'Reviewed grant']));
        try{self::getContainer()->get(\App\Service\WorkspaceSharedBanks::class)->provision($actor,$request,$s['company']->getId(),$s['bank']['id'],$s['managerMember']->getId());$this->fail('Audit ignored');}catch(\RuntimeException $e){$this->assertSame('Grant audit unavailable',$e->getMessage());}$this->assertSame(0,(int)$this->db()->fetchOne('SELECT COUNT(*) FROM shared_bank_access'));
    }
    public function testMigrationCannotDiscardSharedBankHistory(): void
    {
        $this->create($this->scope());require_once dirname(__DIR__,2).'/src/Migrations/Version20261222130000.php';$migration=new \DoctrineMigrations\Version20261222130000($this->db(),new \Psr\Log\NullLogger());$this->expectException(\Doctrine\Migrations\Exception\AbortMigration::class);$migration->down(new \Doctrine\DBAL\Schema\Schema());
    }
    public function testCommittedOtherAgencySpendOverridesOlderSnapshot(): void
    {
        $s=$this->scope();$target=new FinancialAccount($s['other'],$s['company']->getId(),$s['user']->getId(),['requestKey'=>'other-cash-start','name'=>'Cash B','kind'=>'cash','openingAmount'=>'0.00','openedAt'=>new \DateTimeImmutable('2026-01-01T00:00:00Z'),'reason'=>'No cash']);$this->em->persist($target);$this->em->persist(new FinancialAccountEntry($target,$s['user']->getId()));$this->em->flush();$s=$this->create($s);
        $first=$this->db();$second=\Doctrine\DBAL\DriverManager::getConnection($first->getParams());\App\Tests\Support\TestDatabaseGuard::assertSafe($second,'test');$em=self::getContainer()->get('doctrine')->getManager();$user=$em->find(Utilisateur::class,$s['user']->getId());$first->beginTransaction();
        try{
            $this->assertSame(0,(int)$first->fetchOne('SELECT COUNT(*) FROM financial_account_transfer'));$second->beginTransaction();$key='committed-other-agency-spend';$at=gmdate('Y-m-d H:i:s');$entries=[];$source=(int)$s['channels'][$s['other']->getId()];
            foreach([[$source,'account_transfer_out',':out','-1000.00'],[$target->getId(),'account_transfer_in',':in','1000.00']] as [$account,$kind,$suffix,$amount]){$second->insert('financial_account_entry',['account_id'=>$account,'company_id'=>$s['company']->getId(),'bureau_id'=>$s['other']->getId(),'entry_key'=>'transfer:'.hash('sha256',$key).$suffix,'kind'=>$kind,'amount'=>$amount,'occurred_at'=>'2026-02-01 00:00:00','recorded_at'=>$at,'actor_user_id'=>$s['user']->getId(),'reason'=>'Actual other agency transfer']);$entries[]=(int)$second->lastInsertId();}
            $second->insert('financial_account_transfer',['source_account_id'=>$source,'target_account_id'=>$target->getId(),'outgoing_entry_id'=>$entries[0],'incoming_entry_id'=>$entries[1],'company_id'=>$s['company']->getId(),'bureau_id'=>$s['other']->getId(),'actor_user_id'=>$s['user']->getId(),'request_key'=>$key,'reason'=>'Actual other agency transfer','amount'=>'1000.00','transferred_at'=>'2026-02-01 00:00:00','recorded_at'=>$at]);$second->commit();$this->assertSame(0,(int)$first->fetchOne('SELECT COUNT(*) FROM financial_account_transfer'));
            $request=Request::create('/transfers','POST',server:['HTTP_X_COMPANY_ID'=>$s['company']->getId(),'HTTP_X_AGENCY_ID'=>$s['agency']->getId()],content:json_encode(['sourceAccountId'=>(int)$s['channels'][$s['agency']->getId()],'targetAccountId'=>$s['cash']->getId(),'amount'=>'300.00','transferredAt'=>'2026-02-02T00:00:00Z','requestKey'=>'stale-global-funds-spend','reason'=>'Actual transfer','confirmedActualTransfer'=>true]));
            try{self::getContainer()->get(\App\Service\WorkspaceAccountTransfers::class)->record($user,$request);$this->fail('Stale global funds accepted');}catch(\Symfony\Component\HttpKernel\Exception\ConflictHttpException $e){$this->assertStringContainsString('funds',$e->getMessage());}
        }finally{while($first->isTransactionActive())$first->rollBack();$second->close();}$this->assertSame(1,(int)$first->fetchOne('SELECT COUNT(*) FROM financial_account_transfer'));
    }
    public function testOrdinaryOpeningRetryCannotProbeSharedOpeningDefinition(): void
    {
        $s=$this->create($this->scope());$d=$this->definition($s);unset($d['agencyIds']);$d['requestKey']='shared-bank-'.$s['bank']['id'].'-'.$s['agency']->getId();$d['kind']='bank';
        foreach(['1200.00','1300.00'] as $amount){$d['openingAmount']=$amount;$this->post('/api/financial-accounts',$d);$this->assertResponseStatusCodeSame(409);}
        $this->assertSame(3,(int)$this->db()->fetchOne('SELECT COUNT(*) FROM financial_account'));
    }
    public function testSharedRentalCollectionAndVoidRetainAgencyProofWithoutExposingBankBalance(): void
    {
        $s=$this->scope();$client=$this->makeClientEntity('Shared bank customer');$client->setBureau($s['agency']);$car=$this->makeVoiture($s['agency'],'SHARED-RENTAL');$car->setPrixJour('300.00');$r=$this->makeReservation($car,$client,'pending');
        $r->setBureau($s['agency'])->setWorkspaceDraftVersion(1)->setPrixParJour('300.00')->setTotal('0.00')->setMontantPaye('0.00')->setDateDebut(new \DateTimeImmutable('2030-01-10 10:00'))->setDateFin(new \DateTimeImmutable('2030-01-12 10:00'));$this->em->flush();$s=$this->create($s);$url='/api/reservation/'.$r->getId();
        $this->post($url.'/pricing-preview',['expectedVersion'=>1]);$this->assertResponseIsSuccessful();$quote=$this->body();
        $this->post($url.'/accept-price',['expectedVersion'=>1,'reviewedQuote'=>$quote,'reason'=>'Reviewed price']);$this->assertResponseIsSuccessful();$price=$this->body()['id'];
        $this->post($url.'/follow-ups',['expectedVersion'=>2,'outcome'=>'customer_approved','acceptedPriceId'=>$price]);$this->assertResponseStatusCodeSame(201);$decision=$this->body()['id'];
        $this->post($url.'/confirm',['expectedVersion'=>3,'acceptedPriceId'=>$price,'customerDecisionId'=>$decision,'reason'=>'Confirmed']);$this->assertResponseIsSuccessful();
        $this->post($url.'/payments',['expectedVersion'=>4,'requestKey'=>'shared-bank-rental-payment','accountId'=>(int)$s['channels'][$s['agency']->getId()],'amount'=>'300.00','receivedAt'=>'2026-02-01T10:00:00Z','reason'=>'Actual customer advance']);$this->assertResponseIsSuccessful();$receipt=$this->body();$this->assertArrayNotHasKey('recordedBalance',$receipt);$this->assertSame($s['agency']->getId(),(int)$this->db()->fetchOne('SELECT bureau_id FROM rental_payment_receipt WHERE id=?',[$receipt['id']]));
        $this->grant($s);$this->assertResponseIsSuccessful();$this->login($s,'manager');$this->httpClient->request('GET','/api/shared-bank-accounts/'.$s['bank']['id']);$this->assertResponseIsSuccessful();$this->assertSame('1500.00',$this->body()['recordedBankBalance']);
        $this->login($s);$this->post($url.'/payments/'.$receipt['id'].'/void',['expectedVersion'=>5,'requestKey'=>'shared-bank-payment-void','reason'=>'Advance was entered by mistake']);$this->assertResponseIsSuccessful();$this->assertSame('0.00',$this->body()['actualCustomerRefund']);
        $this->login($s,'manager');$this->httpClient->request('GET','/api/shared-bank-accounts/'.$s['bank']['id']);$this->assertResponseIsSuccessful();$this->assertSame('1200.00',$this->body()['recordedBankBalance']);
    }
    public function testPlatformCanReloadCurrentGrantVersionWithoutReadingBankMoney(): void
    {
        $s=$this->create($this->scope());$url='/api/platform/companies/'.$s['company']->getId().'/shared-bank-accounts/'.$s['bank']['id'].'/members/'.$s['managerMember']->getId();
        $this->login($s,'admin');$this->httpClient->request('GET',$url);$this->assertResponseIsSuccessful();$this->assertSame(['bankId'=>$s['bank']['id'],'membershipId'=>$s['managerMember']->getId(),'enabled'=>false,'version'=>0],$this->body());
        $this->grant($s);$this->assertResponseIsSuccessful();$this->httpClient->request('GET',$url);$this->assertResponseIsSuccessful();$this->assertTrue($this->body()['enabled']);$this->assertSame(1,$this->body()['version']);$this->assertArrayNotHasKey('recordedBankBalance',$this->body());
        $this->login($s,'user');$this->httpClient->request('GET',$url);$this->assertResponseStatusCodeSame(403);
    }
}
