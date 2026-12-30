<?php
declare(strict_types=1);
namespace App\Tests\Api;
use App\Entity\{ActivityLog,Depense,FinancialAccount,FinancialAccountEntry,Utilisateur};
use App\Service\PrivateExpenseAttachmentStorage;
use App\Tests\Support\WorkspaceFixtures;
use PHPUnit\Framework\Attributes\DataProvider;
use Symfony\Component\HttpFoundation\{BinaryFileResponse,Request};
use Symfony\Component\HttpFoundation\File\UploadedFile;
final class WorkspaceExpenseAttachmentsTest extends ApiTestCase
{
    use WorkspaceFixtures;
    use \App\Tests\Support\PrivateFinancialImageChecks;
    protected function financialImageDomain(): string{return 'expense';}
    private const PDF="%PDF-1.4\n1 0 obj\n<< /Type /Catalog >>\nendobj\n%%EOF\n";
    private array $temporaryFiles=[];
    private function directory(): string{return dirname(__DIR__,2).'/var/test-expense-attachments';}
    protected function tearDown(): void
    {
        if(is_dir($this->directory())&&!is_link($this->directory()))foreach(new \DirectoryIterator($this->directory()) as $f)if(!$f->isDot()&&($f->isFile()||$f->isLink()))unlink($f->getPathname());foreach($this->temporaryFiles as $file)if(is_file($file))unlink($file);parent::tearDown();
    }
    private function file(string $content=self::PDF,string $name='invoice.pdf'): UploadedFile{$path=tempnam(sys_get_temp_dir(),'kh-exp-');$this->temporaryFiles[]=$path;file_put_contents($path,$content);return new UploadedFile($path,$name,'application/pdf',null,true);}
    private function scope(bool $grant=true,bool $owner=false): array
    {
        $company=$this->company('Expense files');$agency=$this->agency($company,'Local');$other=$this->agency($company,'Other');$foreign=$this->agency($this->company('Foreign'),'Foreign');$user=$this->makeUser('expense-files@test.local',['ROLE_USER'],$foreign);$member=$this->member($company,$user,$owner);$assignment=$this->assign($member,$agency,['accountant']);$this->assign($member,$other,['accountant']);$accounts=[];
        foreach(['cash'=>'1000.00','bank'=>'0.00'] as $kind=>$amount){$account=new FinancialAccount($agency,$company->getId(),$user->getId(),['requestKey'=>'expense-file-'.$kind,'name'=>$kind,'kind'=>$kind,'openingAmount'=>$amount,'openedAt'=>new \DateTimeImmutable('2026-01-01T00:00:00Z'),'reason'=>'Existing funds']);$this->em->persist($account);$this->em->persist(new FinancialAccountEntry($account,$user->getId()));$accounts[$kind]=$account;}$this->em->flush();if($grant)$this->db()->update('agency_membership',['allowed_permissions'=>json_encode(['expense.attachment_view','expense.attachment_upload'])],['id'=>$assignment->getId()]);
        $this->authenticate($this->token($user));$this->httpClient->setServerParameter('HTTP_X_COMPANY_ID',(string)$company->getId());$this->httpClient->setServerParameter('HTTP_X_AGENCY_ID',(string)$agency->getId());$this->post('/api/expenses',['requestKey'=>'file-expense-create','amount'=>'800.00','category'=>'reparation','description'=>'Repair invoice','incurredAt'=>'2026-02-01T00:00:00Z']);$this->assertResponseIsSuccessful();$id=$this->body()['expenseId'];return compact('company','agency','other','foreign','user','member','assignment','accounts','id');
    }
    private function body(): array{return json_decode($this->httpClient->getResponse()->getContent(),true);}
    private function post(string $url,array $data): void{$this->httpClient->request('POST',$url,server:['CONTENT_TYPE'=>'application/json'],content:json_encode($data));}
    private function upload(array $s,array $extra=[],?UploadedFile $file=null): void{$this->httpClient->request('POST','/api/expenses/'.$s['id'].'/attachments',array_replace(['requestKey'=>'expense-invoice-upload','reason'=>'Supplier invoice'],$extra),['file'=>$file??$this->file()]);}
    private function stored(int $id): string{return $this->db()->fetchOne('SELECT stored_name FROM expense_attachment WHERE id=?',[$id]);}
    private function files(): array{return glob($this->directory().'/*')?:[];}
    public function testPrivateUploadListAndDownloadKeepExpenseAndMoneyUntouched(): void
    {
        $s=$this->scope();$this->upload($s);$this->assertResponseIsSuccessful();$doc=$this->body();$name=$this->stored($doc['id']);$path=$this->directory().'/'.$name;$this->assertFileExists($path);$this->assertSame(0600,fileperms($path)&0777);$this->assertFileDoesNotExist(dirname(__DIR__,2).'/public/uploads/depense-documents/'.$name);$this->assertSame($s['user']->getId(),$doc['actorUserId']);$this->assertSame('application/pdf',$doc['mime']);$this->assertSame(strlen(self::PDF),$doc['size']);$this->assertArrayNotHasKey('storedName',$doc);$this->assertArrayNotHasKey('digest',$doc);
        $this->httpClient->request('GET','/api/expenses/'.$s['id'].'/attachments?limit=1');$this->assertResponseIsSuccessful();$this->assertSame([$doc],$this->data());$this->httpClient->request('GET',$doc['url']);$this->assertResponseIsSuccessful();$r=$this->httpClient->getResponse();$this->assertInstanceOf(BinaryFileResponse::class,$r);$this->assertSame(self::PDF,file_get_contents($r->getFile()->getPathname()));$this->assertSame('application/pdf',$r->headers->get('Content-Type'));$this->assertStringStartsWith('attachment;',$r->headers->get('Content-Disposition'));$this->assertTrue($r->headers->hasCacheControlDirective('no-store'));$this->assertSame('nosniff',$r->headers->get('X-Content-Type-Options'));$this->assertSame('Authorization, X-Company-ID, X-Agency-ID',$r->headers->get('Vary'));
        $this->assertSame(['montant'=>'800.00','montant_paye'=>'0.00'],$this->db()->fetchAssociative('SELECT montant,montant_paye FROM depense WHERE id=?',[$s['id']]));$this->assertSame(2,(int)$this->db()->fetchOne('SELECT COUNT(*) FROM financial_account_entry'));$this->assertSame(0,(int)$this->db()->fetchOne('SELECT COUNT(*) FROM paiement_depense'));$this->assertSame(1,(int)$this->db()->fetchOne("SELECT COUNT(*) FROM activity_log WHERE entity_type='ExpenseAttachment'"));
        $this->httpClient->setServerParameter('HTTP_AUTHORIZATION','');$this->httpClient->request('GET',$doc['url']);$this->assertResponseStatusCodeSame(403);
    }
    public function testRetriesAfterPaymentAndArchiveDoNotDuplicateFilesOrAudit(): void
    {
        $s=$this->scope();$this->upload($s);$this->assertResponseIsSuccessful();$doc=$this->body();$this->post('/api/expenses/'.$s['id'].'/payments',['expectedVersion'=>1,'requestKey'=>'pay-after-attachment','accountId'=>$s['accounts']['cash']->getId(),'amount'=>'300.00','paidAt'=>'2026-02-02T00:00:00Z','reason'=>'Actual payment','confirmedActualPayment'=>true]);$this->assertResponseIsSuccessful();$this->db()->update('depense',['deleted_at'=>gmdate('Y-m-d H:i:s')],['id'=>$s['id']]);$audit=(int)$this->db()->fetchOne('SELECT COUNT(*) FROM activity_log');$this->upload($s);$this->assertResponseIsSuccessful();$this->assertSame($doc,$this->body());$this->assertCount(1,$this->files());$this->assertSame($audit,(int)$this->db()->fetchOne('SELECT COUNT(*) FROM activity_log'));$this->httpClient->request('GET',$doc['url']);$this->assertResponseIsSuccessful();$this->httpClient->request('GET','/api/expenses/'.$s['id'].'/attachments');$this->assertResponseIsSuccessful();$this->assertSame(1,$this->body()['meta']['total']);$this->upload($s,['requestKey'=>'new-file-after-archive']);$this->assertResponseStatusCodeSame(409);$this->assertCount(1,$this->files());
    }
    public function testChangedRetriesAndWrongExpenseKeyCannotAddFiles(): void
    {
        $s=$this->scope();$this->upload($s);$this->assertResponseIsSuccessful();foreach([['reason'=>'Other reason'],['requestKey'=>'expense-invoice-upload']] as $n=>$extra){$this->upload($s,$extra,$n===1?$this->file(self::PDF."\nChanged"):null);$this->assertResponseStatusCodeSame(409);}$this->upload($s,[],$this->file(self::PDF,'other-name.pdf'));$this->assertResponseStatusCodeSame(409);
        $this->post('/api/expenses',['requestKey'=>'second-file-expense','amount'=>'10.00','category'=>'reparation','incurredAt'=>'2026-02-01T00:00:00Z']);$this->assertResponseIsSuccessful();$other=array_replace($s,['id'=>$this->body()['expenseId']]);$this->upload($other);$this->assertResponseStatusCodeSame(409);$this->assertCount(1,$this->files());$this->assertSame(1,(int)$this->db()->fetchOne('SELECT COUNT(*) FROM expense_attachment'));
    }
    #[DataProvider('ownerCases')]
    public function testReadAndUploadNeedSeparateExplicitGrantsEvenForOwners(bool $owner): void
    {
        $s=$this->scope(false,$owner);$this->upload($s);$this->assertResponseStatusCodeSame(403);$this->httpClient->request('GET','/api/expenses/'.$s['id'].'/attachments');$this->assertResponseStatusCodeSame(403);$this->db()->update('agency_membership',['allowed_permissions'=>json_encode(['expense.attachment_upload']),'denied_permissions'=>json_encode(['expense.record'])],['id'=>$s['assignment']->getId()]);$this->upload($s);$this->assertResponseIsSuccessful();$doc=$this->body();$this->httpClient->request('GET',$doc['url']);$this->assertResponseStatusCodeSame(403);$this->db()->update('agency_membership',['allowed_permissions'=>json_encode(['expense.attachment_view'])],['id'=>$s['assignment']->getId()]);$this->httpClient->request('GET',$doc['url']);$this->assertResponseIsSuccessful();$this->upload($s);$this->assertResponseStatusCodeSame(403);$this->db()->update('agency_membership',['denied_permissions'=>json_encode(['report.financial_view'])],['id'=>$s['assignment']->getId()]);$this->httpClient->request('GET',$doc['url']);$this->assertResponseStatusCodeSame(403);
    }
    public static function ownerCases(): iterable{yield [false];yield [true];}
    public function testForeignParentWrongDocumentAndUnreviewedLegacyExpenseAreNotExposed(): void
    {
        $s=$this->scope();$this->upload($s);$this->assertResponseIsSuccessful();$doc=$this->body();$em=self::getContainer()->get('doctrine')->getManager();$ids=[];foreach([$s['foreign']->getId(),$s['other']->getId(),$s['agency']->getId()] as $agency){$e=(new Depense())->setBureau($em->find(\App\Entity\Bureau::class,$agency))->setMontant('20.00')->setTypeDepense('reparation')->setDateDebut(new \DateTimeImmutable())->setStatut(\App\Enum\StatusEnum::IMPAYE)->setCreeAu(new \DateTimeImmutable());$em->persist($e);$em->flush();$ids[]=$e->getId();}foreach($ids as $n=>$id){$local=array_replace($s,['id'=>$id]);$this->upload($local);$this->assertResponseStatusCodeSame($n===2?409:404);$this->httpClient->request('GET','/api/expenses/'.$id.'/attachments');$this->assertResponseStatusCodeSame($n===2?409:404);}$this->httpClient->request('GET','/api/expenses/'.$s['id'].'/attachments/999999/download');$this->assertResponseStatusCodeSame(404);
        $this->httpClient->setServerParameter('HTTP_X_AGENCY_ID',(string)$s['other']->getId());$this->db()->update('agency_membership',['allowed_permissions'=>json_encode(['expense.attachment_view'])],['membership_id'=>$s['member']->getId(),'bureau_id'=>$s['other']->getId()]);$this->httpClient->request('GET',$doc['url']);$this->assertResponseStatusCodeSame(404);
    }
    #[DataProvider('badInputs')]
    public function testStrictAttachmentFieldsAndContentTypes(array $extra,string $content,string $name,int $status,bool $oversized=false): void
    {
        // Keep large file bytes out of PHPUnit's retained/exported data-provider metadata.
        if($oversized)$content.=str_repeat('x',20*1024*1024);
        $s=$this->scope();$this->upload($s,$extra,$this->file($content,$name));$this->assertResponseStatusCodeSame($status);$this->assertSame(0,(int)$this->db()->fetchOne('SELECT COUNT(*) FROM expense_attachment'));$this->assertSame([],$this->files());
    }
    public static function badInputs(): iterable
    {
        foreach([['requestKey'=>'x'],['reason'=>str_repeat('x',1001)],['reason'=>['invalid']],['companyId'=>1],['amount'=>'900.00']] as $extra)yield [$extra,self::PDF,'invoice.pdf',422];yield [[],'','empty.pdf',400];yield [[],'<script>alert(1)</script>','invoice.pdf',415];yield [[],'<?php echo 1;','invoice.png',415];yield [[],self::PDF,'big.pdf',413,true];
    }
    public function testDetectedMimeControlsStoredExtensionAndDownloadName(): void
    {
        $s=$this->scope();$this->upload($s,[],$this->file(self::PDF,'../../invoice.php'));$this->assertResponseIsSuccessful();$doc=$this->body();$this->assertSame('invoice.php',$doc['originalName']);$this->assertStringEndsWith('.pdf',$this->stored($doc['id']));$this->httpClient->request('GET',$doc['url']);$this->assertResponseIsSuccessful();$this->assertStringContainsString('invoice.pdf',$this->httpClient->getResponse()->headers->get('Content-Disposition'));
    }
    public function testMultipleAttachmentsPaginateWithoutReplacingOriginal(): void
    {
        $s=$this->scope();$this->upload($s);$this->assertResponseIsSuccessful();$first=$this->body();$this->upload($s,['requestKey'=>'second-expense-file']);$this->assertResponseIsSuccessful();$second=$this->body();$this->httpClient->request('GET','/api/expenses/'.$s['id'].'/attachments?limit=1');$this->assertResponseIsSuccessful();$this->assertSame(2,$this->body()['meta']['total']);$this->assertSame([$second],$this->data());$this->httpClient->request('GET','/api/expenses/'.$s['id'].'/attachments?limit=1&page=2');$this->assertResponseIsSuccessful();$this->assertSame([$first],$this->data());$this->assertCount(2,$this->files());
    }
    #[DataProvider('fileFailures')]
    public function testMissingChangedOrSymlinkedFilesAreNotServed(string $kind): void
    {
        $s=$this->scope();$this->upload($s);$this->assertResponseIsSuccessful();$doc=$this->body();$path=$this->directory().'/'.$this->stored($doc['id']);if($kind==='missing')unlink($path);elseif($kind==='changed')file_put_contents($path,self::PDF."\nChanged");elseif($kind==='path')$this->db()->update('expense_attachment',['stored_name'=>'../outside.pdf'],['id'=>$doc['id']]);else{unlink($path);$outside=$this->file()->getPathname();symlink($outside,$path);}$this->httpClient->request('GET',$doc['url']);$this->assertResponseStatusCodeSame($kind==='changed'?409:404);
    }
    public static function fileFailures(): iterable{foreach(['missing','changed','path','symlink'] as $kind)yield [$kind];}
    public function testUnsafePublicStorageConfigurationDoesNotWriteFile(): void
    {
        $s=$this->scope();$public=dirname(__DIR__,2).'/public';$storage=new PrivateExpenseAttachmentStorage($public.'/unsafe-expense-test',$public);try{$storage->put($this->file(),'pdf');$this->fail('Public storage accepted');}catch(\RuntimeException $e){$this->assertStringContainsString('outside the public',$e->getMessage());}$this->assertDirectoryDoesNotExist($public.'/unsafe-expense-test');
    }
    public function testAuditFailureRemovesUncommittedFileAndAttachmentRow(): void
    {
        $s=$this->scope();$em=self::getContainer()->get('doctrine')->getManager();$user=$em->find(Utilisateur::class,$s['user']->getId());$em->getEventManager()->addEventListener(['onFlush'],new class{public function onFlush(\Doctrine\ORM\Event\OnFlushEventArgs $e):void{foreach($e->getObjectManager()->getUnitOfWork()->getScheduledEntityInsertions() as $x)if($x instanceof ActivityLog&&$x->getEntityType()==='ExpenseAttachment')throw new \RuntimeException('Attachment audit unavailable');}});$r=Request::create('/attachments','POST',['requestKey'=>'failed-file-upload','reason'=>'Supplier invoice'],files:['file'=>$this->file()],server:['HTTP_X_COMPANY_ID'=>$s['company']->getId(),'HTTP_X_AGENCY_ID'=>$s['agency']->getId()]);try{self::getContainer()->get(\App\Service\WorkspaceExpenseAttachments::class)->upload($user,$r,$s['id']);$this->fail('Audit ignored');}catch(\RuntimeException $e){$this->assertSame('Attachment audit unavailable',$e->getMessage());}$this->assertSame([],$this->files());$this->assertSame(0,(int)$this->db()->fetchOne('SELECT COUNT(*) FROM expense_attachment'));$this->assertSame('800.00',$this->db()->fetchOne('SELECT montant FROM depense WHERE id=?',[$s['id']]));
        $this->assertSame(0,(int)$this->db()->fetchOne('SELECT COUNT(*) FROM stored_private_file'));
    }
    public function testBankFeeExpenseCanKeepActualSupportingDocumentWithoutNewCost(): void
    {
        $s=$this->scope();$this->post('/api/financial-accounts/transfers',['sourceAccountId'=>$s['accounts']['cash']->getId(),'targetAccountId'=>$s['accounts']['bank']->getId(),'amount'=>'100.00','bankFeeAmount'=>'10.00','requestKey'=>'fee-supporting-document','transferredAt'=>'2026-02-01T00:00:00Z','reason'=>'Actual transfer fee','confirmedActualTransfer'=>true]);$this->assertResponseIsSuccessful();$fee=array_replace($s,['id'=>$this->body()['bankFeeExpenseId']]);$this->upload($fee);$this->assertResponseIsSuccessful();$doc=$this->body();$this->httpClient->request('GET',$doc['url']);$this->assertResponseIsSuccessful();$this->assertSame('10.00',$this->db()->fetchOne('SELECT montant FROM depense WHERE id=?',[$fee['id']]));$this->assertSame(2,(int)$this->db()->fetchOne('SELECT COUNT(*) FROM depense'));
    }
    public function testDowngradeRefusesAttachmentEvidence(): void
    {
        $s=$this->scope();$this->upload($s);$this->assertResponseIsSuccessful();require_once dirname(__DIR__,2).'/src/Migrations/Version20261222190000.php';$m=new \DoctrineMigrations\Version20261222190000($this->db(),new \Psr\Log\NullLogger());$this->expectException(\Doctrine\Migrations\Exception\AbortMigration::class);$m->down(new \Doctrine\DBAL\Schema\Schema());
    }
    public function testUploadNeedsNoMandatoryNoteOrFinancialAmountInput(): void
    {
        $s=$this->scope();$this->httpClient->request('POST','/api/expenses/'.$s['id'].'/attachments',['requestKey'=>'attachment-without-note'],['file'=>$this->file()]);$this->assertResponseIsSuccessful();$this->assertNull($this->body()['reason']);$this->upload($s,['requestKey'=>'attachment-without-note','reason'=>'']);$this->assertResponseIsSuccessful();$this->assertCount(1,$this->files());
    }

