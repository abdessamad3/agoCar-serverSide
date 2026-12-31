<?php
declare(strict_types=1);
namespace App\Tests\Api;
use App\Entity\{AgencyRentalPolicy,RentalPolicy};
use App\Tests\Support\WorkspaceFixtures;
use PHPUnit\Framework\Attributes\DataProvider;

final class WorkspaceAggregateOperationalReadTest extends ApiTestCase
{
    use WorkspaceFixtures;
    private function scope(): array
    {
        $company=$this->company('Aggregate company');$a=$this->agency($company,'A');$b=$this->agency($company,'B');$unassigned=$this->agency($company,'No assignment');$foreign=$this->agency($this->company('Other company'),'Foreign');
        $user=$this->makeUser('aggregate-operations@test.local',['ROLE_ADMIN'],$foreign);$member=$this->member($company,$user);$aAssignment=$this->assign($member,$a,['accountant']);$bAssignment=$this->assign($member,$b,['employee']);$bAssignment->setDeniedPermissions(['customer.view']);
        $cars=[];$clients=[];$rentals=[];foreach(['a'=>$a,'b'=>$b,'unassigned'=>$unassigned,'foreign'=>$foreign] as $key=>$agency){$cars[$key]=$this->makeVoiture($agency,strtoupper($key).'-CAR');$clients[$key]=$this->makeClientEntity('SECRET-'.strtoupper($key));$clients[$key]->setBureau($agency);$this->em->flush();$rentals[$key]=$this->makeReservation($cars[$key],$clients[$key]);$rentals[$key]->setDateDebut(new \DateTimeImmutable('2030-01-03T10:00:00'))->setDateFin(new \DateTimeImmutable('2030-01-04T10:00:00'));}
        $this->em->flush();$this->authenticate($this->token($user));$this->httpClient->setServerParameter('HTTP_X_COMPANY_ID',(string)$company->getId());return compact('company','a','b','unassigned','foreign','user','member','aAssignment','bAssignment','cars','clients','rentals');
    }
    private function body(): array{return json_decode($this->httpClient->getResponse()->getContent(),true);}
    public function testCompanyFleetScopeIncludesOnlyPermittedAgenciesBeforeSearchAndPagination(): void
    {
        $s=$this->scope();$this->httpClient->request('GET','/api/voiture?limit=1&bureauId='.$s['foreign']->getId());$this->assertResponseIsSuccessful();$this->assertSame(2,$this->body()['meta']['total']);$this->assertSame([$s['cars']['a']->getId()],array_column($this->data(),'id'));
        $this->httpClient->request('GET','/api/voiture?limit=1&page=2');$this->assertResponseIsSuccessful();$this->assertSame([$s['cars']['b']->getId()],array_column($this->data(),'id'));$this->assertSame($s['b']->getId(),$this->data()[0]['bureau']);
        foreach(['FOREIGN','UNASSIGNED'] as $name){$this->httpClient->request('GET','/api/voiture?search='.$name);$this->assertResponseIsSuccessful();$this->assertSame(0,$this->body()['meta']['total']);}
    }
    public function testAggregateRentalRowsUseTheirOwnAgencyFinancialAndIdentityPermissions(): void
    {
        $s=$this->scope();$this->httpClient->request('GET','/api/reservation');$this->assertResponseIsSuccessful();$rows=array_column($this->data(),null,'bureau');$this->assertCount(2,$rows);$this->assertSame('500.00',$rows[$s['a']->getId()]['total']);$this->assertSame('SECRET-A',$rows[$s['a']->getId()]['client']['nom']);$this->assertTrue($rows[$s['a']->getId()]['amountsVisible']);
        $b=$rows[$s['b']->getId()];$this->assertFalse($b['amountsVisible']);$this->assertFalse($b['customerDetailsVisible']);$this->assertNull($b['client']);$this->assertArrayNotHasKey('total',$b);$this->assertArrayNotHasKey('lieuLivraison',$b);
        $this->httpClient->request('GET','/api/reservation/'.$s['rentals']['b']->getId());$this->assertResponseIsSuccessful();$this->assertNull($this->body()['client']);$this->assertArrayNotHasKey('total',$this->body());
    }
    public function testAggregateSearchCannotInferIdentityFromPermissionInAnotherAgency(): void
    {
        $s=$this->scope();foreach(['SECRET-B','SECRET-FOREIGN','SECRET-UNASSIGNED'] as $name){$this->httpClient->request('GET','/api/reservation?search='.$name);$this->assertResponseIsSuccessful();$this->assertSame(0,$this->body()['meta']['total']);}
        $this->httpClient->request('GET','/api/reservation?search=SECRET-A');$this->assertResponseIsSuccessful();$this->assertSame([$s['rentals']['a']->getId()],array_column($this->data(),'id'));
        $this->httpClient->request('GET','/api/reservation?search=B-CAR');$this->assertResponseIsSuccessful();$this->assertSame([$s['rentals']['b']->getId()],array_column($this->data(),'id'));$this->assertNull($this->data()[0]['client']);
    }
    public function testRecordFiltersDoNotBorrowAnotherAgencyPermission(): void
    {
        $s=$this->scope();$this->httpClient->request('GET','/api/reservation?clientId='.$s['clients']['b']->getId());$this->assertResponseIsSuccessful();$this->assertSame([],$this->data());
        $this->httpClient->request('GET','/api/reservation?voitureId='.$s['cars']['b']->getId());$this->assertResponseIsSuccessful();$this->assertSame([$s['rentals']['b']->getId()],array_column($this->data(),'id'));
        $this->db()->update('agency_membership',['denied_permissions'=>'["customer.view"]'],['id'=>$s['aAssignment']->getId()]);$this->db()->update('agency_membership',['denied_permissions'=>'["vehicle.view"]'],['id'=>$s['bAssignment']->getId()]);
        $this->httpClient->request('GET','/api/reservation?clientId='.$s['clients']['b']->getId().'&voitureId='.$s['cars']['a']->getId());$this->assertResponseStatusCodeSame(403);
        $this->httpClient->request('GET','/api/reservation?search=B-CAR');$this->assertResponseIsSuccessful();$this->assertSame(0,$this->body()['meta']['total']);
    }
    public function testExplicitAgencyStillNarrowsBothAggregateReadRoutesAndDetails(): void
    {
        $s=$this->scope();$this->httpClient->setServerParameter('HTTP_X_AGENCY_ID',(string)$s['a']->getId());foreach(['voiture'=>$s['cars'],'reservation'=>$s['rentals']] as $type=>$records){$this->httpClient->request('GET','/api/'.$type);$this->assertResponseIsSuccessful();$this->assertSame([$records['a']->getId()],array_column($this->data(),'id'));$this->httpClient->request('GET','/api/'.$type.'/'.$records['b']->getId());$this->assertResponseStatusCodeSame(404);}
        $this->httpClient->setServerParameter('HTTP_X_AGENCY_ID',(string)$s['unassigned']->getId());$this->httpClient->request('GET','/api/voiture');$this->assertResponseStatusCodeSame(404);
    }
    public function testAggregateDetailsCannotExposeAnotherCompanyOrUnassignedAgency(): void
    {
        $s=$this->scope();foreach(['voiture'=>$s['cars'],'reservation'=>$s['rentals']] as $type=>$records){$this->httpClient->request('GET','/api/'.$type.'/'.$records['b']->getId());$this->assertResponseIsSuccessful();foreach(['unassigned','foreign'] as $key){$this->httpClient->request('GET','/api/'.$type.'/'.$records[$key]->getId());$this->assertResponseStatusCodeSame(404);}}
    }
    public static function inconsistentLinks(): iterable{yield ['client_id'];yield ['bureau_id'];}
    #[DataProvider('inconsistentLinks')]
    public function testEvenTwoPermittedAgenciesCannotValidateAnInconsistentRentalLink(string $column): void
    {
        $s=$this->scope();$this->db()->update('reservation',[$column=>$column==='client_id'?$s['clients']['a']->getId():$s['a']->getId()],['id'=>$s['rentals']['b']->getId()]);$this->httpClient->request('GET','/api/reservation');$this->assertResponseIsSuccessful();$this->assertSame([$s['rentals']['a']->getId()],array_column($this->data(),'id'));$this->assertSame(1,$this->body()['meta']['total']);$this->httpClient->request('GET','/api/reservation/'.$s['rentals']['b']->getId());$this->assertResponseStatusCodeSame(404);
    }
    public function testAvailabilityUsesEachAgencysOwnPreparationPolicyBeforePagination(): void
    {
        $s=$this->scope();$policy=new RentalPolicy($s['company']);$policy->setPlatformValues(['preparationMinutes'=>0]);$this->em->persist($policy);$bPolicy=new AgencyRentalPolicy($s['b']);$bPolicy->setValues(['preparationMinutes'=>120]);$this->em->persist($bPolicy);$this->em->flush();$query='?dateDebut=2030-01-04T11:00&dateFin=2030-01-05T11:00';
        $this->httpClient->request('GET','/api/voiture'.$query.'&availability=reservee&limit=1');$this->assertResponseIsSuccessful();$this->assertSame([$s['cars']['b']->getId()],array_column($this->data(),'id'));$this->assertSame(1,$this->body()['meta']['total']);$this->httpClient->request('GET','/api/voiture'.$query.'&availability=disponible');$this->assertResponseIsSuccessful();$this->assertSame([$s['cars']['a']->getId()],array_column($this->data(),'id'));
    }
    public function testAggregatePermissionsCannotBeRestoredByGlobalRoleOrForgedQueryScope(): void
    {
        $s=$this->scope();$s['member']->setDeniedPermissions(['vehicle.view','rental.view']);$this->em->flush();foreach(['voiture','reservation'] as $path){$this->httpClient->request('GET','/api/'.$path.'?companyId='.$s['foreign']->getCompany()->getId().'&bureauId='.$s['foreign']->getId());$this->assertResponseStatusCodeSame(403);}$this->httpClient->setServerParameter('HTTP_X_COMPANY_ID','');$this->httpClient->request('GET','/api/voiture');$this->assertResponseStatusCodeSame(400);
    }
    public function testOrdinaryFleetExcludesSoldAndArchivedBeforeCountsAndPagination(): void
    {
        $s=$this->scope();$this->db()->update('voiture',['voiture_status'=>'vendu'],['id'=>$s['cars']['a']->getId()]);$this->db()->update('voiture',['voiture_status'=>'archive'],['id'=>$s['cars']['b']->getId()]);
        $active=$this->makeVoiture($s['a'],'ACTIVE-REMAINING');$deleted=$this->makeVoiture($s['a'],'DELETED-REMAINING');$deleted->setDeletedAt(new \DateTimeImmutable());$this->em->flush();
        $this->httpClient->request('GET','/api/voiture?limit=1');$this->assertResponseIsSuccessful();
        $this->assertSame([$active->getId()],array_column($this->data(),'id'));$this->assertSame(1,$this->body()['meta']['total']);$this->assertSame(1,$this->body()['meta']['totalPages']);
        $this->httpClient->request('GET','/api/voiture?limit=1&page=2');$this->assertResponseIsSuccessful();$this->assertSame([],$this->data());$this->assertSame(1,$this->body()['meta']['total']);
    }
    public function testOrdinaryFiltersHideArchivesAndExplicitSoldFilterShowsOnlyPermittedSales(): void
    {
        $s=$this->scope();$this->db()->update('voiture',['voiture_status'=>'vendu'],['id'=>$s['cars']['a']->getId()]);$this->db()->update('voiture',['voiture_status'=>'archive'],['id'=>$s['cars']['b']->getId()]);$this->em->flush();
        foreach(['?voitureStatus=archive','?search=A-CAR','?dateDebut=2030-01-03T10:00&dateFin=2030-01-05T10:00&availability=reservee'] as $query){
            $this->httpClient->request('GET','/api/voiture'.$query);$this->assertResponseIsSuccessful();$this->assertSame(0,$this->body()['meta']['total']);$this->assertSame([],$this->data());
        }
        $this->db()->update('voiture',['voiture_status'=>'vendu'],['id'=>$s['cars']['foreign']->getId()]);
        $this->httpClient->request('GET','/api/voiture?voitureStatus=vendu&bureauId='.$s['foreign']->getId());$this->assertResponseIsSuccessful();$this->assertSame([$s['cars']['a']->getId()],array_column($this->data(),'id'));$this->assertSame(1,$this->body()['meta']['total']);
        $this->httpClient->setServerParameter('HTTP_X_AGENCY_ID',(string)$s['a']->getId());$this->httpClient->request('GET','/api/voiture?bureauId='.$s['foreign']->getId());$this->assertResponseIsSuccessful();$this->assertSame([],$this->data());
    }
    public function testSoldFilterNeverLabelsRetiredCarAsAvailableOrBookableForPeriod(): void
    {
        $s=$this->scope();$this->db()->update('voiture',['voiture_status'=>'vendu'],['id'=>$s['cars']['a']->getId()]);$query='?voitureStatus=vendu&dateDebut=2031-01-03T10:00&dateFin=2031-01-05T10:00';
        $this->httpClient->request('GET','/api/voiture'.$query);$this->assertResponseIsSuccessful();$this->assertSame([$s['cars']['a']->getId()],array_column($this->data(),'id'));$this->assertNull($this->data()[0]['availabilityForPeriod']);
        foreach(['disponible','reservee'] as $availability){$this->httpClient->request('GET','/api/voiture'.$query.'&availability='.$availability);$this->assertResponseIsSuccessful();$this->assertSame([],$this->data());}
    }
    public function testOrdinaryFleetExclusionPreservesScopedDetailsAndRentalHistoryWithoutMutation(): void
    {
        $s=$this->scope();$this->db()->update('voiture',['voiture_status'=>'vendu'],['id'=>$s['cars']['a']->getId()]);$this->db()->update('voiture',['voiture_status'=>'archive'],['id'=>$s['cars']['b']->getId()]);$this->em->flush();
        $before=$this->db()->fetchAllAssociative('SELECT id,voiture_status FROM voiture ORDER BY id');$rentals=$this->db()->fetchAllAssociative('SELECT id,reservation_status,total,montant_paye FROM reservation ORDER BY id');
        $this->httpClient->request('GET','/api/voiture');$this->assertResponseIsSuccessful();$this->assertSame([],$this->data());
        foreach(['a'=>'vendu','b'=>'archive'] as $key=>$status){$this->httpClient->request('GET','/api/voiture/'.$s['cars'][$key]->getId());$this->assertResponseIsSuccessful();$this->assertSame($status,$this->body()['voitureStatus']);}
        $this->httpClient->request('GET','/api/reservation');$this->assertResponseIsSuccessful();$this->assertCount(2,$this->data());
        $this->assertSame($before,$this->db()->fetchAllAssociative('SELECT id,voiture_status FROM voiture ORDER BY id'));$this->assertSame($rentals,$this->db()->fetchAllAssociative('SELECT id,reservation_status,total,montant_paye FROM reservation ORDER BY id'));
        foreach(['activity_log','financial_account_entry'] as $table)$this->assertSame(0,(int)$this->db()->fetchOne('SELECT COUNT(*) FROM '.$table));
    }
    public function testAggregateReadsDoNotMutateLifecyclePoliciesOrFinancialRecords(): void
    {
        $s=$this->scope();$before=$this->db()->fetchAllAssociative('SELECT id,voiture_status FROM voiture ORDER BY id');$rentals=$this->db()->fetchAllAssociative('SELECT id,reservation_status,total FROM reservation ORDER BY id');$this->httpClient->request('GET','/api/voiture?dateDebut=2030-01-03&dateFin=2030-01-05');$this->assertResponseIsSuccessful();$this->httpClient->request('GET','/api/reservation?dateDebut=2030-01-03&dateFin=2030-01-05');$this->assertResponseIsSuccessful();$this->assertSame($before,$this->db()->fetchAllAssociative('SELECT id,voiture_status FROM voiture ORDER BY id'));$this->assertSame($rentals,$this->db()->fetchAllAssociative('SELECT id,reservation_status,total FROM reservation ORDER BY id'));foreach(['activity_log','financial_account_entry','rental_policy','agency_rental_policy'] as $table)$this->assertSame(0,(int)$this->db()->fetchOne('SELECT COUNT(*) FROM '.$table));
    }
}
