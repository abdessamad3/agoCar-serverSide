<?php

declare(strict_types=1);
namespace App\Tests\Api;

use App\Entity\{ActivityLog,FinancialAccount,FinancialAccountEntry,Utilisateur};
use App\Tests\Support\WorkspaceFixtures;
use PHPUnit\Framework\Attributes\DataProvider;
use Symfony\Component\HttpFoundation\Request;

final class WorkspaceAccountTransfersTest extends ApiTestCase
{
    use WorkspaceFixtures;
    private function scope(string $role='accountant',bool $owner=false): array
    {
        $company=$this->company('Transfers');$agency=$this->agency($company,'Local');$otherAgency=$this->agency($company,'Other');$foreign=$this->agency($this->company('Foreign'),'Foreign');
        $user=$this->makeUser('transfers@test.local',['ROLE_USER'],$foreign);$member=$this->member($company,$user,$owner);$assignment=$this->assign($member,$agency,[$role]);$this->assign($member,$otherAgency,['accountant']);
        $accounts=[];foreach([[$agency,'cash','1000.00'],[$agency,'bank','500.00'],[$otherAgency,'bank','200.00'],[$foreign,'bank','200.00']] as $n=>[$bureau,$kind,$amount]){
            $account=new FinancialAccount($bureau,$bureau->getCompany()->getId(),$user->getId(),['requestKey'=>'fixture-account-'.$n,'name'=>'Account '.$n,'kind'=>$kind,'openingAmount'=>$amount,'openedAt'=>new \DateTimeImmutable('2026-01-01T00:00:00Z'),'reason'=>'Existing funds']);
            $this->em->persist($account);$this->em->persist(new FinancialAccountEntry($account,$user->getId()));$accounts[]=$account;
        }$this->em->flush();[$cash,$bank,$other,$outside]=$accounts;
        $this->authenticate($this->token($user));$this->httpClient->setServerParameter('HTTP_X_COMPANY_ID',(string)$company->getId());$this->httpClient->setServerParameter('HTTP_X_AGENCY_ID',(string)$agency->getId());
        return compact('company','agency','otherAgency','foreign','user','member','assignment','cash','bank','other','outside');
    }
    private function payload(array $s,array $extra=[]): array {return array_replace(['sourceAccountId'=>$s['cash']->getId(),'targetAccountId'=>$s['bank']->getId(),'amount'=>'300.00','requestKey'=>'actual-transfer-0001','transferredAt'=>'2026-02-01T10:00:00Z','reason'=>'Cash deposited into bank','confirmedActualTransfer'=>true],$extra);}
    private function transfer(array $s,array $extra=[]): void {$this->httpClient->request('POST','/api/financial-accounts/transfers',server:['CONTENT_TYPE'=>'application/json'],content:json_encode((object)$this->payload($s,$extra)));}
    private function body(): array {return json_decode($this->httpClient->getResponse()->getContent(),true);}
    private function balance(int $id,string $expected): void {$this->httpClient->request('GET','/api/financial-accounts/'.$id);$this->assertResponseIsSuccessful();$this->assertSame($expected,$this->body()['recordedBalance']);}

