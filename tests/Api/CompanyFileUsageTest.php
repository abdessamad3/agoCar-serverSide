<?php
declare(strict_types=1);
namespace App\Tests\Api;
use App\Entity\{ClientDocument,Depense,ExpenseAttachment,VehicleBankFinancing,VehicleBankDocument};
use App\Enum\StatusEnum;
use App\Service\{PrivateCustomerDocumentStorage,PrivateExpenseAttachmentStorage,PrivateBankDocumentStorage};
use App\Tests\Support\WorkspaceFixtures;
use Symfony\Component\HttpFoundation\File\UploadedFile;
final class CompanyFileUsageTest extends ApiTestCase
{
    use WorkspaceFixtures;
    private const PDF="%PDF-1.4\n1 0 obj\n<< /Type /Catalog >>\nendobj\n%%EOF\n";
    private array $paths=[];
    protected function tearDown(): void{foreach(array_unique($this->paths) as $path)if(is_file($path)||is_link($path))unlink($path);parent::tearDown();}
    private function file(): UploadedFile{$p=tempnam(dirname(__DIR__,2).'/var','usage-file-');$this->paths[]=$p;file_put_contents($p,self::PDF);return new UploadedFile($p,'PRIVATE-FILENAME.pdf','application/pdf',null,true);}
    private function store(string $kind): string
    {
        $class=match($kind){'customer'=>PrivateCustomerDocumentStorage::class,'expense'=>PrivateExpenseAttachmentStorage::class,'bank'=>PrivateBankDocumentStorage::class};$dir=match($kind){'customer'=>'test-customer-documents','expense'=>'test-expense-attachments','bank'=>'test-bank-documents'};$name=self::getContainer()->get($class)->put($this->file(),'pdf');$this->paths[]=dirname(__DIR__,2).'/var/'.$dir.'/'.$name;return $name;
    }
    private function scope(): array
    {
        $company=$this->company('File usage');$agency=$this->agency($company,'Local');$second=$this->agency($company,'Second');$foreign=$this->agency($this->company('Foreign'),'Foreign');$owner=$this->makeUser('usage-owner@test.local',['ROLE_USER'],$foreign);$member=$this->member($company,$owner,true);$assignment=$this->assign($member,$agency,['manager']);$manager=$this->makeUser('usage-manager@test.local',['ROLE_USER'],$agency);$managerMember=$this->member($company,$manager);$managerAssignment=$this->assign($managerMember,$agency,['manager']);$admin=$this->makeUser('usage-platform@test.local',['ROLE_PLATFORM_ADMIN'],$foreign);
        $client=$this->makeClientEntity('PRIVATE CLIENT');$client->setBureau($agency);$name=$this->store('customer');$doc=(new ClientDocument())->setClient($client)->setDocumentName($name)->setOriginalName('PRIVATE-FILENAME.pdf')->setUploadedAt(new \DateTimeImmutable());$archived=(new ClientDocument())->setClient($client)->setDocumentName($name)->setOriginalName('PRIVATE-FILENAME.pdf')->setUploadedAt(new \DateTimeImmutable())->setDeletedAt(new \DateTimeImmutable());$this->em->persist($doc);$this->em->persist($archived);
        $otherClient=$this->makeClientEntity('SECOND PRIVATE CLIENT');$otherClient->setBureau($second);$secondName=$this->store('customer');$otherDoc=(new ClientDocument())->setClient($otherClient)->setDocumentName($secondName)->setUploadedAt(new \DateTimeImmutable());$this->em->persist($otherDoc);$foreignClient=$this->makeClientEntity('FOREIGN PRIVATE CLIENT');$foreignClient->setBureau($foreign);$foreignDoc=(new ClientDocument())->setClient($foreignClient)->setDocumentName($this->store('customer'))->setUploadedAt(new \DateTimeImmutable());$this->em->persist($foreignDoc);
        $expense=(new Depense())->setBureau($agency)->setMontant('100.00')->setMontantPaye('0.00')->setTypeDepense('reparation')->setStatut(StatusEnum::IMPAYE)->setDateDebut(new \DateTimeImmutable('2026-01-01'))->setCreePar($owner)->setCreeAu(new \DateTimeImmutable());$this->em->persist($expense);$this->em->flush();$common=['requestKey'=>'usage-file-record','reason'=>'Private usage fixture','originalName'=>'PRIVATE-FILENAME.pdf','mime'=>'application/pdf','size'=>strlen(self::PDF),'digest'=>hash('sha256',self::PDF)];$expenseName=$this->store('expense');$invoice=new ExpenseAttachment($expense,$company->getId(),$owner->getId(),$common,$expenseName);$this->em->persist($invoice);
        $vehicle=$this->makeVoiture($agency,'USAGE-CAR');$loan=new VehicleBankFinancing($vehicle,$company,$agency,$owner->getId(),['bankName'=>'Bank','contractReference'=>null,'requestKey'=>'usage-bank-financing','reason'=>'Private financing source'],new \DateTimeImmutable());$this->em->persist($loan);$this->em->flush();$bankName=$this->store('bank');$bank=new VehicleBankDocument($loan,null,$owner->getId(),$common+['targetType'=>'financing','targetId'=>$loan->getId()],$bankName);$this->em->persist($bank);$this->em->flush();$this->authenticate($this->token($owner));$this->httpClient->setServerParameter('HTTP_X_COMPANY_ID',(string)$company->getId());$this->httpClient->setServerParameter('HTTP_X_AGENCY_ID',(string)$agency->getId());return compact('company','agency','second','foreign','owner','member','assignment','manager','managerAssignment','admin','doc','archived','client','bank','bankName','expenseName');
    }
    private function report(): array{$this->httpClient->request('GET','/api/workspaces/storage-usage');$this->assertResponseIsSuccessful();return json_decode($this->httpClient->getResponse()->getContent(),true);}
    public function testCompanyUsageCountsArchivedFilesOnceAcrossAllItsAgenciesAndExcludesForeignFiles(): void
    {
        $s=$this->scope();$before=$this->db()->fetchOne('SELECT COUNT(*) FROM activity_log');$r=$this->report();$this->assertSame(5,$r['totals']['referenceCount']);$this->assertSame(1,$r['totals']['archivedReferenceCount']);$this->assertSame(4,$r['totals']['uniqueFiles']);$this->assertSame(4*strlen(self::PDF),$r['totals']['usedBytes']);$this->assertTrue($r['completeForRegisteredScope']);$this->assertFalse($r['includesDatabase']);$this->assertFalse($r['includesBackups']);$this->assertFalse($r['includesAllUploadedMedia']);$this->assertFalse($r['quotaEnforced']);$this->assertStringNotContainsString('PRIVATE',json_encode($r));$this->assertStringNotContainsString(dirname(__DIR__,2),json_encode($r));$this->assertSame($before,$this->db()->fetchOne('SELECT COUNT(*) FROM activity_log'));$this->assertTrue($this->httpClient->getResponse()->headers->hasCacheControlDirective('no-store'));
    }
    public function testArchivedCustomerRetainsItsUploadedBytesInUsage(): void
    {
        $s=$this->scope();$this->db()->update('client',['deleted_at'=>gmdate('Y-m-d H:i:s')],['id'=>$s['client']->getId()]);$r=$this->report();$this->assertSame(4*strlen(self::PDF),$r['totals']['usedBytes']);$this->assertSame(5,$r['totals']['referenceCount']);
    }
    public function testMissingAndChangedFilesAreExplicitPartialMeasurementsRatherThanTrustedMetadataTotals(): void
    {
        $s=$this->scope();unlink(dirname(__DIR__,2).'/var/test-bank-documents/'.$s['bankName']);$path=dirname(__DIR__,2).'/var/test-expense-attachments/'.$s['expenseName'];file_put_contents($path,self::PDF.'changed');$r=$this->report();$this->assertFalse($r['completeForRegisteredScope']);$this->assertSame(1,$r['totals']['missingReferences']);$this->assertSame(1,$r['totals']['sizeMismatchReferences']);$this->assertSame(3*strlen(self::PDF)+strlen('changed'),$r['totals']['usedBytes']);$this->assertSame(1,(int)$this->db()->fetchOne('SELECT COUNT(*) FROM vehicle_bank_document'));
    }
    public function testCompanyOwnerDenialAndManagerExplicitCompanyUsageGrantAreRespected(): void
    {
        $s=$this->scope();$s['assignment']->setDeniedPermissions(['storage.company_usage_view']);$this->em->flush();$this->httpClient->request('GET','/api/workspaces/storage-usage');$this->assertResponseStatusCodeSame(403);$this->authenticate($this->token($s['manager']));$this->httpClient->request('GET','/api/workspaces/storage-usage');$this->assertResponseStatusCodeSame(403);$this->db()->update('agency_membership',['allowed_permissions'=>json_encode(['storage.company_usage_view'])],['id'=>$s['managerAssignment']->getId()]);$r=$this->report();$this->assertSame(4*strlen(self::PDF),$r['totals']['usedBytes']);
    }
    public function testPlatformCompanyAggregateDoesNotRequireTenantMembershipButTenantCannotReadOtherCompany(): void
    {
        $s=$this->scope();$this->httpClient->setServerParameter('HTTP_X_COMPANY_ID',(string)$s['foreign']->getCompany()->getId());$this->httpClient->setServerParameter('HTTP_X_AGENCY_ID',(string)$s['foreign']->getId());$this->httpClient->request('GET','/api/workspaces/storage-usage');$this->assertResponseStatusCodeSame(404);$this->authenticate($this->token($s['admin']));$this->httpClient->request('GET','/api/platform/companies/'.$s['foreign']->getCompany()->getId().'/storage-usage');$this->assertResponseIsSuccessful();$r=json_decode($this->httpClient->getResponse()->getContent(),true);$this->assertSame(strlen(self::PDF),$r['totals']['usedBytes']);$this->assertSame(1,$r['totals']['uniqueFiles']);$this->httpClient->request('GET','/api/platform/companies/'.$s['company']->getId().'/storage-usage?path=/etc');$this->assertResponseStatusCodeSame(422);
    }
    public function testUnsafeReferencesAndScopeMismatchAreNotReadAsHealthyUsage(): void
    {
        $s=$this->scope();$this->db()->update('client_document',['document_name'=>'../outside-file.pdf'],['id'=>$s['doc']->getId()]);$this->db()->update('vehicle_bank_document',['bureau_id'=>$s['second']->getId()],['id'=>$s['bank']->getId()]);$r=$this->report();$this->assertSame(1,$r['totals']['unsafeReferences']);$this->assertSame(1,$r['totals']['scopeMismatchReferences']);$this->assertFalse($r['completeForRegisteredScope']);$this->assertStringNotContainsString('outside-file',json_encode($r));
    }
    public function testKeysetChunksCountEveryReferenceWithoutChargingSharedFileTwice(): void
    {
        $s=$this->scope();
        $name=$s['doc']->getDocumentName();
        for($i=0;$i<501;++$i)$this->db()->insert('client_document',['client_id'=>$s['client']->getId(),'document_name'=>$name,'uploaded_at'=>gmdate('Y-m-d H:i:s')]);
        $r=$this->report();
        $this->assertSame(506,$r['totals']['referenceCount']);
        $this->assertSame(4,$r['totals']['uniqueFiles']);
        $this->assertSame(4*strlen(self::PDF),$r['totals']['usedBytes']);
        $this->assertTrue($r['completeForRegisteredScope']);
    }
    public function testPlatformAuthorityRevocationIsEffectiveWithExistingToken(): void
    {
        $s=$this->scope();$this->authenticate($this->token($s['admin']));
        $url='/api/platform/companies/'.$s['company']->getId().'/storage-usage';
        $this->httpClient->request('GET',$url);$this->assertResponseIsSuccessful();
        $this->db()->update('utilisateur',['roles'=>'["ROLE_USER"]'],['id'=>$s['admin']->getId()]);
        $this->httpClient->request('GET',$url);$this->assertResponseStatusCodeSame(403);
    }

