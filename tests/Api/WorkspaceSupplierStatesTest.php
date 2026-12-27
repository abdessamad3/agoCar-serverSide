<?php
declare(strict_types=1);
namespace App\Tests\Api;
use App\Entity\{ActivityLog,FinancialAccount,FinancialAccountEntry,Fournisseur,Utilisateur};
use App\Tests\Support\WorkspaceFixtures;
use PHPUnit\Framework\Attributes\DataProvider;
use Symfony\Component\HttpFoundation\Request;
final class WorkspaceSupplierStatesTest extends ApiTestCase
{
    use WorkspaceFixtures;
    private function scope(bool $grant=true,bool $owner=false): array
    {
        $company=$this->company('Supplier states');$agency=$this->agency($company,'Local');$other=$this->agency($company,'Other');$foreign=$this->agency($this->company('Foreign'),'Foreign');$user=$this->makeUser('supplier-state@test.local',['ROLE_USER'],$foreign);$member=$this->member($company,$user,$owner);$assignment=$this->assign($member,$agency,['accountant']);$this->assign($member,$other,['manager']);
        $account=new FinancialAccount($agency,$company->getId(),$user->getId(),['requestKey'=>'supplier-state-cash','name'=>'Cash','kind'=>'cash','openingAmount'=>'1000.00','openedAt'=>new \DateTimeImmutable('2026-01-01T00:00:00Z'),'reason'=>'Existing funds']);$this->em->persist($account);$this->em->persist(new FinancialAccountEntry($account,$user->getId()));$this->em->flush();
        if($grant)$this->db()->update('agency_membership',['allowed_permissions'=>json_encode(['supplier.state_manage','supplier.profile_manage'])],['id'=>$assignment->getId()]);$this->authenticate($this->token($user));$this->httpClient->setServerParameter('HTTP_X_COMPANY_ID',(string)$company->getId());$this->httpClient->setServerParameter('HTTP_X_AGENCY_ID',(string)$agency->getId());$creation=['requestKey'=>'supplier-state-create','name'=>'State Garage'];$this->post('/api/expenses/suppliers',$creation);$this->assertResponseIsSuccessful();$id=$this->body()['id'];return compact('company','agency','other','foreign','user','member','assignment','account','creation','id');
    }
    private function post(string $url,array $d): void{$this->httpClient->request('POST',$url,server:['CONTENT_TYPE'=>'application/json'],content:json_encode((object)$d));}
    private function body(): array{return json_decode($this->httpClient->getResponse()->getContent(),true);}
    private function payload(array $extra=[]): array{return array_replace(['expectedVersion'=>1,'requestKey'=>'supplier-state-archive','reason'=>'No new orders with this supplier'],$extra);}
    private function change(array $s,string $action='archive',array $extra=[]): void{$this->post('/api/expenses/suppliers/'.$s['id'].'/'.$action,$this->payload($extra));}
    private function history(array $s): void{$this->httpClient->request('GET','/api/expenses/suppliers/'.$s['id'].'/state-history?limit=1');}
    private function expense(array $s,string $key='supplier-state-expense'): void{$this->post('/api/expenses',['requestKey'=>$key,'amount'=>'800.00','category'=>'reparation','description'=>'Repair invoice','incurredAt'=>'2026-02-01T00:00:00Z','supplierId'=>$s['id']]);}
    public function testArchiveRetainsDebtAndAllowsActualSettlementWithoutAnotherExpense(): void
    {
        $s=$this->scope();$this->expense($s);$this->assertResponseIsSuccessful();$expense=$this->body()['expenseId'];$this->change($s);$this->assertResponseIsSuccessful();$proof=$this->body();$this->assertSame('archived',$proof['status']);$this->assertSame(2,$proof['requestVersion']);$this->assertSame($s['user']->getId(),$proof['actorUserId']);$this->expense($s,'new-order-archived');$this->assertResponseStatusCodeSame(404);
        $this->httpClient->request('GET','/api/expenses/suppliers/'.$s['id']);$this->assertResponseIsSuccessful();$this->assertSame('800.00',$this->body()['totals']['outstandingAmount']);$this->assertTrue($this->body()['supplier']['archived']);$this->assertSame(2,$this->body()['supplier']['stateVersion']);
        $this->post('/api/expenses/'.$expense.'/payments',['expectedVersion'=>1,'requestKey'=>'pay-archived-supplier','accountId'=>$s['account']->getId(),'amount'=>'300.00','paidAt'=>'2026-02-02T00:00:00Z','reason'=>'Actual partial payment','confirmedActualPayment'=>true]);$this->assertResponseIsSuccessful();$this->httpClient->request('GET','/api/expenses/suppliers/'.$s['id']);$this->assertResponseIsSuccessful();$this->assertSame('500.00',$this->body()['totals']['outstandingAmount']);$this->assertSame('800.00',$this->body()['totals']['expenseAmount']);$this->assertSame('300.00',$this->body()['totals']['paidAmount']);
        $this->history($s);$this->assertResponseIsSuccessful();$this->assertSame([$proof],$this->data());$this->assertSame('archived',$this->body()['status']);$this->assertSame(1,(int)$this->db()->fetchOne('SELECT COUNT(*) FROM depense'));$this->assertSame(2,(int)$this->db()->fetchOne('SELECT COUNT(*) FROM financial_account_entry'));$this->assertSame(1,(int)$this->db()->fetchOne("SELECT COUNT(*) FROM activity_log WHERE entity_type='SupplierStateChange'"));
    }
    public function testReactivationHistoryRetriesAndProfileVersionRemainIndependent(): void
    {
        $s=$this->scope();$this->change($s);$this->assertResponseIsSuccessful();$archive=$this->body();$this->change($s,'reactivate',['expectedVersion'=>2,'requestKey'=>'supplier-state-reactivate']);$this->assertResponseIsSuccessful();$this->assertSame('active',$this->body()['status']);$this->change($s);$this->assertResponseIsSuccessful();$this->assertSame($archive,$this->body());
        $this->httpClient->request('PUT','/api/expenses/suppliers/'.$s['id'],server:['CONTENT_TYPE'=>'application/json'],content:json_encode(['expectedVersion'=>1,'requestKey'=>'supplier-state-profile','reason'=>'Correct name','name'=>'Updated Garage']));$this->assertResponseIsSuccessful();$this->post('/api/expenses/suppliers',$s['creation']);$this->assertResponseIsSuccessful();$this->assertSame(2,$this->body()['version']);$this->assertSame(3,$this->body()['stateVersion']);$this->assertSame('Updated Garage',$this->body()['name']);$this->expense($s);$this->assertResponseIsSuccessful();$this->assertSame('Updated Garage',$this->body()['supplierName']);
        $this->history($s);$this->assertResponseIsSuccessful();$this->assertSame(2,$this->body()['meta']['total']);$this->assertCount(1,$this->data());$this->assertSame('reactivate',$this->data()[0]['action']);$this->change($s,'archive',['expectedVersion'=>3,'requestKey'=>'archive-supplier-again']);$this->assertResponseIsSuccessful();$this->change($s,'reactivate',['expectedVersion'=>2,'requestKey'=>'supplier-state-reactivate']);$this->assertResponseIsSuccessful();$this->assertSame(3,$this->body()['requestVersion']);$this->assertSame(3,(int)$this->db()->fetchOne('SELECT COUNT(*) FROM supplier_state_change'));
    }
    public function testScopedActiveArchivedAllFiltersAndSearch(): void
    {
        $s=$this->scope();$this->change($s);$this->assertResponseIsSuccessful();$this->post('/api/expenses/suppliers',['requestKey'=>'active-other-supplier','name'=>'Other Supplier']);$this->assertResponseIsSuccessful();$other=$this->body()['id'];
        foreach([''=>[$other],'?status=active'=>[$other],'?status=archived'=>[$s['id']],'?status=all'=>[$s['id'],$other],'?status=all&search=State'=>[$s['id']]] as $query=>$ids){$this->httpClient->request('GET','/api/expenses/suppliers'.$query);$this->assertResponseIsSuccessful();$this->assertSame($ids,array_column($this->data(),'id'));$this->assertSame(count($ids),$this->body()['meta']['total']);}$this->httpClient->request('GET','/api/expenses/suppliers?status=invalid');$this->assertResponseStatusCodeSame(422);
        $this->httpClient->setServerParameter('HTTP_X_AGENCY_ID',(string)$s['other']->getId());$this->httpClient->request('GET','/api/expenses/suppliers?status=all');$this->assertResponseIsSuccessful();$this->assertSame([],$this->data());
    }
    #[DataProvider('ownerCases')]
    public function testExplicitStateAuthorityIsIndependentOfProfileAndExpensePermissions(bool $owner): void
    {
        $s=$this->scope(false,$owner);$this->change($s);$this->assertResponseStatusCodeSame(403);$this->db()->update('agency_membership',['allowed_permissions'=>json_encode(['supplier.profile_manage'])],['id'=>$s['assignment']->getId()]);$this->change($s);$this->assertResponseStatusCodeSame(403);$this->db()->update('agency_membership',['allowed_permissions'=>json_encode(['supplier.state_manage']),'denied_permissions'=>json_encode(['expense.record','supplier.profile_manage'])],['id'=>$s['assignment']->getId()]);$this->change($s);$this->assertResponseIsSuccessful();$this->db()->update('agency_membership',['denied_permissions'=>json_encode(['supplier.state_manage'])],['id'=>$s['assignment']->getId()]);$this->change($s);$this->assertResponseStatusCodeSame(403);$this->history($s);$this->assertResponseIsSuccessful();$this->db()->update('agency_membership',['denied_permissions'=>json_encode(['report.financial_view'])],['id'=>$s['assignment']->getId()]);$this->history($s);$this->assertResponseStatusCodeSame(403);$this->change($s);$this->assertResponseStatusCodeSame(403);
    }
    public static function ownerCases(): iterable{yield [false];yield [true];}
    public function testForeignUnownedAndUnregisteredSourcesCannotBeAdopted(): void
    {
        $s=$this->scope();$em=self::getContainer()->get('doctrine')->getManager();$ids=[];foreach([null,$s['foreign']->getId(),$s['other']->getId(),$s['agency']->getId()] as $agency){$f=(new Fournisseur())->setRaisonSociale('Legacy')->setCreeAu(new \DateTimeImmutable());if($agency)$f->setBureau($em->find(\App\Entity\Bureau::class,$agency));$em->persist($f);$em->flush();$ids[]=$f->getId();}foreach($ids as $n=>$id){$local=array_replace($s,['id'=>$id]);$this->change($local);$this->assertResponseStatusCodeSame($n===3?409:404);$this->history($local);$this->assertResponseStatusCodeSame($n===3?409:404);}
        $this->db()->update('fournisseur',['deleted_at'=>gmdate('Y-m-d H:i:s')],['id'=>$s['id']]);$this->change($s,'reactivate');$this->assertResponseStatusCodeSame(409);$this->history($s);$this->assertResponseStatusCodeSame(409);$this->assertSame(0,(int)$this->db()->fetchOne('SELECT COUNT(*) FROM supplier_state_change'));
    }
    #[DataProvider('badChanges')]
    public function testInvalidStatePayloadCannotMutate(array $extra,int $status): void{$s=$this->scope();$this->change($s,'archive',$extra);$this->assertResponseStatusCodeSame($status);$this->assertSame(0,(int)$this->db()->fetchOne('SELECT COUNT(*) FROM supplier_state_change'));$this->assertNull($this->db()->fetchOne('SELECT deleted_at FROM fournisseur WHERE id=?',[$s['id']]));}
    public static function badChanges(): iterable{foreach([['expectedVersion'=>'1'],['expectedVersion'=>0],['reason'=>''],['requestKey'=>'short'],['companyId'=>1],['status'=>'archived'],['deletedAt'=>'2026-01-01'],['name'=>'Changed']] as $d)yield [$d,422];yield [['expectedVersion'=>2],409];}
    public function testMissingVersionSameStateChangedRetryAndWrongSupplierKeyAreRejected(): void
    {
        $s=$this->scope();$d=$this->payload();unset($d['expectedVersion']);$this->post('/api/expenses/suppliers/'.$s['id'].'/archive',$d);$this->assertResponseStatusCodeSame(428);$this->change($s,'reactivate');$this->assertResponseStatusCodeSame(409);$this->change($s);$this->assertResponseIsSuccessful();$this->change($s,'archive',['reason'=>'Changed']);$this->assertResponseStatusCodeSame(409);$this->change($s,'archive',['expectedVersion'=>2,'requestKey'=>'already-archived-new']);$this->assertResponseStatusCodeSame(409);$this->post('/api/expenses/suppliers',['requestKey'=>'another-state-supplier','name'=>'Another']);$this->assertResponseIsSuccessful();$other=array_replace($s,['id'=>$this->body()['id']]);$this->change($other);$this->assertResponseStatusCodeSame(409);$this->assertSame(1,(int)$this->db()->fetchOne('SELECT COUNT(*) FROM supplier_state_change'));
    }
    #[DataProvider('corruptions')]
    public function testCorruptStateEvidenceOrCacheCannotAllowNewOrdersOrChanges(string $kind): void
    {
        $s=$this->scope();$this->change($s);$this->assertResponseIsSuccessful();if($kind==='cache')$this->db()->update('fournisseur',['deleted_at'=>null],['id'=>$s['id']]);elseif($kind==='version')$this->db()->update('fournisseur',['state_version'=>1],['id'=>$s['id']]);else $this->db()->update('supplier_state_change',['bureau_id'=>$s['other']->getId()],['supplier_id'=>$s['id']]);$this->history($s);$this->assertResponseStatusCodeSame(409);$this->change($s,'reactivate',['expectedVersion'=>2,'requestKey'=>'corrupt-reactivate']);$this->assertResponseStatusCodeSame(409);$this->expense($s);$this->assertResponseStatusCodeSame($kind==='cache'?409:404);$this->assertSame(0,(int)$this->db()->fetchOne('SELECT COUNT(*) FROM depense'));
    }
    public static function corruptions(): iterable{foreach(['cache','version','scope'] as $k)yield [$k];}
    public function testAuditFailureRollsBackArchiveProofAndVersion(): void
    {
        $s=$this->scope();$em=self::getContainer()->get('doctrine')->getManager();$user=$em->find(Utilisateur::class,$s['user']->getId());$em->getEventManager()->addEventListener(['onFlush'],new class{public function onFlush(\Doctrine\ORM\Event\OnFlushEventArgs $e):void{foreach($e->getObjectManager()->getUnitOfWork()->getScheduledEntityInsertions() as $x)if($x instanceof ActivityLog&&$x->getEntityType()==='SupplierStateChange')throw new \RuntimeException('Supplier state audit unavailable');}});$r=Request::create('/supplier-state','POST',server:['HTTP_X_COMPANY_ID'=>$s['company']->getId(),'HTTP_X_AGENCY_ID'=>$s['agency']->getId()],content:json_encode($this->payload()));try{self::getContainer()->get(\App\Service\WorkspaceSupplierProfiles::class)->changeState($user,$r,$s['id'],'archive');$this->fail('Audit ignored');}catch(\RuntimeException $e){$this->assertSame('Supplier state audit unavailable',$e->getMessage());}$this->assertSame(['deleted_at'=>null,'state_version'=>1],$this->db()->fetchAssociative('SELECT deleted_at,state_version FROM fournisseur WHERE id=?',[$s['id']]));$this->assertSame(0,(int)$this->db()->fetchOne('SELECT COUNT(*) FROM supplier_state_change'));
    }
    public function testDowngradeRefusesToDiscardStateEvidence(): void
    {
        $s=$this->scope();$this->change($s);$this->assertResponseIsSuccessful();require_once dirname(__DIR__,2).'/src/Migrations/Version20261222180000.php';$m=new \DoctrineMigrations\Version20261222180000($this->db(),new \Psr\Log\NullLogger());$this->expectException(\Doctrine\Migrations\Exception\AbortMigration::class);$m->down(new \Doctrine\DBAL\Schema\Schema());
    }
    #[DataProvider('committedChanges')]
    public function testCommittedArchiveScopeAndRevocationOverrideOlderSnapshot(string $kind): void
    {
        $s=$this->scope();$first=$this->db();$second=\Doctrine\DBAL\DriverManager::getConnection($first->getParams());\App\Tests\Support\TestDatabaseGuard::assertSafe($second,'test');$em=self::getContainer()->get('doctrine')->getManager();$user=$em->find(Utilisateur::class,$s['user']->getId());$d=$this->payload();$proof=null;$first->beginTransaction();
        try{
            $this->assertSame(1,(int)$first->fetchOne('SELECT state_version FROM fournisseur WHERE id=?',[$s['id']]));$second->beginTransaction();
            if(in_array($kind,['retry','stale'],true)){
                $at=gmdate('Y-m-d H:i:s');$second->insert('supplier_state_change',['supplier_id'=>$s['id'],'company_id'=>$s['company']->getId(),'bureau_id'=>$s['agency']->getId(),'actor_user_id'=>$s['user']->getId(),'source_version'=>1,'action'=>'archive','request_key'=>$kind==='retry'?$d['requestKey']:'another-committed-archive','reason'=>$d['reason'],'recorded_at'=>$at]);$proof=(int)$second->lastInsertId();$second->update('fournisseur',['deleted_at'=>$at,'state_version'=>2],['id'=>$s['id']]);
            }elseif($kind==='revocation')$second->update('agency_membership',['denied_permissions'=>json_encode(['supplier.state_manage'])],['id'=>$s['assignment']->getId()]);
            else $second->update('fournisseur',['bureau_id'=>$s['other']->getId()],['id'=>$s['id']]);
            $second->commit();$this->assertSame(1,(int)$first->fetchOne('SELECT state_version FROM fournisseur WHERE id=?',[$s['id']]));$r=Request::create('/supplier-state','POST',server:['HTTP_X_COMPANY_ID'=>$s['company']->getId(),'HTTP_X_AGENCY_ID'=>$s['agency']->getId()],content:json_encode($d));
            try{$result=self::getContainer()->get(\App\Service\WorkspaceSupplierProfiles::class)->changeState($user,$r,$s['id'],'archive');if($kind!=='retry')$this->fail('Committed supplier state ignored');$this->assertSame($proof,$result['id']);}
            catch(\Symfony\Component\HttpKernel\Exception\ConflictHttpException $e){if($kind!=='stale')throw $e;$this->assertNotSame('',$e->getMessage());}
            catch(\Symfony\Component\HttpKernel\Exception\AccessDeniedHttpException $e){if($kind!=='revocation')throw $e;$this->assertNotSame('',$e->getMessage());}
            catch(\Symfony\Component\HttpKernel\Exception\NotFoundHttpException $e){if($kind!=='scope')throw $e;$this->assertNotSame('',$e->getMessage());}
        }finally{while($first->isTransactionActive())$first->rollBack();$second->close();}$this->assertSame($proof===null?0:1,(int)$first->fetchOne('SELECT COUNT(*) FROM supplier_state_change'));
    }
    public static function committedChanges(): iterable{foreach(['retry','stale','revocation','scope'] as $kind)yield [$kind];}
    public function testMigrationReplayPreservesOldArchiveOwnershipContactsAndCreation(): void
    {
        $s=$this->scope();$this->db()->update('fournisseur',['deleted_at'=>'2026-01-02 00:00:00','ice'=>'0012345'],['id'=>$s['id']]);$before=$this->db()->fetchAssociative('SELECT bureau_id,deleted_at,ice,workspace_creation FROM fournisseur WHERE id=?',[$s['id']]);require_once dirname(__DIR__,2).'/src/Migrations/Version20261222180000.php';$down=new \DoctrineMigrations\Version20261222180000($this->db(),new \Psr\Log\NullLogger());$down->down(new \Doctrine\DBAL\Schema\Schema());$up=new \DoctrineMigrations\Version20261222180000($this->db(),new \Psr\Log\NullLogger());$up->up(new \Doctrine\DBAL\Schema\Schema());foreach($down->getSql() as $sql)$this->db()->executeStatement($sql->getStatement());try{$this->assertSame($before,$this->db()->fetchAssociative('SELECT bureau_id,deleted_at,ice,workspace_creation FROM fournisseur WHERE id=?',[$s['id']]));}finally{foreach($up->getSql() as $sql)$this->db()->executeStatement($sql->getStatement());}$this->assertSame(1,(int)$this->db()->fetchOne('SELECT state_version FROM fournisseur WHERE id=?',[$s['id']]));$this->assertSame(0,(int)$this->db()->fetchOne('SELECT COUNT(*) FROM supplier_state_change'));
    }

}