    public function testActualTransferCreatesExactlyTwoConservingEntriesWithoutIncomeOrPayment(): void
    {
        $s=$this->scope();$this->transfer($s);$this->assertResponseIsSuccessful();$proof=$this->body();
        $this->assertSame('300.00',$proof['amount']);$this->assertSame('0.00',$proof['newRentalIncome']);$this->assertSame('0.00',$proof['newCustomerPayment']);$this->assertFalse($proof['bankIntegration']);
        $this->balance($s['cash']->getId(),'700.00');$this->balance($s['bank']->getId(),'800.00');
        $this->assertSame('0.00',$this->db()->fetchOne("SELECT SUM(amount) FROM financial_account_entry WHERE kind IN ('account_transfer_in','account_transfer_out')"));
        $this->assertSame(6,(int)$this->db()->fetchOne('SELECT COUNT(*) FROM financial_account_entry'));
        foreach(['paiement','depense','reservation'] as $table)$this->assertSame(0,(int)$this->db()->fetchOne('SELECT COUNT(*) FROM '.$table));
        $this->httpClient->request('GET','/api/financial-accounts/'.$s['cash']->getId().'/entries');$this->assertResponseIsSuccessful();$entry=$this->data()[0];$this->assertSame('account_transfer_out',$entry['kind']);$this->assertSame('-300.00',$entry['amount']);$this->assertFalse($entry['affectsRentalRevenue']);$this->assertFalse($entry['customerPaymentRecorded']);
        $this->httpClient->request('GET','/api/financial-accounts/transfers');$this->assertResponseIsSuccessful();$this->assertSame([$proof],$this->data());$this->assertSame(1,$this->body()['meta']['total']);$this->assertStringContainsString('no-store',$this->httpClient->getResponse()->headers->get('Cache-Control'));
    }
    public function testNormalizedRetryAfterLaterMovementDoesNotTransferOrAuditAgain(): void
    {
        $s=$this->scope();$key=str_repeat('x',80);$this->transfer($s,['requestKey'=>$key]);$this->assertResponseIsSuccessful();$first=$this->body();
        $this->transfer($s,['sourceAccountId'=>$s['bank']->getId(),'targetAccountId'=>$s['cash']->getId(),'requestKey'=>'reverse-actual-transfer','amount'=>'100.00']);$this->assertResponseIsSuccessful();
        $this->transfer($s,['requestKey'=>$key,'amount'=>'300','transferredAt'=>'2026-02-01T11:00:00+01:00']);$this->assertResponseIsSuccessful();$this->assertSame($first,$this->body());
        $this->assertSame(2,(int)$this->db()->fetchOne('SELECT COUNT(*) FROM financial_account_transfer'));$this->assertSame(2,(int)$this->db()->fetchOne("SELECT COUNT(*) FROM activity_log WHERE entity_type='FinancialAccountTransfer'"));
        $this->transfer($s,['requestKey'=>$key,'reason'=>'Changed']);$this->assertResponseStatusCodeSame(409);
        $this->balance($s['cash']->getId(),'800.00');$this->balance($s['bank']->getId(),'700.00');
        $this->httpClient->request('GET','/api/financial-accounts/transfers?limit=1');$this->assertResponseIsSuccessful();$this->assertCount(1,$this->data());$this->assertSame(2,$this->body()['meta']['total']);
    }
    #[DataProvider('transferRoles')]
    public function testDefaultTransferRolesAndExplicitDenials(string $role,bool $owner): void
    {
        $s=$this->scope($role,$owner);$this->transfer($s);$this->assertResponseIsSuccessful();
        $this->db()->update('agency_membership',['denied_permissions'=>json_encode(['financial.transfer_record'])],['id'=>$s['assignment']->getId()]);$this->transfer($s);$this->assertResponseStatusCodeSame(403);
        $this->httpClient->request('GET','/api/financial-accounts/transfers');$this->assertResponseIsSuccessful();$this->assertCount(1,$this->data());
    }
    public static function transferRoles(): iterable {yield ['accountant',false];yield ['employee',true];}
    public function testManagerNeedsExplicitTransferGrantAndRevocationBlocksRetry(): void
    {
        $s=$this->scope('manager');$this->transfer($s);$this->assertResponseStatusCodeSame(403);
        $this->assertSame(0,(int)$this->db()->fetchOne('SELECT COUNT(*) FROM financial_account_transfer'));
        $this->assertSame(4,(int)$this->db()->fetchOne('SELECT COUNT(*) FROM financial_account_entry'));
        $this->httpClient->request('GET','/api/financial-accounts/transfers');$this->assertResponseIsSuccessful();$this->assertSame([],$this->data());
        $this->db()->update('agency_membership',['allowed_permissions'=>json_encode(['financial.transfer_record'])],['id'=>$s['assignment']->getId()]);
        $this->transfer($s);$this->assertResponseIsSuccessful();$proof=$this->body();
        $this->transfer($s);$this->assertResponseIsSuccessful();$this->assertSame($proof,$this->body());
        $this->db()->update('agency_membership',['allowed_permissions'=>'[]'],['id'=>$s['assignment']->getId()]);
        $this->transfer($s);$this->assertResponseStatusCodeSame(403);
        $this->assertSame(1,(int)$this->db()->fetchOne('SELECT COUNT(*) FROM financial_account_transfer'));
        $this->balance($s['cash']->getId(),'700.00');$this->balance($s['bank']->getId(),'800.00');
    }
    public function testEmployeeNeedsBothExplicitTransferAndFinancialViewWithoutOtherPaymentGrants(): void
    {
        $s=$this->scope('employee');$this->transfer($s);$this->assertResponseStatusCodeSame(403);
        $this->db()->update('agency_membership',['allowed_permissions'=>json_encode(['financial.transfer_record'])],['id'=>$s['assignment']->getId()]);$this->transfer($s);$this->assertResponseStatusCodeSame(403);
        $this->db()->update('agency_membership',['allowed_permissions'=>json_encode(['financial.transfer_record','report.financial_view']),'denied_permissions'=>json_encode(['payment.record','payment.refund','payment.cancel','financial.account_open'])],['id'=>$s['assignment']->getId()]);$this->transfer($s);$this->assertResponseIsSuccessful();
        $this->db()->update('agency_membership',['denied_permissions'=>json_encode(['report.financial_view'])],['id'=>$s['assignment']->getId()]);$this->transfer($s);$this->assertResponseStatusCodeSame(403);$this->httpClient->request('GET','/api/financial-accounts/transfers');$this->assertResponseStatusCodeSame(403);
    }
    #[DataProvider('invalidTransfers')]
    public function testStrictTransferInput(array $extra,int $status): void
    {
        $s=$this->scope();$this->transfer($s,$extra);$this->assertResponseStatusCodeSame($status);$this->assertSame(0,(int)$this->db()->fetchOne('SELECT COUNT(*) FROM financial_account_transfer'));$this->assertSame(4,(int)$this->db()->fetchOne('SELECT COUNT(*) FROM financial_account_entry'));
    }
    public static function invalidTransfers(): iterable
    {
        foreach([['amount'=>'0.00'],['amount'=>'-1.00'],['amount'=>1.5],['amount'=>'1.001'],['sourceAccountId'=>'1'],['targetAccountId'=>0],['reason'=>''],['requestKey'=>'x'],['confirmedActualTransfer'=>false],['confirmedActualTransfer'=>'true'],['transferredAt'=>'2026-02-30T10:00:00Z'],['transferredAt'=>'2999-01-01T00:00:00Z'],['transferredAt'=>'2026-02-01'],['companyId'=>1],['fee'=>'10.00'],['balance'=>'100.00']] as $d)yield [$d,422];
        yield [['amount'=>'1000.01'],409];yield [['transferredAt'=>'2025-01-01T00:00:00Z'],409];
    }
    public function testSameAccountForeignAgencyAndCompanyCannotBeUsedOrListed(): void
    {
        $s=$this->scope();$this->transfer($s,['targetAccountId'=>$s['cash']->getId()]);$this->assertResponseStatusCodeSame(422);
        foreach([$s['other']->getId(),$s['outside']->getId(),999999] as $id){$this->transfer($s,['targetAccountId'=>$id]);$this->assertResponseStatusCodeSame(404);}
        $this->transfer($s);$this->assertResponseIsSuccessful();$this->httpClient->setServerParameter('HTTP_X_AGENCY_ID',(string)$s['otherAgency']->getId());$this->httpClient->request('GET','/api/financial-accounts/transfers');$this->assertResponseIsSuccessful();$this->assertSame([],$this->data());$this->transfer($s);$this->assertResponseStatusCodeSame(404);
    }
    public function testDestinationBoundAndSourceOpeningDatesAreChecked(): void
    {
        $s=$this->scope();$this->db()->update('financial_account',['opening_amount'=>'99999999.99'],['id'=>$s['bank']->getId()]);$this->db()->update('financial_account_entry',['amount'=>'99999999.99'],['account_id'=>$s['bank']->getId()]);$this->transfer($s);$this->assertResponseStatusCodeSame(409);
        $this->db()->update('financial_account',['opening_amount'=>'500.00','opened_at'=>'2026-03-01 00:00:00'],['id'=>$s['bank']->getId()]);$this->db()->update('financial_account_entry',['amount'=>'500.00','occurred_at'=>'2026-03-01 00:00:00'],['account_id'=>$s['bank']->getId()]);$this->transfer($s);$this->assertResponseStatusCodeSame(409);
    }
    #[DataProvider('transferCorruptions')]
    public function testEitherCorruptSideBlocksBothAccountReadsAndFurtherSpending(string $kind): void
    {
        $s=$this->scope();$this->transfer($s);$this->assertResponseIsSuccessful();$proof=$this->body();
        if($kind==='amount')$this->db()->update('financial_account_entry',['amount'=>'299.00'],['id'=>$proof['incomingEntryId']]);
        elseif($kind==='scope')$this->db()->update('financial_account_transfer',['bureau_id'=>$s['otherAgency']->getId()],['id'=>$proof['id']]);
        elseif($kind==='key')$this->db()->update('financial_account_entry',['entry_key'=>'incorrect'],['id'=>$proof['outgoingEntryId']]);
        elseif($kind==='actor')$this->db()->update('financial_account_entry',['actor_user_id'=>9999],['id'=>$proof['incomingEntryId']]);
        elseif($kind==='negative')$this->db()->update('financial_account_transfer',['amount'=>'-300.00'],['id'=>$proof['id']]);
        elseif($kind==='future')$this->db()->update('financial_account_transfer',['transferred_at'=>'2999-01-01 00:00:00'],['id'=>$proof['id']]);
        elseif($kind==='target')$this->db()->update('financial_account_transfer',['target_account_id'=>$s['outside']->getId()],['id'=>$proof['id']]);
        else $this->db()->delete('financial_account_transfer',['id'=>$proof['id']]);
        foreach([$s['cash']->getId(),$s['bank']->getId()] as $id){$this->httpClient->request('GET','/api/financial-accounts/'.$id);$this->assertResponseStatusCodeSame(409);}
        $this->transfer($s,['requestKey'=>'after-invalid-transfer']);$this->assertResponseStatusCodeSame(409);
    }
    public static function transferCorruptions(): iterable {foreach(['amount','scope','key','actor','target','missing','negative','future'] as $kind)yield [$kind];}
    public function testAuditFailureRollsBackBothSidesAndProof(): void
    {
        $s=$this->scope();$em=self::getContainer()->get('doctrine')->getManager();$user=$em->find(Utilisateur::class,$s['user']->getId());
        $em->getEventManager()->addEventListener(['onFlush'],new class{public function onFlush(\Doctrine\ORM\Event\OnFlushEventArgs $e):void{foreach($e->getObjectManager()->getUnitOfWork()->getScheduledEntityInsertions() as $entity)if($entity instanceof ActivityLog&&$entity->getEntityType()==='FinancialAccountTransfer')throw new \RuntimeException('Transfer audit unavailable');}});
        $request=Request::create('/transfers','POST',server:['HTTP_X_COMPANY_ID'=>$s['company']->getId(),'HTTP_X_AGENCY_ID'=>$s['agency']->getId()],content:json_encode($this->payload($s)));
        try{self::getContainer()->get(\App\Service\WorkspaceAccountTransfers::class)->record($user,$request);$this->fail('Audit ignored');}catch(\RuntimeException $e){$this->assertSame('Transfer audit unavailable',$e->getMessage());}
        $this->assertSame(0,(int)$this->db()->fetchOne('SELECT COUNT(*) FROM financial_account_transfer'));$this->assertSame(4,(int)$this->db()->fetchOne('SELECT COUNT(*) FROM financial_account_entry'));
    }
    public function testDowngradeRefusesRetainedTransfer(): void
    {
        $s=$this->scope();$this->transfer($s);$this->assertResponseIsSuccessful();require_once dirname(__DIR__,2).'/src/Migrations/Version20261222070000.php';$migration=new \DoctrineMigrations\Version20261222070000($this->db(),new \Psr\Log\NullLogger());$this->expectException(\Doctrine\Migrations\Exception\AbortMigration::class);$migration->down(new \Doctrine\DBAL\Schema\Schema());
    }