    private function legacyFile(string $directory,string $contents): string
    {
        $root=dirname(__DIR__,2).'/public/uploads/'.$directory;if(!is_dir($root))mkdir($root,0700,true);
        $name='usage-'.bin2hex(random_bytes(10)).'.png';$path=$root.'/'.$name;file_put_contents($path,$contents);$this->paths[]=$path;return $name;
    }
    public function testLegacyVehicleGalleryAndCompanyLogoBytesAreScopedAndDeduplicated(): void
    {
        $s=$this->scope();$name=$this->legacyFile('cars','car-image');$logo=$this->legacyFile('logos','logo-image');
        $v=$this->makeVoiture($s['agency'],'LEGACY-OWN');$v->setImageName($name);
        $gallery=(new \App\Entity\VoitureImage())->setVoiture($v)->setCreeAu(new \DateTimeImmutable());$gallery->setImageName($name);$this->em->persist($gallery);
        $s['company']->setLogo('/uploads/logos/'.$logo);$foreign=$this->makeVoiture($s['foreign'],'LEGACY-FOREIGN');$foreign->setImageName($this->legacyFile('cars','FOREIGN-IMAGE'));
        $this->em->flush();$r=$this->report();$this->assertSame(8,$r['totals']['referenceCount']);$this->assertSame(6,$r['totals']['uniqueFiles']);
        $this->assertSame(4*strlen(self::PDF)+strlen('car-imagelogo-image'),$r['totals']['usedBytes']);$this->assertTrue($r['includesLegacyPublicFiles']);$this->assertFalse($r['includesAllUploadedMedia']);$this->assertTrue($r['completeForRegisteredScope']);
        $this->assertStringNotContainsString($name,json_encode($r));$this->assertStringNotContainsString($logo,json_encode($r));
    }
    public function testArchivedVehicleImageStillCountsAndUnsafeLegacyLogoIsFlagged(): void
    {
        $s=$this->scope();$v=$this->makeVoiture($s['second'],'LEGACY-ARCHIVED');$v->setImageName($this->legacyFile('cars','archived-image'));$v->setDeletedAt(new \DateTimeImmutable());
        $s['company']->setLogo('/uploads/logos/../../secret');$this->em->flush();$r=$this->report();
        $this->assertSame(4*strlen(self::PDF)+strlen('archived-image'),$r['totals']['usedBytes']);$this->assertSame(2,$r['totals']['archivedReferenceCount']);$this->assertSame(1,$r['totals']['unsafeReferences']);$this->assertFalse($r['completeForRegisteredScope']);
    }

