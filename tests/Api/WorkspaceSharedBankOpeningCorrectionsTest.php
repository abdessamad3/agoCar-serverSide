<?php
declare(strict_types=1);
namespace App\Tests\Api;
use App\Entity\{ActivityLog,Bureau,FinancialAccount,FinancialAccountEntry,Utilisateur};
use App\Tests\Support\WorkspaceFixtures;
use PHPUnit\Framework\Attributes\DataProvider;
use Symfony\Component\HttpFoundation\Request;

final class WorkspaceSharedBankOpeningCorrectionsTest extends ApiTestCase
{
    use WorkspaceFixtures;
    private function body(): array { return json_decode($this->httpClient->getResponse()->getContent(),true); }
    private function post(string $path,array $data): void { $this->httpClient->request('POST',$path,server:['CONTENT_TYPE'=>'application/json'],content:json_encode((object)$data)); }
    private function scope(bool $full=true,bool $action=true): array
    {
        $company=$this->company('Shared opening');$agency=$this->agency($company,'A');$other=$this->agency($company,'B');$foreign=$this->agency($this->company('Foreign'),'Outside');
        $user=$this->makeUser('shared-opening@test.local',['ROLE_USER'],$foreign);$member=$this->member($company,$user,true);$assignment=$this->assign($member,$agency,['accountant']);$targetAssignment=$this->assign($member,$other,['accountant']);if($action)foreach([$assignment,$targetAssignment] as $a)$a->setAllowedPermissions(['financial.account_correct_opening']);
        $limited=$this->makeUser('shared-opening-limited@test.local',['ROLE_USER'],$foreign);$limitedMember=$this->member($company,$limited);$this->assign($limitedMember,$agency,['manager']);$admin=$this->makeUser('shared-opening-admin@test.local',['ROLE_PLATFORM_ADMIN'],$foreign);
        $cash=new FinancialAccount($agency,$company->getId(),$user->getId(),['requestKey'=>'shared-opening-cash','name'=>'Separate cash','kind'=>'cash','openingAmount'=>'1000.00','openedAt'=>new \DateTimeImmutable('2026-01-01T00:00:00Z'),'reason'=>'Actual cash funds']);$this->em->persist($cash);$this->em->persist(new FinancialAccountEntry($cash,$user->getId()));$this->em->flush();
        $this->authenticate($this->token($user));$this->httpClient->setServerParameter('HTTP_X_COMPANY_ID',(string)$company->getId());$this->httpClient->setServerParameter('HTTP_X_AGENCY_ID',(string)$agency->getId());
        $definition=['requestKey'=>'shared-opening-bank','name'=>'One company bank','openingAmount'=>'2000.00','openedAt'=>'2026-01-01T00:00:00Z','reason'=>'Actual initial bank funds','agencyIds'=>[$agency->getId(),$other->getId()]];$this->post('/api/shared-bank-accounts',$definition);$this->assertResponseIsSuccessful();$bank=$this->body();$channels=$this->db()->fetchAllKeyValue('SELECT bureau_id,id FROM financial_account WHERE shared_bank_id=?',[$bank['id']]);$s=compact('company','agency','other','foreign','user','member','assignment','targetAssignment','limited','limitedMember','admin','cash','bank','channels','definition');
        if($full){$this->login($s,'admin');$this->httpClient->request('PUT','/api/platform/companies/'.$company->getId().'/shared-bank-accounts/'.$bank['id'].'/members/'.$member->getId(),server:['CONTENT_TYPE'=>'application/json'],content:json_encode(['enabled'=>true,'expectedVersion'=>0,'reason'=>'Explicit full bank review']));$this->assertResponseIsSuccessful();$this->login($s);}return $s;
    }
    private function login(array $s,string $who='user',string $agency='agency'): void { $em=self::getContainer()->get('doctrine')->getManager();$this->authenticate($this->token($em->find(Utilisateur::class,$s[$who]->getId())));$this->httpClient->setServerParameter('HTTP_X_AGENCY_ID',(string)$s[$agency]->getId()); }
    private function payload(array $extra=[]): array { return array_replace(['expectedVersion'=>1,'requestKey'=>'correct-shared-opening','newAmount'=>'1800.00','correctedAt'=>'2026-02-01T00:00:00Z','reason'=>'Original bank opening was entered incorrectly'],$extra); }
    private function correct(array $s,array $extra=[]): void { $this->post('/api/shared-bank-accounts/'.$s['bank']['id'].'/opening-corrections',$this->payload($extra)); }
    private function show(array $s): void { $this->httpClient->request('GET','/api/shared-bank-accounts/'.$s['bank']['id']); }
    private function spend(array $s,string $amount): void
    {
        $this->login($s,'user','other');$this->post('/api/expenses',['requestKey'=>'shared-opening-expense','amount'=>$amount,'category'=>'repair','incurredAt'=>'2026-01-15T00:00:00Z']);$this->assertResponseIsSuccessful();$expense=$this->body()['expenseId'];$this->post('/api/expenses/'.$expense.'/payments',['expectedVersion'=>1,'requestKey'=>'shared-opening-expense-payment','accountId'=>(int)$s['channels'][$s['other']->getId()],'amount'=>$amount,'paidAt'=>'2026-01-16T00:00:00Z','reason'=>'Actual supplier payment','confirmedActualPayment'=>true]);$this->assertResponseIsSuccessful();$this->login($s);
    }
    public function testCorrectionFromOtherAgencyPostsOneDeltaToOriginalOpeningAndPreservesOriginal(): void
    {
        $s=$this->scope();$before=$this->db()->fetchAllAssociative("SELECT * FROM financial_account_entry WHERE kind='opening_balance' ORDER BY id");$definition=$this->db()->fetchOne('SELECT definition FROM shared_bank_account WHERE id=?',[$s['bank']['id']]);$this->login($s,'user','other');$this->correct($s);$this->assertResponseIsSuccessful();$first=$this->body();
        $this->assertSame('-200.00',$first['adjustmentAmount']);$this->assertSame((int)$s['channels'][$s['agency']->getId()],$first['accountId']);$this->assertSame($s['agency']->getId(),$first['agencyId']);$this->assertSame('whole_shared_bank',$first['scope']);$this->assertSame('0.00',$first['newOperatingExpense']);$this->assertSame('0.00',$first['newRentalRevenue']);
        $this->assertSame($before,$this->db()->fetchAllAssociative("SELECT * FROM financial_account_entry WHERE kind='opening_balance' ORDER BY id"));$this->assertSame($definition,$this->db()->fetchOne('SELECT definition FROM shared_bank_account WHERE id=?',[$s['bank']['id']]));$this->assertSame(1,(int)$this->db()->fetchOne("SELECT COUNT(*) FROM financial_account_entry WHERE kind='opening_correction'"));foreach(['paiement','depense'] as $table)$this->assertSame(0,(int)$this->db()->fetchOne('SELECT COUNT(*) FROM '.$table));
        $this->show($s);$this->assertResponseIsSuccessful();$this->assertSame('2000.00',$this->body()['originalOpeningAmount']);$this->assertSame('1800.00',$this->body()['currentOpeningAmount']);$this->assertSame('1800.00',$this->body()['recordedBankBalance']);$this->assertSame(2,$this->body()['openingVersion']);$this->assertSame(1,$this->body()['bankVersion']);
        $this->correct($s,['expectedVersion'=>2,'requestKey'=>'later-shared-opening-correction','newAmount'=>'1900.00']);$this->assertResponseIsSuccessful();$this->assertSame('100.00',$this->body()['adjustmentAmount']);$this->correct($s,['newAmount'=>'1800','correctedAt'=>'2026-02-01T01:00:00+01:00']);$this->assertResponseIsSuccessful();$this->assertSame($first,$this->body());
        $this->httpClient->request('GET','/api/shared-bank-accounts/'.$s['bank']['id'].'/opening-corrections?limit=1');$this->assertResponseIsSuccessful();$this->assertSame(2,$this->body()['meta']['total']);$this->assertCount(1,$this->body()['data']);$this->assertSame('1900.00',$this->body()['bank']['recordedBankBalance']);
    }
    public function testOwnerOrAccountantDefaultsDoNotGrantCorrectionAndBothAgencyGrantsAreRequired(): void
    {
        $s=$this->scope(true,false);$this->correct($s);$this->assertResponseStatusCodeSame(403);$this->db()->update('agency_membership',['allowed_permissions'=>'["financial.account_correct_opening"]'],['id'=>$s['assignment']->getId()]);$this->correct($s);$this->assertResponseStatusCodeSame(403);$this->db()->update('agency_membership',['allowed_permissions'=>'["financial.account_correct_opening"]'],['id'=>$s['targetAssignment']->getId()]);$this->correct($s);$this->assertResponseIsSuccessful();$this->db()->update('agency_membership',['denied_permissions'=>'["financial.account_correct_opening"]'],['id'=>$s['targetAssignment']->getId()]);$this->correct($s);$this->assertResponseStatusCodeSame(403);$this->assertSame(1,(int)$this->db()->fetchOne('SELECT COUNT(*) FROM shared_bank_opening_correction'));
    }
    public function testFullVisibilityIsIndependentAndLimitedViewsHideOpeningAndCorrectionEntries(): void
    {
        $s=$this->scope(false,true);$this->correct($s);$this->assertResponseStatusCodeSame(403);$this->login($s,'limited');$this->show($s);$this->assertResponseIsSuccessful();foreach(['originalOpeningAmount','currentOpeningAmount','openingVersion','recordedBankBalance'] as $field)$this->assertArrayNotHasKey($field,$this->body());$this->httpClient->request('GET','/api/shared-bank-accounts/'.$s['bank']['id'].'/opening-corrections');$this->assertResponseStatusCodeSame(403);
    }
    public function testLimitedMovementViewsCannotReadPrimaryOpeningCorrectionAfterItIsRecorded(): void
    {
        $s=$this->scope();$this->correct($s);$this->assertResponseIsSuccessful();$this->login($s,'limited');$this->httpClient->request('GET','/api/shared-bank-accounts/'.$s['bank']['id'].'/entries');$this->assertResponseIsSuccessful();$this->assertSame([],$this->body()['data']);$this->httpClient->request('GET','/api/financial-accounts/'.$s['channels'][$s['agency']->getId()].'/entries');$this->assertResponseIsSuccessful();$this->assertSame([],$this->body()['data']);$this->httpClient->request('GET','/api/financial-accounts/'.$s['channels'][$s['agency']->getId()]);$this->assertResponseIsSuccessful();$this->assertArrayNotHasKey('openingVersion',$this->body());$this->assertArrayNotHasKey('recordedBalance',$this->body());
    }
    public function testCorrectionCanRevealNegativeFundsAndActualDepositCanPartlyRestoreThem(): void
    {
        $s=$this->scope();$this->spend($s,'1900.00');$this->correct($s);$this->assertResponseIsSuccessful();$this->show($s);$this->assertResponseIsSuccessful();$this->assertSame('-100.00',$this->body()['recordedBankBalance']);
        $base=['sourceAccountId'=>$s['cash']->getId(),'targetAccountId'=>(int)$s['channels'][$s['agency']->getId()],'requestKey'=>'actual-deposit-after-opening-error','amount'=>'50.00','transferredAt'=>'2026-02-02T00:00:00Z','reason'=>'Actual deposit to restore funds','confirmedActualTransfer'=>true];$this->post('/api/financial-accounts/transfers',$base);$this->assertResponseIsSuccessful();$this->show($s);$this->assertResponseIsSuccessful();$this->assertSame('-50.00',$this->body()['recordedBankBalance']);
        $this->post('/api/financial-accounts/transfers',array_replace($base,['sourceAccountId'=>(int)$s['channels'][$s['agency']->getId()],'targetAccountId'=>$s['cash']->getId(),'requestKey'=>'cannot-spend-negative-bank','amount'=>'1.00']));$this->assertResponseStatusCodeSame(409);$this->assertSame(1,(int)$this->db()->fetchOne('SELECT COUNT(*) FROM financial_account_transfer'));
    }
    public function testArchivedBankRejectsNewCorrectionsButOriginalRetryAndHistoryRemainAvailable(): void
    {
        $s=$this->scope();$this->correct($s,['newAmount'=>'0.00']);$this->assertResponseIsSuccessful();$proof=$this->body();$this->post('/api/shared-bank-accounts/'.$s['bank']['id'].'/archive',['expectedVersion'=>1,'requestKey'=>'archive-corrected-bank','reason'=>'Actual opening was zero']);$this->assertResponseIsSuccessful();$this->correct($s,['newAmount'=>'0.00']);$this->assertResponseIsSuccessful();$this->assertSame($proof,$this->body());$this->correct($s,['expectedVersion'=>2,'requestKey'=>'no-archived-opening-change','newAmount'=>'100.00']);$this->assertResponseStatusCodeSame(409);
        $this->httpClient->request('GET','/api/shared-bank-accounts/'.$s['bank']['id'].'/opening-corrections');$this->assertResponseIsSuccessful();$this->assertSame('archived',$this->body()['bank']['status']);$this->assertSame('0.00',$this->body()['bank']['currentOpeningAmount']);
    }
    #[DataProvider('invalidInputs')]
    public function testStrictInputVersionAndNoOpCannotCreateCorrection(array $extra,int $status): void
    {
        $s=$this->scope();$this->correct($s,$extra);$this->assertResponseStatusCodeSame($status);$this->assertSame(0,(int)$this->db()->fetchOne('SELECT COUNT(*) FROM financial_opening_correction'));
    }
    public static function invalidInputs(): iterable { foreach([['newAmount'=>'-1.00'],['newAmount'=>'1.001'],['newAmount'=>1.2],['newAmount'=>null],['expectedVersion'=>'1'],['expectedVersion'=>0],['requestKey'=>'x'],['reason'=>' '],['accountId'=>1],['companyId'=>1],['correctedAt'=>'2099-01-01T00:00:00Z']] as $extra)yield [$extra,422];yield [['expectedVersion'=>2],409];yield [['newAmount'=>'2000.00'],409];yield [['correctedAt'=>'2025-12-31T00:00:00Z'],409]; }
    #[DataProvider('corruptions')]
    public function testParentChildOrLedgerCorruptionBlocksWholeBankAndLimitedChannelReads(string $kind): void
    {
        $s=$this->scope();$this->correct($s);$this->assertResponseIsSuccessful();$proof=$this->body();
        if($kind==='parent')$this->db()->delete('shared_bank_opening_correction',['id'=>$proof['id']]);elseif($kind==='snapshot')$this->db()->update('shared_bank_opening_correction',['snapshot'=>'{}'],['id'=>$proof['id']]);elseif($kind==='entry')$this->db()->update('financial_account_entry',['amount'=>'-201.00'],['id'=>$proof['ledgerEntryId']]);elseif($kind==='version')$this->db()->update('shared_bank_opening_correction',['source_version'=>3],['id'=>$proof['id']]);elseif($kind==='secondary')$this->db()->update('financial_opening_correction',['account_id'=>$s['channels'][$s['other']->getId()]],['id'=>$proof['channelCorrectionId']]);else $this->db()->update('financial_opening_correction',['request_key'=>'unbound-channel-correction'],['id'=>$proof['channelCorrectionId']]);
        $this->show($s);$this->assertResponseStatusCodeSame(409);$this->login($s,'limited');$this->httpClient->request('GET','/api/financial-accounts/'.$s['channels'][$s['agency']->getId()]);$this->assertResponseStatusCodeSame(409);
    }
    public static function corruptions(): iterable { foreach(['parent','snapshot','entry','version','key','secondary'] as $kind)yield [$kind]; }
    public function testAuditFailureRollsBackParentChildAndDelta(): void
    {
        $s=$this->scope();$em=self::getContainer()->get('doctrine')->getManager();$user=$em->find(Utilisateur::class,$s['user']->getId());$em->getEventManager()->addEventListener(['onFlush'],new class{public function onFlush(\Doctrine\ORM\Event\OnFlushEventArgs $event):void{foreach($event->getObjectManager()->getUnitOfWork()->getScheduledEntityInsertions() as $x)if($x instanceof ActivityLog&&$x->getEntityType()==='SharedBankOpeningCorrection')throw new \RuntimeException('Shared opening audit unavailable');}});$request=Request::create('/correct','POST',server:['HTTP_X_COMPANY_ID'=>$s['company']->getId(),'HTTP_X_AGENCY_ID'=>$s['agency']->getId()],content:json_encode($this->payload()));
        try{self::getContainer()->get(\App\Service\WorkspaceSharedBankOpeningCorrections::class)->record($user,$request,$s['bank']['id']);$this->fail('Audit ignored');}catch(\RuntimeException $e){$this->assertSame('Shared opening audit unavailable',$e->getMessage());}foreach(['shared_bank_opening_correction','financial_opening_correction'] as $table)$this->assertSame(0,(int)$this->db()->fetchOne('SELECT COUNT(*) FROM '.$table));$this->assertSame(3,(int)$this->db()->fetchOne('SELECT COUNT(*) FROM financial_account_entry'));
    }
    public function testActualRentalCollectionCanPartlyRestoreNegativeSharedBankFunds(): void
    {
        $s=$this->scope();$this->em=self::getContainer()->get('doctrine')->getManager();$agency=$this->em->find(Bureau::class,$s['agency']->getId());$client=$this->makeClientEntity('Actual advance payer');$client->setBureau($agency);$car=$this->makeVoiture($agency,'NEGATIVE-SHARED-RENTAL');$car->setPrixJour('300.00');$r=$this->makeReservation($car,$client,'pending');$r->setBureau($agency)->setWorkspaceDraftVersion(1)->setPrixParJour('300.00')->setTotal('0.00')->setMontantPaye('0.00')->setDateDebut(new \DateTimeImmutable('2030-01-10 10:00'))->setDateFin(new \DateTimeImmutable('2030-01-12 10:00'));$this->em->flush();
        $this->spend($s,'1900.00');$this->correct($s);$this->assertResponseIsSuccessful();$url='/api/reservation/'.$r->getId();$this->post($url.'/pricing-preview',['expectedVersion'=>1]);$this->assertResponseIsSuccessful();$quote=$this->body();$this->post($url.'/accept-price',['expectedVersion'=>1,'reviewedQuote'=>$quote,'reason'=>'Reviewed']);$this->assertResponseIsSuccessful();$price=$this->body()['id'];$this->post($url.'/follow-ups',['expectedVersion'=>2,'outcome'=>'customer_approved','acceptedPriceId'=>$price]);$this->assertResponseStatusCodeSame(201);$decision=$this->body()['id'];$this->post($url.'/confirm',['expectedVersion'=>3,'acceptedPriceId'=>$price,'customerDecisionId'=>$decision,'reason'=>'Confirmed']);$this->assertResponseIsSuccessful();
        $this->post($url.'/payments',['expectedVersion'=>4,'requestKey'=>'actual-negative-bank-advance','accountId'=>(int)$s['channels'][$s['agency']->getId()],'amount'=>'50.00','receivedAt'=>'2026-02-03T00:00:00Z','reason'=>'Actual customer advance']);$this->assertResponseIsSuccessful();$this->assertArrayNotHasKey('recordedBankBalance',$this->body());$this->show($s);$this->assertResponseIsSuccessful();$this->assertSame('-50.00',$this->body()['recordedBankBalance']);$this->assertSame('50.00',$this->db()->fetchOne('SELECT montant_paye FROM reservation WHERE id=?',[$r->getId()]));
    }
    #[DataProvider('concurrentChanges')]
    public function testCurrentSharedOpeningOrRevocationOverridesOlderSnapshot(string $kind): void
    {
        $s=$this->scope();$first=$this->db();$second=\Doctrine\DBAL\DriverManager::getConnection($first->getParams());\App\Tests\Support\TestDatabaseGuard::assertSafe($second,'test');$em=self::getContainer()->get('doctrine')->getManager();$user=$em->find(Utilisateur::class,$s['user']->getId());$first->beginTransaction();$parentId=null;
        try{
            $this->assertSame(0,(int)$first->fetchOne('SELECT COUNT(*) FROM shared_bank_opening_correction'));$second->beginTransaction();
            if($kind==='permission')$second->update('agency_membership',['denied_permissions'=>'["financial.account_correct_opening"]'],['id'=>$s['targetAssignment']->getId()]);
            elseif($kind==='visibility')$second->executeStatement('UPDATE shared_bank_access SET enabled=0,version=version+1 WHERE bank_id=? AND membership_id=?',[$s['bank']['id'],$s['member']->getId()]);
            else{
                $d=$this->payload();$at=gmdate('Y-m-d H:i:s');$primary=(int)$s['channels'][$s['agency']->getId()];$childKey='sbopen:'.hash('sha256',$s['bank']['id'].':'.$d['requestKey']);
                $second->insert('financial_account_entry',['account_id'=>$primary,'company_id'=>$s['company']->getId(),'bureau_id'=>$s['agency']->getId(),'entry_key'=>'opening-correction:1','kind'=>'opening_correction','amount'=>'-200.00','occurred_at'=>'2026-02-01 00:00:00','recorded_at'=>$at,'actor_user_id'=>$s['user']->getId(),'reason'=>$d['reason']]);$entry=(int)$second->lastInsertId();
                $second->insert('financial_opening_correction',['account_id'=>$primary,'entry_id'=>$entry,'company_id'=>$s['company']->getId(),'bureau_id'=>$s['agency']->getId(),'actor_user_id'=>$s['user']->getId(),'source_version'=>1,'request_key'=>$childKey,'reason'=>$d['reason'],'old_amount'=>'2000.00','new_amount'=>'1800.00','adjustment_amount'=>'-200.00','corrected_at'=>'2026-02-01 00:00:00','recorded_at'=>$at]);$child=(int)$second->lastInsertId();
                $snapshot=['id'=>$child,'accountId'=>$primary,'ledgerEntryId'=>$entry,'companyId'=>$s['company']->getId(),'agencyId'=>$s['agency']->getId(),'actorUserId'=>$s['user']->getId(),'sourceVersion'=>1,'requestVersion'=>2,'oldAmount'=>'2000.00','newAmount'=>'1800.00','adjustmentAmount'=>'-200.00','correctedAt'=>'2026-02-01T00:00:00+00:00','recordedAt'=>(new \DateTimeImmutable($at,new \DateTimeZone('UTC')))->format(DATE_ATOM),'reason'=>$d['reason'],'newOperatingExpense'=>'0.00','newRentalRevenue'=>'0.00'];
                $second->insert('shared_bank_opening_correction',['bank_id'=>$s['bank']['id'],'correction_id'=>$child,'company_id'=>$s['company']->getId(),'source_version'=>1,'request_key'=>$d['requestKey'],'snapshot'=>json_encode($snapshot)]);$parentId=(int)$second->lastInsertId();
            }$second->commit();$this->assertSame(0,(int)$first->fetchOne('SELECT COUNT(*) FROM shared_bank_opening_correction'));
            $request=Request::create('/correct','POST',server:['HTTP_X_COMPANY_ID'=>$s['company']->getId(),'HTTP_X_AGENCY_ID'=>$s['agency']->getId()],content:json_encode($this->payload($kind==='stale'?['requestKey'=>'different-stale-shared-opening']:[])));
            try{$result=self::getContainer()->get(\App\Service\WorkspaceSharedBankOpeningCorrections::class)->record($user,$request,$s['bank']['id']);if($kind!=='retry')$this->fail('Current shared opening or authority ignored');$this->assertSame($parentId,$result['id']);}
            catch(\Symfony\Component\HttpKernel\Exception\ConflictHttpException $e){if($kind!=='stale')throw $e;$this->assertNotSame('',$e->getMessage());}
            catch(\Symfony\Component\HttpKernel\Exception\AccessDeniedHttpException $e){if(!in_array($kind,['permission','visibility'],true))throw $e;$this->assertNotSame('',$e->getMessage());}
        }finally{while($first->isTransactionActive())$first->rollBack();$second->close();}$this->assertSame($parentId===null?0:1,(int)$first->fetchOne('SELECT COUNT(*) FROM shared_bank_opening_correction'));
    }
    public static function concurrentChanges(): iterable { foreach(['retry','stale','permission','visibility'] as $kind)yield [$kind]; }
    #[DataProvider('retainedEvidence')]
    public function testDowngradeCannotDiscardParentOrOrphanSharedOpening(bool $orphan): void
    {
        $s=$this->scope();$this->correct($s);$this->assertResponseIsSuccessful();if($orphan)$this->db()->executeStatement('DELETE FROM shared_bank_opening_correction');require_once dirname(__DIR__,2).'/src/Migrations/Version20261222160000.php';$migration=new \DoctrineMigrations\Version20261222160000($this->db(),new \Psr\Log\NullLogger());$this->expectException(\Doctrine\Migrations\Exception\AbortMigration::class);$migration->down(new \Doctrine\DBAL\Schema\Schema());
    }
    public static function retainedEvidence(): iterable { yield [false];yield [true]; }
    public function testEmptyMigrationReplayPreservesBankOriginalAndEntries(): void
    {
        $s=$this->scope();$before=$this->db()->fetchAllAssociative('SELECT * FROM financial_account_entry ORDER BY id');require_once dirname(__DIR__,2).'/src/Migrations/Version20261222160000.php';$db=$this->db();$down=new \DoctrineMigrations\Version20261222160000($db,new \Psr\Log\NullLogger());$down->down(new \Doctrine\DBAL\Schema\Schema());$up=new \DoctrineMigrations\Version20261222160000($db,new \Psr\Log\NullLogger());$up->up(new \Doctrine\DBAL\Schema\Schema());foreach($down->getSql() as $sql)$db->executeStatement($sql->getStatement());try{$this->assertSame($before,$db->fetchAllAssociative('SELECT * FROM financial_account_entry ORDER BY id'));}finally{foreach($up->getSql() as $sql)$db->executeStatement($sql->getStatement());}$this->show($s);$this->assertResponseIsSuccessful();$this->assertSame(1,$this->body()['openingVersion']);$this->assertSame('2000.00',$this->body()['currentOpeningAmount']);
    }
    public function testCorrectionCannotPushActualBankFundsBeyondSupportedLimits(): void
    {
        $s=$this->scope();$this->db()->update('financial_account',['opening_amount'=>'99999999.99'],['id'=>$s['cash']->getId()]);$this->db()->update('financial_account_entry',['amount'=>'99999999.99'],['account_id'=>$s['cash']->getId(),'kind'=>'opening_balance']);
        $this->post('/api/financial-accounts/transfers',['sourceAccountId'=>$s['cash']->getId(),'targetAccountId'=>(int)$s['channels'][$s['agency']->getId()],'amount'=>'99997999.99','requestKey'=>'actual-large-bank-deposit','transferredAt'=>'2026-02-02T00:00:00Z','reason'=>'Actual bank deposit','confirmedActualTransfer'=>true]);$this->assertResponseIsSuccessful();
        $this->correct($s,['newAmount'=>'2001.00']);$this->assertResponseStatusCodeSame(409);$this->assertSame(0,(int)$this->db()->fetchOne('SELECT COUNT(*) FROM shared_bank_opening_correction'));$this->show($s);$this->assertResponseIsSuccessful();$this->assertSame('99999999.99',$this->body()['recordedBankBalance']);
    }
}
