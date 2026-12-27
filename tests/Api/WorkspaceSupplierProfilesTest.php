<?php
declare(strict_types=1);
namespace App\Tests\Api;
use App\Entity\{ActivityLog,Fournisseur,Utilisateur};
use App\Tests\Support\WorkspaceFixtures;
use PHPUnit\Framework\Attributes\DataProvider;
use Symfony\Component\HttpFoundation\Request;
final class WorkspaceSupplierProfilesTest extends ApiTestCase
{
    use WorkspaceFixtures;
    private function scope(bool $grant=true,bool $owner=false): array
    {
        $company=$this->company('Supplier profiles');$agency=$this->agency($company,'Local');$other=$this->agency($company,'Other');$foreign=$this->agency($this->company('Foreign'),'Foreign');$user=$this->makeUser('supplier-profile@test.local',['ROLE_USER'],$foreign);$member=$this->member($company,$user,$owner);$assignment=$this->assign($member,$agency,['accountant']);$this->assign($member,$other,['manager']);$this->em->flush();
        if($grant)$this->db()->update('agency_membership',['allowed_permissions'=>json_encode(['supplier.profile_manage'])],['id'=>$assignment->getId()]);
        $this->authenticate($this->token($user));$this->httpClient->setServerParameter('HTTP_X_COMPANY_ID',(string)$company->getId());$this->httpClient->setServerParameter('HTTP_X_AGENCY_ID',(string)$agency->getId());
        $creation=['requestKey'=>'supplier-profile-create','name'=>'Original Garage','phone'=>'0600000000','email'=>'garage@test.local','address'=>'Original address'];$this->send('POST','/api/expenses/suppliers',$creation);$this->assertResponseIsSuccessful();$id=$this->body()['id'];return compact('company','agency','other','foreign','user','member','assignment','creation','id');
    }
    private function send(string $method,string $url,array $data): void{$this->httpClient->request($method,$url,server:['CONTENT_TYPE'=>'application/json'],content:json_encode((object)$data));}
    private function body(): array{return json_decode($this->httpClient->getResponse()->getContent(),true);}
    private function payload(array $extra=[]): array{return array_replace(['expectedVersion'=>1,'requestKey'=>'supplier-profile-edit','reason'=>'Correct contact information','name'=>'Updated Garage','phone'=>'0611111111','email'=>'updated@test.local','address'=>'Updated address'],$extra);}
    private function edit(array $s,array $extra=[]): void{$this->send('PUT','/api/expenses/suppliers/'.$s['id'],$this->payload($extra));}
    private function history(array $s): void{$this->httpClient->request('GET','/api/expenses/suppliers/'.$s['id'].'/profile-history?limit=1');}
    public function testVersionedContactHistoryPreservesExpenseLabelsAndAmounts(): void
    {
        $s=$this->scope();$expense=['requestKey'=>'before-contact-change','amount'=>'800.00','category'=>'reparation','description'=>'Repair invoice','incurredAt'=>'2026-02-01T00:00:00Z','supplierId'=>$s['id']];$this->send('POST','/api/expenses',$expense);$this->assertResponseIsSuccessful();$expenseId=$this->body()['expenseId'];
        $this->edit($s);$this->assertResponseIsSuccessful();$proof=$this->body();$this->assertSame(1,$proof['sourceVersion']);$this->assertSame(2,$proof['requestVersion']);$this->assertSame('Original Garage',$proof['before']['name']);$this->assertSame($s['user']->getId(),$proof['actorUserId']);$this->assertSame('Correct contact information',$proof['reason']);
        $this->history($s);$this->assertResponseIsSuccessful();$this->assertSame(2,$this->body()['version']);$this->assertSame('Updated Garage',$this->body()['profile']['name']);$this->assertSame([$proof],$this->data());
        $this->httpClient->request('GET','/api/expenses/'.$expenseId);$this->assertResponseIsSuccessful();$this->assertSame('Original Garage',$this->body()['supplierName']);$this->assertSame('800.00',$this->body()['outstandingAmount']);
        $this->send('POST','/api/expenses',array_replace($expense,['requestKey'=>'after-contact-change']));$this->assertResponseIsSuccessful();$this->assertSame('Updated Garage',$this->body()['supplierName']);$this->httpClient->request('GET','/api/expenses/suppliers/'.$s['id']);$this->assertResponseIsSuccessful();$this->assertSame('1600.00',$this->body()['totals']['outstandingAmount']);$this->assertSame(2,$this->body()['supplier']['version']);
        $this->httpClient->request('GET','/api/expenses/suppliers?search=0611111111');$this->assertResponseIsSuccessful();$this->assertSame([$s['id']],array_column($this->data(),'id'));$this->assertSame(1,(int)$this->db()->fetchOne("SELECT COUNT(*) FROM activity_log WHERE entity_type='SupplierProfileChange'"));
    }
    public function testOldRetriesAfterFurtherEditAndArchiveRemainIdempotent(): void
    {
        $s=$this->scope();$this->edit($s);$this->assertResponseIsSuccessful();$first=$this->body();$this->edit($s,['expectedVersion'=>2,'requestKey'=>'supplier-profile-second','name'=>'Second name','phone'=>null,'email'=>'','address'=>null]);$this->assertResponseIsSuccessful();$this->assertNull($this->body()['after']['phone']);
        $this->db()->update('fournisseur',['deleted_at'=>gmdate('Y-m-d H:i:s')],['id'=>$s['id']]);$this->edit($s);$this->assertResponseIsSuccessful();$this->assertSame($first,$this->body());$this->send('POST','/api/expenses/suppliers',$s['creation']);$this->assertResponseIsSuccessful();$this->assertSame($s['id'],$this->body()['id']);$this->assertSame('Second name',$this->body()['name']);$this->assertSame(3,$this->body()['version']);$this->assertTrue($this->body()['archived']);
        $this->history($s);$this->assertResponseIsSuccessful();$this->assertSame(2,$this->body()['meta']['total']);$this->assertCount(1,$this->data());$this->edit($s,['expectedVersion'=>3,'requestKey'=>'archived-profile-edit','name'=>'Third']);$this->assertResponseStatusCodeSame(409);$this->assertSame(2,(int)$this->db()->fetchOne('SELECT COUNT(*) FROM supplier_profile_change'));$this->assertSame(1,(int)$this->db()->fetchOne('SELECT COUNT(*) FROM fournisseur'));
    }
    #[DataProvider('ownerCases')]
    public function testManagePermissionRequiresExplicitGrantEvenForOwner(bool $owner): void
    {
        $s=$this->scope(false,$owner);$this->edit($s);$this->assertResponseStatusCodeSame(403);$this->history($s);$this->assertResponseIsSuccessful();$this->db()->update('agency_membership',['allowed_permissions'=>json_encode(['supplier.profile_manage']),'denied_permissions'=>json_encode(['expense.record'])],['id'=>$s['assignment']->getId()]);$this->edit($s);$this->assertResponseIsSuccessful();$this->db()->update('agency_membership',['denied_permissions'=>json_encode(['supplier.profile_manage'])],['id'=>$s['assignment']->getId()]);$this->edit($s);$this->assertResponseStatusCodeSame(403);$this->db()->update('agency_membership',['denied_permissions'=>json_encode(['report.financial_view'])],['id'=>$s['assignment']->getId()]);$this->history($s);$this->assertResponseStatusCodeSame(403);$this->edit($s);$this->assertResponseStatusCodeSame(403);
    }
    public static function ownerCases(): iterable{yield [false];yield [true];}
    public function testScopeAndLegacyProvenanceAreNotGuessed(): void
    {
        $s=$this->scope();$em=self::getContainer()->get('doctrine')->getManager();$ids=[];foreach([null,$s['foreign']->getId(),$s['other']->getId(),$s['agency']->getId()] as $agencyId){$f=(new Fournisseur())->setRaisonSociale('Legacy')->setCreeAu(new \DateTimeImmutable());if($agencyId)$f->setBureau($em->find(\App\Entity\Bureau::class,$agencyId));$em->persist($f);$em->flush();$ids[]=$f->getId();}
        foreach($ids as $n=>$id){$local=array_replace($s,['id'=>$id]);$this->edit($local);$this->assertResponseStatusCodeSame($n===3?409:404);$this->history($local);$this->assertResponseStatusCodeSame($n===3?409:404);}$this->assertSame(0,(int)$this->db()->fetchOne('SELECT COUNT(*) FROM supplier_profile_change'));
    }
    #[DataProvider('invalidProfiles')]
    public function testInvalidDefinitionsCannotMutateProfile(array $extra,int $status): void{$s=$this->scope();$this->edit($s,$extra);$this->assertResponseStatusCodeSame($status);$this->assertSame(1,(int)$this->db()->fetchOne('SELECT profile_version FROM fournisseur WHERE id=?',[$s['id']]));$this->assertSame(0,(int)$this->db()->fetchOne('SELECT COUNT(*) FROM supplier_profile_change'));}
    public static function invalidProfiles(): iterable{foreach([['expectedVersion'=>'1'],['expectedVersion'=>0],['requestKey'=>'x'],['reason'=>''],['name'=>' '],['name'=>17],['email'=>'invalid'],['phone'=>1234],['address'=>str_repeat('x',256)],['companyId'=>1],['bureauId'=>1],['paidAmount'=>'0.00']] as $extra)yield [$extra,422];yield [['expectedVersion'=>2],409];}
    public function testMissingVersionNoOpAndChangedRetryAreRejected(): void
    {
        $s=$this->scope();$d=$this->payload();unset($d['expectedVersion']);$this->send('PUT','/api/expenses/suppliers/'.$s['id'],$d);$this->assertResponseStatusCodeSame(428);$this->edit($s,array_intersect_key($s['creation'],array_flip(['name','phone','email','address'])));$this->assertResponseStatusCodeSame(409);$this->edit($s);$this->assertResponseIsSuccessful();$this->edit($s,['name'=>'Different']);$this->assertResponseStatusCodeSame(409);$this->edit($s,['requestKey'=>'stale-new-request']);$this->assertResponseStatusCodeSame(409);$this->assertSame(1,(int)$this->db()->fetchOne('SELECT COUNT(*) FROM supplier_profile_change'));
    }
    #[DataProvider('corruptions')]
    public function testCorruptedCacheOrHistoryBlocksFurtherChanges(string $kind): void
    {
        $s=$this->scope();$this->edit($s);$this->assertResponseIsSuccessful();if($kind==='cache')$this->db()->update('fournisseur',['telephone'=>'Corrupt'],['id'=>$s['id']]);elseif($kind==='version')$this->db()->update('fournisseur',['profile_version'=>3],['id'=>$s['id']]);else $this->db()->update('supplier_profile_change',['company_id'=>$s['company']->getId()+1],['supplier_id'=>$s['id']]);$this->history($s);$this->assertResponseStatusCodeSame(409);$this->edit($s,['expectedVersion'=>2,'requestKey'=>'corrupt-profile-edit','name'=>'Next']);$this->assertResponseStatusCodeSame(409);$this->assertSame(1,(int)$this->db()->fetchOne('SELECT COUNT(*) FROM supplier_profile_change'));
    }
    public static function corruptions(): iterable{foreach(['cache','version','history'] as $kind)yield [$kind];}
    public function testAuditFailureRollsBackContactsVersionAndEvidence(): void
    {
        $s=$this->scope();$em=self::getContainer()->get('doctrine')->getManager();$user=$em->find(Utilisateur::class,$s['user']->getId());$em->getEventManager()->addEventListener(['onFlush'],new class{public function onFlush(\Doctrine\ORM\Event\OnFlushEventArgs $e):void{foreach($e->getObjectManager()->getUnitOfWork()->getScheduledEntityInsertions() as $x)if($x instanceof ActivityLog&&$x->getEntityType()==='SupplierProfileChange')throw new \RuntimeException('Supplier audit unavailable');}});$request=Request::create('/supplier','PUT',server:['HTTP_X_COMPANY_ID'=>$s['company']->getId(),'HTTP_X_AGENCY_ID'=>$s['agency']->getId()],content:json_encode($this->payload()));try{self::getContainer()->get(\App\Service\WorkspaceSupplierProfiles::class)->update($user,$request,$s['id']);$this->fail('Audit ignored');}catch(\RuntimeException $e){$this->assertSame('Supplier audit unavailable',$e->getMessage());}$this->assertSame(['raison_sociale'=>'Original Garage','profile_version'=>1],$this->db()->fetchAssociative('SELECT raison_sociale,profile_version FROM fournisseur WHERE id=?',[$s['id']]));$this->assertSame(0,(int)$this->db()->fetchOne('SELECT COUNT(*) FROM supplier_profile_change'));
    }
    public function testDowngradeRefusesToDiscardProfileEvidence(): void
    {
        $s=$this->scope();$this->edit($s);$this->assertResponseIsSuccessful();require_once dirname(__DIR__,2).'/src/Migrations/Version20261222170000.php';$migration=new \DoctrineMigrations\Version20261222170000($this->db(),new \Psr\Log\NullLogger());$this->expectException(\Doctrine\Migrations\Exception\AbortMigration::class);$migration->down(new \Doctrine\DBAL\Schema\Schema());
    }
    #[DataProvider('committedChanges')]
    public function testCurrentCommittedProfileAndAuthorityOverrideOlderSnapshot(string $kind): void
    {
        $s=$this->scope();$first=$this->db();$second=\Doctrine\DBAL\DriverManager::getConnection($first->getParams());\App\Tests\Support\TestDatabaseGuard::assertSafe($second,'test');$em=self::getContainer()->get('doctrine')->getManager();$user=$em->find(Utilisateur::class,$s['user']->getId());$d=$this->payload();$proof=null;$first->beginTransaction();
        try{
            $this->assertSame(1,(int)$first->fetchOne('SELECT profile_version FROM fournisseur WHERE id=?',[$s['id']]));$second->beginTransaction();
            if(in_array($kind,['retry','stale'],true)){
                $before=array_intersect_key($s['creation'],array_flip(['name','phone','email','address']));$after=array_intersect_key($d,array_flip(['name','phone','email','address']));
                $second->insert('supplier_profile_change',['supplier_id'=>$s['id'],'company_id'=>$s['company']->getId(),'bureau_id'=>$s['agency']->getId(),'actor_user_id'=>$s['user']->getId(),'source_version'=>1,'request_key'=>$kind==='retry'?$d['requestKey']:'another-committed-profile','reason'=>$d['reason'],'before_profile'=>json_encode($before),'after_profile'=>json_encode($after),'recorded_at'=>gmdate('Y-m-d H:i:s')]);$proof=(int)$second->lastInsertId();$second->update('fournisseur',['raison_sociale'=>$d['name'],'telephone'=>$d['phone'],'email'=>$d['email'],'adresse'=>$d['address'],'profile_version'=>2],['id'=>$s['id']]);
            }elseif($kind==='revocation')$second->update('agency_membership',['denied_permissions'=>json_encode(['supplier.profile_manage'])],['id'=>$s['assignment']->getId()]);
            else $second->update('fournisseur',['bureau_id'=>$s['other']->getId()],['id'=>$s['id']]);
            $second->commit();$this->assertSame(1,(int)$first->fetchOne('SELECT profile_version FROM fournisseur WHERE id=?',[$s['id']]));$request=Request::create('/supplier','PUT',server:['HTTP_X_COMPANY_ID'=>$s['company']->getId(),'HTTP_X_AGENCY_ID'=>$s['agency']->getId()],content:json_encode($d));
            try{$result=self::getContainer()->get(\App\Service\WorkspaceSupplierProfiles::class)->update($user,$request,$s['id']);if($kind!=='retry')$this->fail('Committed current supplier state ignored');$this->assertSame($proof,$result['id']);}
            catch(\Symfony\Component\HttpKernel\Exception\ConflictHttpException $e){if($kind!=='stale')throw $e;$this->assertNotSame('',$e->getMessage());}
            catch(\Symfony\Component\HttpKernel\Exception\AccessDeniedHttpException $e){if($kind!=='revocation')throw $e;$this->assertNotSame('',$e->getMessage());}
            catch(\Symfony\Component\HttpKernel\Exception\NotFoundHttpException $e){if($kind!=='scope')throw $e;$this->assertNotSame('',$e->getMessage());}
        }finally{while($first->isTransactionActive())$first->rollBack();$second->close();}$this->assertSame($proof===null?0:1,(int)$first->fetchOne('SELECT COUNT(*) FROM supplier_profile_change'));
    }
    public static function committedChanges(): iterable{foreach(['retry','stale','revocation','scope'] as $kind)yield [$kind];}