    public function testLegacyExpenseAndComplianceReferencesDeduplicateAndRetainArchiveBytes(): void
    {
        $s=$this->scope();$expense=$this->em->find(\App\Entity\Depense::class,(int)$this->db()->fetchOne('SELECT id FROM depense ORDER BY id LIMIT 1'));
        $expense->setJustificatifName($this->legacyFile('depense-documents','old-invoice'));
        $receipt=(new \App\Entity\PaiementDepense())->setCreeAu(new \DateTimeImmutable())->setDepense($expense)->setMontant('10.00')->setDatePaiement(new \DateTimeImmutable())->setCreePar($s['owner'])->setFilePath('/uploads/payment-receipts/'.$this->legacyFile('payment-receipts','old-receipt'));$this->em->persist($receipt);
        $path='/uploads/compliance/'.$this->legacyFile('compliance','shared-compliance');
        $insurance=(new \App\Entity\Assurance())->setCreeAu(new \DateTimeImmutable())->setDepense($expense)->setCompagnie('Private insurer')->setFilePath($path)->setArchivedAt(new \DateTimeImmutable());$this->em->persist($insurance);
        $vignette=(new \App\Entity\Vignette())->setCreeAu(new \DateTimeImmutable())->setDepense($expense)->setAnnee(2026)->setFilePath($path);$this->em->persist($vignette);$this->em->flush();
        $r=$this->report();$this->assertSame(9,$r['totals']['referenceCount']);$this->assertSame(7,$r['totals']['uniqueFiles']);
        $this->assertSame(4*strlen(self::PDF)+strlen('old-invoiceold-receiptshared-compliance'),$r['totals']['usedBytes']);$this->assertSame(2,$r['totals']['archivedReferenceCount']);$this->assertTrue($r['completeForRegisteredScope']);
        $this->assertStringNotContainsString('Private insurer',json_encode($r));$this->assertStringNotContainsString($path,json_encode($r));
    }
    public function testForeignLegacyExpenseFilesAreExcludedAndUnsafeReceiptIsFlagged(): void
    {
        $s=$this->scope();$expense=$this->em->find(\App\Entity\Depense::class,(int)$this->db()->fetchOne('SELECT id FROM depense ORDER BY id LIMIT 1'));
        $receipt=(new \App\Entity\PaiementDepense())->setCreeAu(new \DateTimeImmutable())->setDepense($expense)->setMontant('10.00')->setDatePaiement(new \DateTimeImmutable())->setCreePar($s['owner'])->setFilePath('/uploads/payment-receipts/../../outside');$this->em->persist($receipt);
        $foreign=(new \App\Entity\Depense())->setBureau($s['foreign'])->setMontant('10.00')->setMontantPaye('0.00')->setTypeDepense('assurance')->setStatut(\App\Enum\StatusEnum::IMPAYE)->setDateDebut(new \DateTimeImmutable())->setCreePar($s['owner'])->setCreeAu(new \DateTimeImmutable())->setJustificatifName($this->legacyFile('depense-documents','foreign-invoice'));$this->em->persist($foreign);$this->em->flush();
        $r=$this->report();$this->assertSame(6,$r['totals']['referenceCount']);$this->assertSame(4*strlen(self::PDF),$r['totals']['usedBytes']);$this->assertSame(1,$r['totals']['unsafeReferences']);$this->assertFalse($r['completeForRegisteredScope']);
    }
    public function testBothHistoricalComplianceUploadPrefixesAreMeasured(): void
    {
        $s=$this->scope();$expense=$this->em->find(\App\Entity\Depense::class,(int)$this->db()->fetchOne('SELECT id FROM depense ORDER BY id LIMIT 1'));
        $insurance=(new \App\Entity\Assurance())->setCreeAu(new \DateTimeImmutable())->setDepense($expense)->setFilePath('/uploads/insurance/'.$this->legacyFile('insurance','insurance-bytes'));$this->em->persist($insurance);
        $vignette=(new \App\Entity\Vignette())->setCreeAu(new \DateTimeImmutable())->setDepense($expense)->setAnnee(2026)->setFilePath('/uploads/vignette/'.$this->legacyFile('vignette','vignette-bytes'));$this->em->persist($vignette);$this->em->flush();
        $r=$this->report();$this->assertSame(4*strlen(self::PDF)+strlen('insurance-bytesvignette-bytes'),$r['totals']['usedBytes']);$this->assertTrue($r['completeForRegisteredScope']);
    }

    public function testMaintenanceScalarAndListedReferencesCountEachPhysicalFileOnce(): void
    {
        $s=$this->scope();$expense=$this->em->find(\App\Entity\Depense::class,(int)$this->db()->fetchOne('SELECT id FROM depense ORDER BY id LIMIT 1'));
        $oilPath='/uploads/vidange/'.$this->legacyFile('vidange','oil-proof');
        $oil=(new \App\Entity\Vidange())->setDepense($expense)->setCreeAu(new \DateTimeImmutable())->setKilometrageSuivant(10000)->setFilePath($oilPath)->setFilePaths([$oilPath,$oilPath]);$this->em->persist($oil);
        $repair=(new \App\Entity\Reparation())->setDepense($expense)->setCreeAu(new \DateTimeImmutable())->setDescriptionTechnique('Repair')->setFilePaths(['/uploads/damage-receipts/'.$this->legacyFile('damage-receipts','repair-proof')]);$this->em->persist($repair);
        $adblue=(new \App\Entity\Adblue())->setDepense($expense)->setCreeAu(new \DateTimeImmutable())->setQuantiteLitre(5)->setFilePaths(['/uploads/adblue/'.$this->legacyFile('adblue','adblue-proof')]);$this->em->persist($adblue);
        $vehicle=$this->makeVoiture($s['agency'],'TECH-CAR');$technical=(new \App\Entity\SuiviTechnique())->setDepense($expense)->setVoiture($vehicle)->setCreeAu(new \DateTimeImmutable())->setFilePath('/uploads/technical-inspection/'.$this->legacyFile('technical-inspection','technical-proof'));$this->em->persist($technical);$this->em->flush();
        $r=$this->report();$this->assertSame(11,$r['totals']['referenceCount']);$this->assertSame(8,$r['totals']['uniqueFiles']);$this->assertSame(4*strlen(self::PDF)+strlen('oil-proofrepair-proofadblue-prooftechnical-proof'),$r['totals']['usedBytes']);$this->assertTrue($r['completeForRegisteredScope']);
    }
    public function testMalformedMaintenanceListIsExplicitlyUnsafeRatherThanZeroUsage(): void
    {
        $s=$this->scope();$expense=$this->em->find(\App\Entity\Depense::class,(int)$this->db()->fetchOne('SELECT id FROM depense ORDER BY id LIMIT 1'));
        $repair=(new \App\Entity\Reparation())->setDepense($expense)->setCreeAu(new \DateTimeImmutable())->setDescriptionTechnique('Repair')->setFilePaths(['../outside',['url'=>'/uploads/reparation/other']]);$this->em->persist($repair);$this->em->flush();
        $r=$this->report();$this->assertSame(2,$r['totals']['unsafeReferences']);$this->assertFalse($r['completeForRegisteredScope']);$this->assertSame(4*strlen(self::PDF),$r['totals']['usedBytes']);
    }
    public function testTechnicalVehicleExpenseOwnershipMismatchDoesNotReadTheFile(): void
    {
        $s=$this->scope();$expense=$this->em->find(\App\Entity\Depense::class,(int)$this->db()->fetchOne('SELECT id FROM depense ORDER BY id LIMIT 1'));
        $vehicle=$this->makeVoiture($s['foreign'],'FOREIGN-TECH');$technical=(new \App\Entity\SuiviTechnique())->setDepense($expense)->setVoiture($vehicle)->setCreeAu(new \DateTimeImmutable())->setFilePath('/uploads/technical-inspection/'.$this->legacyFile('technical-inspection','FOREIGN-PROOF'));$this->em->persist($technical);$this->em->flush();
        $r=$this->report();$this->assertSame(1,$r['totals']['scopeMismatchReferences']);$this->assertSame(4*strlen(self::PDF),$r['totals']['usedBytes']);$this->assertFalse($r['completeForRegisteredScope']);
    }

