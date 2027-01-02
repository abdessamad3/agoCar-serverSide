<?php
declare(strict_types=1);
namespace App\Tests\Api;
use App\Entity\{ActivityLog,Utilisateur,VehicleBankDocument,FinancialAccount,FinancialAccountEntry};
use App\Tests\Support\WorkspaceFixtures;
use Symfony\Component\HttpFoundation\{BinaryFileResponse,Request};
use Symfony\Component\HttpFoundation\File\UploadedFile;
use PHPUnit\Framework\Attributes\DataProvider;

final class WorkspaceVehicleBankDocumentsTest extends ApiTestCase
{
    use WorkspaceFixtures;
    use \App\Tests\Support\PrivateFinancialImageChecks;
    protected function financialImageDomain(): string{return 'bank';}
    private const PDF="%PDF-1.4\n1 0 obj\n<< /Type /Catalog >>\nendobj\n%%EOF\n";
    private array $temporaryFiles=[];
    private function directory(): string{return dirname(__DIR__,2).'/var/test-bank-documents';}
    protected function tearDown(): void
    {
        if(is_dir($this->directory())&&!is_link($this->directory()))foreach(new \DirectoryIterator($this->directory()) as $f)if(!$f->isDot()&&($f->isFile()||$f->isLink()))unlink($f->getPathname());foreach($this->temporaryFiles as $file)if(is_file($file))unlink($file);parent::tearDown();
    }
    private function file(string $content=self::PDF,string $name='bank-table.pdf'): UploadedFile
    {
        $path=tempnam(dirname(__DIR__,2).'/var','bank-upload-');$this->temporaryFiles[]=$path;file_put_contents($path,$content);return new UploadedFile($path,$name,'application/pdf',null,true);
    }
    private function body(): array{return json_decode($this->httpClient->getResponse()->getContent(),true);}
    private function post(string $url,array $d): void{$this->httpClient->request('POST',$url,server:['CONTENT_TYPE'=>'application/json'],content:json_encode((object)$d));}
    private function createFinancing(int $vehicle,string $key='document-financing-001'): array
    {
        $input=['installmentCount'=>2,'regularAmount'=>'1000.00','firstDueDate'=>'2027-01-01'];$this->post('/api/workspaces/vehicle-financing/schedule-preview',['vehicleId'=>$vehicle]+$input);$this->assertResponseIsSuccessful();$this->post('/api/workspaces/vehicle-financing',['vehicleId'=>$vehicle,'bankName'=>'Company bank','scheduleInput'=>$input,'reviewedSchedule'=>$this->body(),'requestKey'=>$key,'reason'=>'Bank supplied original financing table']);$this->assertResponseIsSuccessful();return $this->body();
    }
    private function scope(bool $grant=true,bool $owner=false): array
    {
        $company=$this->company('Bank documents');$agency=$this->agency($company,'Local');$other=$this->agency($company,'Other');$foreign=$this->agency($this->company('Foreign'),'Foreign');$user=$this->makeUser('bank-documents@test.local',['ROLE_USER'],$foreign);$member=$this->member($company,$user,$owner);$assignment=$this->assign($member,$agency,['accountant']);$this->assign($member,$other,['accountant']);$vehicle=$this->makeVoiture($agency,'BANK-DOCUMENT-CAR');$this->em->flush();
        if($grant)$this->db()->update('agency_membership',['allowed_permissions'=>json_encode(['financing.document_view','financing.document_upload'])],['id'=>$assignment->getId()]);$this->authenticate($this->token($user));$this->httpClient->setServerParameter('HTTP_X_COMPANY_ID',(string)$company->getId());$this->httpClient->setServerParameter('HTTP_X_AGENCY_ID',(string)$agency->getId());$financing=$this->createFinancing($vehicle->getId());return compact('company','agency','other','foreign','user','member','assignment','vehicle','financing');
    }
    private function upload(array $s,array $extra=[],?UploadedFile $file=null): void
    {
        $this->httpClient->request('POST','/api/workspaces/vehicle-financing/'.$s['financing']['id'].'/documents',array_replace(['requestKey'=>'bank-document-upload-001','reason'=>'Bank statement supplied by company'],$extra),['file'=>$file??$this->file()]);
    }
    private function stored(int $id): string{return $this->db()->fetchOne('SELECT stored_name FROM vehicle_bank_document WHERE id=?',[$id]);}
    private function files(): array{return glob($this->directory().'/*')?:[];}
    private function documentOnly(array $s,string $permission='financing.document_upload'): void
    {
        $this->db()->update('agency_membership',['allowed_permissions'=>json_encode([$permission]),'denied_permissions'=>json_encode(['report.financial_view','financing.schedule_manage','financing.payment_record'])],['id'=>$s['assignment']->getId()]);
    }
    public function testBankDocumentChoicesAllowUploadOnlyWithoutFinancialBalancesOrDocumentReads(): void
    {
        $s=$this->scope();$this->documentOnly($s);$before=[];foreach(['vehicle_bank_financing','vehicle_bank_schedule_version','vehicle_bank_payment','vehicle_bank_closure','financial_account_entry','depense','vehicle_bank_document','activity_log'] as $t)$before[$t]=$this->db()->fetchOne('SELECT COUNT(*) FROM '.$t);
        $this->httpClient->request('GET','/api/workspaces/vehicle-financing/document-sources?vehicleId='.$s['vehicle']->getId());$this->assertResponseIsSuccessful();$r=$this->body();$this->assertSame(1,$r['total']);$this->assertTrue($r['readOnly']);$this->assertFalse($r['paymentRecorded']);$this->assertSame('0.00',$r['newCashMovement']);$this->assertStringContainsString('no-store',$this->httpClient->getResponse()->headers->get('Cache-Control'));
        $this->assertSame(['financingId'=>$s['financing']['id'],'vehicleId'=>$s['vehicle']->getId(),'companyId'=>$s['company']->getId(),'agencyId'=>$s['agency']->getId(),'vehicleRegistration'=>'BANK-DOCUMENT-CAR','bankName'=>'Company bank','contractReference'=>null],$r['items'][0]);
        $id=$s['financing']['id'];$this->httpClient->request('GET',"/api/workspaces/vehicle-financing/$id/document-targets?targetType=schedule");$this->assertResponseIsSuccessful();$r=$this->body();$this->assertSame([['targetType'=>'schedule','targetId'=>$s['financing']['schedule']['id'],'number'=>1,'eventAt'=>$s['financing']['schedule']['recordedAt']]],$r['items']);
        foreach(["/api/workspaces/vehicle-financing/$id","/api/workspaces/vehicle-financing/$id/documents",'/api/workspaces/vehicle-financing/payment-sources'] as $path){$this->httpClient->request('GET',$path);$this->assertResponseStatusCodeSame(403);}
        foreach($before as $t=>$n)$this->assertSame($n,$this->db()->fetchOne('SELECT COUNT(*) FROM '.$t));
    }
    public function testBankDocumentChoicesViewOnlyCanFilterKnownFinancingButCannotUpload(): void
    {
        $s=$this->scope();$this->documentOnly($s,'financing.document_view');$id=$s['financing']['id'];$this->httpClient->request('GET','/api/workspaces/vehicle-financing/document-sources');$this->assertResponseIsSuccessful();$this->assertSame([$id],array_column($this->body()['items'],'financingId'));
        $this->httpClient->request('GET',"/api/workspaces/vehicle-financing/$id/document-targets?targetType=financing");$this->assertResponseIsSuccessful();$this->assertSame([['targetType'=>'financing','targetId'=>$id,'number'=>null,'eventAt'=>$s['financing']['recordedAt']]],$this->body()['items']);$this->upload($s);$this->assertResponseStatusCodeSame(403);
        foreach(['payment','closure'] as $type){$this->httpClient->request('GET',"/api/workspaces/vehicle-financing/$id/document-targets?targetType=$type");$this->assertResponseIsSuccessful();$this->assertSame([],$this->body()['items']);$this->assertSame(0,$this->body()['total']);}
    }
    public function testBankDocumentChoicesRequireExplicitGrantAndVehicleViewEvenForOwner(): void
    {
        $s=$this->scope(false,true);$id=$s['financing']['id'];$paths=['/api/workspaces/vehicle-financing/document-sources',"/api/workspaces/vehicle-financing/$id/document-targets?targetType=schedule"];
        foreach($paths as $path){$this->httpClient->request('GET',$path);$this->assertResponseStatusCodeSame(403);}
        $this->db()->update('agency_membership',['allowed_permissions'=>json_encode(['financing.document_upload']),'denied_permissions'=>json_encode(['vehicle.view'])],['id'=>$s['assignment']->getId()]);foreach($paths as $path){$this->httpClient->request('GET',$path);$this->assertResponseStatusCodeSame(403);}
        $this->db()->update('agency_membership',['denied_permissions'=>json_encode(['financing.document_upload'])],['id'=>$s['assignment']->getId()]);foreach($paths as $path){$this->httpClient->request('GET',$path);$this->assertResponseStatusCodeSame(403);}
    }
    public function testBankDocumentChoicesRemainInOriginalAgencyAfterTransferAndArchive(): void
    {
        $s=$this->scope();$this->documentOnly($s);$id=$s['financing']['id'];$this->db()->executeStatement('UPDATE voiture SET bureau_id=?,immatriculation=?,deleted_at=UTC_TIMESTAMP() WHERE id=?',[$s['other']->getId(),'PRIVATE-NEW-REG',$s['vehicle']->getId()]);$this->httpClient->request('GET','/api/workspaces/vehicle-financing/document-sources');$this->assertResponseIsSuccessful();$this->assertSame('BANK-DOCUMENT-CAR',$this->body()['items'][0]['vehicleRegistration']);
        $other=(int)$this->db()->fetchOne('SELECT id FROM agency_membership WHERE membership_id=? AND bureau_id=?',[$s['member']->getId(),$s['other']->getId()]);$this->db()->update('agency_membership',['allowed_permissions'=>json_encode(['financing.document_upload'])],['id'=>$other]);$this->httpClient->setServerParameter('HTTP_X_AGENCY_ID',(string)$s['other']->getId());$this->httpClient->request('GET','/api/workspaces/vehicle-financing/document-sources');$this->assertResponseIsSuccessful();$this->assertSame([],$this->body()['items']);$this->httpClient->request('GET',"/api/workspaces/vehicle-financing/$id/document-targets?targetType=schedule");$this->assertResponseStatusCodeSame(404);
    }
    public function testBankDocumentChoicesUseBoundedNativePaginationAndExactVehicleFiltering(): void
    {
        $s=$this->scope();$second=$this->createFinancing($s['vehicle']->getId(),'bank-doc-second-source');$this->documentOnly($s);$this->httpClient->request('GET','/api/workspaces/vehicle-financing/document-sources?limit=1&page=2');$this->assertResponseIsSuccessful();$this->assertSame(2,$this->body()['total']);$this->assertSame([$s['financing']['id']],array_column($this->body()['items'],'financingId'));
        $this->httpClient->request('GET','/api/workspaces/vehicle-financing/document-sources?vehicleId=2147483647');$this->assertResponseIsSuccessful();$this->assertSame([],$this->body()['items']);$this->httpClient->request('GET','/api/workspaces/vehicle-financing/'.$second['id'].'/document-targets?targetType=financing&page=2&limit=1');$this->assertResponseIsSuccessful();$this->assertSame(1,$this->body()['total']);$this->assertSame([],$this->body()['items']);
    }
    #[DataProvider('invalidDocumentChoices')]
    public function testBankDocumentChoicesRejectUnsupportedOrUnboundedQuery(string $suffix,bool $target): void
    {
        $s=$this->scope();$base=$target?'/api/workspaces/vehicle-financing/'.$s['financing']['id'].'/document-targets':'/api/workspaces/vehicle-financing/document-sources';$this->httpClient->request('GET',$base.$suffix);$this->assertResponseStatusCodeSame(422);
    }
    public static function invalidDocumentChoices(): iterable
    {
        foreach(['?page=0','?limit=51','?page[]=1','?vehicleId=0','?vehicleId[]=1','?status=paid','?companyId=999'] as $q)yield [$q,false];foreach(['','?targetType=bad','?targetType[]=schedule','?targetType=schedule&targetId=1','?targetType=schedule&limit=999'] as $q)yield [$q,true];
    }
    public function testBankDocumentChoicesRejectCorruptOriginalSourceAndTargetAttribution(): void
    {
        $s=$this->scope();$this->db()->update('vehicle_bank_schedule_version',['bureau_id'=>$s['other']->getId()],['id'=>$s['financing']['schedule']['id']]);$this->httpClient->request('GET','/api/workspaces/vehicle-financing/document-sources');$this->assertResponseStatusCodeSame(409);$this->httpClient->request('GET','/api/workspaces/vehicle-financing/'.$s['financing']['id'].'/document-targets?targetType=schedule');$this->assertResponseStatusCodeSame(409);
    }
    public function testPrivateBankDocumentUploadListDownloadAndRetryLeaveMoneyAndBankRowsUntouched(): void
    {
        $s=$this->scope();$before=[];foreach(['financial_account_entry','paiement','depense','vehicle_bank_payment','vehicle_bank_schedule_version'] as $t)$before[$t]=$this->db()->fetchOne('SELECT COUNT(*) FROM '.$t);$this->upload($s);$this->assertResponseIsSuccessful();$doc=$this->body();$name=$this->stored($doc['id']);$path=$this->directory().'/'.$name;$this->assertFileExists($path);$this->assertSame(0600,fileperms($path)&0777);$this->assertFileDoesNotExist(dirname(__DIR__,2).'/public/uploads/bank-documents/'.$name);$this->assertSame('application/pdf',$doc['mime']);$this->assertSame(strlen(self::PDF),$doc['size']);$this->assertSame('financing',$doc['targetType']);$this->assertSame($s['financing']['id'],$doc['targetId']);$this->assertArrayNotHasKey('storedName',$doc);$this->assertArrayNotHasKey('digest',$doc);
        $this->upload($s);$this->assertResponseIsSuccessful();$this->assertSame($doc,$this->body());$this->assertCount(1,$this->files());$this->assertSame(1,(int)$this->db()->fetchOne("SELECT COUNT(*) FROM activity_log WHERE entity_type='VehicleBankDocument'"));$this->httpClient->request('GET','/api/workspaces/vehicle-financing/'.$s['financing']['id'].'/documents?limit=1');$this->assertResponseIsSuccessful();$this->assertSame([$doc],$this->body()['items']);
        $this->httpClient->request('GET',$doc['url']);$this->assertResponseIsSuccessful();$response=$this->httpClient->getResponse();$this->assertInstanceOf(BinaryFileResponse::class,$response);$this->assertSame(self::PDF,file_get_contents($response->getFile()->getPathname()));$this->assertTrue($response->headers->hasCacheControlDirective('no-store'));$this->assertSame('nosniff',$response->headers->get('X-Content-Type-Options'));$this->assertSame('Authorization, X-Company-ID, X-Agency-ID',$response->headers->get('Vary'));$this->assertStringStartsWith('attachment;',$response->headers->get('Content-Disposition'));foreach($before as $t=>$n)$this->assertSame($n,$this->db()->fetchOne('SELECT COUNT(*) FROM '.$t));
        $this->httpClient->setServerParameter('HTTP_AUTHORIZATION','');$this->httpClient->request('GET',$doc['url']);$this->assertResponseStatusCodeSame(403);
    }
    public function testBankDocumentVersionTargetAndChangedRetriesStayScopedToSameFinancing(): void
    {
        $s=$this->scope();$target=['targetType'=>'schedule','targetId'=>(string)$s['financing']['schedule']['id']];$this->upload($s,$target);$this->assertResponseIsSuccessful();$doc=$this->body();$this->assertSame('schedule',$doc['targetType']);$this->assertSame($s['financing']['schedule']['id'],$doc['targetId']);$this->upload($s,$target+['reason'=>'Changed bank note']);$this->assertResponseStatusCodeSame(409);$this->upload($s,$target,$this->file(self::PDF."\nDifferent bytes"));$this->assertResponseStatusCodeSame(409);$other=$this->createFinancing($s['vehicle']->getId(),'bank-document-other-loan');$this->upload($s,['targetType'=>'schedule','targetId'=>(string)$other['schedule']['id'],'requestKey'=>'wrong-loan-bank-target']);$this->assertResponseStatusCodeSame(404);$this->assertCount(1,$this->files());
        $this->httpClient->request('GET','/api/workspaces/vehicle-financing/'.$s['financing']['id'].'/documents?targetType=schedule&targetId='.$s['financing']['schedule']['id']);$this->assertResponseIsSuccessful();$this->assertSame([$doc],$this->body()['items']);
    }
    public function testBankDocumentsRequireIndependentAdminGrantsEvenForOwner(): void
    {
        $s=$this->scope(false,true);$path='/api/workspaces/vehicle-financing/'.$s['financing']['id'].'/documents';$this->upload($s);$this->assertResponseStatusCodeSame(403);$this->httpClient->request('GET',$path);$this->assertResponseStatusCodeSame(403);$this->db()->update('agency_membership',['allowed_permissions'=>json_encode(['financing.document_upload'])],['id'=>$s['assignment']->getId()]);$this->upload($s);$this->assertResponseIsSuccessful();$doc=$this->body();$this->httpClient->request('GET',$doc['url']);$this->assertResponseStatusCodeSame(403);$this->db()->update('agency_membership',['allowed_permissions'=>json_encode(['financing.document_view'])],['id'=>$s['assignment']->getId()]);$this->httpClient->request('GET',$doc['url']);$this->assertResponseIsSuccessful();$this->upload($s);$this->assertResponseStatusCodeSame(403);$this->db()->update('agency_membership',['denied_permissions'=>json_encode(['financing.document_view'])],['id'=>$s['assignment']->getId()]);$this->httpClient->request('GET',$doc['url']);$this->assertResponseStatusCodeSame(403);
    }
    public function testBankDocumentsPreserveOriginalAgencyAfterVehicleArchiveAndTransfer(): void
    {
        $s=$this->scope(true,true);$this->upload($s);$this->assertResponseIsSuccessful();$doc=$this->body();$this->db()->executeStatement('UPDATE voiture SET bureau_id=?,deleted_at=UTC_TIMESTAMP(),immatriculation=? WHERE id=?',[$s['other']->getId(),'PRIVATE-TRANSFERRED-CAR',$s['vehicle']->getId()]);$this->httpClient->request('GET',$doc['url']);$this->assertResponseIsSuccessful();$this->upload($s,['requestKey'=>'bank-document-after-transfer']);$this->assertResponseIsSuccessful();$this->assertSame($s['agency']->getId(),$this->body()['agencyId']);$this->httpClient->setServerParameter('HTTP_X_AGENCY_ID',(string)$s['other']->getId());$otherAssignment=(int)$this->db()->fetchOne('SELECT id FROM agency_membership WHERE membership_id=? AND bureau_id=?',[$s['member']->getId(),$s['other']->getId()]);$this->db()->update('agency_membership',['allowed_permissions'=>json_encode(['financing.document_view','financing.document_upload'])],['id'=>$otherAssignment]);$this->httpClient->request('GET',$doc['url']);$this->assertResponseStatusCodeSame(404);$this->upload($s,['requestKey'=>'cross-agency-bank-document']);$this->assertResponseStatusCodeSame(404);
    }

