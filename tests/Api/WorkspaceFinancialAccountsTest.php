<?php

declare(strict_types=1);
namespace App\Tests\Api;

use App\Entity\ActivityLog;
use App\Entity\Utilisateur;
use App\Tests\Support\WorkspaceFixtures;
use PHPUnit\Framework\Attributes\DataProvider;
use Symfony\Component\HttpFoundation\Request;

final class WorkspaceFinancialAccountsTest extends ApiTestCase
{
    use WorkspaceFixtures;
    private function scope(string $role = 'accountant', bool $owner = false): array
    {
        $company=$this->company('Local');$agency=$this->agency($company,'A');$otherAgency=$this->agency($company,'B');$foreign=$this->agency($this->company('Foreign'),'Foreign');
        $user=$this->makeUser('accounts@test.local',['ROLE_USER'],$foreign);$member=$this->member($company,$user,$owner);$assignment=$this->assign($member,$agency,[$role]);$this->assign($member,$otherAgency,['accountant']);
        $this->authenticate($this->token($user));$this->httpClient->setServerParameter('HTTP_X_COMPANY_ID',(string)$company->getId());$this->httpClient->setServerParameter('HTTP_X_AGENCY_ID',(string)$agency->getId());
        return compact('company','agency','otherAgency','foreign','user','member','assignment');
    }
    private function payload(array $extra = []): array
    {
        return array_replace(['requestKey'=>'opening-key-0001','name'=>'Agency cash','kind'=>'cash','openingAmount'=>'2000.00','openedAt'=>'2026-01-01T10:00:00Z','reason'=>'Existing funds counted at the start'],$extra);
    }
    private function open(array $extra = []): void
    {
        $this->httpClient->request('POST','/api/financial-accounts',server:['CONTENT_TYPE'=>'application/json'],content:json_encode((object)$this->payload($extra)));
    }
    private function body(): array {return json_decode($this->httpClient->getResponse()->getContent(),true);}
    public function testCashAndBankBalancesStaySeparateAndOpeningIsNotRentalIncome(): void
    {
        $s=$this->scope();$this->open();$this->assertResponseIsSuccessful();$cash=$this->body();$this->assertSame('2000.00',$cash['recordedBalance']);$this->assertSame(1,$cash['entryCount']);$this->assertSame($s['agency']->getId(),$cash['agencyId']);$this->assertFalse($cash['shared']);
        $this->open(['requestKey'=>'opening-bank-0001','name'=>'Agency bank','kind'=>'bank','openingAmount'=>'5000.00']);$this->assertResponseIsSuccessful();$bank=$this->body();$this->assertSame('5000.00',$bank['recordedBalance']);
        $this->httpClient->request('GET','/api/financial-accounts');$this->assertResponseIsSuccessful();$this->assertSame([$cash['id'],$bank['id']],array_column($this->data(),'id'));
        $this->httpClient->request('GET','/api/financial-accounts/'.$cash['id'].'/entries');$this->assertResponseIsSuccessful();$e=$this->data()[0];$this->assertSame('opening_balance',$e['kind']);$this->assertSame('2000.00',$e['amount']);$this->assertFalse($e['affectsRentalRevenue']);$this->assertFalse($e['customerPaymentRecorded']);
        foreach(['reservation','paiement','depense'] as $table)$this->assertSame(0,(int)$this->db()->fetchOne('SELECT COUNT(*) FROM '.$table));
        $this->assertStringContainsString('no-store',$this->httpClient->getResponse()->headers->get('Cache-Control'));
    }
    public function testAccountDirectoryExportsKeepBalancesFiltersScopeAndGrants(): void
    {
        $s=$this->scope();$this->open();$this->assertResponseIsSuccessful();$this->open(['requestKey'=>'second-directory-bank','name'=>'Agency bank','kind'=>'bank','openingAmount'=>'100.00']);$this->assertResponseIsSuccessful();$before=$this->db()->fetchAllAssociative('SELECT * FROM financial_account_entry');$audit=(int)$this->db()->fetchOne('SELECT COUNT(*) FROM activity_log');
        foreach(['pdf','excel'] as $format){$url='/api/financial-accounts/export/'.$format;$this->httpClient->request('GET',$url);$this->assertResponseIsSuccessful();$response=$this->httpClient->getResponse();$this->assertStringContainsString('no-store',$response->headers->get('Cache-Control'));if($format==='pdf')$this->assertStringStartsWith('%PDF-',$response->getContent());else{$dom=new \DOMDocument();$this->assertTrue($dom->loadXML($response->getContent(),LIBXML_NONET));$this->assertStringContainsString('2000.00',$dom->textContent);$this->assertStringContainsString('100.00',$dom->textContent);$this->httpClient->request('GET',$url.'?kind=cash');$this->assertResponseIsSuccessful();$this->assertStringNotContainsString('Agency bank',$this->httpClient->getResponse()->getContent());}$this->httpClient->request('GET',$url.'?status=archived');$this->assertResponseIsSuccessful();$this->httpClient->request('GET',$url.'?page=1');$this->assertResponseStatusCodeSame(422);foreach(['list.export','report.financial_view'] as $p){$this->db()->update('agency_membership',['denied_permissions'=>json_encode([$p])],['id'=>$s['assignment']->getId()]);$this->httpClient->request('GET',$url);$this->assertResponseStatusCodeSame(403);}$this->db()->update('agency_membership',['denied_permissions'=>'[]'],['id'=>$s['assignment']->getId()]);$this->httpClient->setServerParameter('HTTP_X_AGENCY_ID',(string)$s['otherAgency']->getId());$this->httpClient->request('GET',$url);$this->assertResponseIsSuccessful();if($format==='excel')$this->assertStringNotContainsString('Agency cash',$this->httpClient->getResponse()->getContent());$this->httpClient->setServerParameter('HTTP_X_AGENCY_ID',(string)$s['agency']->getId());}
        $this->assertSame($before,$this->db()->fetchAllAssociative('SELECT * FROM financial_account_entry'));$this->assertSame($audit,(int)$this->db()->fetchOne('SELECT COUNT(*) FROM activity_log'));
    }
    public function testAccountEntryExportsRetainScopePermissionsAndNoWrites(): void
    {
        $s=$this->scope();$this->open();$this->assertResponseIsSuccessful();$id=$this->body()['id'];$before=$this->db()->fetchAllAssociative('SELECT * FROM financial_account_entry');$audit=(int)$this->db()->fetchOne('SELECT COUNT(*) FROM activity_log');
        foreach(['pdf','excel'] as $format){$url='/api/financial-accounts/'.$id.'/entries/export/'.$format;$this->httpClient->request('GET',$url);$this->assertResponseIsSuccessful();$response=$this->httpClient->getResponse();$this->assertStringContainsString('no-store',$response->headers->get('Cache-Control'));$this->assertSame('nosniff',$response->headers->get('X-Content-Type-Options'));if($format==='pdf')$this->assertStringStartsWith('%PDF-',$response->getContent());else{$dom=new \DOMDocument();$this->assertTrue($dom->loadXML($response->getContent(),LIBXML_NONET));$this->assertStringContainsString('2000.00',$dom->textContent);$this->assertStringContainsString('opening_balance',$dom->textContent);}$this->httpClient->request('GET',$url.'?dateTo=2000-01-01');$this->assertResponseIsSuccessful();$this->httpClient->request('GET',$url.'?limit=1');$this->assertResponseStatusCodeSame(422);foreach(['list.export','report.financial_view'] as $permission){$this->db()->update('agency_membership',['denied_permissions'=>json_encode([$permission])],['id'=>$s['assignment']->getId()]);$this->httpClient->request('GET',$url);$this->assertResponseStatusCodeSame(403);}$this->db()->update('agency_membership',['denied_permissions'=>'[]'],['id'=>$s['assignment']->getId()]);$this->httpClient->setServerParameter('HTTP_X_AGENCY_ID',(string)$s['otherAgency']->getId());$this->httpClient->request('GET',$url);$this->assertResponseStatusCodeSame(404);$this->httpClient->setServerParameter('HTTP_X_AGENCY_ID',(string)$s['agency']->getId());}
        $this->assertSame($before,$this->db()->fetchAllAssociative('SELECT * FROM financial_account_entry'));$this->assertSame($audit,(int)$this->db()->fetchOne('SELECT COUNT(*) FROM activity_log'));
    }
    public function testAccountEntryCalendarUsesCompanyDayWithoutChangingLedger(): void
    {
        $s=$this->scope();$em=self::getContainer()->get('doctrine')->getManager();$policy=new \App\Entity\RentalPolicy($em->find(\App\Entity\Company::class,$s['company']->getId()));$policy->setPlatformValues(['timezone'=>'Africa/Casablanca']);$em->persist($policy);$em->flush();$this->open(['openedAt'=>'2026-01-01T23:30:00Z']);$this->assertResponseIsSuccessful();$id=$this->body()['id'];$before=$this->db()->fetchAllAssociative('SELECT * FROM financial_account_entry');$audit=(int)$this->db()->fetchOne('SELECT COUNT(*) FROM activity_log');
        $this->httpClient->request('GET','/api/financial-accounts/'.$id.'/entries?dateFrom=2026-01-02&dateTo=2026-01-02');$this->assertResponseIsSuccessful();$this->assertCount(1,$this->body()['data']);$this->assertSame(['dateFrom'=>'2026-01-02','dateTo'=>'2026-01-02','timezone'=>'Africa/Casablanca'],$this->body()['calendar']);$this->httpClient->request('GET','/api/financial-accounts/'.$id.'/entries?dateTo=2026-01-01');$this->assertResponseIsSuccessful();$this->assertSame([],$this->body()['data']);$this->assertSame($before,$this->db()->fetchAllAssociative('SELECT * FROM financial_account_entry'));$this->assertSame($audit,(int)$this->db()->fetchOne('SELECT COUNT(*) FROM activity_log'));
        foreach([['dateFrom'=>'2025-02-29'],['dateFrom'=>'2026-02-02','dateTo'=>'2026-02-01'],['timezone'=>'UTC']] as $q){$this->httpClient->request('GET','/api/financial-accounts/'.$id.'/entries?'.http_build_query($q));$this->assertResponseStatusCodeSame(422);}$this->db()->update('agency_membership',['denied_permissions'=>json_encode(['report.financial_view'])],['id'=>$s['assignment']->getId()]);$this->httpClient->request('GET','/api/financial-accounts/'.$id.'/entries?dateFrom=2026-01-01');$this->assertResponseStatusCodeSame(403);
    }
    public function testDefaultOpeningIsZeroAndStillHasOneRetainedEntry(): void
    {
        $this->scope();$d=$this->payload();unset($d['openingAmount']);$this->httpClient->request('POST','/api/financial-accounts',server:['CONTENT_TYPE'=>'application/json'],content:json_encode($d));$this->assertResponseIsSuccessful();$this->assertSame('0.00',$this->body()['openingAmount']);$this->assertSame('0.00',$this->body()['recordedBalance']);$this->assertSame(1,$this->body()['entryCount']);
    }
    public function testOwnerDefaultAndManagerExplicitDelegation(): void
    {
        $s=$this->scope('manager',true);$this->open();$this->assertResponseIsSuccessful();
        $this->db()->update('company_membership',['owner'=>0],['id'=>$s['member']->getId()]);$this->open(['requestKey'=>'manager-key-0002']);$this->assertResponseStatusCodeSame(403);
        $this->db()->update('agency_membership',['allowed_permissions'=>json_encode(['financial.account_open'])],['id'=>$s['assignment']->getId()]);$this->open(['requestKey'=>'manager-key-0002']);$this->assertResponseIsSuccessful();
    }
    public function testReadOnlyManagerCanViewButCannotOpenAccounts(): void
    {
        $s=$this->scope();$this->open();$this->assertResponseIsSuccessful();$id=$this->body()['id'];$this->db()->update('agency_membership',['roles'=>json_encode(['manager'])],['id'=>$s['assignment']->getId()]);
        $this->httpClient->request('GET','/api/financial-accounts/'.$id);$this->assertResponseIsSuccessful();$this->open(['requestKey'=>'another-request-1']);$this->assertResponseStatusCodeSame(403);
    }
    public function testExactRetryNormalizesAmountAndOffsetWithoutDuplicateOpeningOrAudit(): void
    {
        $this->scope();$this->open();$this->assertResponseIsSuccessful();$first=$this->body();$this->open(['openingAmount'=>'2000','openedAt'=>'2026-01-01T11:00:00+01:00']);$this->assertResponseIsSuccessful();$this->assertSame($first,$this->body());
        foreach(['financial_account','financial_account_entry','activity_log'] as $table)$this->assertSame(1,(int)$this->db()->fetchOne('SELECT COUNT(*) FROM '.$table));
        $this->open(['openingAmount'=>'3000.00']);$this->assertResponseStatusCodeSame(409);$this->open(['name'=>'Changed']);$this->assertResponseStatusCodeSame(409);
    }
    public function testAgencyHeadersScopeListDetailsEntriesAndIdempotencyKeys(): void
    {
        $s=$this->scope();$this->open();$this->assertResponseIsSuccessful();$first=$this->body()['id'];$this->httpClient->setServerParameter('HTTP_X_AGENCY_ID',(string)$s['otherAgency']->getId());
        $this->httpClient->request('GET','/api/financial-accounts');$this->assertResponseIsSuccessful();$this->assertSame([],$this->data());
        foreach(['','/entries'] as $suffix){$this->httpClient->request('GET','/api/financial-accounts/'.$first.$suffix);$this->assertResponseStatusCodeSame(404);}
        $this->open();$this->assertResponseIsSuccessful();$this->assertNotSame($first,$this->body()['id']);$this->assertSame(2,(int)$this->db()->fetchOne('SELECT COUNT(*) FROM financial_account_entry'));
        $this->httpClient->setServerParameter('HTTP_X_AGENCY_ID',(string)$s['foreign']->getId());$this->httpClient->request('GET','/api/financial-accounts');$this->assertResponseStatusCodeSame(404);
    }
    public function testFilteringAndPaginationDoNotMixAccountKinds(): void
    {
        $this->scope();$this->open();$this->assertResponseIsSuccessful();$this->open(['requestKey'=>'second-bank-key','kind'=>'bank','name'=>'Operations bank','openingAmount'=>'10.25']);$this->assertResponseIsSuccessful();
        $this->httpClient->request('GET','/api/financial-accounts?kind=bank&search=Operations&limit=1');$this->assertResponseIsSuccessful();$this->assertCount(1,$this->data());$this->assertSame('10.25',$this->data()[0]['recordedBalance']);$this->assertSame(1,$this->body()['meta']['total']);
        $this->httpClient->request('GET','/api/financial-accounts?kind=unknown');$this->assertResponseStatusCodeSame(400);
    }
    #[DataProvider('invalidPayloads')]
    public function testOpeningPayloadIsStrict(array $extra): void
    {
        $this->scope();$this->open($extra);$this->assertResponseStatusCodeSame(422);$this->assertSame(0,(int)$this->db()->fetchOne('SELECT COUNT(*) FROM financial_account'));
    }
    public static function invalidPayloads(): iterable
    {
        yield [['openingAmount'=>'-1.00']];yield [['openingAmount'=>1.5]];yield [['openingAmount'=>'1.001']];yield [['openingAmount'=>'100000000.00']];yield [['kind'=>'credit']];yield [['requestKey'=>'x']];yield [['name'=>'']];yield [['reason'=>'']];yield [['name'=>str_repeat('a',101)]];yield [['reason'=>str_repeat('a',1001)]];
        yield [['openedAt'=>'2026-02-30T10:00:00Z']];yield [['openedAt'=>'2999-01-01T10:00:00Z']];yield [['openedAt'=>'2026-01-01T10:00:00']];yield [['openedAt'=>'2026-01-01T10:00:00+14:01']];yield [['companyId'=>1]];yield [['agencyId'=>1]];yield [['recordedBalance'=>'500.00']];yield [['shared'=>true]];
    }
    public function testRevocationAndDenialsBlockReadsAndRetriedOpening(): void
    {
        $s=$this->scope();$this->open();$this->assertResponseIsSuccessful();$id=$this->body()['id'];$this->db()->update('agency_membership',['denied_permissions'=>json_encode(['financial.account_open'])],['id'=>$s['assignment']->getId()]);$this->open();$this->assertResponseStatusCodeSame(403);
        $this->db()->update('agency_membership',['denied_permissions'=>json_encode(['report.financial_view'])],['id'=>$s['assignment']->getId()]);
        foreach(['','/'.$id,'/'.$id.'/entries'] as $suffix){$this->httpClient->request('GET','/api/financial-accounts'.$suffix);$this->assertResponseStatusCodeSame(403);}
        $this->db()->update('company_membership',['active'=>0],['id'=>$s['member']->getId()]);$this->open();$this->assertResponseStatusCodeSame(404);
    }
    #[DataProvider('brokenLedgers')]
    public function testMissingOrInconsistentOpeningEvidenceNeverInventsBalance(string $kind): void
    {
        $this->scope();$this->open();$this->assertResponseIsSuccessful();$id=$this->body()['id'];
        if($kind==='missing')$this->db()->delete('financial_account_entry',['account_id'=>$id]);
        elseif($kind==='scope')$this->db()->update('financial_account_entry',['company_id'=>999999],['account_id'=>$id]);
        else $this->db()->update('financial_account_entry',['amount'=>'1.00'],['account_id'=>$id]);
        foreach(['','/'.$id,'/'.$id.'/entries'] as $suffix){$this->httpClient->request('GET','/api/financial-accounts'.$suffix);$this->assertResponseStatusCodeSame(409);}
        $this->open();$this->assertResponseStatusCodeSame(409);
    }
    public static function brokenLedgers(): iterable {yield ['missing'];yield ['scope'];yield ['amount'];}
    public function testAuditFailureRollsBackAccountAndOpeningTogether(): void
    {
        $s=$this->scope();$em=self::getContainer()->get('doctrine')->getManager();$user=$em->find(Utilisateur::class,$s['user']->getId());
        $em->getEventManager()->addEventListener(['onFlush'],new class{public function onFlush(\Doctrine\ORM\Event\OnFlushEventArgs $e):void{foreach($e->getObjectManager()->getUnitOfWork()->getScheduledEntityInsertions() as $x)if($x instanceof ActivityLog)throw new \RuntimeException('Audit unavailable');}});
        $request=Request::create('/accounts','POST',server:['HTTP_X_COMPANY_ID'=>$s['company']->getId(),'HTTP_X_AGENCY_ID'=>$s['agency']->getId()],content:json_encode($this->payload()));
        try{self::getContainer()->get(\App\Service\WorkspaceFinancialAccounts::class)->open($user,$request);$this->fail('Audit ignored');}catch(\RuntimeException $e){$this->assertSame('Audit unavailable',$e->getMessage());}
        foreach(['financial_account','financial_account_entry'] as $table)$this->assertSame(0,(int)$this->db()->fetchOne('SELECT COUNT(*) FROM '.$table));
    }
    #[DataProvider('concurrentChanges')]
    public function testCommittedAccountAndPermissionStateWinOverOlderSnapshot(string $kind): void
    {
        $s=$this->scope();$first=$this->db();$second=\Doctrine\DBAL\DriverManager::getConnection($first->getParams());\App\Tests\Support\TestDatabaseGuard::assertSafe($second,'test');
        $em=self::getContainer()->get('doctrine')->getManager();$user=$em->find(Utilisateur::class,$s['user']->getId());$first->beginTransaction();
        try{
            $this->assertSame(0,(int)$first->fetchOne('SELECT COUNT(*) FROM financial_account'));$first->fetchOne('SELECT active FROM agency_membership WHERE id = ?',[$s['assignment']->getId()]);$second->beginTransaction();
            if($kind==='account'){
                $p=$this->payload();$second->insert('financial_account',['bureau_id'=>$s['agency']->getId(),'company_id'=>$s['company']->getId(),'request_key'=>$p['requestKey'],'name'=>$p['name'],'kind'=>$p['kind'],'opening_amount'=>$p['openingAmount'],'opened_at'=>'2026-01-01 10:00:00','opening_reason'=>$p['reason'],'actor_user_id'=>$s['user']->getId(),'created_at'=>'2026-12-21 12:00:00']);$id=(int)$second->lastInsertId();
                $second->insert('financial_account_entry',['account_id'=>$id,'company_id'=>$s['company']->getId(),'bureau_id'=>$s['agency']->getId(),'entry_key'=>'opening','kind'=>'opening_balance','amount'=>$p['openingAmount'],'occurred_at'=>'2026-01-01 10:00:00','recorded_at'=>'2026-12-21 12:00:00','actor_user_id'=>$s['user']->getId(),'reason'=>$p['reason']]);
            }elseif($kind==='membership')$second->update('company_membership',['active'=>0],['id'=>$s['member']->getId()]);
            elseif($kind==='agency')$second->update('bureau',['statut'=>'inactif'],['id'=>$s['agency']->getId()]);
            else $second->update('agency_membership',['active'=>0],['id'=>$s['assignment']->getId()]);
            $second->commit();$this->assertSame(0,(int)$first->fetchOne('SELECT COUNT(*) FROM financial_account'));
            $request=Request::create('/accounts','POST',server:['HTTP_X_COMPANY_ID'=>$s['company']->getId(),'HTTP_X_AGENCY_ID'=>$s['agency']->getId()],content:json_encode($this->payload()));
            try{$result=self::getContainer()->get(\App\Service\WorkspaceFinancialAccounts::class)->open($user,$request);if($kind!=='account')$this->fail('Revocation ignored');$this->assertSame('2000.00',$result['recordedBalance']);$this->assertSame($id,$result['id']);}
            catch(\Symfony\Component\HttpKernel\Exception\NotFoundHttpException $e){if($kind==='account')throw $e;$this->assertNotSame('',$e->getMessage());}
        }finally{while($first->isTransactionActive())$first->rollBack();$second->close();}
    }
    #[DataProvider('outsiderRoles')]
    public function testGlobalRoleWithoutMembershipCannotReadOrOpenTenantAccounts(array $roles): void
    {
        $s=$this->scope();$outsider=$this->makeUser('outsider@test.local',$roles,$s['foreign']);$this->open();$this->assertResponseIsSuccessful();$id=$this->body()['id'];$this->authenticate($this->token($outsider));
        foreach(['','/'.$id,'/'.$id.'/entries'] as $suffix){$this->httpClient->request('GET','/api/financial-accounts'.$suffix);$this->assertResponseStatusCodeSame(404);}
        $this->open(['requestKey'=>'outsider-key-001']);$this->assertResponseStatusCodeSame(404);$this->assertSame(1,(int)$this->db()->fetchOne('SELECT COUNT(*) FROM financial_account'));
    }
    public static function outsiderRoles(): iterable {yield [['ROLE_ADMIN']];yield [['ROLE_PLATFORM_ADMIN']];yield [['ROLE_USER']];}
    public function testDowngradeCannotDiscardOpeningEvidence(): void
    {
        $this->scope();$this->open();$this->assertResponseIsSuccessful();require_once dirname(__DIR__,2).'/src/Migrations/Version20261221164047.php';
        $migration=new \DoctrineMigrations\Version20261221164047($this->db(),new \Psr\Log\NullLogger());$this->expectException(\Doctrine\Migrations\Exception\AbortMigration::class);$migration->down(new \Doctrine\DBAL\Schema\Schema());
    }
    public static function concurrentChanges(): iterable {yield ['account'];yield ['revocation'];yield ['membership'];yield ['agency'];}
}