    public function testTechnicalDocumentWithoutExpenseUsesItsRegisteredVehicleCompany(): void
    {
        $s=$this->scope();$vehicle=$this->makeVoiture($s['second'],'NO-EXPENSE-TECH');
        $technical=(new \App\Entity\SuiviTechnique())->setVoiture($vehicle)->setCreeAu(new \DateTimeImmutable())->setFilePath('/uploads/technical-inspection/'.$this->legacyFile('technical-inspection','technical-only'));$this->em->persist($technical);$this->em->flush();
        $r=$this->report();$this->assertSame(6,$r['totals']['referenceCount']);$this->assertSame(4*strlen(self::PDF)+strlen('technical-only'),$r['totals']['usedBytes']);$this->assertTrue($r['completeForRegisteredScope']);
    }
    public function testJsonObjectCannotSilentlyMasqueradeAsAnEmptyFileList(): void
    {
        $s=$this->scope();$expense=$this->em->find(\App\Entity\Depense::class,(int)$this->db()->fetchOne('SELECT id FROM depense ORDER BY id LIMIT 1'));
        $repair=(new \App\Entity\Reparation())->setDepense($expense)->setCreeAu(new \DateTimeImmutable())->setDescriptionTechnique('Repair')->setFilePaths([]);$this->em->persist($repair);$this->em->flush();
        $this->db()->update('reparation',['file_paths'=>'{}'],['id'=>$repair->getId()]);$r=$this->report();$this->assertSame(1,$r['totals']['unsafeReferences']);$this->assertFalse($r['completeForRegisteredScope']);
    }

    private function legacyLoan(array $scope,bool $foreign=false): \App\Entity\VehicleCredit
    {
        $vehicle=$this->makeVoiture($foreign?$scope['foreign']:$scope['second'],'LEGACY-CREDIT-'.bin2hex(random_bytes(4)));
        $loan=(new \App\Entity\VehicleCredit())->setVoiture($vehicle)->setVehiclePrice('1000.00')->setFinancedAmount('1000.00')->setDurationMonths(1)->setMonthlyInstallment('1000.00')->setTotalCost('1000.00')->setStartDate(new \DateTimeImmutable('2026-01-01'))->setEndDate(new \DateTimeImmutable('2026-02-01'))->setRemainingBalance('1000.00');$this->em->persist($loan);$this->em->flush();return $loan;
    }
    public function testLegacyCreditDocumentsAndReceiptBytesIncludeArchivedVehiclesWithoutFinancialWrites(): void
    {
        $s=$this->scope();$loan=$this->legacyLoan($s);$loan->getVoiture()->setDeletedAt(new \DateTimeImmutable());
        $path='/uploads/credit-documents/'.$this->legacyFile('credit-documents','legacy-contract');
        for($i=0;$i<2;++$i){$doc=(new \App\Entity\VehicleCreditDocument())->setVehicleCredit($loan)->setFilePath($path)->setFileName('PRIVATE CONTRACT')->setDocumentType('financing_contract');$this->em->persist($doc);}
        $payment=(new \App\Entity\VehicleCreditPayment())->setVehicleCredit($loan)->setAmount('100.00')->setPaymentDate(new \DateTimeImmutable('2026-01-01'));$this->em->persist($payment);
        $receipt=(new \App\Entity\PaymentAttachment())->setPayment($payment)->setFileName('PRIVATE RECEIPT')->setFilePath('/uploads/credit-payments/'.$this->legacyFile('credit-payments','legacy-receipt'));$this->em->persist($receipt);$this->em->flush();
        $r=$this->report();$this->assertSame(8,$r['totals']['referenceCount']);$this->assertSame(6,$r['totals']['uniqueFiles']);$this->assertSame(4*strlen(self::PDF)+strlen('legacy-contractlegacy-receipt'),$r['totals']['usedBytes']);$this->assertSame(4,$r['totals']['archivedReferenceCount']);$this->assertTrue($r['completeForRegisteredScope']);
        $this->assertSame('1000.00',$this->db()->fetchOne('SELECT remaining_balance FROM vehicle_credit WHERE id=?',[$loan->getId()]));$this->assertSame(0,(int)$this->db()->fetchOne('SELECT COUNT(*) FROM financial_account_entry'));$this->assertStringNotContainsString('PRIVATE',json_encode($r));
    }
    public function testForeignLegacyCreditFilesAreExcludedAndMissingOwnCreditEvidenceIsPartial(): void
    {
        $s=$this->scope();$own=$this->legacyLoan($s);$foreign=$this->legacyLoan($s,true);
        $foreignDoc=(new \App\Entity\VehicleCreditDocument())->setVehicleCredit($foreign)->setFilePath('/uploads/credit-documents/'.$this->legacyFile('credit-documents','FOREIGN-CREDIT'))->setDocumentType('other');$this->em->persist($foreignDoc);
        $missing=(new \App\Entity\VehicleCreditDocument())->setVehicleCredit($own)->setFilePath('/uploads/credit-documents/not-existing-'.bin2hex(random_bytes(10)).'.pdf')->setDocumentType('other');$this->em->persist($missing);$this->em->flush();
        $r=$this->report();$this->assertSame(6,$r['totals']['referenceCount']);$this->assertSame(1,$r['totals']['missingReferences']);$this->assertFalse($r['completeForRegisteredScope']);$this->assertSame(4*strlen(self::PDF),$r['totals']['usedBytes']);
    }