    public function testActualImageContentDeterminesItsStoredAndDownloadedType(): void
    {
        $s=$this->scope();$png=file_get_contents(dirname(__DIR__).'/Fixtures/raster/sample.png');$this->upload($s,[],$this->file($png,'receipt.jpg'));$this->assertResponseIsSuccessful();$doc=$this->body();$this->assertSame('image/png',$doc['mime']);$this->assertStringEndsWith('.png',$this->stored($doc['id']));$this->httpClient->request('GET',$doc['url']);$this->assertResponseIsSuccessful();$this->assertSame('image/png',$this->httpClient->getResponse()->headers->get('Content-Type'));
    }
    #[DataProvider('committedChanges')]
    public function testCurrentCommittedAttachmentPermissionAndSourceOverrideOldSnapshot(string $kind): void
    {
        $s=$this->scope();$first=$this->db();$second=\Doctrine\DBAL\DriverManager::getConnection($first->getParams());\App\Tests\Support\TestDatabaseGuard::assertSafe($second,'test');$em=self::getContainer()->get('doctrine')->getManager();$user=$em->find(Utilisateur::class,$s['user']->getId());$proof=null;$first->beginTransaction();
        try{
            $this->assertNull($first->fetchOne('SELECT deleted_at FROM depense WHERE id=?',[$s['id']]));$second->beginTransaction();
            if($kind==='retry'){
                $name=self::getContainer()->get(PrivateExpenseAttachmentStorage::class)->put($this->file(),'pdf');$second->insert('expense_attachment',['expense_id'=>$s['id'],'company_id'=>$s['company']->getId(),'bureau_id'=>$s['agency']->getId(),'actor_user_id'=>$s['user']->getId(),'request_key'=>'expense-invoice-upload','reason'=>'Supplier invoice','stored_name'=>$name,'original_name'=>'invoice.pdf','mime'=>'application/pdf','size'=>strlen(self::PDF),'digest'=>hash('sha256',self::PDF),'recorded_at'=>gmdate('Y-m-d H:i:s')]);$proof=(int)$second->lastInsertId();
            }elseif($kind==='revocation')$second->update('agency_membership',['denied_permissions'=>json_encode(['expense.attachment_upload'])],['id'=>$s['assignment']->getId()]);
            elseif($kind==='scope')$second->update('depense',['bureau_id'=>$s['other']->getId()],['id'=>$s['id']]);
            else $second->update('depense',['deleted_at'=>gmdate('Y-m-d H:i:s')],['id'=>$s['id']]);
            $second->commit();$this->assertNull($first->fetchOne('SELECT deleted_at FROM depense WHERE id=?',[$s['id']]));$r=Request::create('/attachments','POST',['requestKey'=>'expense-invoice-upload','reason'=>'Supplier invoice'],files:['file'=>$this->file()],server:['HTTP_X_COMPANY_ID'=>$s['company']->getId(),'HTTP_X_AGENCY_ID'=>$s['agency']->getId()]);
            try{$result=self::getContainer()->get(\App\Service\WorkspaceExpenseAttachments::class)->upload($user,$r,$s['id']);if($kind!=='retry')$this->fail('Committed source or authority ignored');$this->assertSame($proof,$result['id']);}
            catch(\Symfony\Component\HttpKernel\Exception\ConflictHttpException $e){if($kind!=='archive')throw $e;$this->assertNotSame('',$e->getMessage());}
            catch(\Symfony\Component\HttpKernel\Exception\AccessDeniedHttpException $e){if($kind!=='revocation')throw $e;$this->assertNotSame('',$e->getMessage());}
            catch(\Symfony\Component\HttpKernel\Exception\NotFoundHttpException $e){if($kind!=='scope')throw $e;$this->assertNotSame('',$e->getMessage());}
        }finally{while($first->isTransactionActive())$first->rollBack();$second->close();}$this->assertSame($proof===null?0:1,(int)$first->fetchOne('SELECT COUNT(*) FROM expense_attachment'));$this->assertCount($proof===null?0:1,$this->files());
    }
    public static function committedChanges(): iterable{foreach(['retry','revocation','scope','archive'] as $kind)yield [$kind];}


