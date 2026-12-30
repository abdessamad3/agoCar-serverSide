<?php
declare(strict_types=1);
namespace App\Tests\Api;
use App\Tests\Support\WorkspaceFixtures;
use PHPUnit\Framework\Attributes\DataProvider;

final class WorkspaceVehicleFinancingScheduleTest extends ApiTestCase
{
    use WorkspaceFixtures;
    private function scope(string $role='accountant',bool $owner=false): array
    {
        $company=$this->company('Financing');$agency=$this->agency($company,'Local');$other=$this->agency($company,'Other');$foreign=$this->agency($this->company('Foreign'),'Foreign');
        $user=$this->makeUser('financing@test.local',['ROLE_USER'],$foreign);$member=$this->member($company,$user,$owner);$assignment=$this->assign($member,$agency,[$role]);
        $vehicle=$this->makeVoiture($agency,'BANK-LOCAL');$otherVehicle=$this->makeVoiture($other,'BANK-OTHER');$foreignVehicle=$this->makeVoiture($foreign,'BANK-FOREIGN');$this->em->flush();
        $this->authenticate($this->token($user));$this->httpClient->setServerParameter('HTTP_X_COMPANY_ID',(string)$company->getId());$this->httpClient->setServerParameter('HTTP_X_AGENCY_ID',(string)$agency->getId());return compact('company','agency','other','foreign','user','member','assignment','vehicle','otherVehicle','foreignVehicle');
    }
    private function body(): array{return json_decode($this->httpClient->getResponse()->getContent(),true);}
    private function preview(array $s,array $extra=[]): void
    {
        $d=array_replace(['vehicleId'=>$s['vehicle']->getId(),'installmentCount'=>12,'regularAmount'=>'2500.00','lastAmount'=>'2300.00','firstDueDate'=>'2027-01-31'],$extra);
        $this->httpClient->request('POST','/api/workspaces/vehicle-financing/schedule-preview',server:['CONTENT_TYPE'=>'application/json'],content:json_encode((object)$d));
    }
    public function testBankSchedulePreviewUsesApprovedTwelveInstallmentExampleWithoutPayments(): void
    {
        $s=$this->scope();$tables=['paiement','financial_account_entry','vehicle_credit','vehicle_credit_installment','vehicle_credit_payment','activity_log'];$before=[];foreach($tables as $table)$before[$table]=$this->db()->fetchOne('SELECT COUNT(*) FROM '.$table);
        $this->preview($s);$this->assertResponseIsSuccessful();$r=$this->body();$this->assertSame('29800.00',$r['totalScheduledAmount']);$this->assertCount(12,$r['installments']);
        $this->assertSame('2500.00',$r['installments'][10]['amount']);$this->assertSame('2300.00',$r['installments'][11]['amount']);$this->assertSame('2027-02-28',$r['installments'][1]['dueDate']);$this->assertSame('2027-03-31',$r['installments'][2]['dueDate']);$this->assertSame('2027-12-31',$r['installments'][11]['dueDate']);
        $this->assertTrue($r['advisoryOnly']);$this->assertFalse($r['scheduleRecorded']);$this->assertFalse($r['paymentRecorded']);$this->assertSame('0.00',$r['newCashMovement']);$this->assertStringContainsString('no-store',$this->httpClient->getResponse()->headers->get('Cache-Control'));
        foreach($tables as $table)$this->assertSame($before[$table],$this->db()->fetchOne('SELECT COUNT(*) FROM '.$table));
    }
    public function testManualBankRowsKeepTheirActualOrderDatesAndAmounts(): void
    {
        $s=$this->scope();$rows=[['dueDate'=>'2027-03-15','amount'=>'2000.00'],['dueDate'=>'2027-01-31','amount'=>'2500.00'],['dueDate'=>'2027-01-31','amount'=>'2300.00']];
        $this->httpClient->request('POST','/api/workspaces/vehicle-financing/schedule-preview',server:['CONTENT_TYPE'=>'application/json'],content:json_encode(['vehicleId'=>$s['vehicle']->getId(),'rows'=>$rows]));$this->assertResponseIsSuccessful();$r=$this->body();
        $this->assertSame('manual',$r['inputMode']);$this->assertSame('6800.00',$r['totalScheduledAmount']);$this->assertSame(array_column($rows,'dueDate'),array_column($r['installments'],'dueDate'));$this->assertSame(array_column($rows,'amount'),array_column($r['installments'],'amount'));$this->assertSame([1,2,3],array_column($r['installments'],'sequence'));
    }
    #[DataProvider('bankScheduleRoles')]
    public function testScheduleEntryDefaultsAreOwnerAndAccountantWithExplicitDelegation(string $role,bool $owner,bool $allowed): void
    {
        $s=$this->scope($role,$owner);$this->preview($s);$this->assertResponseStatusCodeSame($allowed?200:403);
        if(!$allowed){$this->db()->update('agency_membership',['allowed_permissions'=>json_encode(['financing.schedule_manage'])],['id'=>$s['assignment']->getId()]);$this->preview($s);$this->assertResponseIsSuccessful();}
        $this->db()->update('agency_membership',['denied_permissions'=>json_encode(['financing.schedule_manage'])],['id'=>$s['assignment']->getId()]);$this->preview($s);$this->assertResponseStatusCodeSame(403);
    }
    public static function bankScheduleRoles(): iterable{yield ['employee',true,true];yield ['accountant',false,true];yield ['manager',false,false];yield ['employee',false,false];}
    public function testBankSchedulePreviewKeepsCompanyAgencyAndVehicleVisibilityBoundaries(): void
    {
        $s=$this->scope();foreach([$s['otherVehicle'],$s['foreignVehicle']] as $vehicle){$this->preview($s,['vehicleId'=>$vehicle->getId()]);$this->assertResponseStatusCodeSame(404);}
        $this->db()->update('agency_membership',['denied_permissions'=>json_encode(['vehicle.view'])],['id'=>$s['assignment']->getId()]);$this->preview($s);$this->assertResponseStatusCodeSame(403);
        $this->db()->update('agency_membership',['denied_permissions'=>'[]'],['id'=>$s['assignment']->getId()]);$this->db()->update('company_membership',['active'=>0],['id'=>$s['member']->getId()]);$this->preview($s);$this->assertResponseStatusCodeSame(404);
    }
    public function testArchivedVehicleFinancingCanStillBeReviewedWithoutReactivatingVehicle(): void
    {
        $s=$this->scope();$this->db()->executeStatement('UPDATE voiture SET deleted_at=UTC_TIMESTAMP() WHERE id=?',[$s['vehicle']->getId()]);$this->preview($s);$this->assertResponseIsSuccessful();$this->assertTrue($this->body()['archived']);$this->assertNotNull($this->db()->fetchOne('SELECT deleted_at FROM voiture WHERE id=?',[$s['vehicle']->getId()]));
    }
    #[DataProvider('badBankSchedules')]
    public function testInvalidBankInputsCannotInventOrSaveFinancialData(array $change): void
    {
        $s=$this->scope();$this->preview($s,$change);$this->assertResponseStatusCodeSame(422);$this->assertSame(0,(int)$this->db()->fetchOne('SELECT COUNT(*) FROM vehicle_credit_payment'));
    }
    public static function badBankSchedules(): iterable
    {
        yield [['installmentCount'=>0]];yield [['installmentCount'=>601]];yield [['regularAmount'=>'-1.00']];yield [['regularAmount'=>'99999999.99','lastAmount'=>'1.00','installmentCount'=>2]];
        yield [['firstDueDate'=>'2027-02-30']];yield [['frequency'=>['unit'=>'months','interval'=>0]]];yield [['companyId'=>999]];yield [['rows'=>[['dueDate'=>'2027-01-01','amount'=>'1.00']]]];
    }
    private function financingPayload(array $s): array
    {
        $this->preview($s);$this->assertResponseIsSuccessful();
        return ['vehicleId'=>$s['vehicle']->getId(),'bankName'=>'Bank supplied by company','contractReference'=>'BANK-001','scheduleInput'=>['installmentCount'=>12,'regularAmount'=>'2500.00','lastAmount'=>'2300.00','firstDueDate'=>'2027-01-31'],
            'reviewedSchedule'=>$this->body(),'requestKey'=>'vehicle-financing-create-001','reason'=>'Initial table entered from the bank schedule'];
    }
    private function saveFinancing(array $d): void
    {
        $this->httpClient->request('POST','/api/workspaces/vehicle-financing',server:['CONTENT_TYPE'=>'application/json'],content:json_encode((object)$d));
    }
    public function testReviewedBankFinancingIsRecordedOnceWithoutPaymentOrLegacyLoanMutation(): void
    {
        $s=$this->scope();$d=$this->financingPayload($s);$tables=['paiement','financial_account_entry','vehicle_credit','vehicle_credit_installment','vehicle_credit_payment'];$before=[];foreach($tables as $table)$before[$table]=$this->db()->fetchOne('SELECT COUNT(*) FROM '.$table);
        $this->saveFinancing($d);$this->assertResponseIsSuccessful();$first=$this->body();$this->assertTrue($first['financingRecorded']);$this->assertFalse($first['paymentRecorded']);$this->assertSame('0.00',$first['newCashMovement']);$this->assertSame('29800.00',$first['schedule']['totalScheduledAmount']);$this->assertSame(1,$first['schedule']['version']);
        $this->saveFinancing($d);$this->assertResponseIsSuccessful();$this->assertSame($first,$this->body());$this->assertSame(1,(int)$this->db()->fetchOne('SELECT COUNT(*) FROM vehicle_bank_financing'));$this->assertSame(1,(int)$this->db()->fetchOne('SELECT COUNT(*) FROM vehicle_bank_schedule_version'));$this->assertSame(1,(int)$this->db()->fetchOne("SELECT COUNT(*) FROM activity_log WHERE entity_type='VehicleBankFinancing'"));
        foreach($tables as $table)$this->assertSame($before[$table],$this->db()->fetchOne('SELECT COUNT(*) FROM '.$table));
        $this->httpClient->request('GET','/api/workspaces/vehicle-financing/'.$first['id']);$this->assertResponseIsSuccessful();$this->assertSame($first['schedule'],$this->body()['schedule']);
    }
    public function testBankFinancingSaveRejectsChangedReviewKeyAndCurrentAuthority(): void
    {
        $s=$this->scope();$d=$this->financingPayload($s);$bad=$d;$bad['reviewedSchedule']['totalScheduledAmount']='1.00';$this->saveFinancing($bad);$this->assertResponseStatusCodeSame(409);
        $this->db()->update('agency_membership',['roles'=>json_encode(['manager'])],['id'=>$s['assignment']->getId()]);$this->saveFinancing($d);$this->assertResponseStatusCodeSame(403);
        $this->db()->update('agency_membership',['allowed_permissions'=>json_encode(['financing.schedule_manage'])],['id'=>$s['assignment']->getId()]);$this->saveFinancing($d);$this->assertResponseIsSuccessful();$id=$this->body()['id'];
        $bad=$d;$bad['bankName']='Different bank';$this->saveFinancing($bad);$this->assertResponseStatusCodeSame(409);
        $this->db()->update('agency_membership',['allowed_permissions'=>'[]'],['id'=>$s['assignment']->getId()]);$this->httpClient->request('GET','/api/workspaces/vehicle-financing/'.$id);$this->assertResponseIsSuccessful();$this->saveFinancing($d);$this->assertResponseStatusCodeSame(403);
    }
    public function testBankFinancingUsesOriginalAgencyAndOriginalVehicleReferenceAfterTransfer(): void
    {
        $s=$this->scope('accountant',true);$d=$this->financingPayload($s);$this->saveFinancing($d);$this->assertResponseIsSuccessful();$id=$this->body()['id'];
        $this->db()->executeStatement('UPDATE voiture SET deleted_at=UTC_TIMESTAMP(),bureau_id=?,immatriculation=? WHERE id=?',[$s['other']->getId(),'CHANGED-REFERENCE',$s['vehicle']->getId()]);
        $this->httpClient->request('GET','/api/workspaces/vehicle-financing/'.$id);$this->assertResponseIsSuccessful();$this->assertSame('BANK-LOCAL',$this->body()['schedule']['vehicleRegistration']);$this->assertSame($s['agency']->getId(),$this->body()['agencyId']);
        $this->saveFinancing($d);$this->assertResponseIsSuccessful();$this->assertSame($id,$this->body()['id']);
        $this->httpClient->setServerParameter('HTTP_X_AGENCY_ID',(string)$s['other']->getId());$this->httpClient->request('GET','/api/workspaces/vehicle-financing/'.$id);$this->assertResponseStatusCodeSame(404);
    }
    public function testBankFinancingMustReviewVehicleReferenceAgainIfItChangesBeforeFirstSave(): void
    {
        $s=$this->scope();$d=$this->financingPayload($s);$this->db()->update('voiture',['immatriculation'=>'CHANGED-BEFORE-SAVE'],['id'=>$s['vehicle']->getId()]);$this->saveFinancing($d);$this->assertResponseStatusCodeSame(409);$this->assertSame(0,(int)$this->db()->fetchOne('SELECT COUNT(*) FROM vehicle_bank_financing'));
    }
    public function testBankFinancingAuditFailureRollsBackContractAndInitialSchedule(): void
    {
        $s=$this->scope();$d=$this->financingPayload($s);$before=$this->db()->fetchOne('SELECT COUNT(*) FROM activity_log');$em=self::getContainer()->get('doctrine')->getManager();$user=$em->find(\App\Entity\Utilisateur::class,$s['user']->getId());
        $em->getEventManager()->addEventListener(['onFlush'],new class{public function onFlush(\Doctrine\ORM\Event\OnFlushEventArgs $e):void{foreach($e->getObjectManager()->getUnitOfWork()->getScheduledEntityInsertions() as $x)if($x instanceof \App\Entity\ActivityLog&&$x->getEntityType()==='VehicleBankFinancing')throw new \RuntimeException('Bank financing audit unavailable');}});
        $request=\Symfony\Component\HttpFoundation\Request::create('/financing','POST',server:['HTTP_X_COMPANY_ID'=>$s['company']->getId(),'HTTP_X_AGENCY_ID'=>$s['agency']->getId()],content:json_encode($d));
        try{self::getContainer()->get(\App\Service\WorkspaceVehicleBankFinancing::class)->record($user,$request);$this->fail('Audit failure ignored');}catch(\RuntimeException $e){$this->assertSame('Bank financing audit unavailable',$e->getMessage());}
        $this->assertSame(0,(int)$this->db()->fetchOne('SELECT COUNT(*) FROM vehicle_bank_financing'));$this->assertSame(0,(int)$this->db()->fetchOne('SELECT COUNT(*) FROM vehicle_bank_schedule_version'));$this->assertSame($before,$this->db()->fetchOne('SELECT COUNT(*) FROM activity_log'));
    }
    #[DataProvider('badStoredBankSchedules')]
    public function testBankFinancingReadRejectsCorruptStoredScopeDatesAndTotals(string $kind): void
    {
        $s=$this->scope();$d=$this->financingPayload($s);$this->saveFinancing($d);$this->assertResponseIsSuccessful();$id=$this->body()['id'];$version=$this->body()['schedule']['id'];
        if($kind==='scope')$this->db()->update('vehicle_bank_schedule_version',['company_id'=>$s['foreign']->getCompany()->getId()],['id'=>$version]);
        else{$p=$this->db()->fetchOne('SELECT snapshot FROM vehicle_bank_schedule_version WHERE id=?',[$version]);$p=json_decode($p,true);if($kind==='total')$p['totalScheduledAmount']='1.00';else $p['installments'][0]['dueDate']='2027-02-30';$this->db()->update('vehicle_bank_schedule_version',['snapshot'=>json_encode($p)],['id'=>$version]);}
        $this->httpClient->request('GET','/api/workspaces/vehicle-financing/'.$id);$this->assertResponseStatusCodeSame(409);
    }
    public static function badStoredBankSchedules(): iterable{foreach(['scope','total','date'] as $kind)yield [$kind];}
    public function testBankFinancingMigrationPreservesEnteredContractsAndHistory(): void
    {
        $s=$this->scope();$d=$this->financingPayload($s);$this->saveFinancing($d);$this->assertResponseIsSuccessful();require_once dirname(__DIR__,2).'/src/Migrations/Version20261230124430.php';$m=new \DoctrineMigrations\Version20261230124430($this->db(),new \Psr\Log\NullLogger());$this->expectException(\Doctrine\Migrations\Exception\AbortMigration::class);$m->down(new \Doctrine\DBAL\Schema\Schema());
    }