    public function testExtendedSupplierFieldsAreCreatedEditedClearedAndRetainedWithoutMoney(): void
    {
        $s=$this->scope();$extra=['contactFirstName'=>'Amine','contactLastName'=>'Bennani','city'=>'Casablanca','taxIdentifier'=>'001234567890123','bankDetails'=>'Bank details entered manually','notes'=>'Call before delivery'];$creation=array_replace($s['creation'],$extra,['requestKey'=>'supplier-with-extra-fields']);$this->send('POST','/api/expenses/suppliers',$creation);$this->assertResponseIsSuccessful();$id=$this->body()['id'];foreach($extra as $key=>$value)$this->assertSame($value,$this->body()[$key]);
        $local=array_replace($s,['id'=>$id]);$changed=array_replace($extra,['city'=>'Rabat','notes'=>'New contact instructions']);$this->edit($local,$changed);$this->assertResponseIsSuccessful();$first=$this->body();$this->assertSame($extra['city'],$first['before']['city']);$this->assertSame('Rabat',$first['after']['city']);$this->assertSame($extra['bankDetails'],$first['after']['bankDetails']);
        $this->send('POST','/api/expenses/suppliers',$creation);$this->assertResponseIsSuccessful();$this->assertSame($id,$this->body()['id']);$this->assertSame('Rabat',$this->body()['city']);$this->assertSame(2,$this->body()['version']);
        $this->edit($local,['expectedVersion'=>2,'requestKey'=>'clear-extra-fields']);$this->assertResponseIsSuccessful();foreach($extra as $key=>$value)$this->assertNull($this->body()['after'][$key]);$this->edit($local,$changed);$this->assertResponseIsSuccessful();$this->assertSame($first,$this->body());$this->history($local);$this->assertResponseIsSuccessful();$this->assertSame(3,$this->body()['version']);$this->assertSame(2,$this->body()['meta']['total']);$this->assertSame(0,(int)$this->db()->fetchOne('SELECT COUNT(*) FROM depense'));$this->assertSame(0,(int)$this->db()->fetchOne('SELECT COUNT(*) FROM financial_account_entry'));
    }
    public function testOlderFourFieldEvidenceAndRetrySurviveExtendedProfiles(): void
    {
        $s=$this->scope();$this->edit($s);$this->assertResponseIsSuccessful();$proof=$this->body();$id=$proof['id'];$keys=array_flip(['name','phone','email','address']);$before=array_intersect_key($proof['before'],$keys);$after=array_intersect_key($proof['after'],$keys);$creation=array_intersect_key($s['creation'],$keys+['requestKey'=>true]);$this->db()->update('fournisseur',['workspace_creation'=>json_encode($creation)],['id'=>$s['id']]);$this->db()->update('supplier_profile_change',['before_profile'=>json_encode(array_reverse($before,true)),'after_profile'=>json_encode(array_reverse($after,true))],['id'=>$id]);$raw=$this->db()->fetchAssociative('SELECT before_profile,after_profile FROM supplier_profile_change WHERE id=?',[$id]);
        $this->history($s);$this->assertResponseIsSuccessful();$this->assertNull($this->body()['profile']['city']);$this->edit($s,['expectedVersion'=>2,'requestKey'=>'extended-after-old-proof','city'=>'Fes']);$this->assertResponseIsSuccessful();$this->edit($s);$this->assertResponseIsSuccessful();$this->assertSame($id,$this->body()['id']);$this->assertSame(array_reverse($after,true),$this->body()['after']);$this->send('POST','/api/expenses/suppliers',$s['creation']);$this->assertResponseIsSuccessful();$this->assertSame('Fes',$this->body()['city']);$this->assertSame($raw,$this->db()->fetchAssociative('SELECT before_profile,after_profile FROM supplier_profile_change WHERE id=?',[$id]));
    }
    #[DataProvider('invalidExtraFields')]
    public function testExtraFieldsValidateBeforeCreateOrEdit(string $field,mixed $value): void
    {
        $s=$this->scope();$this->edit($s,[$field=>$value]);$this->assertResponseStatusCodeSame(422);$this->send('POST','/api/expenses/suppliers',array_replace($s['creation'],['requestKey'=>'invalid-extra-create',$field=>$value]));$this->assertResponseStatusCodeSame(422);$this->assertSame(1,(int)$this->db()->fetchOne('SELECT COUNT(*) FROM fournisseur'));$this->assertSame(0,(int)$this->db()->fetchOne('SELECT COUNT(*) FROM supplier_profile_change'));
    }
    public static function invalidExtraFields(): iterable{foreach(\App\Entity\Fournisseur::EXTRA_PROFILE_LIMITS as $key=>$max){yield [$key,str_repeat('x',$max+1)];yield [$key,123];yield [$key,' '];}}

}