    public function testApprovedTwentyMbPdfDefaultAcceptsInvoiceAboveTenMb(): void
    {
        $s=$this->scope();$content=self::PDF.str_repeat('x',11*1048576);$this->upload($s,[],$this->file($content,'large-invoice.pdf'));$this->assertResponseIsSuccessful();$this->assertSame(strlen($content),$this->body()['size']);$this->assertSame(1,(int)$this->db()->fetchOne('SELECT COUNT(*) FROM expense_attachment'));$this->assertCount(1,$this->files());
    }
    public function testNewExpenseFileRegistryDoesNotDuplicateOnExactUploadRetry(): void
    {
        $s=$this->scope();$this->upload($s);$this->assertResponseIsSuccessful();$this->upload($s);$this->assertResponseIsSuccessful();
        $rows=$this->db()->fetchAllAssociative('SELECT company_id,bureau_id,category,byte_size,digest FROM stored_private_file');$this->assertCount(1,$rows);$r=$rows[0];$this->assertSame($s['company']->getId(),(int)$r['company_id']);$this->assertSame($s['agency']->getId(),(int)$r['bureau_id']);$this->assertSame('expense_attachments',$r['category']);$this->assertSame(strlen(self::PDF),(int)$r['byte_size']);$this->assertSame(hash('sha256',self::PDF),$r['digest']);
    }

}
