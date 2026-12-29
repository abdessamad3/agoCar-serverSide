<?php
declare(strict_types=1);
namespace App\Tests\Api;
use App\Entity\{CompanyVatPolicy,FinancialAccount,FinancialAccountEntry,RentalPolicy};
use App\Tests\Support\WorkspaceFixtures;
use PHPUnit\Framework\Attributes\DataProvider;
final class WorkspaceExpenseFiltersTest extends ApiTestCase
{
    use WorkspaceFixtures;
    private function post(string $url,array $d): void{$this->httpClient->request('POST',$url,server:['CONTENT_TYPE'=>'application/json'],content:json_encode((object)$d));}
    private function body(): array{return json_decode($this->httpClient->getResponse()->getContent(),true);}
    private function createExpense(array $d): int{$this->post('/api/expenses',array_replace(['requestKey'=>'filter-extra-expense','amount'=>'1.00','category'=>'reparation','incurredAt'=>'2026-02-01T00:00:00Z'],$d));$this->assertResponseIsSuccessful();return $this->body()['expenseId'];}
    private function listing(array $query=[]): void{$this->httpClient->request('GET','/api/expenses'.($query?'?'.http_build_query($query):''));}
    private function scope(string $timezone='Africa/Casablanca'): array
    {
        $company=$this->company('Expense filters');$agency=$this->agency($company,'Local');$other=$this->agency($company,'Other');$foreign=$this->agency($this->company('Foreign'),'Foreign');$user=$this->makeUser('expense-filters@test.local',['ROLE_USER'],$foreign);$member=$this->member($company,$user);$assignment=$this->assign($member,$agency,['accountant']);$this->assign($member,$other,['accountant']);
        $policy=new RentalPolicy($company);$policy->setPlatformValues(['timezone'=>$timezone]);$this->em->persist($policy);$car=$this->makeVoiture($agency,'FILTER-CAR-A');$car2=$this->makeVoiture($agency,'FILTER-CAR-B');$foreignCar=$this->makeVoiture($other,'FILTER-OTHER');$accounts=[];foreach(['cash'=>'1000.00','bank'=>'0.00'] as $kind=>$amount){$account=new FinancialAccount($agency,$company->getId(),$user->getId(),['requestKey'=>'filter-account-'.$kind,'name'=>$kind,'kind'=>$kind,'openingAmount'=>$amount,'openedAt'=>new \DateTimeImmutable('2026-01-01T00:00:00Z'),'reason'=>'Existing funds']);$this->em->persist($account);$this->em->persist(new FinancialAccountEntry($account,$user->getId()));$accounts[$kind]=$account;}$this->em->flush();
        $this->authenticate($this->token($user));$this->httpClient->setServerParameter('HTTP_X_COMPANY_ID',(string)$company->getId());$this->httpClient->setServerParameter('HTTP_X_AGENCY_ID',(string)$agency->getId());$this->post('/api/expenses/suppliers',['requestKey'=>'filter-supplier-garage','name'=>'Original Garage']);$this->assertResponseIsSuccessful();$supplier=$this->body()['id'];$this->post('/api/expenses/suppliers',['requestKey'=>'filter-supplier-insurer','name'=>'Insurer']);$this->assertResponseIsSuccessful();$insurer=$this->body()['id'];
        $a=$this->createExpense(['requestKey'=>'filter-expense-a','amount'=>'100.00','description'=>'Repair 100%_! complete','supplierId'=>$supplier,'vehicleId'=>$car->getId(),'incurredAt'=>'2026-02-01T22:59:59Z']);$b=$this->createExpense(['requestKey'=>'filter-expense-b','amount'=>'200.00','description'=>'New tyres','supplierId'=>$supplier,'vehicleId'=>$car->getId(),'incurredAt'=>'2026-02-01T23:00:00Z']);$c=$this->createExpense(['requestKey'=>'filter-expense-c','amount'=>'300.00','category'=>'assurance','description'=>'Annual insurance','supplierId'=>$insurer,'vehicleId'=>$car2->getId(),'incurredAt'=>'2026-02-02T22:59:59Z']);$d=$this->createExpense(['requestKey'=>'filter-expense-d','amount'=>'400.00','category'=>'assurance','description'=>'Office coverage','incurredAt'=>'2026-02-02T23:00:00Z']);
        $this->post('/api/expenses/'.$b.'/payments',['expectedVersion'=>1,'requestKey'=>'filter-partial-payment','accountId'=>$accounts['cash']->getId(),'amount'=>'50.00','paidAt'=>'2026-02-03T00:00:00Z','reason'=>'Actual payment','confirmedActualPayment'=>true]);$this->assertResponseIsSuccessful();$this->post('/api/financial-accounts/transfers',['sourceAccountId'=>$accounts['cash']->getId(),'targetAccountId'=>$accounts['bank']->getId(),'amount'=>'100.00','bankFeeAmount'=>'10.00','requestKey'=>'filter-bank-fee','transferredAt'=>'2026-02-01T23:30:00Z','reason'=>'Actual transfer fee','confirmedActualTransfer'=>true]);$this->assertResponseIsSuccessful();$fee=$this->body()['bankFeeExpenseId'];return compact('company','agency','other','foreign','user','member','assignment','car','car2','foreignCar','accounts','supplier','insurer','a','b','c','d','fee');
    }
    private function excel(array $q=[]): void{$this->httpClient->request('GET','/api/expenses/export/excel'.($q?'?'.http_build_query($q):''));}
    private function exportEvidence(): array
    {
        $e=[];foreach(['depense','workspace_expense_record','expense_payment_receipt','financial_account_entry','financial_account_transfer','activity_log'] as $t)$e[$t]=$this->db()->fetchAllAssociative('SELECT * FROM '.$t.' ORDER BY id');return $e;
    }
    public function testExpenseExcelExportsAllSourcesAndFilteredVatCostsWithoutWrites(): void
    {
        $s=$this->scope();$before=$this->exportEvidence();$this->excel();$this->assertResponseIsSuccessful();$response=$this->httpClient->getResponse();$this->assertSame('application/vnd.ms-excel; charset=UTF-8',$response->headers->get('Content-Type'));$this->assertSame('attachment; filename="expenses.xml"',$response->headers->get('Content-Disposition'));$this->assertStringContainsString('no-store',$response->headers->get('Cache-Control'));$this->assertSame('Authorization, X-Company-ID, X-Agency-ID',$response->headers->get('Vary'));$this->assertSame('nosniff',$response->headers->get('X-Content-Type-Options'));$dom=new \DOMDocument();$this->assertTrue($dom->loadXML($response->getContent(),LIBXML_NONET));$xp=new \DOMXPath($dom);$xp->registerNamespace('s','urn:schemas-microsoft-com:office:spreadsheet');$this->assertSame(5,$xp->query('//s:Row[s:Cell[2]/s:Data="Dépense enregistrée" or s:Cell[2]/s:Data="Frais bancaires de transfert"]')->length);$total=$xp->query('//s:Row[s:Cell[1]/s:Data="Totaux filtrés"]')->item(0);$this->assertSame('1010.00',$xp->evaluate('string(s:Cell[9]/s:Data)',$total));$this->assertSame('60.00',$xp->evaluate('string(s:Cell[10]/s:Data)',$total));$this->assertSame('950.00',$xp->evaluate('string(s:Cell[11]/s:Data)',$total));$this->assertSame($before,$this->exportEvidence());
        $em=self::getContainer()->get('doctrine')->getManager();$policy=new CompanyVatPolicy($em->find(\App\Entity\Company::class,$s['company']->getId()));$policy->configure(true);$em->persist($policy);$em->flush();$this->post('/api/expenses/'.$s['c'].'/vat',['expectedVersion'=>0,'requestKey'=>'export-vat-classification','grossAmount'=>'300.00','vatAmount'=>'50.00','recoverable'=>true,'reason'=>'Documented tax']);$this->assertResponseIsSuccessful();$before=$this->exportEvidence();$this->excel(['dateFrom'=>'2026-02-02','dateTo'=>'2026-02-02']);$this->assertResponseIsSuccessful();$xml=$this->httpClient->getResponse()->getContent();$this->assertStringContainsString('510.00',$xml);$this->assertStringContainsString('460.00',$xml);$this->excel(['search'=>'100%_!']);$this->assertResponseIsSuccessful();$this->assertStringContainsString('Repair 100%_! complete',$this->httpClient->getResponse()->getContent());$this->assertStringNotContainsString('New tyres',$this->httpClient->getResponse()->getContent());$this->excel(['dateTo'=>'2000-01-01']);$this->assertResponseIsSuccessful();$this->assertSame($before,$this->exportEvidence());
    }
    public function testExpenseExcelRetainsGrantsVehicleMaskAndAgencyScope(): void
    {
        $s=$this->scope();foreach(['list.export','report.financial_view'] as $p){$this->db()->update('agency_membership',['denied_permissions'=>json_encode([$p])],['id'=>$s['assignment']->getId()]);$this->excel();$this->assertResponseStatusCodeSame(403);}$this->db()->update('company_membership',['owner'=>0],['id'=>$s['member']->getId()]);$this->db()->update('agency_membership',['roles'=>json_encode(['employee']),'denied_permissions'=>'[]','allowed_permissions'=>json_encode(['report.financial_view'])],['id'=>$s['assignment']->getId()]);$this->excel();$this->assertResponseStatusCodeSame(403);$this->db()->update('agency_membership',['allowed_permissions'=>json_encode(['report.financial_view','list.export']),'denied_permissions'=>json_encode(['vehicle.view'])],['id'=>$s['assignment']->getId()]);$this->excel();$this->assertResponseIsSuccessful();$dom=new \DOMDocument();$dom->loadXML($this->httpClient->getResponse()->getContent());$xp=new \DOMXPath($dom);$xp->registerNamespace('s','urn:schemas-microsoft-com:office:spreadsheet');$this->assertSame(0,$xp->query('//s:Row[s:Cell[2]/s:Data="Dépense enregistrée"]/s:Cell[5]/s:Data[text()!="—"]')->length);$this->excel(['vehicleId'=>$s['car']->getId()]);$this->assertResponseStatusCodeSame(403);$this->httpClient->setServerParameter('HTTP_X_AGENCY_ID',(string)$s['other']->getId());$this->excel();$this->assertResponseIsSuccessful();$this->assertStringNotContainsString('New tyres',$this->httpClient->getResponse()->getContent());
    }
    public function testExpenseExcelRejectsPartialFiltersAndInconsistentFeeProof(): void
    {
        $s=$this->scope();foreach([['page'=>1],['limit'=>1],['timezone'=>'UTC'],['companyId'=>999],['dateFrom'=>'2025-02-29']] as $q){$this->excel($q);$this->assertResponseStatusCodeSame(422);}$this->db()->update('depense',['montant'=>'9.00'],['id'=>$s['fee']]);$this->excel();$this->assertResponseStatusCodeSame(409);
    }
    public function testNoFiltersKeepAllSourcesAndTotalsAcrossPagination(): void
    {
        $s=$this->scope();$this->listing(['limit'=>1]);$this->assertResponseIsSuccessful();$this->assertSame(5,$this->body()['meta']['total']);$this->assertCount(1,$this->data());$this->assertSame(['expenseAmount'=>'1010.00','paidAmount'=>'60.00','outstandingAmount'=>'950.00','operatingCost'=>'1010.00'],$this->body()['totals']);$this->assertSame('all',$this->body()['filters']['paymentStatus']);$this->assertNull($this->body()['filters']['dateFrom']);$this->assertNull($this->body()['filters']['dateTo']);$this->assertSame('Africa/Casablanca',$this->body()['filters']['timezone']);$this->assertArrayNotHasKey('fromUtc',$this->body()['filters']);
    }
    public function testCalendarDayIncludesBothLocalEdgesAndBankFees(): void
    {
        $s=$this->scope();$this->listing(['dateFrom'=>'2026-02-02','dateTo'=>'2026-02-02']);$this->assertResponseIsSuccessful();$this->assertSame([$s['b'],$s['c'],$s['fee']],array_column($this->data(),'expenseId'));$this->assertSame('510.00',$this->body()['totals']['expenseAmount']);$this->assertSame('60.00',$this->body()['totals']['paidAmount']);$this->assertSame('450.00',$this->body()['totals']['outstandingAmount']);$fee=$this->data()[2];$this->assertSame('2026-02-01T23:30:00+00:00',$fee['incurredAt']);$this->assertSame('Actual transfer fee',$fee['description']);$this->assertNull($fee['vehicleId']);
        $this->listing(['dateTo'=>'2026-02-01']);$this->assertResponseIsSuccessful();$this->assertSame([$s['a']],array_column($this->data(),'expenseId'));$this->listing(['dateFrom'=>'2026-02-03']);$this->assertResponseIsSuccessful();$this->assertSame([$s['d']],array_column($this->data(),'expenseId'));$this->httpClient->request('GET','/api/expenses/'.$s['fee']);$this->assertResponseIsSuccessful();$this->assertSame($fee,$this->body());
    }
    public function testCombinedVehicleCategorySupplierAndPaymentStatusFilters(): void
    {
        $s=$this->scope();$this->listing(['vehicleId'=>$s['car']->getId(),'category'=>'reparation','supplierId'=>$s['supplier'],'status'=>'partial']);$this->assertResponseIsSuccessful();$this->assertSame([$s['b']],array_column($this->data(),'expenseId'));$this->assertSame('200.00',$this->body()['totals']['expenseAmount']);$this->assertSame('150.00',$this->body()['totals']['outstandingAmount']);
        $this->listing(['category'=>'frais_bancaires','status'=>'paid','dateFrom'=>'2026-02-02','dateTo'=>'2026-02-02']);$this->assertResponseIsSuccessful();$this->assertSame([$s['fee']],array_column($this->data(),'expenseId'));$this->assertSame('10.00',$this->body()['totals']['expenseAmount']);$this->listing(['vehicleId'=>$s['car2']->getId(),'category'=>'reparation']);$this->assertResponseIsSuccessful();$this->assertSame([],$this->data());$this->assertSame('0.00',$this->body()['totals']['expenseAmount']);
    }
    public function testSearchMatchesExpenseDescriptionCategoryAndFrozenSupplierNameLiterally(): void
    {
        $s=$this->scope();foreach(['100%_!'=>$s['a'],'TYRES'=>$s['b'],'Actual transfer fee'=>$s['fee']] as $search=>$id){$this->listing(['search'=>$search]);$this->assertResponseIsSuccessful();$this->assertSame([$id],array_column($this->data(),'expenseId'));}
        $this->db()->update('fournisseur',['raison_sociale'=>'Renamed Supplier'],['id'=>$s['supplier']]);$this->listing(['search'=>'original garage']);$this->assertResponseIsSuccessful();$this->assertSame([$s['a'],$s['b']],array_column($this->data(),'expenseId'));$this->listing(['search'=>'assurance']);$this->assertResponseIsSuccessful();$this->assertSame([$s['c'],$s['d']],array_column($this->data(),'expenseId'));$this->listing(['search'=>'%']);$this->assertResponseIsSuccessful();$this->assertSame([$s['a']],array_column($this->data(),'expenseId'));$this->listing(['search'=>"' OR 1=1 --"]);$this->assertResponseIsSuccessful();$this->assertSame([],$this->data());
    }
    public function testSupplierDetailUsesSameFiltersAndIgnoresConflictingQuerySupplier(): void
    {
        $s=$this->scope();$this->httpClient->request('GET','/api/expenses/suppliers/'.$s['supplier'].'?dateFrom=2026-02-02&dateTo=2026-02-02&supplierId='.$s['insurer']);$this->assertResponseIsSuccessful();$this->assertSame([$s['b']],array_column($this->data(),'expenseId'));$this->assertSame($s['supplier'],$this->body()['filters']['supplierId']);$this->assertSame('200.00',$this->body()['totals']['expenseAmount']);
    }
    public function testScopeAndHistoricalVehicleAttributionSurviveAgencyTransfer(): void
    {
        $s=$this->scope();$this->httpClient->setServerParameter('HTTP_X_AGENCY_ID',(string)$s['other']->getId());$otherExpense=$this->createExpense(['requestKey'=>'foreign-agency-expense','amount'=>'999.00','vehicleId'=>$s['foreignCar']->getId(),'incurredAt'=>'2026-02-02T00:00:00Z']);$this->httpClient->setServerParameter('HTTP_X_AGENCY_ID',(string)$s['agency']->getId());$this->listing(['vehicleId'=>$s['foreignCar']->getId()]);$this->assertResponseIsSuccessful();$this->assertSame([],$this->data());$this->listing(['vehicleId'=>999999999]);$this->assertResponseIsSuccessful();$this->assertSame([],$this->data());
        $this->db()->update('voiture',['bureau_id'=>$s['other']->getId()],['id'=>$s['car']->getId()]);$this->listing(['vehicleId'=>$s['car']->getId()]);$this->assertResponseIsSuccessful();$this->assertSame([$s['a'],$s['b']],array_column($this->data(),'expenseId'));$this->listing(['dateFrom'=>'2026-02-02','dateTo'=>'2026-02-02']);$this->assertResponseIsSuccessful();$this->assertNotContains($otherExpense,array_column($this->data(),'expenseId'));$this->assertSame('510.00',$this->body()['totals']['expenseAmount']);
    }
    public function testVehicleFilterCannotInferHiddenVehicleRelationships(): void
    {
        $s=$this->scope();$this->db()->update('agency_membership',['denied_permissions'=>json_encode(['vehicle.view'])],['id'=>$s['assignment']->getId()]);$this->listing(['vehicleId'=>$s['car']->getId()]);$this->assertResponseStatusCodeSame(403);$this->listing();$this->assertResponseIsSuccessful();foreach($this->data() as $row)$this->assertNull($row['vehicleId']);$this->assertSame('1010.00',$this->body()['totals']['expenseAmount']);
    }
    public function testClockReadsDoNotGrantPolicyConfigurationOrBypassFinancialDenial(): void
    {
        $s=$this->scope();$this->db()->update('agency_membership',['denied_permissions'=>json_encode(['policy.view'])],['id'=>$s['assignment']->getId()]);$this->listing(['dateFrom'=>'2026-02-02','dateTo'=>'2026-02-02']);$this->assertResponseIsSuccessful();$this->assertSame('510.00',$this->body()['totals']['expenseAmount']);$this->assertArrayNotHasKey('platformValues',$this->body());$this->db()->update('agency_membership',['denied_permissions'=>json_encode(['report.financial_view'])],['id'=>$s['assignment']->getId()]);$this->listing();$this->assertResponseStatusCodeSame(403);
    }
    #[DataProvider('clockRanges')]
    public function testDaylightSavingDayUsesLocalNextMidnightInsteadOfFixed24Hours(string $day,array $edges): void
    {
        $s=$this->scope('America/New_York');$ids=[];foreach($edges as $n=>$at)$ids[]=$this->createExpense(['requestKey'=>'dst-expense-'.$n,'incurredAt'=>$at]);$this->listing(['dateFrom'=>$day,'dateTo'=>$day]);$this->assertResponseIsSuccessful();$this->assertSame([$ids[1],$ids[2]],array_column($this->data(),'expenseId'));$this->assertSame('2.00',$this->body()['totals']['expenseAmount']);$this->assertSame('America/New_York',$this->body()['filters']['timezone']);
    }
    #[DataProvider('invalidFilters')]
    public function testInvalidFilterInputDoesNotSilentlyWidenResults(array $query): void{$s=$this->scope();$this->listing($query);$this->assertResponseStatusCodeSame(422);}
    public static function invalidFilters(): iterable{foreach([['dateFrom'=>'2026-02-30'],['dateTo'=>'bad'],['dateTo'=>"2026-02-02\0"],['dateFrom'=>''],['dateFrom'=>'2026-02-03','dateTo'=>'2026-02-02'],['dateFrom'=>'0000-01-01'],['vehicleId'=>'1abc'],['vehicleId'=>'0'],['supplierId'=>'no'],['category'=>''],['category'=>str_repeat('x',51)],['search'=>str_repeat('x',256)]] as $q)yield [$q];}
    public function testFilteredTotalsUseRetainedVatCostAndActualPaymentStates(): void
    {
        $s=$this->scope();$em=self::getContainer()->get('doctrine')->getManager();$policy=new CompanyVatPolicy($em->find(\App\Entity\Company::class,$s['company']->getId()));$policy->configure(true);$em->persist($policy);$em->flush();$this->post('/api/expenses/'.$s['c'].'/vat',['expectedVersion'=>0,'requestKey'=>'filter-vat-classification','grossAmount'=>'300.00','vatAmount'=>'50.00','recoverable'=>true,'reason'=>'Documented recoverable tax']);$this->assertResponseIsSuccessful();$this->listing(['dateFrom'=>'2026-02-02','dateTo'=>'2026-02-02','limit'=>1]);$this->assertResponseIsSuccessful();$this->assertSame(3,$this->body()['meta']['total']);$this->assertSame('510.00',$this->body()['totals']['expenseAmount']);$this->assertSame('460.00',$this->body()['totals']['operatingCost']);$this->assertSame('450.00',$this->body()['totals']['outstandingAmount']);
        $this->db()->update('depense',['statut'=>'payee'],['id'=>$s['b']]);$this->listing(['dateFrom'=>'2026-02-02','dateTo'=>'2026-02-02','status'=>'paid']);$this->assertResponseStatusCodeSame(409);
    }
    public static function clockRanges(): iterable
    {
        yield ['2026-03-08',['2026-03-08T04:59:59Z','2026-03-08T05:00:00Z','2026-03-09T03:59:59Z','2026-03-09T04:00:00Z']];
        yield ['2026-11-01',['2026-11-01T03:59:59Z','2026-11-01T04:00:00Z','2026-11-02T04:59:59Z','2026-11-02T05:00:00Z']];
    }
    #[DataProvider('corruptFeeCache')]
    public function testCanonicalFeePredicatesDoNotHideAnInconsistentExpenseCache(string $field,string $value,array $filter): void
    {
        $s=$this->scope();$this->db()->update('depense',[$field=>$value],['id'=>$s['fee']]);$this->listing($filter);$this->assertResponseStatusCodeSame(409);
    }
    public static function corruptFeeCache(): iterable
    {
        yield ['date_debut','2026-02-03 00:00:00',['dateFrom'=>'2026-02-02','dateTo'=>'2026-02-02']];
        yield ['type_depense','reparation',['category'=>'frais_bancaires']];
        yield ['description','Changed cache text',['search'=>'Actual transfer fee']];
    }

}