    private function legacyReturn(array $s,bool $foreign=false): \App\Entity\VehicleReturnInspection
    {
        $vehicle=$this->makeVoiture($foreign?$s['foreign']:$s['agency'],'LEGACY-RETURN-'.bin2hex(random_bytes(4)));$reservation=$this->makeReservation($vehicle,$s['client']);$reservation->setBureau($foreign?$s['foreign']:$s['agency']);
        $return=(new \App\Entity\VehicleReturnInspection())->setReservation($reservation)->setInspectedAt(new \DateTimeImmutable());$this->em->persist($return);$this->em->flush();return $return;
    }
    public function testManualDeliveryReturnAndInspectionReferencesCountSharedPhotoOnce(): void
    {
        $s=$this->scope();$return=$this->legacyReturn($s);$path='/uploads/damage-photos/'.$this->legacyFile('damage-photos','damage-photo');$return->setPhotos([$path,$path]);$return->getReservation()->setDeletedAt(new \DateTimeImmutable());
        $manual=(new \App\Entity\Damage())->setVoiture($return->getReservation()->getVoiture())->setPhoto($path);$this->em->persist($manual);
        $damage=(new \App\Entity\Damage())->setReturnInspection($return)->setPhoto($path);$this->em->persist($damage);
        $delivery=(new \App\Entity\VehicleDelivery())->setReservation($return->getReservation())->setCreeAu(new \DateTimeImmutable());$this->em->persist($delivery);
        $depart=(new \App\Entity\Damage())->setVehicleDelivery($delivery)->setPhoto($path);$this->em->persist($depart);$this->em->flush();
        $r=$this->report();$this->assertSame(10,$r['totals']['referenceCount']);$this->assertSame(5,$r['totals']['uniqueFiles']);$this->assertSame(4*strlen(self::PDF)+strlen('damage-photo'),$r['totals']['usedBytes']);$this->assertSame(5,$r['totals']['archivedReferenceCount']);$this->assertTrue($r['completeForRegisteredScope']);
    }
    public function testContradictoryDamageParentsAreFlaggedWithoutReadingTheirPhoto(): void
    {
        $s=$this->scope();$foreignReturn=$this->legacyReturn($s,true);$ownVehicle=$this->makeVoiture($s['agency'],'CONTRADICTORY-DAMAGE');
        $damage=(new \App\Entity\Damage())->setVoiture($ownVehicle)->setReturnInspection($foreignReturn)->setPhoto('/uploads/damage-photos/'.$this->legacyFile('damage-photos','CONTRADICTORY'));$this->em->persist($damage);$this->em->flush();
        $r=$this->report();$this->assertSame(1,$r['totals']['scopeMismatchReferences']);$this->assertSame(4*strlen(self::PDF),$r['totals']['usedBytes']);$this->assertFalse($r['completeForRegisteredScope']);
    }
    public function testForeignInspectionFilesAreExcludedAndUnsafeOwnPhotoListIsPartial(): void
    {
        $s=$this->scope();$foreign=$this->legacyReturn($s,true);$foreign->setPhotos(['/uploads/damage-photos/'.$this->legacyFile('damage-photos','FOREIGN-PHOTO')]);$own=$this->legacyReturn($s);$own->setPhotos(['../outside',['url'=>'not-an-upload']]);$this->em->flush();
        $r=$this->report();$this->assertSame(7,$r['totals']['referenceCount']);$this->assertSame(2,$r['totals']['unsafeReferences']);$this->assertSame(4*strlen(self::PDF),$r['totals']['usedBytes']);$this->assertFalse($r['completeForRegisteredScope']);
    }
    public function testHistoricalInspectionWithoutAgencyUsesItsVehicleCompany(): void
    {
        $s=$this->scope();$return=$this->legacyReturn($s);$return->getReservation()->setBureau(null);$return->setPhotos(['/uploads/damage-photos/'.$this->legacyFile('damage-photos','historical-photo')]);$this->em->flush();
        $r=$this->report();$this->assertSame(4*strlen(self::PDF)+strlen('historical-photo'),$r['totals']['usedBytes']);$this->assertTrue($r['completeForRegisteredScope']);
    }

    private function registerCustomerFile(array $s): void
    {
        $this->em->wrapInTransaction(fn()=>self::getContainer()->get(\App\Service\StoredPrivateFileRegistry::class)->record($s['company'],$s['agency'],'customer_documents',$s['doc']->getDocumentName(),$s['owner']->getId()));
    }
    public function testRegistrySubtotalIsSeparateFromNativeSizesAndDoesNotDoubleCountReferences(): void
    {
        $s=$this->scope();$this->registerCustomerFile($s);$r=$this->report();$this->assertSame(4*strlen(self::PDF),$r['totals']['usedBytes']);$this->assertSame(1,$r['registry']['files']);$this->assertSame(strlen(self::PDF),$r['registry']['recordedBytes']);
        $this->assertFalse($r['registry']['addedToFilesystemTotal']);$this->assertFalse($r['registry']['coversAllExistingFiles']);$this->assertFalse($r['registry']['quotaEnforced']);$this->assertFalse($r['registry']['nativeFileChecksPerformed']);$this->assertSame(0,$r['registry']['invalidSizeRecords']);
    }
    public function testRegistryOriginalCompanyRemainsVisibleAfterParentCustomerScopeChanges(): void
    {
        $s=$this->scope();$this->registerCustomerFile($s);$this->db()->update('client',['bureau_id'=>$s['foreign']->getId()],['id'=>$s['client']->getId()]);$r=$this->report();
        $this->assertSame(strlen(self::PDF),$r['registry']['recordedBytes']);$this->assertSame(1,$r['registry']['files']);$this->assertSame(4*strlen(self::PDF),$r['totals']['usedBytes']);$this->assertStringNotContainsString($s['doc']->getDocumentName(),json_encode($r));
    }
    public function testRecordedBytesAreNotAutomaticallyFreedByMissingFileOrLostDomainReference(): void
    {
        $s=$this->scope();$this->registerCustomerFile($s);$path=dirname(__DIR__,2).'/var/test-customer-documents/'.$s['doc']->getDocumentName();unlink($path);
        $this->db()->delete('client_document',['id'=>$s['doc']->getId()]);$this->db()->delete('client_document',['id'=>$s['archived']->getId()]);$r=$this->report();
        $this->assertSame(strlen(self::PDF),$r['registry']['recordedBytes']);$this->assertSame(1,$r['registry']['files']);$this->assertSame(3*strlen(self::PDF),$r['totals']['usedBytes']);$this->assertFalse($r['registry']['backfillComplete']);
    }

