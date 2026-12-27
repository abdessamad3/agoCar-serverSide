<?php
declare(strict_types=1);
namespace App\Tests\Api;
use App\Entity\{ActivityLog,CompanyVatPolicy,Depense,Utilisateur};
use App\Enum\StatusEnum;
use App\Tests\Support\WorkspaceFixtures;
use PHPUnit\Framework\Attributes\DataProvider;
use Symfony\Component\HttpFoundation\Request;

final class WorkspaceExpenseVatTest extends ApiTestCase
{
    use WorkspaceFixtures;
    private function scope(string $role='accountant',bool $enabled=true): array
    {
        $company=$this->company('VAT');$agency=$this->agency($company,'Local');$otherAgency=$this->agency($company,'Other');$foreign=$this->agency($this->company('Foreign'),'Foreign');
        $user=$this->makeUser('vat@test.local',['ROLE_USER'],$foreign);$member=$this->member($company,$user);$assignment=$this->assign($member,$agency,[$role]);$this->assign($member,$otherAgency,['accountant']);
        $root=$this->makeUser('vat-root@test.local',['ROLE_PLATFORM_ADMIN'],$foreign);
        if($enabled){$policy=new CompanyVatPolicy($company);$policy->configure(true);$this->em->persist($policy);}
        $expense=(new Depense())->setBureau($agency)->setTypeDepense('reparation')->setMontant('1200.00')->setMontantPaye('1200.00')->setStatut(StatusEnum::PAYEE)->setDateDebut(new \DateTimeImmutable('2026-01-01T00:00:00Z'))->setDatePaiement(new \DateTimeImmutable('2026-01-01T00:00:00Z'))->setCreePar($user)->setCreeAu(new \DateTimeImmutable());
        $otherExpense=(new Depense())->setBureau($foreign)->setTypeDepense('reparation')->setMontant('1200.00')->setMontantPaye('0.00')->setStatut(StatusEnum::PAYEE)->setDateDebut(new \DateTimeImmutable())->setCreePar($user)->setCreeAu(new \DateTimeImmutable());$this->em->persist($expense);$this->em->persist($otherExpense);$this->em->flush();
        $this->authenticate($this->token($user));$this->httpClient->setServerParameter('HTTP_X_COMPANY_ID',(string)$company->getId());$this->httpClient->setServerParameter('HTTP_X_AGENCY_ID',(string)$agency->getId());return compact('company','agency','otherAgency','foreign','user','member','assignment','root','expense','otherExpense');
    }
    private function post(string $url,array $data): void{$this->httpClient->request('POST',$url,server:['CONTENT_TYPE'=>'application/json'],content:json_encode((object)$data));}
    private function body(): array{return json_decode($this->httpClient->getResponse()->getContent(),true);}
    private function payload(array $extra=[]): array{return array_replace(['expectedVersion'=>0,'requestKey'=>'expense-vat-review-001','grossAmount'=>'1200.00','vatAmount'=>'200.00','recoverable'=>true,'reason'=>'Reviewed VAT shown on expense invoice'],$extra);}
    private function classify(array $s,array $extra=[]): void{$this->post('/api/expenses/'.$s['expense']->getId().'/vat',$this->payload($extra));}
    private function read(array $s): void{$this->httpClient->request('GET','/api/expenses/'.$s['expense']->getId().'/vat');}
    private function configure(array $s,bool $enabled,int $version): void{$this->httpClient->request('PUT','/api/platform/companies/'.$s['company']->getId().'/vat-policy',server:['CONTENT_TYPE'=>'application/json'],content:json_encode(['enabled'=>$enabled,'expectedVersion'=>$version,'reason'=>'Company VAT setting reviewed']));}