    public function testBankDocumentsCanAttachSavedPaymentAndClosureWithoutRecordingExtraCash(): void
    {
        $s=$this->scope();$em=self::getContainer()->get('doctrine')->getManager();$agency=$em->find(\App\Entity\Bureau::class,$s['agency']->getId());$account=new FinancialAccount($agency,$s['company']->getId(),$s['user']->getId(),['requestKey'=>'bank-document-source-account','name'=>'Bank source','kind'=>'bank','openingAmount'=>'3000.00','openedAt'=>new \DateTimeImmutable('2026-01-01T00:00:00Z'),'reason'=>'Actual funds']);$em->persist($account);$em->persist(new FinancialAccountEntry($account,$s['user']->getId()));$em->flush();$this->db()->update('agency_membership',['allowed_permissions'=>json_encode(['financing.document_view','financing.document_upload','financing.payment_record'])],['id'=>$s['assignment']->getId()]);$id=$s['financing']['id'];$input=['expectedScheduleVersion'=>1,'accountId'=>$account->getId(),'amount'=>'2000.00','paidAt'=>'2026-12-01T13:00:00Z'];$this->post('/api/workspaces/vehicle-financing/'.$id.'/early-payment-preview',$input);$this->assertResponseIsSuccessful();$this->post('/api/workspaces/vehicle-financing/'.$id.'/early-payments',$input+['requestKey'=>'payout-with-bank-document','reason'=>'Actual bank payout','confirmedActualPayment'=>true,'reviewedProposal'=>$this->body()]);$this->assertResponseIsSuccessful();$payment=$this->body()['id'];$this->upload($s,['targetType'=>'payment','targetId'=>(string)$payment]);$this->assertResponseIsSuccessful();$paymentDoc=$this->body();$this->assertSame('payment',$paymentDoc['targetType']);$this->assertSame($payment,$paymentDoc['targetId']);
        $close=['expectedScheduleVersion'=>1,'expectedPaymentSequence'=>1,'bankReference'=>'BANK-CLOSURE-FILE','confirmedAt'=>'2026-12-02T13:00:00Z'];$this->post('/api/workspaces/vehicle-financing/'.$id.'/closure-preview',$close);$this->assertResponseIsSuccessful();$this->post('/api/workspaces/vehicle-financing/'.$id.'/closure',$close+['requestKey'=>'close-with-bank-document','reason'=>'Bank confirmed closure','confirmedBankClosure'=>true,'reviewedClosure'=>$this->body()]);$this->assertResponseIsSuccessful();$closure=$this->body()['id'];$this->upload($s,['targetType'=>'closure','targetId'=>(string)$closure,'requestKey'=>'bank-closure-letter-file']);$this->assertResponseIsSuccessful();$closureDoc=$this->body();$this->assertSame($closure,$closureDoc['targetId']);$this->httpClient->request('GET','/api/workspaces/vehicle-financing/'.$id.'/documents?targetType=payment&targetId='.$payment);$this->assertResponseIsSuccessful();$this->assertSame([$paymentDoc],$this->body()['items']);$this->httpClient->request('GET',$closureDoc['url']);$this->assertResponseIsSuccessful();$this->assertSame('1000.00',$this->db()->fetchOne('SELECT SUM(amount) FROM financial_account_entry WHERE account_id=?',[$account->getId()]));$this->assertSame(1,(int)$this->db()->fetchOne('SELECT COUNT(*) FROM vehicle_bank_payment'));$this->assertSame(1,(int)$this->db()->fetchOne('SELECT COUNT(*) FROM vehicle_bank_closure'));$this->assertSame(0,(int)$this->db()->fetchOne('SELECT COUNT(*) FROM depense'));
        $this->documentOnly($s);foreach(['payment'=>$payment,'closure'=>$closure] as $type=>$target){$this->httpClient->request('GET',"/api/workspaces/vehicle-financing/$id/document-targets?targetType=$type");$this->assertResponseIsSuccessful();$rows=$this->body()['items'];$this->assertCount(1,$rows);$this->assertSame($target,$rows[0]['targetId']);$this->assertSame(['targetType','targetId','number','eventAt'],array_keys($rows[0]));}$this->httpClient->request('GET','/api/workspaces/vehicle-financing/document-sources');$this->assertResponseIsSuccessful();$this->assertSame($id,$this->body()['items'][0]['financingId']);

    }
    public function testBankDocumentAuditFailureRemovesUncommittedFileAndMetadata(): void
    {
        $s=$this->scope();$em=self::getContainer()->get('doctrine')->getManager();$user=$em->find(Utilisateur::class,$s['user']->getId());$em->getEventManager()->addEventListener(['onFlush'],new class{public function onFlush(\Doctrine\ORM\Event\OnFlushEventArgs $e):void{foreach($e->getObjectManager()->getUnitOfWork()->getScheduledEntityInsertions() as $x)if($x instanceof ActivityLog&&$x->getEntityType()==='VehicleBankDocument')throw new \RuntimeException('Bank document audit unavailable');}});$request=Request::create('/bank-upload','POST',['requestKey'=>'bank-upload-rollback','reason'=>'Bank file'],[],['file'=>$this->file()],['HTTP_X_COMPANY_ID'=>$s['company']->getId(),'HTTP_X_AGENCY_ID'=>$s['agency']->getId()]);
        try{self::getContainer()->get(\App\Service\WorkspaceVehicleBankDocuments::class)->upload($user,$request,$s['financing']['id']);$this->fail('Audit failure ignored');}catch(\RuntimeException $e){$this->assertSame('Bank document audit unavailable',$e->getMessage());}$this->assertSame(0,(int)$this->db()->fetchOne('SELECT COUNT(*) FROM vehicle_bank_document'));$this->assertSame([],$this->files());
        $this->assertSame(0,(int)$this->db()->fetchOne('SELECT COUNT(*) FROM stored_private_file'));
    }
    #[DataProvider('invalidBankFiles')]
    public function testBankDocumentRejectsInvalidMimeEmptyAndOversizedFiles(string $kind,int $status): void
    {
        $s=$this->scope();$content=match($kind){'empty'=>'','svg'=>'<svg xmlns="http://www.w3.org/2000/svg"><script>alert(1)</script></svg>','text'=>'bank report text','large'=>self::PDF.str_repeat('x',20*1024*1024)};$this->upload($s,[],$this->file($content,'disguised.pdf'));$this->assertResponseStatusCodeSame($status);$this->assertSame(0,(int)$this->db()->fetchOne('SELECT COUNT(*) FROM vehicle_bank_document'));$this->assertSame([],$this->files());
    }
    public static function invalidBankFiles(): iterable{yield ['empty',400];yield ['svg',415];yield ['text',415];yield ['large',413];}
    public function testBankDocumentFilenameAndPaginationNeverExposeStoredPaths(): void
    {
        $s=$this->scope();$this->upload($s,[],$this->file(self::PDF,"../../bank\r\n.html"));$this->assertResponseIsSuccessful();$doc=$this->body();$this->assertStringNotContainsString('/',$doc['originalName']);$this->assertStringNotContainsString("\r",$doc['originalName']);$this->assertStringNotContainsString("\n",$doc['originalName']);$this->httpClient->request('GET',$doc['url']);$this->assertResponseIsSuccessful();$this->assertSame('application/pdf',$this->httpClient->getResponse()->headers->get('Content-Type'));$this->assertStringContainsString('.pdf',$this->httpClient->getResponse()->headers->get('Content-Disposition'));
        $path='/api/workspaces/vehicle-financing/'.$s['financing']['id'].'/documents';foreach(['page=0','limit=51','targetId=1','targetType=unknown','unknown=1'] as $query){$this->httpClient->request('GET',$path.'?'.$query);$this->assertResponseStatusCodeSame(422);}$this->assertCount(1,$this->files());
    }
    #[DataProvider('corruptBankFiles')]
    public function testBankDocumentMissingChangedOrSymlinkedFileIsNotStreamed(string $kind,int $status): void
    {
        $s=$this->scope();$this->upload($s);$this->assertResponseIsSuccessful();$doc=$this->body();$path=$this->directory().'/'.$this->stored($doc['id']);if($kind==='changed')file_put_contents($path,str_replace('Catalog','Changed',self::PDF));else{unlink($path);if($kind==='symlink'){$other=$this->file();symlink($other->getPathname(),$path);}}$this->httpClient->request('GET',$doc['url']);$this->assertResponseStatusCodeSame($status);$this->upload($s);$this->assertResponseStatusCodeSame($status);$this->assertSame(1,(int)$this->db()->fetchOne('SELECT COUNT(*) FROM vehicle_bank_document'));
    }
    public static function corruptBankFiles(): iterable{yield ['changed',409];yield ['missing',404];yield ['symlink',404];}
    public function testBankDocumentCorruptTargetAndRevokedMembershipCannotDownload(): void
    {
        $s=$this->scope();$this->upload($s);$this->assertResponseIsSuccessful();$doc=$this->body();$this->db()->update('vehicle_bank_document',['schedule_id'=>$s['financing']['schedule']['id']],['id'=>$doc['id']]);$this->httpClient->request('GET',$doc['url']);$this->assertResponseStatusCodeSame(409);$this->db()->update('vehicle_bank_document',['schedule_id'=>null],['id'=>$doc['id']]);$this->db()->update('company_membership',['active'=>0],['id'=>$s['member']->getId()]);$this->httpClient->request('GET',$doc['url']);$this->assertResponseStatusCodeSame(404);$this->upload($s);$this->assertResponseStatusCodeSame(404);$this->assertCount(1,$this->files());
    }
    public function testBankDocumentAttributionMigrationCannotDiscardSavedFiles(): void
    {
        $s=$this->scope();$this->upload($s);$this->assertResponseIsSuccessful();require_once dirname(__DIR__,2).'/src/Migrations/Version20261230173116.php';$migration=new \DoctrineMigrations\Version20261230173116($this->db(),new \Psr\Log\NullLogger());$this->expectException(\Doctrine\Migrations\Exception\AbortMigration::class);$migration->down(new \Doctrine\DBAL\Schema\Schema());
    }