    private function backfillPreview(array $s,string $category,string $extra=''): array
    {
        $this->httpClient->request('GET','/api/platform/companies/'.$s['company']->getId().'/storage-registry-backfill-preview?category='.$category.$extra);$this->assertResponseIsSuccessful();return json_decode($this->httpClient->getResponse()->getContent(),true);
    }
    public function testBackfillCustomerPreviewIncludesArchivesButDoesNotInventOriginalOwnership(): void
    {
        $s=$this->scope();$this->authenticate($this->token($s['admin']));$r=$this->backfillPreview($s,'customer_documents');
        $this->assertCount(3,$r['items']);$this->assertSame(['requires_ownership_review'=>3],$r['counts']);$this->assertTrue($r['readOnly']);$this->assertFalse($r['changesApplied']);$this->assertFalse($r['automaticRegistration']);$this->assertFalse($r['historicalOwnershipReconstructed']);$this->assertFalse($r['coversAllUploadedMedia']);
        $this->assertSame(1,count(array_filter($r['items'],fn($x)=>$x['archived'])));foreach($r['items'] as $item){$this->assertFalse($item['originalOwnershipRecorded']);$this->assertSame('current_customer_registration',$item['attributionBasis']);$this->assertSame(strlen(self::PDF),$item['measuredBytes']);$this->assertMatchesRegularExpression('/^[0-9a-f]{64}$/',$item['reviewFingerprint']);}
        $this->assertSame(0,(int)$this->db()->fetchOne('SELECT COUNT(*) FROM stored_private_file'));$this->assertSame(0,(int)$this->db()->fetchOne('SELECT COUNT(*) FROM activity_log'));$this->assertStringNotContainsString($s['doc']->getDocumentName(),json_encode($r));$this->assertStringNotContainsString(hash('sha256',self::PDF),json_encode($r));$this->assertStringNotContainsString('PRIVATE',json_encode($r));$this->assertTrue($this->httpClient->getResponse()->headers->hasCacheControlDirective('no-store'));
    }
    public function testBackfillSavedExpenseAndBankScopesCanBeEligibleWithoutChangingMoney(): void
    {
        $s=$this->scope();$this->authenticate($this->token($s['admin']));foreach(['expense_attachments','bank_documents'] as $category){$r=$this->backfillPreview($s,$category);$this->assertSame(['eligible'=>1],$r['counts']);$this->assertTrue($r['items'][0]['originalOwnershipRecorded']);$this->assertSame('saved_document_scope',$r['items'][0]['attributionBasis']);}
        $this->assertSame(0,(int)$this->db()->fetchOne('SELECT COUNT(*) FROM stored_private_file'));$this->assertSame(0,(int)$this->db()->fetchOne('SELECT COUNT(*) FROM financial_account_entry'));
    }
    public function testBackfillPreviewSkipsAllOwnReferencesToAlreadyRegisteredPhysicalFile(): void
    {
        $s=$this->scope();$this->registerCustomerFile($s);$this->authenticate($this->token($s['admin']));$r=$this->backfillPreview($s,'customer_documents');$this->assertCount(1,$r['items']);$this->assertSame(1,(int)$this->db()->fetchOne('SELECT COUNT(*) FROM stored_private_file'));
    }
    public function testBackfillPreviewBlocksFileKeyOwnedByAnotherCompany(): void
    {
        $s=$this->scope();$this->em->wrapInTransaction(fn()=>self::getContainer()->get(\App\Service\StoredPrivateFileRegistry::class)->record($s['foreign']->getCompany(),$s['foreign'],'customer_documents',$s['doc']->getDocumentName(),$s['owner']->getId()));$this->authenticate($this->token($s['admin']));$r=$this->backfillPreview($s,'customer_documents');
        $this->assertSame(2,$r['counts']['blocked']);$this->assertSame(1,$r['counts']['requires_ownership_review']);foreach(array_filter($r['items'],fn($x)=>$x['status']==='blocked') as $item){$this->assertSame('registry_ownership_conflict',$item['reason']);$this->assertArrayNotHasKey('measuredBytes',$item);}
    }
    public function testBackfillPreviewRejectsMissingChangedUnsafeAndContradictorySources(): void
    {
        $s=$this->scope();unlink(dirname(__DIR__,2).'/var/test-bank-documents/'.$s['bankName']);file_put_contents(dirname(__DIR__,2).'/var/test-expense-attachments/'.$s['expenseName'],self::PDF.'changed');$this->db()->update('client_document',['document_name'=>'../outside'],['id'=>$s['doc']->getId()]);$this->authenticate($this->token($s['admin']));
        $this->assertSame('missing',$this->backfillPreview($s,'bank_documents')['items'][0]['reason']);$this->db()->update('vehicle_bank_document',['bureau_id'=>$s['second']->getId()],['id'=>$s['bank']->getId()]);$this->assertSame('scope_mismatch',$this->backfillPreview($s,'bank_documents')['items'][0]['reason']);$this->assertSame('saved_content_mismatch',$this->backfillPreview($s,'expense_attachments')['items'][0]['reason']);$r=$this->backfillPreview($s,'customer_documents');$this->assertSame(1,$r['counts']['blocked']);$this->assertSame(0,(int)$this->db()->fetchOne('SELECT COUNT(*) FROM stored_private_file'));
    }
    public function testBackfillPreviewPagesCannotClaimOtherPagesOrOtherCategories(): void
    {
        $s=$this->scope();$this->authenticate($this->token($s['admin']));$first=$this->backfillPreview($s,'customer_documents','&limit=2');$this->assertTrue($first['hasMore']);$this->assertFalse($first['wholeCategorySnapshotCoveredByThisResponse']);$last=$this->backfillPreview($s,'customer_documents','&limit=2&after='.$first['nextAfter'].'&throughId='.$first['throughId']);$this->assertCount(1,$last['items']);$this->assertFalse($last['hasMore']);$this->assertFalse($last['wholeCategorySnapshotCoveredByThisResponse']);$this->assertSame($first['throughId'],$last['throughId']);$this->assertFalse($last['coversAllUploadedMedia']);
    }
    public function testBackfillPreviewRequiresFreshPlatformRoleEvenForCompanyOwner(): void
    {
        $s=$this->scope();$url='/api/platform/companies/'.$s['company']->getId().'/storage-registry-backfill-preview?category=customer_documents';$this->httpClient->request('GET',$url);$this->assertResponseStatusCodeSame(403);$this->authenticate($this->token($s['admin']));$this->backfillPreview($s,'customer_documents');$this->db()->update('utilisateur',['roles'=>'["ROLE_USER"]'],['id'=>$s['admin']->getId()]);$this->httpClient->request('GET',$url);$this->assertResponseStatusCodeSame(403);
    }
    public function testBackfillPreviewRejectsUnknownCategoriesPathsAndUnboundedInputs(): void
    {
        $s=$this->scope();$this->authenticate($this->token($s['admin']));$url='/api/platform/companies/'.$s['company']->getId().'/storage-registry-backfill-preview';
        foreach(['','?category=unknown','?category[]=bank_documents','?category=bank_documents&path=/etc','?category=bank_documents&limit=51','?category=bank_documents&throughId=2147483647','?category=bank_documents&after=2&throughId=1'] as $query){$this->httpClient->request('GET',$url.$query);$this->assertResponseStatusCodeSame(422);}
        $this->httpClient->request('GET',$url.'?category=customer_documents',server:['CONTENT_TYPE'=>'application/json'],content:'{"register":true}');$this->assertResponseStatusCodeSame(422);$this->assertSame(0,(int)$this->db()->fetchOne('SELECT COUNT(*) FROM stored_private_file'));
    }