    public function testDefaultIsFullCostUntilDocumentedVatIsClassifiedAndNoCashChanges(): void
    {
        $s=$this->scope();$original=$this->db()->fetchAssociative('SELECT * FROM depense WHERE id=?',[$s['expense']->getId()]);$this->read($s);$this->assertResponseIsSuccessful();$this->assertSame('1200.00',$this->body()['operatingCost']);$this->assertSame('0.00',$this->body()['recoverableVatAmount']);$this->assertFalse($this->body()['recoverable']);
        $this->classify($s);$this->assertResponseIsSuccessful();$proof=$this->body();$this->assertSame('1000.00',$proof['netAmount']);$this->assertSame('1000.00',$proof['operatingCost']);$this->assertSame('200.00',$proof['recoverableVatAmount']);$this->assertSame('0.00',$proof['newCashMovement']);
        $this->read($s);$this->assertResponseIsSuccessful();$this->assertSame($proof,$this->body()['current']);$this->assertSame('1000.00',$this->body()['operatingCost']);
        $this->assertSame($original,$this->db()->fetchAssociative('SELECT * FROM depense WHERE id=?',[$s['expense']->getId()]));
        foreach(['financial_account_entry','paiement','paiement_depense'] as $table)$this->assertSame(0,(int)$this->db()->fetchOne('SELECT COUNT(*) FROM '.$table));
    }
    public function testExplicitNonrecoverableKeepsFullCostAndHistoryAndExactOldRetry(): void
    {
        $s=$this->scope();$this->classify($s);$this->assertResponseIsSuccessful();$first=$this->body();$this->classify($s,['expectedVersion'=>1,'requestKey'=>'nonrecoverable-second','recoverable'=>false,'reason'=>'Tax is not recoverable']);$this->assertResponseIsSuccessful();$second=$this->body();$this->assertSame('1200.00',$second['operatingCost']);$this->assertSame('0.00',$second['recoverableVatAmount']);
        $this->classify($s);$this->assertResponseIsSuccessful();$this->assertSame($first,$this->body());$this->classify($s,['reason'=>'Changed old request']);$this->assertResponseStatusCodeSame(409);
        $this->read($s);$this->assertResponseIsSuccessful();$this->assertSame([$first,$second],$this->body()['history']);$this->assertSame(2,$this->body()['version']);
    }
    public function testRecoverabilityOmissionDefaultsFalseAndNoCompanyRateIsInferred(): void
    {
        $s=$this->scope();$d=$this->payload(['vatAmount'=>'123.45']);unset($d['recoverable']);$this->post('/api/expenses/'.$s['expense']->getId().'/vat',$d);$this->assertResponseIsSuccessful();$this->assertFalse($this->body()['recoverable']);$this->assertSame('1200.00',$this->body()['operatingCost']);$this->assertSame('1076.55',$this->body()['netAmount']);
    }
    public function testCompanyGateIsPlatformOnlyVersionedAndDisablingPreservesOldAssessment(): void
    {
        $s=$this->scope('accountant',false);$this->httpClient->request('GET','/api/expenses/vat-settings');$this->assertResponseIsSuccessful();$this->assertFalse($this->body()['enabled']);$this->classify($s);$this->assertResponseStatusCodeSame(409);
        $this->configure($s,true,0);$this->assertResponseStatusCodeSame(403);$this->authenticate($this->token($s['root']));$this->configure($s,true,0);$this->assertResponseIsSuccessful();$this->assertSame(1,$this->body()['version']);$this->configure($s,true,0);$this->assertResponseStatusCodeSame(409);
        $this->authenticate($this->token($s['user']));$this->classify($s);$this->assertResponseIsSuccessful();$first=$this->body();$this->authenticate($this->token($s['root']));$this->configure($s,false,1);$this->assertResponseIsSuccessful();
        $this->authenticate($this->token($s['user']));$this->read($s);$this->assertResponseIsSuccessful();$this->assertSame($first,$this->body()['current']);$this->assertFalse($this->body()['policy']['enabled']);$this->classify($s);$this->assertResponseIsSuccessful();$this->assertSame($first,$this->body());$this->classify($s,['expectedVersion'=>1,'requestKey'=>'disabled-new-classification']);$this->assertResponseStatusCodeSame(409);
    }
    public function testManagerAndOwnerRequireExplicitClassificationGrantAndDenialWins(): void
    {
        $s=$this->scope('manager');$this->db()->update('company_membership',['owner'=>1],['id'=>$s['member']->getId()]);$this->classify($s);$this->assertResponseStatusCodeSame(403);$this->read($s);$this->assertResponseIsSuccessful();
        $this->db()->update('agency_membership',['allowed_permissions'=>json_encode(['expense.vat_classify'])],['id'=>$s['assignment']->getId()]);$this->classify($s);$this->assertResponseIsSuccessful();$this->db()->update('agency_membership',['denied_permissions'=>json_encode(['expense.vat_classify'])],['id'=>$s['assignment']->getId()]);$this->classify($s);$this->assertResponseStatusCodeSame(403);
    }
    public function testEmployeeNeedsExplicitClassificationAndFinancialViewAndForeignScopeIsHidden(): void
    {
        $s=$this->scope('employee');$this->read($s);$this->assertResponseStatusCodeSame(403);$this->db()->update('agency_membership',['allowed_permissions'=>json_encode(['expense.vat_classify','report.financial_view'])],['id'=>$s['assignment']->getId()]);$this->classify($s);$this->assertResponseIsSuccessful();
        $this->post('/api/expenses/'.$s['otherExpense']->getId().'/vat',$this->payload());$this->assertResponseStatusCodeSame(404);$this->httpClient->setServerParameter('HTTP_X_AGENCY_ID',(string)$s['otherAgency']->getId());$this->read($s);$this->assertResponseStatusCodeSame(404);
    }
    #[DataProvider('invalidVat')]
    public function testStrictTaxInputsDoNotCreateAssessments(array $extra,int $status): void
    {
        $s=$this->scope();$this->classify($s,$extra);$this->assertResponseStatusCodeSame($status);$this->assertSame(0,(int)$this->db()->fetchOne('SELECT COUNT(*) FROM expense_vat_assessment'));
    }
    public static function invalidVat(): iterable
    {
        foreach([['vatAmount'=>'-1.00'],['vatAmount'=>'1200.01'],['vatAmount'=>1.5],['vatAmount'=>'1.001'],['vatAmount'=>null],['grossAmount'=>'0.00'],['recoverable'=>'true'],['recoverable'=>null],['requestKey'=>'x'],['reason'=>''],['expectedVersion'=>'0'],['companyId'=>1],['vatRate'=>'20.00']] as $d)yield [$d,422];
        yield [['expectedVersion'=>1],409];yield [['grossAmount'=>'1100.00'],409];
    }
    public function testMissingVersionAndChangedExpenseOrCorruptHistoryFailClosed(): void
    {
        $s=$this->scope();$d=$this->payload();unset($d['expectedVersion']);$this->post('/api/expenses/'.$s['expense']->getId().'/vat',$d);$this->assertResponseStatusCodeSame(428);$this->classify($s);$this->assertResponseIsSuccessful();$this->db()->update('depense',['montant'=>'1300.00'],['id'=>$s['expense']->getId()]);$this->read($s);$this->assertResponseStatusCodeSame(409);$this->classify($s);$this->assertResponseStatusCodeSame(409);
        $this->db()->update('depense',['montant'=>'1200.00'],['id'=>$s['expense']->getId()]);$this->db()->update('expense_vat_assessment',['bureau_id'=>$s['otherAgency']->getId()],['expense_id'=>$s['expense']->getId()]);$this->read($s);$this->assertResponseStatusCodeSame(409);
    }
    public function testAssessmentAuditFailureRollsBackMetadata(): void
    {
        $s=$this->scope();$em=self::getContainer()->get('doctrine')->getManager();$user=$em->find(Utilisateur::class,$s['user']->getId());$em->getEventManager()->addEventListener(['onFlush'],new class{public function onFlush(\Doctrine\ORM\Event\OnFlushEventArgs $e):void{foreach($e->getObjectManager()->getUnitOfWork()->getScheduledEntityInsertions() as $x)if($x instanceof ActivityLog&&$x->getEntityType()==='ExpenseVatAssessment')throw new \RuntimeException('VAT audit unavailable');}});
        $r=Request::create('/vat','POST',server:['HTTP_X_COMPANY_ID'=>$s['company']->getId(),'HTTP_X_AGENCY_ID'=>$s['agency']->getId()],content:json_encode($this->payload()));try{self::getContainer()->get(\App\Service\WorkspaceExpenseVat::class)->record($user,$r,$s['expense']->getId());$this->fail('Audit ignored');}catch(\RuntimeException $e){$this->assertSame('VAT audit unavailable',$e->getMessage());}$this->assertSame(0,(int)$this->db()->fetchOne('SELECT COUNT(*) FROM expense_vat_assessment'));
    }