    public function testEditedManualBankTableIsSavedExactlyAsReviewed(): void
    {
        $s=$this->scope();$d=$this->financingPayload($s);$rows=[['dueDate'=>'2027-03-15','amount'=>'1999.99'],['dueDate'=>'2027-01-31','amount'=>'1200.01']];
        $this->httpClient->request('POST','/api/workspaces/vehicle-financing/schedule-preview',server:['CONTENT_TYPE'=>'application/json'],content:json_encode(['vehicleId'=>$s['vehicle']->getId(),'rows'=>$rows]));$this->assertResponseIsSuccessful();$d['scheduleInput']=['rows'=>$rows];$d['reviewedSchedule']=$this->body();
        $this->saveFinancing($d);$this->assertResponseIsSuccessful();$saved=$this->body();$this->assertSame('manual',$saved['schedule']['inputMode']);$this->assertSame('3200.00',$saved['schedule']['totalScheduledAmount']);$this->assertSame(array_column($rows,'dueDate'),array_column($saved['schedule']['installments'],'dueDate'));$this->assertSame(array_column($rows,'amount'),array_column($saved['schedule']['installments'],'amount'));
    }
    public function testArchivedVehicleCanRecordItsOutstandingBankTableWithoutReactivation(): void
    {
        $s=$this->scope();$this->db()->executeStatement('UPDATE voiture SET deleted_at=UTC_TIMESTAMP() WHERE id=?',[$s['vehicle']->getId()]);$d=$this->financingPayload($s);$this->assertTrue($d['reviewedSchedule']['archived']);$this->saveFinancing($d);$this->assertResponseIsSuccessful();$this->assertNotNull($this->db()->fetchOne('SELECT deleted_at FROM voiture WHERE id=?',[$s['vehicle']->getId()]));
    }
    public function testBankFinancingRetrySurvivesStoredObjectFieldReordering(): void
    {
        $s=$this->scope();$d=$this->financingPayload($s);$this->saveFinancing($d);$this->assertResponseIsSuccessful();$id=$this->body()['id'];$versionId=$this->body()['schedule']['id'];
        $p=json_decode($this->db()->fetchOne('SELECT snapshot FROM vehicle_bank_schedule_version WHERE id=?',[$versionId]),true);$this->db()->update('vehicle_bank_schedule_version',['snapshot'=>json_encode(array_reverse($p,true))],['id'=>$versionId]);self::getContainer()->get('doctrine')->getManager()->clear();
        $this->saveFinancing($d);$this->assertResponseIsSuccessful();$this->assertSame($id,$this->body()['id']);$this->assertSame('29800.00',$this->body()['schedule']['totalScheduledAmount']);$this->assertSame(1,(int)$this->db()->fetchOne('SELECT COUNT(*) FROM vehicle_bank_financing'));$this->assertSame(1,(int)$this->db()->fetchOne('SELECT COUNT(*) FROM vehicle_bank_schedule_version'));
    }

}