    public function testApprovedPdfLimitAcceptsElevenMbWhileImagesKeepTenMbDefault(): void
    {
        $s=$this->scope();$content=self::PDF.str_repeat('x',11*1048576);$this->upload($s,[],$this->file($content,'large-bank-table.pdf'));$this->assertResponseIsSuccessful();$doc=$this->body();$this->assertSame(strlen($content),$doc['size']);$this->assertSame('application/pdf',$doc['mime']);$png=base64_decode('iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAQAAAC1HAwCAAAAC0lEQVR42mP8/x8AAwMCAO+jF9sAAAAASUVORK5CYII=');$this->upload($s,['requestKey'=>'oversize-bank-image'],$this->file($png.str_repeat('x',11*1048576),'large-image.png'));$this->assertResponseStatusCodeSame(413);$this->assertSame(1,(int)$this->db()->fetchOne('SELECT COUNT(*) FROM vehicle_bank_document'));$this->assertCount(1,$this->files());
    }
    public function testLowerCompanyUploadLimitPreservesOldReadAndExactRetryButStopsNewFile(): void
    {
        $s=$this->scope();$this->upload($s);$this->assertResponseIsSuccessful();$doc=$this->body();$this->em=self::getContainer()->get('doctrine')->getManager();$foreign=$this->em->find(\App\Entity\Bureau::class,$s['foreign']->getId());$admin=$this->makeUser('bank-upload-limit-platform@test.local',['ROLE_PLATFORM_ADMIN'],$foreign);$this->em->flush();$this->authenticate($this->token($admin));$this->httpClient->request('PUT','/api/platform/companies/'.$s['company']->getId().'/upload-limits',server:['CONTENT_TYPE'=>'application/json'],content:json_encode(['expectedVersion'=>0,'maxImageBytes'=>null,'maxPdfBytes'=>strlen(self::PDF)-1,'reason'=>'Company-specific lower upload maximum']));$this->assertResponseIsSuccessful();$this->authenticate($this->token($s['user']));$this->httpClient->request('GET',$doc['url']);$this->assertResponseIsSuccessful();$this->upload($s);$this->assertResponseIsSuccessful();$this->assertSame($doc,$this->body());$this->upload($s,['requestKey'=>'new-file-after-lower-limit']);$this->assertResponseStatusCodeSame(413);$this->assertCount(1,$this->files());$this->assertSame(1,(int)$this->db()->fetchOne('SELECT COUNT(*) FROM vehicle_bank_document'));
    }
    public function testNewBankFileRegistryRecordsOriginalCompanyAgencyAndDeduplicatesRetry(): void
    {
        $s=$this->scope();$this->upload($s);$this->assertResponseIsSuccessful();$this->upload($s);$this->assertResponseIsSuccessful();
        $rows=$this->db()->fetchAllAssociative('SELECT company_id,bureau_id,category,byte_size,digest FROM stored_private_file');$this->assertCount(1,$rows);$r=$rows[0];$this->assertSame($s['company']->getId(),(int)$r['company_id']);$this->assertSame($s['agency']->getId(),(int)$r['bureau_id']);$this->assertSame('bank_documents',$r['category']);$this->assertSame(strlen(self::PDF),(int)$r['byte_size']);$this->assertSame(hash('sha256',self::PDF),$r['digest']);
    }

}