    public function testBankFeeClassificationChangesOnlyCostBreakdownAndRetainsTransferCashProof(): void
    {
        $s=$this->scope();$accounts=[];
        foreach([['cash','2000.00'],['bank','0.00']] as $n=>[$kind,$amount]){
            $this->post('/api/financial-accounts',['requestKey'=>'vat-account-'.$n,'name'=>'Account '.$n,'kind'=>$kind,'openingAmount'=>$amount,'openedAt'=>'2026-01-01T00:00:00Z','reason'=>'Existing funds']);$this->assertResponseIsSuccessful();$accounts[]=$this->body()['id'];
        }
        $transfer=['sourceAccountId'=>$accounts[0],'targetAccountId'=>$accounts[1],'amount'=>'1000.00','bankFeeAmount'=>'12.00','requestKey'=>'vat-bank-fee-transfer','transferredAt'=>'2026-02-01T00:00:00Z','reason'=>'Actual transfer and documented fee','confirmedActualTransfer'=>true];
        $this->post('/api/financial-accounts/transfers',$transfer);$this->assertResponseIsSuccessful();$proof=$this->body();$this->assertSame('/api/expenses/'.$proof['bankFeeExpenseId'].'/vat',$proof['bankFeeVatClassificationPath']);
        $entries=$this->db()->fetchAllAssociative('SELECT * FROM financial_account_entry ORDER BY id');$expense=$this->db()->fetchAssociative('SELECT * FROM depense WHERE id=?',[$proof['bankFeeExpenseId']]);$payments=$this->db()->fetchAllAssociative('SELECT * FROM paiement_depense');
        $this->post($proof['bankFeeVatClassificationPath'],$this->payload(['grossAmount'=>'12.00','vatAmount'=>'2.00']));$this->assertResponseIsSuccessful();$this->assertSame('10.00',$this->body()['operatingCost']);$this->assertSame('2.00',$this->body()['recoverableVatAmount']);
        $this->post('/api/financial-accounts/transfers',$transfer);$this->assertResponseIsSuccessful();$this->assertSame($proof,$this->body());
        $this->assertSame($entries,$this->db()->fetchAllAssociative('SELECT * FROM financial_account_entry ORDER BY id'));$this->assertSame($expense,$this->db()->fetchAssociative('SELECT * FROM depense WHERE id=?',[$proof['bankFeeExpenseId']]));$this->assertSame($payments,$this->db()->fetchAllAssociative('SELECT * FROM paiement_depense'));
        foreach([[$accounts[0],'988.00'],[$accounts[1],'1000.00']] as [$id,$amount]){$this->httpClient->request('GET','/api/financial-accounts/'.$id);$this->assertResponseIsSuccessful();$this->assertSame($amount,$this->body()['recordedBalance']);}
    }
    #[DataProvider('committedVatChanges')]
    public function testCurrentLockedVatEvidenceAndAuthorityOverrideOlderSnapshot(string $kind): void
    {
        $s=$this->scope();$first=$this->db();$second=\Doctrine\DBAL\DriverManager::getConnection($first->getParams());\App\Tests\Support\TestDatabaseGuard::assertSafe($second,'test');$em=self::getContainer()->get('doctrine')->getManager();$user=$em->find(Utilisateur::class,$s['user']->getId());$first->beginTransaction();$proof=null;
        try{
            $this->assertSame(0,(int)$first->fetchOne('SELECT COUNT(*) FROM expense_vat_assessment'));
            if(in_array($kind,['retry','stale'],true)){
                $d=$this->payload();$second->insert('expense_vat_assessment',['expense_id'=>$s['expense']->getId(),'company_id'=>$s['company']->getId(),'bureau_id'=>$s['agency']->getId(),'actor_user_id'=>$s['user']->getId(),'version'=>1,'policy_version'=>1,'gross_amount'=>'1200.00','vat_amount'=>'200.00','recoverable'=>1,'request_key'=>$kind==='retry'?$d['requestKey']:'other-committed-vat','reason'=>$d['reason'],'recorded_at'=>gmdate('Y-m-d H:i:s')]);$proof=(int)$second->lastInsertId();
            }elseif($kind==='disabled')$second->executeStatement('UPDATE company_vat_policy SET enabled=0,version=2');
            elseif($kind==='revocation')$second->update('agency_membership',['denied_permissions'=>json_encode(['expense.vat_classify'])],['id'=>$s['assignment']->getId()]);
            elseif($kind==='amount')$second->update('depense',['montant'=>'1300.00'],['id'=>$s['expense']->getId()]);
            else $second->update('depense',['bureau_id'=>$s['otherAgency']->getId()],['id'=>$s['expense']->getId()]);
            $this->assertSame(0,(int)$first->fetchOne('SELECT COUNT(*) FROM expense_vat_assessment'));
            $request=Request::create('/vat','POST',server:['HTTP_X_COMPANY_ID'=>$s['company']->getId(),'HTTP_X_AGENCY_ID'=>$s['agency']->getId()],content:json_encode($this->payload()));
            try{$result=self::getContainer()->get(\App\Service\WorkspaceExpenseVat::class)->record($user,$request,$s['expense']->getId());if($kind!=='retry')$this->fail('Current VAT state ignored');$this->assertSame($proof,$result['id']);$this->assertSame('1000.00',$result['operatingCost']);}
            catch(\Symfony\Component\HttpKernel\Exception\ConflictHttpException $e){if(!in_array($kind,['stale','disabled','amount'],true))throw $e;$this->assertNotSame('',$e->getMessage());}
            catch(\Symfony\Component\HttpKernel\Exception\AccessDeniedHttpException $e){if($kind!=='revocation')throw $e;$this->assertNotSame('',$e->getMessage());}
            catch(\Symfony\Component\HttpKernel\Exception\NotFoundHttpException $e){if($kind!=='scope')throw $e;$this->assertNotSame('',$e->getMessage());}
        }finally{while($first->isTransactionActive())$first->rollBack();$second->close();}
        $this->assertSame($proof===null?0:1,(int)$first->fetchOne('SELECT COUNT(*) FROM expense_vat_assessment'));
    }
    public static function committedVatChanges(): iterable{foreach(['retry','stale','disabled','revocation','amount','scope'] as $kind)yield [$kind];}
    public function testCompanyPolicyAuditFailureRollsBackSettings(): void
    {
        $s=$this->scope('accountant',false);$em=self::getContainer()->get('doctrine')->getManager();$root=$em->find(Utilisateur::class,$s['root']->getId());$em->getEventManager()->addEventListener(['onFlush'],new class{public function onFlush(\Doctrine\ORM\Event\OnFlushEventArgs $e):void{foreach($e->getObjectManager()->getUnitOfWork()->getScheduledEntityInsertions() as $x)if($x instanceof ActivityLog&&$x->getEntityType()==='CompanyVatPolicy')throw new \RuntimeException('Policy audit unavailable');}});
        $r=Request::create('/vat-policy','PUT',content:json_encode(['enabled'=>true,'expectedVersion'=>0,'reason'=>'Reviewed']));try{self::getContainer()->get(\App\Service\WorkspaceExpenseVat::class)->platformUpdate($root,$s['company']->getId(),$r);$this->fail('Audit ignored');}catch(\RuntimeException $e){$this->assertSame('Policy audit unavailable',$e->getMessage());}$this->assertSame(0,(int)$this->db()->fetchOne('SELECT COUNT(*) FROM company_vat_policy'));
    }
    public function testVatDowngradeRefusesRetainedClassification(): void
    {
        $s=$this->scope();$this->classify($s);$this->assertResponseIsSuccessful();require_once dirname(__DIR__,2).'/src/Migrations/Version20261222090000.php';$migration=new \DoctrineMigrations\Version20261222090000($this->db(),new \Psr\Log\NullLogger());$this->expectException(\Doctrine\Migrations\Exception\AbortMigration::class);$migration->down(new \Doctrine\DBAL\Schema\Schema());
    }

}