    private function backfillPayload(array $s,string $category='customer_documents',string $key='reviewed-file-import'): array
    {
        $this->authenticate($this->token($s['admin']));$preview=$this->backfillPreview($s,$category);$item=$preview['items'][0];
        return ['category'=>$category,'sourceId'=>$item['sourceId'],'reviewFingerprint'=>$item['reviewFingerprint'],'acceptCurrentAttribution'=>$category==='customer_documents','requestKey'=>$key,'reason'=>'Reviewed existing file attribution','confirmedReviewed'=>true];
    }
    private function commitBackfill(array $s,array $payload): void
    {
        $this->httpClient->request('POST','/api/platform/companies/'.$s['company']->getId().'/storage-registry-backfill',server:['CONTENT_TYPE'=>'application/json'],content:json_encode($payload));
    }
    public function testBackfillExecutionRequiresExplicitCurrentCustomerAttributionAndKeepsOriginFlag(): void
    {
        $s=$this->scope();$payload=$this->backfillPayload($s);$invalid=$payload;$invalid['acceptCurrentAttribution']=false;$this->commitBackfill($s,$invalid);$this->assertResponseStatusCodeSame(422);$this->assertSame(0,(int)$this->db()->fetchOne('SELECT COUNT(*) FROM stored_private_file'));
        $path=dirname(__DIR__,2).'/var/test-customer-documents/'.$s['doc']->getDocumentName();$before=file_get_contents($path);$this->commitBackfill($s,$payload);$this->assertResponseIsSuccessful();$r=json_decode($this->httpClient->getResponse()->getContent(),true);
        $this->assertSame('backfill_current_registration',$r['origin']);$this->assertFalse($r['originalOwnershipRecorded']);$this->assertFalse($r['physicalFileChanged']);$this->assertFalse($r['historicalOwnershipReconstructed']);$this->assertSame(strlen(self::PDF),$r['registeredBytes']);$this->assertSame($before,file_get_contents($path));$this->assertSame(1,(int)$this->db()->fetchOne('SELECT COUNT(*) FROM stored_private_file'));$this->assertSame(1,(int)$this->db()->fetchOne('SELECT COUNT(*) FROM private_file_backfill'));$this->assertSame(1,(int)$this->db()->fetchOne("SELECT COUNT(*) FROM activity_log WHERE entity_type='PrivateFileBackfill'"));
        $this->assertStringNotContainsString($s['doc']->getDocumentName(),json_encode($r));$this->assertStringNotContainsString(hash('sha256',self::PDF),json_encode($r));
        $this->httpClient->request('GET','/api/platform/companies/'.$s['company']->getId().'/storage-usage');$this->assertResponseIsSuccessful();$usage=json_decode($this->httpClient->getResponse()->getContent(),true);$this->assertSame(1,$usage['registry']['currentAttributionRecords']);$this->assertSame(0,$usage['registry']['originalScopeRecords']);
    }
    public function testBackfillExecutionSavedBankAndExpenseScopeDoesNotCreatePaymentsOrFiles(): void
    {
        $s=$this->scope();foreach(['expense_attachments','bank_documents'] as $category){$payload=$this->backfillPayload($s,$category,'saved-'.$category);$this->commitBackfill($s,$payload);$this->assertResponseIsSuccessful();$r=json_decode($this->httpClient->getResponse()->getContent(),true);$this->assertSame('backfill_saved_document_scope',$r['origin']);$this->assertTrue($r['originalOwnershipRecorded']);$this->assertSame(strlen(self::PDF),$r['registeredBytes']);}
        $this->assertSame(2,(int)$this->db()->fetchOne('SELECT COUNT(*) FROM stored_private_file'));$this->assertSame(0,(int)$this->db()->fetchOne('SELECT COUNT(*) FROM financial_account_entry'));$this->assertFileExists(dirname(__DIR__,2).'/var/test-bank-documents/'.$s['bankName']);
    }
    public function testBackfillExecutionRetryReturnsImmutableResultEvenAfterCurrentFileDisappears(): void
    {
        $s=$this->scope();$payload=$this->backfillPayload($s);$this->commitBackfill($s,$payload);$this->assertResponseIsSuccessful();$first=json_decode($this->httpClient->getResponse()->getContent(),true);$stored=json_decode($this->db()->fetchOne('SELECT reviewed_request FROM private_file_backfill WHERE id=?',[$first['id']]),true);$this->db()->update('private_file_backfill',['reviewed_request'=>json_encode(array_reverse($stored,true))],['id'=>$first['id']]);unlink(dirname(__DIR__,2).'/var/test-customer-documents/'.$s['doc']->getDocumentName());$this->commitBackfill($s,$payload);$this->assertResponseIsSuccessful();$this->assertSame($first,json_decode($this->httpClient->getResponse()->getContent(),true));$this->assertSame(1,(int)$this->db()->fetchOne('SELECT COUNT(*) FROM stored_private_file'));$this->assertSame(1,(int)$this->db()->fetchOne("SELECT COUNT(*) FROM activity_log WHERE entity_type='PrivateFileBackfill'"));
        $changed=$payload;$changed['reason']='Changed reason';$this->commitBackfill($s,$changed);$this->assertResponseStatusCodeSame(409);
    }
    public function testBackfillExecutionStaleContentAndNewKeyCannotAllocateSameFileTwice(): void
    {
        $s=$this->scope();$payload=$this->backfillPayload($s);$path=dirname(__DIR__,2).'/var/test-customer-documents/'.$s['doc']->getDocumentName();file_put_contents($path,self::PDF.'changed');$this->commitBackfill($s,$payload);$this->assertResponseStatusCodeSame(409);$this->assertSame(0,(int)$this->db()->fetchOne('SELECT COUNT(*) FROM stored_private_file'));file_put_contents($path,self::PDF);
        $this->commitBackfill($s,$payload);$this->assertResponseIsSuccessful();$payload['requestKey']='second-key-same-file';$this->commitBackfill($s,$payload);$this->assertResponseStatusCodeSame(409);$this->assertSame(1,(int)$this->db()->fetchOne('SELECT COUNT(*) FROM private_file_backfill'));
    }
    public function testBackfillExecutionChangedSourceScopeIsRejectedBeforeAllocation(): void
    {
        $s=$this->scope();$payload=$this->backfillPayload($s,'bank_documents');$this->db()->update('vehicle_bank_document',['bureau_id'=>$s['second']->getId()],['id'=>$s['bank']->getId()]);$this->commitBackfill($s,$payload);$this->assertResponseStatusCodeSame(409);$this->assertSame(0,(int)$this->db()->fetchOne('SELECT COUNT(*) FROM stored_private_file'));$this->assertSame(0,(int)$this->db()->fetchOne('SELECT COUNT(*) FROM private_file_backfill'));
    }
    public function testBackfillExecutionAuditFailureRollsBackMetadataWithoutTouchingOriginalFile(): void
    {
        $s=$this->scope();$payload=$this->backfillPayload($s);$em=self::getContainer()->get('doctrine')->getManager();$admin=$em->find(\App\Entity\Utilisateur::class,$s['admin']->getId());
        $em->getEventManager()->addEventListener(['onFlush'],new class{public function onFlush(\Doctrine\ORM\Event\OnFlushEventArgs $event):void{foreach($event->getObjectManager()->getUnitOfWork()->getScheduledEntityInsertions() as $entity)if($entity instanceof \App\Entity\ActivityLog&&$entity->getEntityType()==='PrivateFileBackfill')throw new \RuntimeException('Backfill audit unavailable');}});
        $request=\Symfony\Component\HttpFoundation\Request::create('/backfill','POST',content:json_encode($payload));try{self::getContainer()->get(\App\Service\PrivateFileRegistryBackfill::class)->platform($admin,$s['company']->getId(),$request);$this->fail('Audit failure ignored');}catch(\RuntimeException $e){$this->assertSame('Backfill audit unavailable',$e->getMessage());}
        $this->assertSame(0,(int)$this->db()->fetchOne('SELECT COUNT(*) FROM stored_private_file'));$this->assertSame(0,(int)$this->db()->fetchOne('SELECT COUNT(*) FROM private_file_backfill'));$this->assertSame(self::PDF,file_get_contents(dirname(__DIR__,2).'/var/test-customer-documents/'.$s['doc']->getDocumentName()));
    }
    public function testBackfillExecutionOwnerRevokedRoleAndForgedInputsCannotWrite(): void
    {
        $s=$this->scope();$payload=$this->backfillPayload($s);$this->authenticate($this->token($s['owner']));$this->commitBackfill($s,$payload);$this->assertResponseStatusCodeSame(403);$this->authenticate($this->token($s['admin']));
        foreach([['confirmedReviewed'=>false],['sourceId'=>(string)$payload['sourceId']],['reviewFingerprint'=>'invalid'],['reason'=>''],['origin'=>'upload'],['acceptCurrentAttribution'=>'yes']] as $change){$this->commitBackfill($s,array_replace($payload,$change));$this->assertResponseStatusCodeSame(422);}
        $this->db()->update('utilisateur',['roles'=>'["ROLE_USER"]'],['id'=>$s['admin']->getId()]);$this->commitBackfill($s,$payload);$this->assertResponseStatusCodeSame(403);$this->assertSame(0,(int)$this->db()->fetchOne('SELECT COUNT(*) FROM private_file_backfill'));
    }
    public function testBackfillExecutionIgnoresNewUploadSizeLimitForExistingVerifiedBytes(): void
    {
        $s=$this->scope();$payload=$this->backfillPayload($s,'bank_documents');$this->db()->update('upload_limit_policy',['max_pdf_bytes'=>1,'version'=>1],['scope_key'=>'platform']);$this->commitBackfill($s,$payload);$this->assertResponseIsSuccessful();$this->assertSame(strlen(self::PDF),(int)$this->db()->fetchOne('SELECT byte_size FROM stored_private_file'));
    }
    public function testBackfillExecutionMigrationCannotDiscardProvenanceOrExecutions(): void
    {
        $s=$this->scope();$payload=$this->backfillPayload($s);$this->commitBackfill($s,$payload);$this->assertResponseIsSuccessful();require_once dirname(__DIR__,2).'/src/Migrations/Version20261230224304.php';$migration=new \DoctrineMigrations\Version20261230224304($this->db(),new \Psr\Log\NullLogger());$this->expectException(\Doctrine\Migrations\Exception\AbortMigration::class);$migration->down(new \Doctrine\DBAL\Schema\Schema());
    }

