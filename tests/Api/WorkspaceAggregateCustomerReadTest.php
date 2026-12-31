<?php
declare(strict_types=1);
namespace App\Tests\Api;
use App\Entity\{Client,Reservation};
use App\Tests\Support\WorkspaceFixtures;

final class WorkspaceAggregateCustomerReadTest extends ApiTestCase
{
    use WorkspaceFixtures;
    private function scope(): array
    {
        $company=$this->company('Customer aggregate');$a=$this->agency($company,'A');$b=$this->agency($company,'B');$unassigned=$this->agency($company,'Unassigned');$foreign=$this->agency($this->company('Foreign'),'Foreign');$user=$this->makeUser('aggregate-customer@test.local',['ROLE_ADMIN'],$foreign);$member=$this->member($company,$user);$aAssignment=$this->assign($member,$a,['accountant']);$bAssignment=$this->assign($member,$b,['employee']);$clients=[];$cars=[];$rentals=[];
        foreach(['a'=>$a,'b'=>$b,'unassigned'=>$unassigned,'foreign'=>$foreign] as $key=>$agency){$clients[$key]=$this->makeClientEntity('CLIENT-'.strtoupper($key));$clients[$key]->setBureau($agency)->setTelephone($key==='b'?'0600000002':'0600000001');$cars[$key]=$this->makeVoiture($agency,'CUSTOMER-'.strtoupper($key));$rentals[$key]=$this->makeReservation($cars[$key],$clients[$key]);if($key==='b')$rentals[$key]->setTotal('7000.00');}$this->em->flush();$this->authenticate($this->token($user));$this->httpClient->setServerParameter('HTTP_X_COMPANY_ID',(string)$company->getId());return compact('company','a','b','unassigned','foreign','user','member','aAssignment','bAssignment','clients','cars','rentals');
    }
    private function body(): array{return json_decode($this->httpClient->getResponse()->getContent(),true);}
    public function testCompanyDirectoryCountsOnlyPermittedAgenciesAndRedactsEachRowsFinancialFields(): void
    {
        $s=$this->scope();$this->httpClient->request('GET','/api/client?bureauId='.$s['foreign']->getId());$this->assertResponseIsSuccessful();$rows=array_column($this->data(),null,'bureauId');$this->assertSame(2,$this->body()['meta']['total']);$this->assertSame(100,$this->body()['meta']['limit']);$this->assertEquals(500,$rows[$s['a']->getId()]['outstandingDebt']);$this->assertArrayNotHasKey('outstandingDebt',$rows[$s['b']->getId()]);$this->assertArrayNotHasKey('cancellationFeeDebt',$rows[$s['b']->getId()]);$this->assertSame('0600000002',$rows[$s['b']->getId()]['telephone']);$response=$this->httpClient->getResponse();$this->assertTrue($response->headers->hasCacheControlDirective('no-store'));$this->assertSame('Authorization, X-Company-ID, X-Agency-ID',$response->headers->get('Vary'));
        foreach(['UNASSIGNED','FOREIGN'] as $term){$this->httpClient->request('GET','/api/client?search='.$term);$this->assertResponseIsSuccessful();$this->assertSame(0,$this->body()['meta']['total']);}
    }
    public function testAggregateDetailsKeepIdentityAccessSeparateFromFinancialAccess(): void
    {
        $s=$this->scope();$this->httpClient->request('GET','/api/client/'.$s['clients']['b']->getId());$this->assertResponseIsSuccessful();$this->assertSame('CLIENT-B',$this->body()['nom']);$this->assertArrayNotHasKey('outstandingDebt',$this->body());$this->assertArrayNotHasKey('creePar',$this->body());foreach(['unassigned','foreign'] as $key){$this->httpClient->request('GET','/api/client/'.$s['clients'][$key]->getId());$this->assertResponseStatusCodeSame(404);}
    }
    public function testFinancialFilterAndDebtorTotalsNeverRevealAnotherAgencysHiddenDebt(): void
    {
        $s=$this->scope();$this->httpClient->request('GET','/api/client?hasDebt=true');$this->assertResponseIsSuccessful();$this->assertSame([$s['clients']['a']->getId()],array_column($this->data(),'id'));$this->assertSame(1,$this->body()['meta']['total']);$this->httpClient->request('GET','/api/client/debtors');$this->assertResponseIsSuccessful();$this->assertEquals(500,$this->body()['meta']['grandTotal']);$this->assertSame(0,$this->body()['meta']['highRiskCount']);$this->assertSame('0600000001',$this->data()[0]['telephone']);
        $this->httpClient->request('GET','/api/client/debtors?search=CLIENT-B');$this->assertResponseIsSuccessful();$this->assertSame([],$this->data());$this->assertEquals(0,$this->body()['meta']['grandTotal']);
    }
    public function testFreshPerAgencyGrantAndRevocationChangeRankingWithoutChangingTheJwt(): void
    {
        $s=$this->scope();$s['bAssignment']->setAllowedPermissions(['report.financial_view']);$this->em->flush();$this->httpClient->request('GET','/api/client/debtors');$this->assertResponseIsSuccessful();$this->assertSame([$s['clients']['b']->getId(),$s['clients']['a']->getId()],array_column($this->data(),'id'));$this->assertEquals(7500,$this->body()['meta']['grandTotal']);$this->assertSame(1,$this->body()['meta']['highRiskCount']);
        $this->db()->update('agency_membership',['denied_permissions'=>'["report.financial_view"]'],['id'=>$s['bAssignment']->getId()]);$this->httpClient->request('GET','/api/client/debtors');$this->assertResponseIsSuccessful();$this->assertEquals(500,$this->body()['meta']['grandTotal']);$this->assertSame([$s['clients']['a']->getId()],array_column($this->data(),'id'));
    }
    public function testExplicitAgencyDoesNotFallBackToAnotherAgencyForDebtOrDetail(): void
    {
        $s=$this->scope();$this->httpClient->setServerParameter('HTTP_X_AGENCY_ID',(string)$s['b']->getId());foreach(['/api/client?hasDebt=true','/api/client/debtors'] as $url){$this->httpClient->request('GET',$url);$this->assertResponseStatusCodeSame(403);}$this->httpClient->request('GET','/api/client/'.$s['clients']['a']->getId());$this->assertResponseStatusCodeSame(404);$this->httpClient->request('GET','/api/client');$this->assertResponseIsSuccessful();$this->assertSame([$s['clients']['b']->getId()],array_column($this->data(),'id'));
    }
    public function testActivityFilterCannotBorrowRentalPermissionFromAnotherAgency(): void
    {
        $s=$this->scope();$s['aAssignment']->setDeniedPermissions(['rental.view']);$this->em->flush();$this->httpClient->request('GET','/api/client?hasActiveReservation=true');$this->assertResponseIsSuccessful();$this->assertSame([$s['clients']['b']->getId()],array_column($this->data(),'id'));$this->httpClient->request('GET','/api/client?hasActiveReservation=true&hasDebt=true');$this->assertResponseStatusCodeSame(403);
    }
    public function testActiveFilterRequiresClientCarAndExplicitRentalBureauToAgree(): void
    {
        $s=$this->scope();$this->db()->update('reservation',['bureau_id'=>$s['a']->getId()],['id'=>$s['rentals']['b']->getId()]);$this->httpClient->request('GET','/api/client?hasActiveReservation=true');$this->assertResponseIsSuccessful();$this->assertSame([$s['clients']['a']->getId()],array_column($this->data(),'id'));
    }
    public function testExpiryOrConditionsCannotBypassTheCompanyAndAgencyPredicate(): void
    {
        $s=$this->scope();$s['clients']['a']->setCinExpiration(new \DateTimeImmutable('+90 days'));foreach(['b','unassigned','foreign'] as $key)$s['clients'][$key]->setPasseportExpiration(new \DateTimeImmutable('-1 day'));$this->em->flush();$this->httpClient->request('GET','/api/client?expiringDocs=true');$this->assertResponseIsSuccessful();$this->assertSame([$s['clients']['b']->getId()],array_column($this->data(),'id'));$this->assertSame(1,$this->body()['meta']['total']);
    }
    public function testCompanyReadDenialCannotBeBypassedByLegacyAdminRoleOrQueryParameters(): void
    {
        $s=$this->scope();$s['member']->setDeniedPermissions(['customer.view']);$this->em->flush();foreach(['/api/client','/api/client/debtors','/api/client/'.$s['clients']['a']->getId()] as $url){$this->httpClient->request('GET',$url.'?bureauId='.$s['foreign']->getId());$this->assertResponseStatusCodeSame(403);}
    }
    public function testDebtFilterAndGlobalRankingCrossTheBoundedIdScanBoundaryBeforePagination(): void
    {
        $s=$this->scope();for($i=0;$i<501;++$i){$client=(new Client())->setNom('Batch '.$i)->setBureau($s['a'])->setCreeAu(new \DateTimeImmutable());$rental=(new Reservation())->setClient($client)->setVoiture($s['cars']['a'])->setDateDebut(new \DateTimeImmutable('2030-01-01'))->setDateFin(new \DateTimeImmutable('2030-01-02'))->setReservationStatus('confirmed')->setTotal('1.00')->setCreeAu(new \DateTimeImmutable());$this->em->persist($client);$this->em->persist($rental);}$this->em->flush();
        $this->httpClient->request('GET','/api/client?hasDebt=true&page=6');$this->assertResponseIsSuccessful();$this->assertSame(502,$this->body()['meta']['total']);$this->assertCount(2,$this->data());$this->assertSame($s['clients']['a']->getId(),$this->data()[1]['id']);
        $this->httpClient->request('GET','/api/client/debtors');$this->assertResponseIsSuccessful();$this->assertSame(502,$this->body()['meta']['total']);$this->assertSame($s['clients']['a']->getId(),$this->data()[0]['id']);$this->assertEquals(1001,$this->body()['meta']['grandTotal']);$this->assertSame(0,$this->body()['meta']['highRiskCount']);$this->httpClient->request('GET','/api/client/debtors?page=6');$this->assertResponseIsSuccessful();$this->assertCount(2,$this->data());$this->assertEquals(1001,$this->body()['meta']['grandTotal']);
    }
    public function testInvalidAndOverflowingPagesFailBeforeAnyDebtScan(): void
    {
        $this->scope();foreach(['0','-1','abc','999999999999999999999','1.5','%5B%5D=1'] as $value){$query=$value==='%5B%5D=1'?'page'.$value:'page='.$value;foreach(['/api/client?hasDebt=true&','/api/client/debtors?'] as $url){$this->httpClient->request('GET',$url.$query);$this->assertResponseStatusCodeSame(400);}}
    }
    public function testCustomerAggregateReadsLeaveFinancialRowsAndLifecycleUntouched(): void
    {
        $s=$this->scope();$before=$this->db()->fetchAllAssociative('SELECT id,reservation_status,total,montant_paye FROM reservation ORDER BY id');foreach(['/api/client','/api/client?hasDebt=true','/api/client/debtors'] as $url){$this->httpClient->request('GET',$url);$this->assertResponseIsSuccessful();}$this->assertSame($before,$this->db()->fetchAllAssociative('SELECT id,reservation_status,total,montant_paye FROM reservation ORDER BY id'));$this->assertSame(0,(int)$this->db()->fetchOne('SELECT COUNT(*) FROM activity_log'));$this->assertSame(0,(int)$this->db()->fetchOne('SELECT COUNT(*) FROM financial_account_entry'));
    }
}