    #[DataProvider('committedTransferKinds')]
    public function testCommittedTransferAuthorityAndFundsOverrideOlderSnapshot(string $kind): void
    {
        $s=$this->scope();$first=$this->db();$second=\Doctrine\DBAL\DriverManager::getConnection($first->getParams());
        \App\Tests\Support\TestDatabaseGuard::assertSafe($second,'test');$em=self::getContainer()->get('doctrine')->getManager();$user=$em->find(Utilisateur::class,$s['user']->getId());$d=$this->payload($s);$first->beginTransaction();
        try{
            $this->assertSame('1000.00',$first->fetchOne('SELECT SUM(amount) FROM financial_account_entry WHERE account_id=?',[$s['cash']->getId()]));
            $second->beginTransaction();$proof=null;
            if($kind==='revocation')$second->update('agency_membership',['denied_permissions'=>json_encode(['financial.transfer_record'])],['id'=>$s['assignment']->getId()]);
            elseif($kind==='scope')$second->update('financial_account',['bureau_id'=>$s['otherAgency']->getId()],['id'=>$s['cash']->getId()]);
            else{
                $amount=$kind==='funds'?'900.00':'300.00';$key=$kind==='retry'?$d['requestKey']:'other-committed-transfer';$at=gmdate('Y-m-d H:i:s');$entries=[];
                foreach([[$s['cash']->getId(),'account_transfer_out',':out','-'.$amount],[$s['bank']->getId(),'account_transfer_in',':in',$amount]] as [$account,$entryKind,$suffix,$signed]){
                    $second->insert('financial_account_entry',['account_id'=>$account,'company_id'=>$s['company']->getId(),'bureau_id'=>$s['agency']->getId(),'entry_key'=>'transfer:'.hash('sha256',$key).$suffix,'kind'=>$entryKind,'amount'=>$signed,'occurred_at'=>'2026-02-01 10:00:00','recorded_at'=>$at,'actor_user_id'=>$s['user']->getId(),'reason'=>$d['reason']]);$entries[]=(int)$second->lastInsertId();
                }
                $second->insert('financial_account_transfer',['source_account_id'=>$s['cash']->getId(),'target_account_id'=>$s['bank']->getId(),'outgoing_entry_id'=>$entries[0],'incoming_entry_id'=>$entries[1],'company_id'=>$s['company']->getId(),'bureau_id'=>$s['agency']->getId(),'actor_user_id'=>$s['user']->getId(),'request_key'=>$key,'reason'=>$d['reason'],'amount'=>$amount,'transferred_at'=>'2026-02-01 10:00:00','recorded_at'=>$at]);$proof=(int)$second->lastInsertId();
            }$second->commit();
            $this->assertSame('1000.00',$first->fetchOne('SELECT SUM(amount) FROM financial_account_entry WHERE account_id=?',[$s['cash']->getId()]));
            $request=Request::create('/transfers','POST',server:['HTTP_X_COMPANY_ID'=>$s['company']->getId(),'HTTP_X_AGENCY_ID'=>$s['agency']->getId()],content:json_encode($d));
            try{$result=self::getContainer()->get(\App\Service\WorkspaceAccountTransfers::class)->record($user,$request);if($kind!=='retry')$this->fail('Current transfer state ignored');$this->assertSame($proof,$result['id']);}
            catch(\Symfony\Component\HttpKernel\Exception\ConflictHttpException $e){if($kind!=='funds')throw $e;$this->assertStringContainsString('available funds',$e->getMessage());}
            catch(\Symfony\Component\HttpKernel\Exception\AccessDeniedHttpException $e){if($kind!=='revocation')throw $e;$this->assertNotSame('',$e->getMessage());}
            catch(\Symfony\Component\HttpKernel\Exception\NotFoundHttpException $e){if($kind!=='scope')throw $e;$this->assertNotSame('',$e->getMessage());}
        }finally{while($first->isTransactionActive())$first->rollBack();$second->close();}
        $this->assertSame(in_array($kind,['retry','funds'],true)?1:0,(int)$first->fetchOne('SELECT COUNT(*) FROM financial_account_transfer'));
    }
    public static function committedTransferKinds(): iterable {foreach(['retry','funds','revocation','scope'] as $kind)yield [$kind];}

    public function testTransferCannotOutspendFundsAfterActualEarlierTransfer(): void
    {
        $s=$this->scope();$this->transfer($s,['amount'=>'1000.00']);$this->assertResponseIsSuccessful();$first=$this->body();
        $this->transfer($s,['amount'=>'0.01','requestKey'=>'spend-after-empty']);$this->assertResponseStatusCodeSame(409);
        $this->transfer($s,['amount'=>'1000.00']);$this->assertResponseIsSuccessful();$this->assertSame($first,$this->body());
        $this->balance($s['cash']->getId(),'0.00');$this->balance($s['bank']->getId(),'1500.00');
    }

}