    private function oldSnapshotBackfillCall(array $s,array $payload,callable $external): array
    {
        $em=self::getContainer()->get('doctrine')->getManager();$first=$em->getConnection();$user=$em->find(\App\Entity\Utilisateur::class,$s['admin']->getId());$second=\Doctrine\DBAL\DriverManager::getConnection($first->getParams());
        \App\Tests\Support\TestDatabaseGuard::assertSafe($second,'test');$first->beginTransaction();$first->fetchOne('SELECT COUNT(*) FROM private_file_backfill');
        try{$external($second);$request=\Symfony\Component\HttpFoundation\Request::create('/backfill','POST',content:json_encode($payload));return self::getContainer()->get(\App\Service\PrivateFileRegistryBackfill::class)->platform($user,$s['company']->getId(),$request);}
        finally{while($first->isTransactionActive())$first->rollBack();$second->close();}
    }
    public function testBackfillExecutionCurrentRegistryEvidenceOverridesAnOlderTransactionSnapshot(): void
    {
        $s=$this->scope();$payload=$this->backfillPayload($s);
        try{$this->oldSnapshotBackfillCall($s,$payload,function($db)use($s){$db->insert('stored_private_file',['company_id'=>$s['company']->getId(),'bureau_id'=>$s['agency']->getId(),'category'=>'customer_documents','stored_name'=>$s['doc']->getDocumentName(),'byte_size'=>strlen(self::PDF),'digest'=>hash('sha256',self::PDF),'mime'=>'application/pdf','origin'=>'upload','actor_user_id'=>$s['owner']->getId(),'recorded_at'=>gmdate('Y-m-d H:i:s')]);});$this->fail('Stale snapshot allocated an existing key');}catch(\Symfony\Component\HttpKernel\Exception\ConflictHttpException){$this->assertSame(1,(int)$this->db()->fetchOne('SELECT COUNT(*) FROM stored_private_file'));$this->assertSame(0,(int)$this->db()->fetchOne('SELECT COUNT(*) FROM private_file_backfill'));}
    }
    public function testBackfillExecutionCurrentCommittedRetryLoadsFileEvidenceBeyondOldSnapshot(): void
    {
        $s=$this->scope();$payload=$this->backfillPayload($s);$savedId=null;$fileId=null;
        $result=$this->oldSnapshotBackfillCall($s,$payload,function($db)use($s,$payload,&$savedId,&$fileId){$db->transactional(function()use($db,$s,$payload,&$savedId,&$fileId){
            $evidence=['companyId'=>$s['company']->getId(),'agencyId'=>$s['agency']->getId(),'category'=>'customer_documents','storedName'=>$s['doc']->getDocumentName(),'bytes'=>strlen(self::PDF),'digest'=>hash('sha256',self::PDF),'mime'=>'application/pdf','origin'=>'backfill_current_registration','actorUserId'=>$s['admin']->getId()];
            $db->insert('stored_private_file',['company_id'=>$evidence['companyId'],'bureau_id'=>$evidence['agencyId'],'category'=>$evidence['category'],'stored_name'=>$evidence['storedName'],'byte_size'=>$evidence['bytes'],'digest'=>$evidence['digest'],'mime'=>$evidence['mime'],'origin'=>$evidence['origin'],'actor_user_id'=>$evidence['actorUserId'],'recorded_at'=>gmdate('Y-m-d H:i:s')]);$fileId=(int)$db->lastInsertId();
            $db->insert('private_file_backfill',['company_id'=>$evidence['companyId'],'file_id'=>$fileId,'request_key'=>$payload['requestKey'],'reviewed_request'=>json_encode(array_reverse($payload,true)),'file_evidence'=>json_encode(array_reverse($evidence,true)),'actor_user_id'=>$evidence['actorUserId'],'recorded_at'=>gmdate('Y-m-d H:i:s')]);$savedId=(int)$db->lastInsertId();
        });});$this->assertSame($savedId,$result['id']);$this->assertSame($fileId,$result['registryFileId']);$this->assertFalse($result['originalOwnershipRecorded']);$this->assertSame(1,(int)$this->db()->fetchOne('SELECT COUNT(*) FROM private_file_backfill'));$this->assertSame(0,(int)$this->db()->fetchOne("SELECT COUNT(*) FROM activity_log WHERE entity_type='PrivateFileBackfill'"));
    }
    public function testBackfillExecutionCurrentRevocationOverridesAnOlderRoleSnapshot(): void
    {
        $s=$this->scope();$payload=$this->backfillPayload($s);
        try{$this->oldSnapshotBackfillCall($s,$payload,fn($db)=>$db->update('utilisateur',['roles'=>'["ROLE_USER"]'],['id'=>$s['admin']->getId()]));$this->fail('Stale platform role wrote evidence');}catch(\Symfony\Component\HttpKernel\Exception\AccessDeniedHttpException){$this->assertSame(0,(int)$this->db()->fetchOne('SELECT COUNT(*) FROM stored_private_file'));$this->assertSame(0,(int)$this->db()->fetchOne('SELECT COUNT(*) FROM private_file_backfill'));}
    }

    public function testRegisteredNativeFilesKeepOwnershipWithoutDoubleCountingDomainReferences(): void
    {
        $s=$this->scope();$this->registerCustomerFile($s);$r=$this->report();$this->assertSame(4*strlen(self::PDF),$r['totals']['usedBytes']);$this->assertSame(4,$r['totals']['uniqueFiles']);$this->assertTrue($r['referenceCountIncludesRegistry']);$this->assertTrue($r['registeredOwnershipTakesPrecedence']);$this->assertTrue($r['completeForRegisteredScope']);
    }
    public function testNativeLedgerDetectsMissingOwnedFileEvenAfterItsDomainReferencesWereRemoved(): void
    {
        $s=$this->scope();$this->registerCustomerFile($s);$this->db()->delete('client_document',['id'=>$s['doc']->getId()]);$this->db()->delete('client_document',['id'=>$s['archived']->getId()]);unlink(dirname(__DIR__,2).'/var/test-customer-documents/'.$s['doc']->getDocumentName());$r=$this->report();
        $this->assertSame(1,$r['totals']['missingReferences']);$this->assertFalse($r['completeForRegisteredScope']);$this->assertSame(3*strlen(self::PDF),$r['totals']['usedBytes']);$this->assertSame(strlen(self::PDF),$r['registry']['recordedBytes']);
    }
    public function testForeignRegisteredOwnershipBlocksNativeMeasurementThroughWrongParentCompany(): void
    {
        $s=$this->scope();$this->em->wrapInTransaction(fn()=>self::getContainer()->get(\App\Service\StoredPrivateFileRegistry::class)->record($s['foreign']->getCompany(),$s['foreign'],'customer_documents',$s['doc']->getDocumentName(),$s['owner']->getId()));$r=$this->report();
        $this->assertSame(2,$r['totals']['scopeMismatchReferences']);$this->assertSame(3*strlen(self::PDF),$r['totals']['usedBytes']);$this->assertFalse($r['completeForRegisteredScope']);$this->assertSame(0,$r['registry']['files']);
    }

}
