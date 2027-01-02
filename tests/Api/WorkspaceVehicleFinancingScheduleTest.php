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


    private function createBankFinancing(array $s): array
    {
        $d=$this->financingPayload($s);$this->saveFinancing($d);$this->assertResponseIsSuccessful();return $this->body();
    }
    private function updatedBankPayload(int $id,int $version=1,string $key='bank-update-request-001',string $amount='1500.00'): array
    {
        $input=['rows'=>[['dueDate'=>'2027-04-15','amount'=>$amount],['dueDate'=>'2027-05-15','amount'=>'1700.00']]];
        $d=['expectedVersion'=>$version,'scheduleInput'=>$input];$this->bankUpdateRequest($id,'/schedule-preview',$d);$this->assertResponseIsSuccessful();
        return $d+['reviewedSchedule'=>$this->body(),'requestKey'=>$key,'reason'=>'Bank supplied revised remaining obligations'];
    }
    private function bankUpdateRequest(int $id,string $suffix,array $data): void
    {
        $this->httpClient->request('POST','/api/workspaces/vehicle-financing/'.$id.$suffix,server:['CONTENT_TYPE'=>'application/json'],content:json_encode((object)$data));
    }
    public function testBankScheduleUpdatePreservesHistoryAndNeverRecordsCash(): void
    {
        $s=$this->scope();$f=$this->createBankFinancing($s);$id=$f['id'];$before=[];foreach(['financial_account_entry','paiement','vehicle_credit_payment'] as $t)$before[$t]=$this->db()->fetchOne('SELECT COUNT(*) FROM '.$t);
        $d=$this->updatedBankPayload($id);$this->bankUpdateRequest($id,'/schedule',$d);$this->assertResponseIsSuccessful();$second=$this->body();$this->assertSame(2,$second['schedule']['version']);$this->assertSame('3200.00',$second['schedule']['totalScheduledAmount']);$this->assertFalse($second['paymentRecorded']);$this->assertSame('0.00',$second['newCashMovement']);
        $this->bankUpdateRequest($id,'/schedule',$d);$this->assertResponseIsSuccessful();$this->assertSame($second,$this->body());
        $this->httpClient->request('GET','/api/workspaces/vehicle-financing/'.$id);$this->assertResponseIsSuccessful();$this->assertSame($second['schedule'],$this->body()['schedule']);
        $this->httpClient->request('GET','/api/workspaces/vehicle-financing/'.$id.'/schedule-history/1');$this->assertResponseIsSuccessful();$this->assertSame($f['schedule'],$this->body()['schedule']);
        $this->httpClient->request('GET','/api/workspaces/vehicle-financing/'.$id.'/schedule-history?limit=1');$this->assertResponseIsSuccessful();$this->assertSame(2,$this->body()['total']);$this->assertSame(2,$this->body()['items'][0]['version']);$this->assertArrayNotHasKey('installments',$this->body()['items'][0]);
        $this->httpClient->request('GET','/api/workspaces/vehicle-financing/'.$id.'/schedule-history?page=2&limit=1');$this->assertResponseIsSuccessful();$this->assertSame(1,$this->body()['items'][0]['version']);
        $this->assertSame(2,(int)$this->db()->fetchOne('SELECT COUNT(*) FROM vehicle_bank_schedule_version'));$this->assertSame(1,(int)$this->db()->fetchOne("SELECT COUNT(*) FROM activity_log WHERE entity_type='VehicleBankScheduleVersion'"));foreach($before as $t=>$n)$this->assertSame($n,$this->db()->fetchOne('SELECT COUNT(*) FROM '.$t));
    }
    public function testBankScheduleStaleReviewCannotOverwriteNewerVersionButOldRetryStillWorks(): void
    {
        $s=$this->scope();$id=$this->createBankFinancing($s)['id'];$d=$this->updatedBankPayload($id);$stale=$d;$stale['requestKey']='another-stale-request';
        $this->bankUpdateRequest($id,'/schedule',$d);$this->assertResponseIsSuccessful();$v2=$this->body();$this->bankUpdateRequest($id,'/schedule',$stale);$this->assertResponseStatusCodeSame(409);
        $next=$this->updatedBankPayload($id,2,'third-bank-update-001','1400.00');$this->bankUpdateRequest($id,'/schedule',$next);$this->assertResponseIsSuccessful();$this->assertSame(3,$this->body()['schedule']['version']);
        $this->bankUpdateRequest($id,'/schedule',$d);$this->assertResponseIsSuccessful();$this->assertSame($v2,$this->body());$bad=$d;$bad['reason']='Different reason';$this->bankUpdateRequest($id,'/schedule',$bad);$this->assertResponseStatusCodeSame(409);
        $bad=$d;$bad['scheduleInput']['rows'][0]['amount']='1.00';$this->bankUpdateRequest($id,'/schedule',$bad);$this->assertResponseStatusCodeSame(409);$this->assertSame(3,(int)$this->db()->fetchOne('SELECT COUNT(*) FROM vehicle_bank_schedule_version'));
        $this->bankUpdateRequest($id,'/schedule-preview',['expectedVersion'=>1,'scheduleInput'=>$d['scheduleInput']]);$this->assertResponseStatusCodeSame(409);
    }
    public function testBankScheduleUpdateUsesOriginalScopeAfterVehicleTransferAndArchive(): void
    {
        $s=$this->scope('accountant',true);$id=$this->createBankFinancing($s)['id'];$this->db()->executeStatement('UPDATE voiture SET bureau_id=?,immatriculation=?,deleted_at=UTC_TIMESTAMP() WHERE id=?',[$s['other']->getId(),'NEW-AGENCY-PRIVATE',$s['vehicle']->getId()]);
        $d=$this->updatedBankPayload($id);$this->assertSame('BANK-LOCAL',$d['reviewedSchedule']['vehicleRegistration']);$this->bankUpdateRequest($id,'/schedule',$d);$this->assertResponseIsSuccessful();$this->assertSame('BANK-LOCAL',$this->body()['schedule']['vehicleRegistration']);$this->assertSame($s['agency']->getId(),$this->body()['agencyId']);
        $this->httpClient->setServerParameter('HTTP_X_AGENCY_ID',(string)$s['other']->getId());foreach(['/schedule-history','/schedule-history/1'] as $url){$this->httpClient->request('GET','/api/workspaces/vehicle-financing/'.$id.$url);$this->assertResponseStatusCodeSame(404);}
        $this->bankUpdateRequest($id,'/schedule',$d);$this->assertResponseStatusCodeSame(404);$this->bankUpdateRequest($id,'/schedule-preview',['expectedVersion'=>2,'scheduleInput'=>$d['scheduleInput']]);$this->assertResponseStatusCodeSame(404);
    }
    public function testBankScheduleUpdateFreshPermissionsAndExplicitDenialApplyToRetries(): void
    {
        $s=$this->scope('manager');$this->db()->update('agency_membership',['allowed_permissions'=>json_encode(['financing.schedule_manage'])],['id'=>$s['assignment']->getId()]);$this->em->clear();$id=$this->createBankFinancing($s)['id'];$d=$this->updatedBankPayload($id);
        $this->db()->update('agency_membership',['denied_permissions'=>json_encode(['financing.schedule_manage'])],['id'=>$s['assignment']->getId()]);$this->bankUpdateRequest($id,'/schedule',$d);$this->assertResponseStatusCodeSame(403);$this->assertSame(1,(int)$this->db()->fetchOne('SELECT COUNT(*) FROM vehicle_bank_schedule_version'));
        $this->db()->update('agency_membership',['denied_permissions'=>'[]'],['id'=>$s['assignment']->getId()]);$this->bankUpdateRequest($id,'/schedule',$d);$this->assertResponseIsSuccessful();
        $this->db()->update('agency_membership',['allowed_permissions'=>'[]'],['id'=>$s['assignment']->getId()]);$this->bankUpdateRequest($id,'/schedule',$d);$this->assertResponseStatusCodeSame(403);$this->httpClient->request('GET','/api/workspaces/vehicle-financing/'.$id.'/schedule-history');$this->assertResponseIsSuccessful();
        $this->db()->update('agency_membership',['denied_permissions'=>json_encode(['vehicle.view'])],['id'=>$s['assignment']->getId()]);$this->httpClient->request('GET','/api/workspaces/vehicle-financing/'.$id.'/schedule-history/1');$this->assertResponseStatusCodeSame(403);
    }
    public function testBankScheduleUpdateAuditFailureRollsBackVersionAndRetryKey(): void
    {
        $s=$this->scope();$id=$this->createBankFinancing($s)['id'];$d=$this->updatedBankPayload($id);$em=self::getContainer()->get('doctrine')->getManager();$user=$em->find(\App\Entity\Utilisateur::class,$s['user']->getId());
        $em->getEventManager()->addEventListener(['onFlush'],new class{public function onFlush(\Doctrine\ORM\Event\OnFlushEventArgs $e):void{foreach($e->getObjectManager()->getUnitOfWork()->getScheduledEntityInsertions() as $x)if($x instanceof \App\Entity\ActivityLog&&$x->getEntityType()==='VehicleBankScheduleVersion')throw new \RuntimeException('Schedule audit unavailable');}});
        $request=\Symfony\Component\HttpFoundation\Request::create('/update','POST',server:['HTTP_X_COMPANY_ID'=>$s['company']->getId(),'HTTP_X_AGENCY_ID'=>$s['agency']->getId()],content:json_encode($d));
        try{self::getContainer()->get(\App\Service\WorkspaceVehicleBankFinancing::class)->updateSchedule($user,$request,$id);$this->fail('Audit failure ignored');}catch(\RuntimeException $e){$this->assertSame('Schedule audit unavailable',$e->getMessage());}
        $this->assertSame(1,(int)$this->db()->fetchOne('SELECT COUNT(*) FROM vehicle_bank_schedule_version'));$this->assertSame(0,(int)$this->db()->fetchOne("SELECT COUNT(*) FROM activity_log WHERE entity_type='VehicleBankScheduleVersion'"));
    }
    public function testBankHistoryRejectsCorruptVersionMissingDetailAndUnboundedPagination(): void
    {
        $s=$this->scope();$id=$this->createBankFinancing($s)['id'];$d=$this->updatedBankPayload($id);$this->bankUpdateRequest($id,'/schedule',$d);$this->assertResponseIsSuccessful();$v=$this->body()['schedule']['id'];
        foreach(['limit=51','page=0','page[]=1','unknown=1'] as $query){$this->httpClient->request('GET','/api/workspaces/vehicle-financing/'.$id.'/schedule-history?'.$query);$this->assertResponseStatusCodeSame(422);}
        $this->httpClient->request('GET','/api/workspaces/vehicle-financing/'.$id.'/schedule-history/99');$this->assertResponseStatusCodeSame(404);
        $p=json_decode($this->db()->fetchOne('SELECT snapshot FROM vehicle_bank_schedule_version WHERE id=?',[$v]),true);$p['sourceScheduleVersion']=7;$this->db()->update('vehicle_bank_schedule_version',['snapshot'=>json_encode($p)],['id'=>$v]);
        foreach(['','/schedule-history','/schedule-history/2'] as $tail){$this->httpClient->request('GET','/api/workspaces/vehicle-financing/'.$id.$tail);$this->assertResponseStatusCodeSame(409);}
        $this->bankUpdateRequest($id,'/schedule',$d);$this->assertResponseStatusCodeSame(409);
    }
    public function testBankScheduleUpdateCannotTurnZeroIntoImplicitClosureOrBypassReview(): void
    {
        $s=$this->scope();$id=$this->createBankFinancing($s)['id'];$d=$this->updatedBankPayload($id);$bad=$d;$bad['reviewedSchedule']['financingId']=$id+1;$this->bankUpdateRequest($id,'/schedule',$bad);$this->assertResponseStatusCodeSame(409);
        $this->bankUpdateRequest($id,'/schedule-preview',['expectedVersion'=>1,'scheduleInput'=>['rows'=>[['dueDate'=>'2027-01-01','amount'=>'0.00']]]]);$this->assertResponseStatusCodeSame(422);
        $bad=$d;unset($bad['reason']);$this->bankUpdateRequest($id,'/schedule',$bad);$this->assertResponseStatusCodeSame(422);$this->assertSame(1,(int)$this->db()->fetchOne('SELECT COUNT(*) FROM vehicle_bank_schedule_version'));
    }

    public function testBankScheduleUpdateRetryIgnoresJsonMapOrderingAndKeepsInitialCreateRetry(): void
    {
        $s=$this->scope();$initial=$this->financingPayload($s);$this->saveFinancing($initial);$this->assertResponseIsSuccessful();$original=$this->body();$id=$original['id'];$d=$this->updatedBankPayload($id);$this->bankUpdateRequest($id,'/schedule',$d);$this->assertResponseIsSuccessful();$accepted=$this->body();$vid=$accepted['schedule']['id'];
        $p=json_decode($this->db()->fetchOne('SELECT snapshot FROM vehicle_bank_schedule_version WHERE id=?',[$vid]),true);$this->db()->update('vehicle_bank_schedule_version',['snapshot'=>json_encode(array_reverse($p,true))],['id'=>$vid]);
        $d['reviewedSchedule']=array_reverse($d['reviewedSchedule'],true);$this->bankUpdateRequest($id,'/schedule',$d);$this->assertResponseIsSuccessful();$this->assertSame($accepted['schedule']['id'],$this->body()['schedule']['id']);
        $this->saveFinancing($initial);$this->assertResponseIsSuccessful();$this->assertSame($original,$this->body());$this->assertSame(2,(int)$this->db()->fetchOne('SELECT COUNT(*) FROM vehicle_bank_schedule_version'));
    }
    public function testBankUpdateMigrationCannotDiscardAcceptedRetryKeys(): void
    {
        $s=$this->scope();$id=$this->createBankFinancing($s)['id'];$d=$this->updatedBankPayload($id);$this->bankUpdateRequest($id,'/schedule',$d);$this->assertResponseIsSuccessful();
        require_once dirname(__DIR__,2).'/src/Migrations/Version20261230133222.php';$m=new \DoctrineMigrations\Version20261230133222($this->db(),new \Psr\Log\NullLogger());$this->expectException(\Doctrine\Migrations\Exception\AbortMigration::class);$m->down(new \Doctrine\DBAL\Schema\Schema());
    }

    public function testFinancingListShowsLatestScopedSummariesAndVehicleFiltering(): void
    {
        $s=$this->scope('accountant',true);$first=$this->createBankFinancing($s);$id=$first['id'];$d=$this->updatedBankPayload($id);$this->bankUpdateRequest($id,'/schedule',$d);$this->assertResponseIsSuccessful();
        $create=$this->financingPayload($s);$create['requestKey']='second-bank-contract-001';$create['contractReference']='BANK-002';$this->saveFinancing($create);$this->assertResponseIsSuccessful();$second=$this->body();
        $otherVehicle=$this->makeVoiture($this->em->find(\App\Entity\Bureau::class,$s['agency']->getId()),'BANK-SECOND-CAR');$this->em->flush();$other=$s;$other['vehicle']=$otherVehicle;$create=$this->financingPayload($other);$create['requestKey']='third-bank-contract-001';$this->saveFinancing($create);$this->assertResponseIsSuccessful();
        $before=[];foreach(['activity_log','financial_account_entry','paiement','vehicle_bank_schedule_version'] as $t)$before[$t]=$this->db()->fetchOne('SELECT COUNT(*) FROM '.$t);
        $this->httpClient->request('GET','/api/workspaces/vehicle-financing?vehicleId='.$s['vehicle']->getId());$this->assertResponseIsSuccessful();$this->assertSame(2,$this->body()['total']);$this->assertSame([$second['id'],$id],array_column($this->body()['items'],'id'));$this->assertSame(2,$this->body()['items'][1]['schedule']['version']);$this->assertSame('3200.00',$this->body()['items'][1]['schedule']['totalScheduledAmount']);$this->assertArrayNotHasKey('installments',$this->body()['items'][0]['schedule']);$this->assertStringContainsString('no-store',$this->httpClient->getResponse()->headers->get('Cache-Control'));
        $this->httpClient->request('GET','/api/workspaces/vehicle-financing?limit=1&page=2');$this->assertResponseIsSuccessful();$this->assertSame(3,$this->body()['total']);$this->assertSame($second['id'],$this->body()['items'][0]['id']);
        foreach([$s['otherVehicle'],$s['foreignVehicle']] as $vehicle){$this->httpClient->request('GET','/api/workspaces/vehicle-financing?vehicleId='.$vehicle->getId());$this->assertResponseIsSuccessful();$this->assertSame(0,$this->body()['total']);$this->assertSame([],$this->body()['items']);}
        foreach($before as $t=>$n)$this->assertSame($n,$this->db()->fetchOne('SELECT COUNT(*) FROM '.$t));
    }
    public function testFinancingListRetainsOriginalAgencyAfterArchiveAndTransfer(): void
    {
        $s=$this->scope('accountant',true);$f=$this->createBankFinancing($s);$this->db()->executeStatement('UPDATE voiture SET bureau_id=?,deleted_at=UTC_TIMESTAMP(),immatriculation=? WHERE id=?',[$s['other']->getId(),'HIDDEN-NEW-REG',$s['vehicle']->getId()]);
        $this->httpClient->request('GET','/api/workspaces/vehicle-financing');$this->assertResponseIsSuccessful();$this->assertSame(1,$this->body()['total']);$this->assertSame($f['id'],$this->body()['items'][0]['id']);$this->assertSame('BANK-LOCAL',$this->body()['items'][0]['schedule']['vehicleRegistration']);$this->assertStringNotContainsString('HIDDEN-NEW-REG',$this->httpClient->getResponse()->getContent());
        $this->httpClient->setServerParameter('HTTP_X_AGENCY_ID',(string)$s['other']->getId());$this->httpClient->request('GET','/api/workspaces/vehicle-financing');$this->assertResponseIsSuccessful();$this->assertSame(0,$this->body()['total']);
    }
    public function testFinancingListRejectsUnboundedFiltersAndRevokedReadAuthority(): void
    {
        $s=$this->scope();$this->createBankFinancing($s);
        foreach(['page=0','limit=51','vehicleId[]=1','vehicleId=-1','vehicleId=2147483648','companyId=1'] as $query){$this->httpClient->request('GET','/api/workspaces/vehicle-financing?'.$query);$this->assertResponseStatusCodeSame(422);}
        $this->db()->update('agency_membership',['denied_permissions'=>json_encode(['vehicle.view'])],['id'=>$s['assignment']->getId()]);$this->httpClient->request('GET','/api/workspaces/vehicle-financing');$this->assertResponseStatusCodeSame(403);
        $this->db()->update('agency_membership',['denied_permissions'=>'[]'],['id'=>$s['assignment']->getId()]);$this->db()->update('company_membership',['active'=>0],['id'=>$s['member']->getId()]);$this->httpClient->request('GET','/api/workspaces/vehicle-financing');$this->assertResponseStatusCodeSame(404);
    }
    public function testFinancingListRequiresFinancialReadOrDelegatedManagementAndRejectsCorruption(): void
    {
        $s=$this->scope();$f=$this->createBankFinancing($s);$this->db()->update('agency_membership',['roles'=>json_encode(['employee'])],['id'=>$s['assignment']->getId()]);$this->httpClient->request('GET','/api/workspaces/vehicle-financing');$this->assertResponseStatusCodeSame(403);
        $this->db()->update('agency_membership',['allowed_permissions'=>json_encode(['financing.schedule_manage'])],['id'=>$s['assignment']->getId()]);$this->httpClient->request('GET','/api/workspaces/vehicle-financing');$this->assertResponseIsSuccessful();$this->assertSame(1,$this->body()['total']);
        $p=json_decode($this->db()->fetchOne('SELECT snapshot FROM vehicle_bank_schedule_version WHERE id=?',[$f['schedule']['id']]),true);$p['totalScheduledAmount']='0.01';$this->db()->update('vehicle_bank_schedule_version',['snapshot'=>json_encode($p)],['id'=>$f['schedule']['id']]);$this->httpClient->request('GET','/api/workspaces/vehicle-financing');$this->assertResponseStatusCodeSame(409);
    }

    private function financedPurchasePayload(array $s): array
    {
        $basis=['purchaseAmount'=>'150000.00','downPaymentAmount'=>'30000.00'];$this->preview($s,['financingBasis'=>$basis]);$this->assertResponseIsSuccessful();
        return ['vehicleId'=>$s['vehicle']->getId(),'bankName'=>'Bank source','contractReference'=>'PURCHASE-001','financingBasis'=>$basis,'scheduleInput'=>['installmentCount'=>12,'regularAmount'=>'2500.00','lastAmount'=>'2300.00','firstDueDate'=>'2027-01-31'],'reviewedSchedule'=>$this->body(),'requestKey'=>'purchase-basis-contract-001','reason'=>'Declared purchase and down payment from company records'];
    }
    public function testBankFundingBasisKeepsFinancedPrincipalSeparateFromScheduleAndCash(): void
    {
        $s=$this->scope();$d=$this->financedPurchasePayload($s);$this->assertSame('120000.00',$d['reviewedSchedule']['financingBasis']['financedAmount']);$before=[];foreach(['financial_account_entry','vehicle_credit_payment','paiement'] as $t)$before[$t]=$this->db()->fetchOne('SELECT COUNT(*) FROM '.$t);
        $this->saveFinancing($d);$this->assertResponseIsSuccessful();$r=$this->body();$this->assertSame('120000.00',$r['financingBasis']['financedAmount']);$this->assertSame('29800.00',$r['schedule']['totalScheduledAmount']);$this->assertFalse($r['paymentRecorded']);
        $update=$this->updatedBankPayload($r['id']);$this->assertSame($r['financingBasis'],$update['reviewedSchedule']['financingBasis']);$this->bankUpdateRequest($r['id'],'/schedule',$update);$this->assertResponseIsSuccessful();$this->assertSame($r['financingBasis'],$this->body()['financingBasis']);$this->assertSame('3200.00',$this->body()['schedule']['totalScheduledAmount']);
        $this->saveFinancing($d);$this->assertResponseIsSuccessful();$this->assertSame($r,$this->body());$this->httpClient->request('GET','/api/workspaces/vehicle-financing');$this->assertResponseIsSuccessful();$this->assertSame('120000.00',$this->body()['items'][0]['financingBasis']['financedAmount']);
        foreach($before as $t=>$n)$this->assertSame($n,$this->db()->fetchOne('SELECT COUNT(*) FROM '.$t));
    }
    public function testBankFundingBasisMustBeReviewedAndCannotChangeOnCreateRetry(): void
    {
        $s=$this->scope();$d=$this->financedPurchasePayload($s);$bad=$d;$bad['reviewedSchedule']['financingBasis']['financedAmount']='1.00';$this->saveFinancing($bad);$this->assertResponseStatusCodeSame(409);$this->assertSame(0,(int)$this->db()->fetchOne('SELECT COUNT(*) FROM vehicle_bank_financing'));
        $bad=$d;unset($bad['financingBasis']);$this->saveFinancing($bad);$this->assertResponseStatusCodeSame(409);$this->saveFinancing($d);$this->assertResponseIsSuccessful();
        $bad=$d;$bad['financingBasis']['downPaymentAmount']='35000.00';$this->saveFinancing($bad);$this->assertResponseStatusCodeSame(409);$this->assertSame(1,(int)$this->db()->fetchOne('SELECT COUNT(*) FROM vehicle_bank_financing'));
    }
    public function testMissingBankFundingBasisIsUnknownAndNeverDerivedFromInstallments(): void
    {
        $s=$this->scope();$r=$this->createBankFinancing($s);$this->assertNull($r['financingBasis']);$this->assertSame('29800.00',$r['schedule']['totalScheduledAmount']);$d=$this->updatedBankPayload($r['id']);$this->assertArrayNotHasKey('financingBasis',$d['reviewedSchedule']);$this->bankUpdateRequest($r['id'],'/schedule',$d);$this->assertResponseIsSuccessful();$this->assertNull($this->body()['financingBasis']);
    }
    public function testBankFundingBasisCorruptionBlocksShowListAndRetry(): void
    {
        $s=$this->scope();$d=$this->financedPurchasePayload($s);$this->saveFinancing($d);$this->assertResponseIsSuccessful();$id=$this->body()['id'];$this->db()->update('vehicle_bank_financing',['funding_basis'=>json_encode(['purchaseAmount'=>'150000.00','downPaymentAmount'=>'30000.00','financedAmount'=>'1.00'])],['id'=>$id]);
        foreach(['','/'.$id] as $path){$this->httpClient->request('GET','/api/workspaces/vehicle-financing'.$path);$this->assertResponseStatusCodeSame(409);}$this->saveFinancing($d);$this->assertResponseStatusCodeSame(409);
    }
    public function testBankFundingBasisMigrationCannotDiscardSavedPurchaseAmounts(): void
    {
        $s=$this->scope();$d=$this->financedPurchasePayload($s);$this->saveFinancing($d);$this->assertResponseIsSuccessful();require_once dirname(__DIR__,2).'/src/Migrations/Version20261230133941.php';$m=new \DoctrineMigrations\Version20261230133941($this->db(),new \Psr\Log\NullLogger());$this->expectException(\Doctrine\Migrations\Exception\AbortMigration::class);$m->down(new \Doctrine\DBAL\Schema\Schema());
    }

    private function bankPaymentAccount(array $s,string $amount='5000.00',bool $other=false,?string $requestKey=null): int
    {
        $em=self::getContainer()->get('doctrine')->getManager();$agency=$em->find(\App\Entity\Bureau::class,$s[$other?'other':'agency']->getId());
        $account=new \App\Entity\FinancialAccount($agency,$s['company']->getId(),$s['user']->getId(),['requestKey'=>$requestKey??('financing-pay-account-'.($other?'other':'local')),'name'=>'Payment source','kind'=>'bank','openingAmount'=>$amount,'openedAt'=>new \DateTimeImmutable('2026-01-01T00:00:00Z'),'reason'=>'Funds declared by the company']);$em->persist($account);$em->persist(new \App\Entity\FinancialAccountEntry($account,$s['user']->getId()));$em->flush();return $account->getId();
    }
    private function permitBankPayment(array $s): void
    {
        $this->db()->update('agency_membership',['allowed_permissions'=>json_encode(['financing.payment_record'])],['id'=>$s['assignment']->getId()]);
    }
    private function paymentPreview(int $id,int $account,array $extra=[]): void
    {
        $this->bankUpdateRequest($id,'/early-payment-preview',array_replace(['expectedScheduleVersion'=>1,'accountId'=>$account,'amount'=>'1000.00','paidAt'=>'2026-12-01T14:00:00+01:00'],$extra));
    }
    public function testBankEarlyPaymentPreviewChecksFundsWithoutChangingBankInstallmentsOrCash(): void
    {
        $s=$this->scope();$f=$this->createBankFinancing($s);$account=$this->bankPaymentAccount($s);$this->permitBankPayment($s);$before=[];foreach(['financial_account_entry','paiement','depense','vehicle_credit_payment','activity_log','vehicle_bank_schedule_version'] as $t)$before[$t]=$this->db()->fetchOne('SELECT COUNT(*) FROM '.$t);
        $this->paymentPreview($f['id'],$account);$this->assertResponseIsSuccessful();$r=$this->body();$this->assertSame('29800.00',$r['currentBankObligation']);$this->assertSame('28800.00',$r['proposedRemainingBankObligation']);$this->assertSame('5000.00',$r['accountBalance']);$this->assertSame('4000.00',$r['proposedAccountBalance']);$this->assertSame('2026-12-01T13:00:00+00:00',$r['paidAt']);
        $this->assertTrue($r['advisoryOnly']);$this->assertTrue($r['awaitingBankScheduleUpdate']);$this->assertFalse($r['paymentRecorded']);$this->assertFalse($r['installmentsChanged']);$this->assertFalse($r['automaticInstallmentAllocation']);$this->assertFalse($r['financingClosed']);$this->assertSame('0.00',$r['newCashMovement']);$this->assertSame('0.00',$r['newOperatingExpense']);$this->assertStringContainsString('no-store',$this->httpClient->getResponse()->headers->get('Cache-Control'));
        foreach($before as $t=>$n)$this->assertSame($n,$this->db()->fetchOne('SELECT COUNT(*) FROM '.$t));
    }
    public function testBankEarlyPaymentRequiresIndependentAdminGrantedAuthority(): void
    {
        $s=$this->scope('accountant',true);$f=$this->createBankFinancing($s);$account=$this->bankPaymentAccount($s);$this->paymentPreview($f['id'],$account);$this->assertResponseStatusCodeSame(403);
        $this->permitBankPayment($s);$this->paymentPreview($f['id'],$account);$this->assertResponseIsSuccessful();$this->db()->update('agency_membership',['denied_permissions'=>json_encode(['financing.payment_record'])],['id'=>$s['assignment']->getId()]);$this->paymentPreview($f['id'],$account);$this->assertResponseStatusCodeSame(403);
    }
    public function testBankEarlyPaymentLimitedEmployeeDoesNotSeeAccountBalance(): void
    {
        $s=$this->scope();$f=$this->createBankFinancing($s);$account=$this->bankPaymentAccount($s);$this->permitBankPayment($s);$this->db()->update('agency_membership',['roles'=>json_encode(['employee'])],['id'=>$s['assignment']->getId()]);$this->paymentPreview($f['id'],$account);$this->assertResponseIsSuccessful();$this->assertNull($this->body()['accountBalance']);$this->assertNull($this->body()['proposedAccountBalance']);$this->assertTrue($this->body()['accountBalanceHidden']);
    }
    public function testBankEarlyPaymentRejectsStaleTableOverpaymentAndInsufficientFunds(): void
    {
        $s=$this->scope();$f=$this->createBankFinancing($s);$account=$this->bankPaymentAccount($s);$this->permitBankPayment($s);
        foreach([['expectedScheduleVersion'=>2],['amount'=>'5001.00'],['amount'=>'30000.00'],['paidAt'=>'2025-12-31T23:59:59Z']] as $change){$this->paymentPreview($f['id'],$account,$change);$this->assertResponseStatusCodeSame(409);}
        $d=$this->updatedBankPayload($f['id']);$this->bankUpdateRequest($f['id'],'/schedule',$d);$this->assertResponseIsSuccessful();$this->paymentPreview($f['id'],$account);$this->assertResponseStatusCodeSame(409);$this->paymentPreview($f['id'],$account,['expectedScheduleVersion'=>2]);$this->assertResponseIsSuccessful();$this->assertSame('2200.00',$this->body()['proposedRemainingBankObligation']);
    }
    public function testBankEarlyPaymentCannotExposeForeignAccountsOrTransferredVehicleDetails(): void
    {
        $s=$this->scope('accountant',true);$f=$this->createBankFinancing($s);$account=$this->bankPaymentAccount($s);$other=$this->bankPaymentAccount($s,other:true);$this->permitBankPayment($s);$this->paymentPreview($f['id'],$other);$this->assertResponseStatusCodeSame(404);
        $this->db()->executeStatement('UPDATE voiture SET bureau_id=?,immatriculation=?,deleted_at=UTC_TIMESTAMP() WHERE id=?',[$s['other']->getId(),'NEW-PRIVATE-PLATE',$s['vehicle']->getId()]);$this->paymentPreview($f['id'],$account);$this->assertResponseIsSuccessful();$this->assertSame('BANK-LOCAL',$this->body()['vehicleRegistration']);
        $this->httpClient->setServerParameter('HTTP_X_AGENCY_ID',(string)$s['other']->getId());$this->paymentPreview($f['id'],$other);$this->assertResponseStatusCodeSame(403);
    }
    public function testBankEarlyPaymentPreviewCannotCloseFinancingOrUseCorruptAccountLedger(): void
    {
        $s=$this->scope();$f=$this->createBankFinancing($s);$account=$this->bankPaymentAccount($s,'40000.00');$this->permitBankPayment($s);$this->paymentPreview($f['id'],$account,['amount'=>'29800.00']);$this->assertResponseIsSuccessful();$this->assertSame('0.00',$this->body()['proposedRemainingBankObligation']);$this->assertFalse($this->body()['financingClosed']);$this->assertTrue($this->body()['awaitingBankScheduleUpdate']);
        $this->db()->executeStatement('UPDATE financial_account_entry SET amount=? WHERE account_id=?',['1.00',$account]);$this->paymentPreview($f['id'],$account);$this->assertResponseStatusCodeSame(409);
    }
    #[DataProvider('badBankEarlyPayments')]
    public function testBankEarlyPaymentPreviewRejectsInvalidActualMoneyAndTime(array $change): void
    {
        $s=$this->scope();$f=$this->createBankFinancing($s);$account=$this->bankPaymentAccount($s);$this->permitBankPayment($s);$this->paymentPreview($f['id'],$account,$change);$this->assertResponseStatusCodeSame(422);
    }
    public static function badBankEarlyPayments(): iterable
    {
        yield [['amount'=>'0.00']];yield [['amount'=>'-1']];yield [['amount'=>1.2]];yield [['paidAt'=>'2026-02-30T00:00:00Z']];yield [['paidAt'=>'2099-01-01T00:00:00Z']];yield [['paidAt'=>'2026-01-01']];yield [['expectedScheduleVersion'=>'1']];yield [['accountId'=>0]];yield [['companyId'=>1]];
    }

    public function testBankEarlyPaymentSharedBankPreviewHidesCompanyBalance(): void
    {
        $s=$this->scope('accountant',true);$f=$this->createBankFinancing($s);$this->permitBankPayment($s);
        $this->httpClient->request('POST','/api/shared-bank-accounts',server:['CONTENT_TYPE'=>'application/json'],content:json_encode(['requestKey'=>'financing-shared-bank','name'=>'Company bank','openingAmount'=>'10000.00','openedAt'=>'2026-01-01T00:00:00Z','reason'=>'Actual company funds','agencyIds'=>[$s['agency']->getId(),$s['other']->getId()]]));$this->assertResponseIsSuccessful();$bank=$this->body()['id'];$account=(int)$this->db()->fetchOne('SELECT id FROM financial_account WHERE shared_bank_id=? AND bureau_id=?',[$bank,$s['agency']->getId()]);$before=$this->db()->fetchOne('SELECT COUNT(*) FROM financial_account_entry');
        $this->paymentPreview($f['id'],$account);$this->assertResponseIsSuccessful();$this->assertTrue($this->body()['accountBalanceHidden']);$this->assertNull($this->body()['accountBalance']);$this->assertNull($this->body()['proposedAccountBalance']);$this->assertSame($before,$this->db()->fetchOne('SELECT COUNT(*) FROM financial_account_entry'));
    }
    public function testBankEarlyPaymentRejectsArchivedAccountAndInactiveMembership(): void
    {
        $s=$this->scope();$f=$this->createBankFinancing($s);$account=$this->bankPaymentAccount($s);$this->permitBankPayment($s);$this->db()->executeStatement('UPDATE financial_account SET archived_at=UTC_TIMESTAMP() WHERE id=?',[$account]);$this->paymentPreview($f['id'],$account);$this->assertResponseStatusCodeSame(409);
        $this->db()->update('company_membership',['active'=>0],['id'=>$s['member']->getId()]);$this->paymentPreview($f['id'],$account);$this->assertResponseStatusCodeSame(404);
    }

    private function actualBankPayload(int $id,int $account,array $extra=[],string $key='bank-actual-payment-001'): array
    {
        $input=array_replace(['expectedScheduleVersion'=>1,'accountId'=>$account,'amount'=>'1000.00','paidAt'=>'2026-12-01T13:00:00Z'],$extra);$this->bankUpdateRequest($id,'/early-payment-preview',$input);$this->assertResponseIsSuccessful();return $input+['requestKey'=>$key,'reason'=>'Actual payment confirmed from company records','confirmedActualPayment'=>true,'reviewedProposal'=>$this->body()];
    }
    public function testActualBankPaymentIsRecordedOnceWithoutOperatingExpenseOrInstallmentAllocation(): void
    {
        $s=$this->scope();$f=$this->createBankFinancing($s);$account=$this->bankPaymentAccount($s);$this->permitBankPayment($s);$d=$this->actualBankPayload($f['id'],$account);$before=[];foreach(['paiement','depense','paiement_depense','vehicle_credit_payment','vehicle_bank_schedule_version'] as $t)$before[$t]=$this->db()->fetchOne('SELECT COUNT(*) FROM '.$t);
        $this->bankUpdateRequest($f['id'],'/early-payments',$d);$this->assertResponseIsSuccessful();$first=$this->body();$this->assertTrue($first['paymentRecorded']);$this->assertSame('-1000.00',$first['newCashMovement']);$this->assertSame('0.00',$first['newOperatingExpense']);$this->assertTrue($first['awaitingBankScheduleUpdate']);$this->assertFalse($first['installmentsChanged']);$this->assertFalse($first['financingClosed']);
        $this->bankUpdateRequest($f['id'],'/early-payments',$d);$this->assertResponseIsSuccessful();$this->assertSame($first,$this->body());$this->assertSame(1,(int)$this->db()->fetchOne('SELECT COUNT(*) FROM vehicle_bank_payment'));$this->assertSame('4000.00',$this->db()->fetchOne('SELECT SUM(amount) FROM financial_account_entry WHERE account_id=?',[$account]));
        $this->httpClient->request('GET','/api/workspaces/vehicle-financing/'.$f['id']);$this->assertResponseIsSuccessful();$this->assertSame($f['schedule'],$this->body()['schedule']);$this->assertSame('28800.00',$this->body()['repayment']['outstandingBankObligation']);$this->assertSame('1000.00',$this->body()['repayment']['totalPaidAmount']);$this->assertTrue($this->body()['repayment']['awaitingBankScheduleUpdate']);foreach($before as $t=>$n)$this->assertSame($n,$this->db()->fetchOne('SELECT COUNT(*) FROM '.$t));
    }
    public function testActualBankPaymentStaleProposalCannotDuplicateCashButHistoricalRetryWorks(): void
    {
        $s=$this->scope();$f=$this->createBankFinancing($s);$id=$f['id'];$account=$this->bankPaymentAccount($s);$this->permitBankPayment($s);$d=$this->actualBankPayload($id,$account);$stale=$d;$stale['requestKey']='stale-second-bank-payout';$this->bankUpdateRequest($id,'/early-payments',$d);$this->assertResponseIsSuccessful();$first=$this->body();$this->bankUpdateRequest($id,'/early-payments',$stale);$this->assertResponseStatusCodeSame(409);
        $second=$this->actualBankPayload($id,$account,['amount'=>'500.00'],'second-bank-payout-001');$this->assertSame(1,$second['reviewedProposal']['sourcePaymentSequence']);$this->bankUpdateRequest($id,'/early-payments',$second);$this->assertResponseIsSuccessful();$this->assertSame(2,$this->body()['paymentSequence']);
        $d['reviewedProposal']=array_reverse($d['reviewedProposal'],true);$this->bankUpdateRequest($id,'/early-payments',$d);$this->assertResponseIsSuccessful();$this->assertSame($first,$this->body());$this->assertSame('3500.00',$this->db()->fetchOne('SELECT SUM(amount) FROM financial_account_entry WHERE account_id=?',[$account]));
    }
    public function testActualBankRestatementPreservesPaidMoneyAndDoesNotSubtractItTwice(): void
    {
        $s=$this->scope();$id=$this->createBankFinancing($s)['id'];$account=$this->bankPaymentAccount($s);$this->permitBankPayment($s);$oldUpdate=$this->updatedBankPayload($id);$d=$this->actualBankPayload($id,$account);$this->bankUpdateRequest($id,'/early-payments',$d);$this->assertResponseIsSuccessful();$first=$this->body();
        $this->bankUpdateRequest($id,'/schedule',$oldUpdate);$this->assertResponseStatusCodeSame(409);
        $input=['rows'=>[['dueDate'=>'2027-04-15','amount'=>'1500.00']]];$this->bankUpdateRequest($id,'/schedule-preview',['expectedVersion'=>1,'scheduleInput'=>$input]);$this->assertResponseIsSuccessful();$update=['expectedVersion'=>1,'scheduleInput'=>$input,'reviewedSchedule'=>$this->body(),'requestKey'=>'bank-confirmed-remaining-001','reason'=>'Bank confirms remaining obligation after the actual payment'];$this->assertSame(1,$update['reviewedSchedule']['paymentCheckpoint']);
        $entries=$this->db()->fetchOne('SELECT COUNT(*) FROM financial_account_entry');$this->bankUpdateRequest($id,'/schedule',$update);$this->assertResponseIsSuccessful();$this->assertSame($entries,$this->db()->fetchOne('SELECT COUNT(*) FROM financial_account_entry'));
        $this->httpClient->request('GET','/api/workspaces/vehicle-financing/'.$id);$this->assertResponseIsSuccessful();$state=$this->body()['repayment'];$this->assertSame('1000.00',$state['totalPaidAmount']);$this->assertSame('1500.00',$state['outstandingBankObligation']);$this->assertFalse($state['awaitingBankScheduleUpdate']);
        $next=$this->actualBankPayload($id,$account,['expectedScheduleVersion'=>2,'amount'=>'500.00'],'after-restatement-payout');$this->bankUpdateRequest($id,'/early-payments',$next);$this->assertResponseIsSuccessful();$this->assertSame('1000.00',$this->body()['remainingBankObligationAtPayment']);$this->bankUpdateRequest($id,'/early-payments',$d);$this->assertResponseIsSuccessful();$this->assertSame($first,$this->body());
    }
    public function testActualBankPaymentRequiresActualConfirmationAndUnchangedReview(): void
    {
        $s=$this->scope();$id=$this->createBankFinancing($s)['id'];$account=$this->bankPaymentAccount($s);$this->permitBankPayment($s);$d=$this->actualBankPayload($id,$account);
        $bad=$d;$bad['confirmedActualPayment']=false;$this->bankUpdateRequest($id,'/early-payments',$bad);$this->assertResponseStatusCodeSame(422);$bad=$d;$bad['reviewedProposal']['amount']='1.00';$this->bankUpdateRequest($id,'/early-payments',$bad);$this->assertResponseStatusCodeSame(409);
        $this->db()->update('agency_membership',['denied_permissions'=>json_encode(['financing.payment_record'])],['id'=>$s['assignment']->getId()]);$this->bankUpdateRequest($id,'/early-payments',$d);$this->assertResponseStatusCodeSame(403);$this->assertSame(0,(int)$this->db()->fetchOne('SELECT COUNT(*) FROM vehicle_bank_payment'));$this->assertSame(1,(int)$this->db()->fetchOne('SELECT COUNT(*) FROM financial_account_entry'));
    }
    public function testActualBankPaymentAuditFailureRollsBackCashAndEvidence(): void
    {
        $s=$this->scope();$id=$this->createBankFinancing($s)['id'];$account=$this->bankPaymentAccount($s);$this->permitBankPayment($s);$d=$this->actualBankPayload($id,$account);$em=self::getContainer()->get('doctrine')->getManager();$user=$em->find(\App\Entity\Utilisateur::class,$s['user']->getId());
        $em->getEventManager()->addEventListener(['onFlush'],new class{public function onFlush(\Doctrine\ORM\Event\OnFlushEventArgs $e):void{foreach($e->getObjectManager()->getUnitOfWork()->getScheduledEntityInsertions() as $x)if($x instanceof \App\Entity\ActivityLog&&$x->getEntityType()==='VehicleBankPayment')throw new \RuntimeException('Actual payout audit unavailable');}});
        $request=\Symfony\Component\HttpFoundation\Request::create('/actual','POST',server:['HTTP_X_COMPANY_ID'=>$s['company']->getId(),'HTTP_X_AGENCY_ID'=>$s['agency']->getId()],content:json_encode($d));
        try{self::getContainer()->get(\App\Service\WorkspaceVehicleBankPayments::class)->record($user,$request,$id);$this->fail('Audit failure ignored');}catch(\RuntimeException $e){$this->assertSame('Actual payout audit unavailable',$e->getMessage());}
        $this->assertSame(0,(int)$this->db()->fetchOne('SELECT COUNT(*) FROM vehicle_bank_payment'));$this->assertSame('5000.00',$this->db()->fetchOne('SELECT SUM(amount) FROM financial_account_entry WHERE account_id=?',[$account]));
    }
    public function testActualBankPaymentFullAmountStillAwaitsBankClosureConfirmation(): void
    {
        $s=$this->scope();$id=$this->createBankFinancing($s)['id'];$account=$this->bankPaymentAccount($s,'40000.00');$this->permitBankPayment($s);$d=$this->actualBankPayload($id,$account,['amount'=>'29800.00']);$this->bankUpdateRequest($id,'/early-payments',$d);$this->assertResponseIsSuccessful();$this->assertSame('0.00',$this->body()['remainingBankObligationAtPayment']);$this->assertFalse($this->body()['financingClosed']);$this->paymentPreview($id,$account,['amount'=>'1.00']);$this->assertResponseStatusCodeSame(409);
    }
    #[DataProvider('corruptBankPayouts')]
    public function testActualBankPaymentCorruptionBlocksHistoryAndRetries(string $kind): void
    {
        $s=$this->scope();$id=$this->createBankFinancing($s)['id'];$account=$this->bankPaymentAccount($s);$this->permitBankPayment($s);$d=$this->actualBankPayload($id,$account);$this->bankUpdateRequest($id,'/early-payments',$d);$this->assertResponseIsSuccessful();$p=$this->body();
        if($kind==='entry')$this->db()->update('financial_account_entry',['amount'=>'-999.00'],['id'=>$p['ledgerEntryId']]);elseif($kind==='scope')$this->db()->update('vehicle_bank_payment',['bureau_id'=>$s['other']->getId()],['id'=>$p['id']]);else{$proposal=$d['reviewedProposal'];$proposal['proposedRemainingBankObligation']='1.00';$this->db()->update('vehicle_bank_payment',['reviewed_proposal'=>json_encode($proposal)],['id'=>$p['id']]);}
        $this->httpClient->request('GET','/api/workspaces/vehicle-financing/'.$id);$this->assertResponseStatusCodeSame(409);$this->bankUpdateRequest($id,'/early-payments',$d);$this->assertResponseStatusCodeSame(409);
    }
    public static function corruptBankPayouts(): iterable{yield ['entry'];yield ['scope'];yield ['proposal'];}
    public function testActualBankPaymentMigrationCannotDiscardCashProof(): void
    {
        $s=$this->scope();$id=$this->createBankFinancing($s)['id'];$account=$this->bankPaymentAccount($s);$this->permitBankPayment($s);$d=$this->actualBankPayload($id,$account);$this->bankUpdateRequest($id,'/early-payments',$d);$this->assertResponseIsSuccessful();require_once dirname(__DIR__,2).'/src/Migrations/Version20261230135632.php';$m=new \DoctrineMigrations\Version20261230135632($this->db(),new \Psr\Log\NullLogger());$this->expectException(\Doctrine\Migrations\Exception\AbortMigration::class);$m->down(new \Doctrine\DBAL\Schema\Schema());
    }

    public function testActualBankPaymentSharedBankUsesGlobalFundsWithoutLeakingOtherAgencyBalance(): void
    {
        $s=$this->scope('accountant',true);$id=$this->createBankFinancing($s)['id'];$this->permitBankPayment($s);$this->httpClient->request('POST','/api/shared-bank-accounts',server:['CONTENT_TYPE'=>'application/json'],content:json_encode(['requestKey'=>'actual-shared-financing','name'=>'Company shared funds','openingAmount'=>'10000.00','openedAt'=>'2026-01-01T00:00:00Z','reason'=>'Actual company bank funds','agencyIds'=>[$s['agency']->getId(),$s['other']->getId()]]));$this->assertResponseIsSuccessful();$bank=$this->body()['id'];$account=(int)$this->db()->fetchOne('SELECT id FROM financial_account WHERE shared_bank_id=? AND bureau_id=?',[$bank,$s['agency']->getId()]);$d=$this->actualBankPayload($id,$account);$this->assertNull($d['reviewedProposal']['accountBalance']);$this->bankUpdateRequest($id,'/early-payments',$d);$this->assertResponseIsSuccessful();$this->assertArrayNotHasKey('accountBalance',$this->body());$this->assertSame('9000.00',$this->db()->fetchOne('SELECT SUM(e.amount) FROM financial_account_entry e JOIN financial_account a ON a.id=e.account_id WHERE a.shared_bank_id=?',[$bank]));
        $this->bankUpdateRequest($id,'/early-payments',$d);$this->assertResponseIsSuccessful();$this->assertSame(1,(int)$this->db()->fetchOne('SELECT COUNT(*) FROM vehicle_bank_payment'));
    }
    public function testActualBankPaymentOrphanLedgerEntryCannotBeSilentlyIgnored(): void
    {
        $s=$this->scope();$id=$this->createBankFinancing($s)['id'];$account=$this->bankPaymentAccount($s);$this->permitBankPayment($s);$d=$this->actualBankPayload($id,$account);$this->bankUpdateRequest($id,'/early-payments',$d);$this->assertResponseIsSuccessful();$this->db()->delete('vehicle_bank_payment',['id'=>$this->body()['id']]);
        $this->httpClient->request('GET','/api/workspaces/vehicle-financing/'.$id);$this->assertResponseStatusCodeSame(409);$this->paymentPreview($id,$account);$this->assertResponseStatusCodeSame(409);
    }
    public function testActualBankPaymentRetryAfterArchiveTransferKeepsOriginalScopeAndImmutableReason(): void
    {
        $s=$this->scope();$id=$this->createBankFinancing($s)['id'];$account=$this->bankPaymentAccount($s);$this->permitBankPayment($s);$d=$this->actualBankPayload($id,$account);$this->bankUpdateRequest($id,'/early-payments',$d);$this->assertResponseIsSuccessful();$first=$this->body();$this->db()->executeStatement('UPDATE voiture SET bureau_id=?,deleted_at=UTC_TIMESTAMP(),immatriculation=? WHERE id=?',[$s['other']->getId(),'PRIVATE-NEW-AGENCY',$s['vehicle']->getId()]);$this->bankUpdateRequest($id,'/early-payments',$d);$this->assertResponseIsSuccessful();$this->assertSame($first,$this->body());$bad=$d;$bad['reason']='Altered historical reason';$this->bankUpdateRequest($id,'/early-payments',$bad);$this->assertResponseStatusCodeSame(409);
        $this->db()->update('agency_membership',['denied_permissions'=>json_encode(['financing.payment_record'])],['id'=>$s['assignment']->getId()]);$this->bankUpdateRequest($id,'/early-payments',$d);$this->assertResponseStatusCodeSame(403);$this->assertSame(1,(int)$this->db()->fetchOne('SELECT COUNT(*) FROM vehicle_bank_payment'));
    }

    private function recordedBankPayment(array $s,string $amount='1000.00'): array
    {
        $id=$this->createBankFinancing($s)['id'];$account=$this->bankPaymentAccount($s);$this->permitBankPayment($s);$d=$this->actualBankPayload($id,$account,['amount'=>$amount]);$this->bankUpdateRequest($id,'/early-payments',$d);$this->assertResponseIsSuccessful();return ['financingId'=>$id,'accountId'=>$account,'payment'=>$this->body(),'input'=>$d];
    }
    public function testBankPaymentHistoryRetainsImmutableEventsAndShowsCurrentRestatedBalance(): void
    {
        $s=$this->scope();$r=$this->recordedBankPayment($s);$id=$r['financingId'];$d=$this->actualBankPayload($id,$r['accountId'],['amount'=>'500.00'],'history-second-payout');$this->bankUpdateRequest($id,'/early-payments',$d);$this->assertResponseIsSuccessful();$second=$this->body();$update=$this->updatedBankPayload($id);$this->bankUpdateRequest($id,'/schedule',$update);$this->assertResponseIsSuccessful();$before=[];foreach(['financial_account_entry','activity_log','vehicle_bank_payment','vehicle_bank_schedule_version'] as $t)$before[$t]=$this->db()->fetchOne('SELECT COUNT(*) FROM '.$t);
        $this->httpClient->request('GET','/api/workspaces/vehicle-financing/'.$id.'/payments?limit=1');$this->assertResponseIsSuccessful();$b=$this->body();$this->assertSame(2,$b['total']);$this->assertSame($second['id'],$b['items'][0]['id']);$this->assertSame('-500.00',$b['items'][0]['recordedCashMovement']);$this->assertTrue($b['items'][0]['awaitingBankScheduleUpdateAtPayment']);$this->assertFalse($b['currentRepayment']['awaitingBankScheduleUpdate']);$this->assertSame('3200.00',$b['currentRepayment']['outstandingBankObligation']);$this->assertSame('1500.00',$b['currentRepayment']['totalPaidAmount']);$this->assertSame('0.00',$b['newCashMovement']);$this->assertFalse($b['paymentRecorded']);$this->assertArrayNotHasKey('reviewedProposal',$b['items'][0]);$this->assertArrayNotHasKey('accountBalance',$b['items'][0]);$this->assertStringContainsString('no-store',$this->httpClient->getResponse()->headers->get('Cache-Control'));
        $this->httpClient->request('GET','/api/workspaces/vehicle-financing/'.$id.'/payments?page=2&limit=1');$this->assertResponseIsSuccessful();$this->assertSame($r['payment']['id'],$this->body()['items'][0]['id']);$this->httpClient->request('GET','/api/workspaces/vehicle-financing/'.$id.'/payments/'.$r['payment']['id']);$this->assertResponseIsSuccessful();$this->assertSame('28800.00',$this->body()['payment']['remainingBankObligationAtPayment']);$this->assertSame('3200.00',$this->body()['currentRepayment']['outstandingBankObligation']);foreach($before as $t=>$n)$this->assertSame($n,$this->db()->fetchOne('SELECT COUNT(*) FROM '.$t));
    }
    public function testBankPaymentHistoryAllowsFinancialReadWithoutPayoutGrantAndSupportsNarrowEmployeeGrant(): void
    {
        $s=$this->scope();$r=$this->recordedBankPayment($s);$path='/api/workspaces/vehicle-financing/'.$r['financingId'].'/payments';$this->db()->update('agency_membership',['allowed_permissions'=>'[]'],['id'=>$s['assignment']->getId()]);$this->httpClient->request('GET',$path);$this->assertResponseIsSuccessful();$this->bankUpdateRequest($r['financingId'],'/early-payments',$r['input']);$this->assertResponseStatusCodeSame(403);
        $this->db()->update('agency_membership',['roles'=>json_encode(['employee'])],['id'=>$s['assignment']->getId()]);$this->httpClient->request('GET',$path);$this->assertResponseStatusCodeSame(403);$this->permitBankPayment($s);$this->httpClient->request('GET',$path);$this->assertResponseIsSuccessful();$this->assertArrayNotHasKey('accountBalance',$this->body()['items'][0]);$this->db()->update('agency_membership',['denied_permissions'=>json_encode(['vehicle.view'])],['id'=>$s['assignment']->getId()]);$this->httpClient->request('GET',$path);$this->assertResponseStatusCodeSame(403);
    }
    public function testBankPaymentHistoryKeepsOriginalAgencyAndRejectsMissingOrForeignPayment(): void
    {
        $s=$this->scope('accountant',true);$r=$this->recordedBankPayment($s);$id=$r['financingId'];$this->db()->executeStatement('UPDATE voiture SET bureau_id=?,immatriculation=?,deleted_at=UTC_TIMESTAMP() WHERE id=?',[$s['other']->getId(),'PRIVATE-REG-NEW',$s['vehicle']->getId()]);$path='/api/workspaces/vehicle-financing/'.$id.'/payments';$this->httpClient->request('GET',$path);$this->assertResponseIsSuccessful();$this->assertStringNotContainsString('PRIVATE-REG-NEW',$this->httpClient->getResponse()->getContent());$this->httpClient->request('GET',$path.'/999999');$this->assertResponseStatusCodeSame(404);
        $this->httpClient->setServerParameter('HTTP_X_AGENCY_ID',(string)$s['other']->getId());foreach([$path,$path.'/'.$r['payment']['id']] as $url){$this->httpClient->request('GET',$url);$this->assertResponseStatusCodeSame(404);}
    }
    public function testBankPaymentHistoryRejectsUnboundedInputsAndCorruptEvidence(): void
    {
        $s=$this->scope();$r=$this->recordedBankPayment($s);$path='/api/workspaces/vehicle-financing/'.$r['financingId'].'/payments';foreach(['page=0','limit=51','page[]=1','unknown=1'] as $q){$this->httpClient->request('GET',$path.'?'.$q);$this->assertResponseStatusCodeSame(422);}
        $this->db()->update('financial_account_entry',['amount'=>'-1.00'],['id'=>$r['payment']['ledgerEntryId']]);foreach([$path,$path.'/'.$r['payment']['id']] as $url){$this->httpClient->request('GET',$url);$this->assertResponseStatusCodeSame(409);}
    }

    public function testBankPaymentHistoryDetailCannotCrossFinancingRecordsInSameAgency(): void
    {
        $s=$this->scope();$r=$this->recordedBankPayment($s);$create=$this->financingPayload($s);$create['requestKey']='history-other-loan-key';$create['contractReference']='BANK-OTHER-CONTRACT';$this->saveFinancing($create);$this->assertResponseIsSuccessful();$other=$this->body()['id'];$d=$this->actualBankPayload($other,$r['accountId'],key:'other-loan-payment-key');$this->bankUpdateRequest($other,'/early-payments',$d);$this->assertResponseIsSuccessful();$payment=$this->body()['id'];
        $this->httpClient->request('GET','/api/workspaces/vehicle-financing/'.$r['financingId'].'/payments/'.$payment);$this->assertResponseStatusCodeSame(404);$this->httpClient->request('GET','/api/workspaces/vehicle-financing/'.$other.'/payments/'.$r['payment']['id']);$this->assertResponseStatusCodeSame(404);$this->httpClient->request('GET','/api/workspaces/vehicle-financing/'.$other.'/payments/'.$payment);$this->assertResponseIsSuccessful();$this->assertSame($other,$this->body()['payment']['financingId']);
    }

    private function fullyPaidBankLoan(array $s): array
    {
        $id=$this->createBankFinancing($s)['id'];$account=$this->bankPaymentAccount($s,'40000.00');$this->permitBankPayment($s);$d=$this->actualBankPayload($id,$account,['amount'=>'29800.00']);$this->bankUpdateRequest($id,'/early-payments',$d);$this->assertResponseIsSuccessful();return ['id'=>$id,'account'=>$account,'payment'=>$this->body(),'paymentInput'=>$d];
    }
    private function bankClosurePayload(int $id,array $extra=[]): array
    {
        $d=array_replace(['expectedScheduleVersion'=>1,'expectedPaymentSequence'=>1,'bankReference'=>'BANK-CLOSURE-2026-001','confirmedAt'=>'2026-12-02T13:00:00Z'],$extra);$this->bankUpdateRequest($id,'/closure-preview',$d);$this->assertResponseIsSuccessful();return $d+['reviewedClosure'=>$this->body(),'requestKey'=>'bank-closure-request-001','reason'=>'Bank confirmed the fully settled financing is closed','confirmedBankClosure'=>true];
    }
    public function testBankClosureRequiresExplicitBankConfirmationAndNeverPostsCashTwice(): void
    {
        $s=$this->scope();$r=$this->fullyPaidBankLoan($s);$id=$r['id'];$this->httpClient->request('GET','/api/workspaces/vehicle-financing/'.$id);$this->assertResponseIsSuccessful();$this->assertFalse($this->body()['repayment']['financingClosed']);$d=$this->bankClosurePayload($id);$before=[];foreach(['financial_account_entry','paiement','depense','vehicle_bank_payment','vehicle_bank_schedule_version'] as $t)$before[$t]=$this->db()->fetchOne('SELECT COUNT(*) FROM '.$t);
        $this->bankUpdateRequest($id,'/closure',$d);$this->assertResponseIsSuccessful();$closed=$this->body();$this->assertTrue($closed['financingClosed']);$this->assertSame('0.00',$closed['newCashMovement']);$this->assertFalse($closed['paymentRecorded']);$d['reviewedClosure']=array_reverse($d['reviewedClosure'],true);$this->bankUpdateRequest($id,'/closure',$d);$this->assertResponseIsSuccessful();$this->assertSame($closed,$this->body());$this->assertSame(1,(int)$this->db()->fetchOne('SELECT COUNT(*) FROM vehicle_bank_closure'));$this->assertSame(1,(int)$this->db()->fetchOne("SELECT COUNT(*) FROM activity_log WHERE entity_type='VehicleBankClosure'"));
        $this->httpClient->request('GET','/api/workspaces/vehicle-financing/'.$id);$this->assertResponseIsSuccessful();$this->assertTrue($this->body()['repayment']['financingClosed']);$this->assertFalse($this->body()['repayment']['awaitingBankScheduleUpdate']);$this->assertSame($closed['id'],$this->body()['repayment']['bankClosureId']);$this->httpClient->request('GET','/api/workspaces/vehicle-financing/'.$id.'/payments');$this->assertResponseIsSuccessful();$this->assertTrue($this->body()['currentRepayment']['financingClosed']);$this->assertFalse($this->body()['items'][0]['financingClosedAtPayment']);$this->httpClient->request('GET','/api/workspaces/vehicle-financing');$this->assertResponseIsSuccessful();$this->assertTrue($this->body()['items'][0]['repayment']['financingClosed']);foreach($before as $t=>$n)$this->assertSame($n,$this->db()->fetchOne('SELECT COUNT(*) FROM '.$t));
    }
    public function testBankClosureBlocksNewPayoutsAndTablesButPreservesHistoricalPaymentRetry(): void
    {
        $s=$this->scope();$r=$this->fullyPaidBankLoan($s);$id=$r['id'];$d=$this->bankClosurePayload($id);$this->bankUpdateRequest($id,'/closure',$d);$this->assertResponseIsSuccessful();$this->bankUpdateRequest($id,'/early-payments',$r['paymentInput']);$this->assertResponseIsSuccessful();$this->assertSame($r['payment'],$this->body());
        $this->paymentPreview($id,$r['account'],['amount'=>'1.00']);$this->assertResponseStatusCodeSame(409);$this->bankUpdateRequest($id,'/schedule-preview',['expectedVersion'=>1,'scheduleInput'=>['rows'=>[['dueDate'=>'2027-01-01','amount'=>'100.00']]]]);$this->assertResponseStatusCodeSame(409);$bad=$d;$bad['requestKey']='another-bank-closure-key';$this->bankUpdateRequest($id,'/closure',$bad);$this->assertResponseStatusCodeSame(409);$bad=$d;$bad['reason']='Changed historical reason';$this->bankUpdateRequest($id,'/closure',$bad);$this->assertResponseStatusCodeSame(409);
    }
    public function testBankClosureCannotEraseRemainingDebtOrSkipActualPayment(): void
    {
        $s=$this->scope();$r=$this->recordedBankPayment($s);$d=['expectedScheduleVersion'=>1,'expectedPaymentSequence'=>1,'bankReference'=>'BANK-REFERENCE','confirmedAt'=>'2026-12-02T13:00:00Z'];$this->bankUpdateRequest($r['financingId'],'/closure-preview',$d);$this->assertResponseStatusCodeSame(409);$d['expectedPaymentSequence']=0;$this->bankUpdateRequest($r['financingId'],'/closure-preview',$d);$this->assertResponseStatusCodeSame(422);$this->assertSame(0,(int)$this->db()->fetchOne('SELECT COUNT(*) FROM vehicle_bank_closure'));
    }
    public function testBankClosureRejectsStaleVersionUnconfirmedOrForgedReviewAndEarlierBankDate(): void
    {
        $s=$this->scope();$r=$this->fullyPaidBankLoan($s);$id=$r['id'];$d=$this->bankClosurePayload($id);
        foreach([['expectedScheduleVersion'=>2],['expectedPaymentSequence'=>2],['confirmedAt'=>'2026-11-01T00:00:00Z']] as $change){$this->bankUpdateRequest($id,'/closure-preview',array_replace(array_intersect_key($d,array_flip(['expectedScheduleVersion','expectedPaymentSequence','bankReference','confirmedAt'])),$change));$this->assertResponseStatusCodeSame(409);}
        $bad=$d;$bad['confirmedBankClosure']=false;$this->bankUpdateRequest($id,'/closure',$bad);$this->assertResponseStatusCodeSame(422);$bad=$d;$bad['reviewedClosure']['bankReference']='FORGED';$this->bankUpdateRequest($id,'/closure',$bad);$this->assertResponseStatusCodeSame(409);$this->assertSame(0,(int)$this->db()->fetchOne('SELECT COUNT(*) FROM vehicle_bank_closure'));
    }
    public function testBankClosureUsesIndependentTableAuthorityWithFreshManagerDenial(): void
    {
        $s=$this->scope();$r=$this->fullyPaidBankLoan($s);$d=$this->bankClosurePayload($r['id']);$this->db()->update('agency_membership',['roles'=>json_encode(['manager'])],['id'=>$s['assignment']->getId()]);$this->bankUpdateRequest($r['id'],'/closure',$d);$this->assertResponseStatusCodeSame(403);
        $this->db()->update('agency_membership',['allowed_permissions'=>json_encode(['financing.schedule_manage'])],['id'=>$s['assignment']->getId()]);$this->bankUpdateRequest($r['id'],'/closure',$d);$this->assertResponseIsSuccessful();$this->db()->update('agency_membership',['denied_permissions'=>json_encode(['financing.schedule_manage'])],['id'=>$s['assignment']->getId()]);$this->bankUpdateRequest($r['id'],'/closure',$d);$this->assertResponseStatusCodeSame(403);
    }
    public function testBankClosureAuditFailureRollsBackConfirmationWithoutTouchingPaidCash(): void
    {
        $s=$this->scope();$r=$this->fullyPaidBankLoan($s);$d=$this->bankClosurePayload($r['id']);$em=self::getContainer()->get('doctrine')->getManager();$user=$em->find(\App\Entity\Utilisateur::class,$s['user']->getId());$em->getEventManager()->addEventListener(['onFlush'],new class{public function onFlush(\Doctrine\ORM\Event\OnFlushEventArgs $e):void{foreach($e->getObjectManager()->getUnitOfWork()->getScheduledEntityInsertions() as $x)if($x instanceof \App\Entity\ActivityLog&&$x->getEntityType()==='VehicleBankClosure')throw new \RuntimeException('Bank closure audit unavailable');}});
        $request=\Symfony\Component\HttpFoundation\Request::create('/close','POST',server:['HTTP_X_COMPANY_ID'=>$s['company']->getId(),'HTTP_X_AGENCY_ID'=>$s['agency']->getId()],content:json_encode($d));try{self::getContainer()->get(\App\Service\WorkspaceVehicleBankFinancing::class)->closeBankFinancing($user,$request,$r['id']);$this->fail('Audit failure ignored');}catch(\RuntimeException $e){$this->assertSame('Bank closure audit unavailable',$e->getMessage());}$this->assertSame(0,(int)$this->db()->fetchOne('SELECT COUNT(*) FROM vehicle_bank_closure'));$this->assertSame(1,(int)$this->db()->fetchOne('SELECT COUNT(*) FROM vehicle_bank_payment'));$this->assertSame('10200.00',$this->db()->fetchOne('SELECT SUM(amount) FROM financial_account_entry WHERE account_id=?',[$r['account']]));
    }
    #[DataProvider('corruptBankClosures')]
    public function testBankClosureCorruptionBlocksReadAndHistoricalRetry(string $kind): void
    {
        $s=$this->scope();$r=$this->fullyPaidBankLoan($s);$d=$this->bankClosurePayload($r['id']);$this->bankUpdateRequest($r['id'],'/closure',$d);$this->assertResponseIsSuccessful();$id=$this->body()['id'];if($kind==='scope')$this->db()->update('vehicle_bank_closure',['bureau_id'=>$s['other']->getId()],['id'=>$id]);else{$p=$d['reviewedClosure'];$p['totalPaidAmount']='1.00';$this->db()->update('vehicle_bank_closure',['reviewed_closure'=>json_encode($p)],['id'=>$id]);}
        foreach(['/api/workspaces/vehicle-financing/'.$r['id'],'/api/workspaces/vehicle-financing/'.$r['id'].'/payments'] as $path){$this->httpClient->request('GET',$path);$this->assertResponseStatusCodeSame(409);}$this->bankUpdateRequest($r['id'],'/closure',$d);$this->assertResponseStatusCodeSame(409);
    }
    public static function corruptBankClosures(): iterable{yield ['scope'];yield ['snapshot'];}
    public function testBankClosureOriginalAgencySurvivesVehicleTransferAndArchive(): void
    {
        $s=$this->scope('accountant',true);$r=$this->fullyPaidBankLoan($s);$d=$this->bankClosurePayload($r['id']);$this->db()->executeStatement('UPDATE voiture SET bureau_id=?,immatriculation=?,deleted_at=UTC_TIMESTAMP() WHERE id=?',[$s['other']->getId(),'NEW-PRIVATE-REG',$s['vehicle']->getId()]);$this->bankUpdateRequest($r['id'],'/closure',$d);$this->assertResponseIsSuccessful();$this->assertSame($s['agency']->getId(),$this->body()['agencyId']);$this->httpClient->setServerParameter('HTTP_X_AGENCY_ID',(string)$s['other']->getId());$this->bankUpdateRequest($r['id'],'/closure',$d);$this->assertResponseStatusCodeSame(404);
    }
    public function testBankClosureMigrationCannotDiscardAcceptedConfirmation(): void
    {
        $s=$this->scope();$r=$this->fullyPaidBankLoan($s);$d=$this->bankClosurePayload($r['id']);$this->bankUpdateRequest($r['id'],'/closure',$d);$this->assertResponseIsSuccessful();require_once dirname(__DIR__,2).'/src/Migrations/Version20261230140740.php';$m=new \DoctrineMigrations\Version20261230140740($this->db(),new \Psr\Log\NullLogger());$this->expectException(\Doctrine\Migrations\Exception\AbortMigration::class);$m->down(new \Doctrine\DBAL\Schema\Schema());
    }

    private function zeroBankPayload(int $id,array $extra=[]): array
    {
        $d=array_replace(['expectedVersion'=>1,'scheduleInput'=>['bankConfirmedZero'=>true],'zeroObligationConfirmation'=>['bankReference'=>'BANK-ZERO-2026-001','confirmedAt'=>'2026-12-02T13:00:00Z','confirmedZeroObligation'=>true]],$extra);$this->bankUpdateRequest($id,'/schedule-preview',$d);$this->assertResponseIsSuccessful();return $d+['reviewedSchedule'=>$this->body(),'requestKey'=>'bank-zero-table-request-001','reason'=>'Bank confirms no remaining obligation after actual early payout'];
    }
    public function testBankZeroRestatementPreservesActualPaidAndRequiresSeparateClosure(): void
    {
        $s=$this->scope();$r=$this->recordedBankPayment($s);$id=$r['financingId'];$d=$this->zeroBankPayload($id);$before=[];foreach(['vehicle_bank_payment','financial_account_entry','paiement','depense'] as $t)$before[$t]=$this->db()->fetchOne('SELECT COUNT(*) FROM '.$t);$this->bankUpdateRequest($id,'/schedule',$d);$this->assertResponseIsSuccessful();$v=$this->body();$this->assertSame(2,$v['schedule']['version']);$this->assertSame([],$v['schedule']['installments']);$this->assertSame('0.00',$v['schedule']['totalScheduledAmount']);$this->assertSame('BANK-ZERO-2026-001',$v['schedule']['zeroObligationConfirmation']['bankReference']);$this->bankUpdateRequest($id,'/schedule',$d);$this->assertResponseIsSuccessful();$this->assertSame($v,$this->body());
        $this->httpClient->request('GET','/api/workspaces/vehicle-financing/'.$id);$this->assertResponseIsSuccessful();$this->assertSame('1000.00',$this->body()['repayment']['totalPaidAmount']);$this->assertSame('0.00',$this->body()['repayment']['outstandingBankObligation']);$this->assertFalse($this->body()['repayment']['financingClosed']);$this->assertFalse($this->body()['repayment']['awaitingBankScheduleUpdate']);
        $close=$this->bankClosurePayload($id,['expectedScheduleVersion'=>2]);$this->bankUpdateRequest($id,'/closure',$close);$this->assertResponseIsSuccessful();$this->assertTrue($this->body()['financingClosed']);$this->bankUpdateRequest($id,'/early-payments',$r['input']);$this->assertResponseIsSuccessful();$this->assertSame($r['payment'],$this->body());foreach($before as $t=>$n)$this->assertSame($n,$this->db()->fetchOne('SELECT COUNT(*) FROM '.$t));
    }
    public function testBankZeroRestatementCannotStartFinancingWithoutActualPaymentOrBankReference(): void
    {
        $s=$this->scope();$id=$this->createBankFinancing($s)['id'];$input=['expectedVersion'=>1,'scheduleInput'=>['bankConfirmedZero'=>true]];$this->bankUpdateRequest($id,'/schedule-preview',$input);$this->assertResponseStatusCodeSame(422);$input['zeroObligationConfirmation']=['bankReference'=>'BANK-ZERO','confirmedAt'=>'2026-12-02T13:00:00Z','confirmedZeroObligation'=>true];$this->bankUpdateRequest($id,'/schedule-preview',$input);$this->assertResponseStatusCodeSame(409);
        $this->httpClient->request('POST','/api/workspaces/vehicle-financing/schedule-preview',server:['CONTENT_TYPE'=>'application/json'],content:json_encode(['vehicleId'=>$s['vehicle']->getId(),'bankConfirmedZero'=>true]));$this->assertResponseIsSuccessful();$review=$this->body();$d=['vehicleId'=>$s['vehicle']->getId(),'bankName'=>'Bank reference','scheduleInput'=>['bankConfirmedZero'=>true],'reviewedSchedule'=>$review,'requestKey'=>'invalid-zero-initial-loan','reason'=>'Cannot replace actual initial financing with zero'];$this->saveFinancing($d);$this->assertResponseStatusCodeSame(422);$this->assertSame(1,(int)$this->db()->fetchOne('SELECT COUNT(*) FROM vehicle_bank_financing'));
    }
    public function testBankZeroRestatementRejectsChangedConfirmationOnRetryAndForgedReview(): void
    {
        $s=$this->scope();$r=$this->recordedBankPayment($s);$id=$r['financingId'];$d=$this->zeroBankPayload($id);$bad=$d;$bad['reviewedSchedule']['zeroObligationConfirmation']['bankReference']='FORGED';$this->bankUpdateRequest($id,'/schedule',$bad);$this->assertResponseStatusCodeSame(409);$this->bankUpdateRequest($id,'/schedule',$d);$this->assertResponseIsSuccessful();$bad=$d;$bad['zeroObligationConfirmation']['bankReference']='CHANGED-AFTER-ACCEPTANCE';$this->bankUpdateRequest($id,'/schedule',$bad);$this->assertResponseStatusCodeSame(409);$this->assertSame(2,(int)$this->db()->fetchOne('SELECT COUNT(*) FROM vehicle_bank_schedule_version'));
    }
    #[DataProvider('invalidBankZeroConfirmations')]
    public function testBankZeroRestatementRequiresValidActualBankConfirmation(array $confirmation,int $status): void
    {
        $s=$this->scope();$r=$this->recordedBankPayment($s);$this->bankUpdateRequest($r['financingId'],'/schedule-preview',['expectedVersion'=>1,'scheduleInput'=>['bankConfirmedZero'=>true],'zeroObligationConfirmation'=>$confirmation]);$this->assertResponseStatusCodeSame($status);$this->assertSame(1,(int)$this->db()->fetchOne('SELECT COUNT(*) FROM vehicle_bank_schedule_version'));
    }
    public static function invalidBankZeroConfirmations(): iterable
    {
        yield [['bankReference'=>'','confirmedAt'=>'2026-12-02T13:00:00Z','confirmedZeroObligation'=>true],422];yield [['bankReference'=>'BANK','confirmedAt'=>'2099-01-01T00:00:00Z','confirmedZeroObligation'=>true],422];yield [['bankReference'=>'BANK','confirmedAt'=>'2026-12-02T13:00:00Z','confirmedZeroObligation'=>false],422];yield [['bankReference'=>'BANK','confirmedAt'=>'2026-11-01T00:00:00Z','confirmedZeroObligation'=>true],409];
    }
    public function testBankZeroRestatementCorruptConfirmationCannotBeDisplayedAsSettled(): void
    {
        $s=$this->scope();$r=$this->recordedBankPayment($s);$id=$r['financingId'];$d=$this->zeroBankPayload($id);$this->bankUpdateRequest($id,'/schedule',$d);$this->assertResponseIsSuccessful();$v=$this->body()['schedule']['id'];$p=json_decode($this->db()->fetchOne('SELECT snapshot FROM vehicle_bank_schedule_version WHERE id=?',[$v]),true);$p['zeroObligationConfirmation']['bankReference']='';$this->db()->update('vehicle_bank_schedule_version',['snapshot'=>json_encode($p)],['id'=>$v]);$this->httpClient->request('GET','/api/workspaces/vehicle-financing/'.$id);$this->assertResponseStatusCodeSame(409);$this->bankUpdateRequest($id,'/schedule',$d);$this->assertResponseStatusCodeSame(409);
    }

    private function bankInstallmentLoan(array $s): array
    {
        $rows=[['dueDate'=>'2026-01-31','amount'=>'3000.00'],['dueDate'=>'2027-01-31','amount'=>'2000.00']];$this->httpClient->request('POST','/api/workspaces/vehicle-financing/schedule-preview',server:['CONTENT_TYPE'=>'application/json'],content:json_encode(['vehicleId'=>$s['vehicle']->getId(),'rows'=>$rows]));$this->assertResponseIsSuccessful();$d=['vehicleId'=>$s['vehicle']->getId(),'bankName'=>'Bank installment source','scheduleInput'=>['rows'=>$rows],'reviewedSchedule'=>$this->body(),'requestKey'=>'installment-financing-001','reason'=>'Actual bank supplied installment table'];$this->saveFinancing($d);$this->assertResponseIsSuccessful();$id=$this->body()['id'];$account=$this->bankPaymentAccount($s,'10000.00');$this->permitBankPayment($s);return compact('id','account');
    }
    private function installmentPayload(int $id,int $account,int $sequence=1,string $amount='1000.00',int $version=1,string $key='installment-payout-001'): array
    {
        $d=['expectedScheduleVersion'=>$version,'accountId'=>$account,'installmentSequence'=>$sequence,'amount'=>$amount,'paidAt'=>'2026-12-01T13:00:00Z'];$this->bankUpdateRequest($id,'/installment-payment-preview',$d);$this->assertResponseIsSuccessful();return $d+['requestKey'=>$key,'reason'=>'Actual selected bank installment payment','confirmedActualPayment'=>true,'reviewedProposal'=>$this->body()];
    }
    private function installmentRows(int $id): array
    {
        $this->httpClient->request('GET','/api/workspaces/vehicle-financing/'.$id.'/installments');$this->assertResponseIsSuccessful();return $this->body();
    }
    public function testBankInstallmentPartialPaymentTracksSelectedRowAndKeepsCashOnce(): void
    {
        $s=$this->scope();$r=$this->bankInstallmentLoan($s);$d=$this->installmentPayload($r['id'],$r['account']);$this->assertSame('3000.00',$d['reviewedProposal']['currentInstallmentOutstanding']);$this->bankUpdateRequest($r['id'],'/installment-payments',$d);$this->assertResponseIsSuccessful();$first=$this->body();$this->assertSame('installment',$first['paymentType']);$this->assertSame(1,$first['installmentSequence']);$b=$this->installmentRows($r['id']);$this->assertSame('1000.00',$b['items'][0]['paidAmount']);$this->assertSame('2000.00',$b['items'][0]['remainingAmount']);$this->assertSame('partial',$b['items'][0]['status']);$this->assertTrue($b['items'][0]['overdue']);$this->assertSame('0.00',$b['items'][1]['paidAmount']);$this->assertSame('2000.00',$b['items'][1]['remainingAmount']);$this->assertSame('4000.00',$b['currentRepayment']['outstandingBankObligation']);
        $next=$this->installmentPayload($r['id'],$r['account'],amount:'2000.00',key:'installment-payout-002');$this->bankUpdateRequest($r['id'],'/installment-payments',$next);$this->assertResponseIsSuccessful();$b=$this->installmentRows($r['id']);$this->assertSame('paid',$b['items'][0]['status']);$this->assertSame('3000.00',$b['items'][0]['paidAmount']);$this->assertSame('0.00',$b['items'][0]['remainingAmount']);$this->assertFalse($b['items'][0]['overdue']);$this->bankUpdateRequest($r['id'],'/installment-payments',$d);$this->assertResponseIsSuccessful();$this->assertSame($first,$this->body());$this->assertSame('7000.00',$this->db()->fetchOne('SELECT SUM(amount) FROM financial_account_entry WHERE account_id=?',[$r['account']]));$this->assertSame(0,(int)$this->db()->fetchOne('SELECT COUNT(*) FROM depense'));
    }
    public function testBankInstallmentBankRevisesOnlyRemainingPortionAndPreservesEarlierPaid1000(): void
    {
        $s=$this->scope();$r=$this->bankInstallmentLoan($s);$id=$r['id'];$d=$this->installmentPayload($id,$r['account']);$this->bankUpdateRequest($id,'/installment-payments',$d);$this->assertResponseIsSuccessful();$input=['expectedVersion'=>1,'scheduleInput'=>['rows'=>[['dueDate'=>'2027-04-15','amount'=>'1500.00'],['dueDate'=>'2027-01-31','amount'=>'2000.00']]],'installmentOrigins'=>[['scheduleVersion'=>1,'sequence'=>1],['scheduleVersion'=>1,'sequence'=>2]]];$this->bankUpdateRequest($id,'/schedule-preview',$input);$this->assertResponseIsSuccessful();$update=$input+['reviewedSchedule'=>$this->body(),'requestKey'=>'partial-bank-remaining-001','reason'=>'Bank confirms remaining1500 instead of2000, without another payment'];$count=$this->db()->fetchOne('SELECT COUNT(*) FROM financial_account_entry');$this->bankUpdateRequest($id,'/schedule',$update);$this->assertResponseIsSuccessful();$this->assertSame($count,$this->db()->fetchOne('SELECT COUNT(*) FROM financial_account_entry'));
        $b=$this->installmentRows($id);$line=$b['items'][0];$this->assertSame('3000.00',$line['originalBankAmount']);$this->assertSame('1000.00',$line['paidAmount']);$this->assertSame('1500.00',$line['remainingAmount']);$this->assertSame('2027-04-15',$line['dueDate']);$this->assertSame('partial',$line['status']);$this->assertFalse($line['overdue']);$this->assertSame('3500.00',$b['currentRepayment']['outstandingBankObligation']);
        $next=$this->installmentPayload($id,$r['account'],amount:'500.00',version:2,key:'after-bank-partial-revision');$this->assertSame(['scheduleVersion'=>1,'sequence'=>1],$next['reviewedProposal']['sourceInstallmentOrigin']);$this->bankUpdateRequest($id,'/installment-payments',$next);$this->assertResponseIsSuccessful();$b=$this->installmentRows($id);$this->assertSame('1500.00',$b['items'][0]['paidAmount']);$this->assertSame('1000.00',$b['items'][0]['remainingAmount']);$this->assertSame('3000.00',$b['currentRepayment']['outstandingBankObligation']);$this->bankUpdateRequest($id,'/installment-payments',$d);$this->assertResponseIsSuccessful();
    }
    public function testBankInstallmentEarlyPayoutNeverAutomaticallyAllocatesToRows(): void
    {
        $s=$this->scope();$r=$this->bankInstallmentLoan($s);$d=$this->actualBankPayload($r['id'],$r['account']);$this->bankUpdateRequest($r['id'],'/early-payments',$d);$this->assertResponseIsSuccessful();$this->assertSame('early',$this->body()['paymentType']);$this->assertNull($this->body()['installmentSequence']);$b=$this->installmentRows($r['id']);$this->assertSame('0.00',$b['items'][0]['paidAmount']);$this->assertSame('3000.00',$b['items'][0]['remainingAmount']);$this->assertSame('0.00',$b['items'][1]['paidAmount']);$this->assertSame('4000.00',$b['currentRepayment']['outstandingBankObligation']);$this->assertTrue($b['currentRepayment']['awaitingBankScheduleUpdate']);
    }

    public function testBankInstallmentRejectsOverpaymentMissingRowsAndForgedAllocation(): void
    {
        $s=$this->scope();$r=$this->bankInstallmentLoan($s);$input=['expectedScheduleVersion'=>1,'accountId'=>$r['account'],'installmentSequence'=>1,'amount'=>'3001.00','paidAt'=>'2026-12-01T13:00:00Z'];$this->bankUpdateRequest($r['id'],'/installment-payment-preview',$input);$this->assertResponseStatusCodeSame(409);$input['amount']='1000.00';$input['installmentSequence']=3;$this->bankUpdateRequest($r['id'],'/installment-payment-preview',$input);$this->assertResponseStatusCodeSame(422);$input['installmentSequence']='1';$this->bankUpdateRequest($r['id'],'/installment-payment-preview',$input);$this->assertResponseStatusCodeSame(422);$input['installmentSequence']=1;$this->bankUpdateRequest($r['id'],'/early-payment-preview',$input);$this->assertResponseStatusCodeSame(422);
        $d=$this->installmentPayload($r['id'],$r['account']);$bad=$d;$bad['reviewedProposal']['sourceInstallmentOrigin']['sequence']=2;$this->bankUpdateRequest($r['id'],'/installment-payments',$bad);$this->assertResponseStatusCodeSame(409);$bad=$d;$bad['confirmedActualPayment']=false;$this->bankUpdateRequest($r['id'],'/installment-payments',$bad);$this->assertResponseStatusCodeSame(422);$this->assertSame(0,(int)$this->db()->fetchOne('SELECT COUNT(*) FROM vehicle_bank_payment'));
    }
    public function testBankInstallmentCannotDropPartialOrDuplicateItsOriginDuringBankUpdate(): void
    {
        $s=$this->scope();$r=$this->bankInstallmentLoan($s);$id=$r['id'];$d=$this->installmentPayload($id,$r['account']);$this->bankUpdateRequest($id,'/installment-payments',$d);$this->assertResponseIsSuccessful();$input=['expectedVersion'=>1,'scheduleInput'=>['rows'=>[['dueDate'=>'2027-01-31','amount'=>'1500.00'],['dueDate'=>'2027-02-28','amount'=>'2000.00']]]];$this->bankUpdateRequest($id,'/schedule-preview',$input);$this->assertResponseStatusCodeSame(409);
        $input['installmentOrigins']=[['scheduleVersion'=>1,'sequence'=>1],['scheduleVersion'=>1,'sequence'=>1]];$this->bankUpdateRequest($id,'/schedule-preview',$input);$this->assertResponseStatusCodeSame(409);$input['installmentOrigins'][1]=['scheduleVersion'=>2,'sequence'=>2];$this->bankUpdateRequest($id,'/schedule-preview',$input);$this->assertResponseStatusCodeSame(422);
        $input=['expectedVersion'=>1,'scheduleInput'=>['rows'=>[['dueDate'=>'2027-01-31','amount'=>'2000.00']]],'installmentOrigins'=>[['scheduleVersion'=>1,'sequence'=>2]]];$this->bankUpdateRequest($id,'/schedule-preview',$input);$this->assertResponseStatusCodeSame(409);$this->assertSame(1,(int)$this->db()->fetchOne('SELECT COUNT(*) FROM vehicle_bank_schedule_version'));
    }
    public function testBankInstallmentFullyPaidRowCannotBeReopenedAndRemainsInHistoryWhenOmitted(): void
    {
        $s=$this->scope();$r=$this->bankInstallmentLoan($s);$id=$r['id'];$d=$this->installmentPayload($id,$r['account'],amount:'3000.00');$this->bankUpdateRequest($id,'/installment-payments',$d);$this->assertResponseIsSuccessful();$input=['expectedVersion'=>1,'scheduleInput'=>['rows'=>[['dueDate'=>'2027-01-31','amount'=>'100.00'],['dueDate'=>'2027-02-28','amount'=>'2000.00']]],'installmentOrigins'=>[['scheduleVersion'=>1,'sequence'=>1],['scheduleVersion'=>1,'sequence'=>2]]];$this->bankUpdateRequest($id,'/schedule-preview',$input);$this->assertResponseStatusCodeSame(409);
        $input=['expectedVersion'=>1,'scheduleInput'=>['rows'=>[['dueDate'=>'2027-02-28','amount'=>'1800.00']]],'installmentOrigins'=>[['scheduleVersion'=>1,'sequence'=>2]]];$this->bankUpdateRequest($id,'/schedule-preview',$input);$this->assertResponseIsSuccessful();$update=$input+['reviewedSchedule'=>$this->body(),'requestKey'=>'bank-only-unpaid-rows','reason'=>'Bank table now lists only remaining installments'];$this->bankUpdateRequest($id,'/schedule',$update);$this->assertResponseIsSuccessful();$b=$this->installmentRows($id);$this->assertCount(1,$b['items']);$this->assertSame('1800.00',$b['items'][0]['remainingAmount']);$this->assertSame(['scheduleVersion'=>1,'sequence'=>2],$b['items'][0]['origin']);$this->assertCount(1,$b['historicalInstallments']);$this->assertSame('3000.00',$b['historicalInstallments'][0]['paidAmount']);$this->assertSame(['scheduleVersion'=>1,'sequence'=>1],$b['historicalInstallments'][0]['origin']);
    }
    public function testBankInstallmentStaleReviewCannotDuplicateCashAndLinksCannotChangeOnRetry(): void
    {
        $s=$this->scope();$r=$this->bankInstallmentLoan($s);$id=$r['id'];$d=$this->installmentPayload($id,$r['account']);$this->bankUpdateRequest($id,'/installment-payments',$d);$this->assertResponseIsSuccessful();$first=$this->body();$bad=$d;$bad['requestKey']='another-stale-line-payment';$this->bankUpdateRequest($id,'/installment-payments',$bad);$this->assertResponseStatusCodeSame(409);$bad=$d;$bad['installmentSequence']=2;$this->bankUpdateRequest($id,'/installment-payments',$bad);$this->assertResponseStatusCodeSame(409);$this->bankUpdateRequest($id,'/installment-payments',$d);$this->assertResponseIsSuccessful();$this->assertSame($first,$this->body());$this->assertSame('9000.00',$this->db()->fetchOne('SELECT SUM(amount) FROM financial_account_entry WHERE account_id=?',[$r['account']]));
    }
    public function testBankInstallmentIndependentPermissionsAndOriginalAgencyScope(): void
    {
        $s=$this->scope('accountant',true);$r=$this->bankInstallmentLoan($s);$d=$this->installmentPayload($r['id'],$r['account']);$this->db()->update('agency_membership',['allowed_permissions'=>'[]'],['id'=>$s['assignment']->getId()]);$this->bankUpdateRequest($r['id'],'/installment-payments',$d);$this->assertResponseStatusCodeSame(403);$this->installmentRows($r['id']);
        $this->permitBankPayment($s);$this->db()->update('agency_membership',['roles'=>json_encode(['employee'])],['id'=>$s['assignment']->getId()]);$this->bankUpdateRequest($r['id'],'/installment-payments',$d);$this->assertResponseIsSuccessful();$this->installmentRows($r['id']);$this->db()->executeStatement('UPDATE voiture SET bureau_id=?,deleted_at=UTC_TIMESTAMP(),immatriculation=? WHERE id=?',[$s['other']->getId(),'PRIVATE-NEW-CAR-REG',$s['vehicle']->getId()]);$b=$this->installmentRows($r['id']);$this->assertSame('1000.00',$b['items'][0]['paidAmount']);$this->httpClient->setServerParameter('HTTP_X_AGENCY_ID',(string)$s['other']->getId());$this->httpClient->request('GET','/api/workspaces/vehicle-financing/'.$r['id'].'/installments');$this->assertResponseStatusCodeSame(404);
    }
    public function testBankInstallmentAuditFailureRollsBackRowAndGlobalCash(): void
    {
        $s=$this->scope();$r=$this->bankInstallmentLoan($s);$d=$this->installmentPayload($r['id'],$r['account']);$em=self::getContainer()->get('doctrine')->getManager();$user=$em->find(\App\Entity\Utilisateur::class,$s['user']->getId());$em->getEventManager()->addEventListener(['onFlush'],new class{public function onFlush(\Doctrine\ORM\Event\OnFlushEventArgs $e):void{foreach($e->getObjectManager()->getUnitOfWork()->getScheduledEntityInsertions() as $x)if($x instanceof \App\Entity\ActivityLog&&$x->getEntityType()==='VehicleBankPayment')throw new \RuntimeException('Installment payout audit unavailable');}});$request=\Symfony\Component\HttpFoundation\Request::create('/installment','POST',server:['HTTP_X_COMPANY_ID'=>$s['company']->getId(),'HTTP_X_AGENCY_ID'=>$s['agency']->getId()],content:json_encode($d));
        try{self::getContainer()->get(\App\Service\WorkspaceVehicleBankPayments::class)->record($user,$request,$r['id'],true);$this->fail('Audit failure ignored');}catch(\RuntimeException $e){$this->assertSame('Installment payout audit unavailable',$e->getMessage());}$this->assertSame(0,(int)$this->db()->fetchOne('SELECT COUNT(*) FROM vehicle_bank_payment'));$this->assertSame('10000.00',$this->db()->fetchOne('SELECT SUM(amount) FROM financial_account_entry WHERE account_id=?',[$r['account']]));
    }
    public function testBankInstallmentZeroRestatementPreservesPaidLineHistoryAndCanClose(): void
    {
        $s=$this->scope();$r=$this->bankInstallmentLoan($s);$id=$r['id'];$d=$this->installmentPayload($id,$r['account']);$this->bankUpdateRequest($id,'/installment-payments',$d);$this->assertResponseIsSuccessful();$zero=$this->zeroBankPayload($id);$this->bankUpdateRequest($id,'/schedule',$zero);$this->assertResponseIsSuccessful();$b=$this->installmentRows($id);$this->assertSame([],$b['items']);$this->assertCount(1,$b['historicalInstallments']);$this->assertSame('1000.00',$b['historicalInstallments'][0]['paidAmount']);$this->assertSame('0.00',$b['currentRepayment']['outstandingBankObligation']);$close=$this->bankClosurePayload($id,['expectedScheduleVersion'=>2]);$this->bankUpdateRequest($id,'/closure',$close);$this->assertResponseIsSuccessful();$this->assertTrue($this->body()['financingClosed']);$this->assertSame(1,(int)$this->db()->fetchOne('SELECT COUNT(*) FROM vehicle_bank_payment'));
    }
    #[DataProvider('corruptInstallmentProofs')]
    public function testBankInstallmentCorruptAllocationCannotBeDisplayedOrRetried(string $kind): void
    {
        $s=$this->scope();$r=$this->bankInstallmentLoan($s);$id=$r['id'];$d=$this->installmentPayload($id,$r['account']);$this->bankUpdateRequest($id,'/installment-payments',$d);$this->assertResponseIsSuccessful();$payment=$this->body()['id'];if($kind==='sequence')$this->db()->update('vehicle_bank_payment',['installment_sequence'=>2],['id'=>$payment]);else{$p=$d['reviewedProposal'];$p['sourceInstallmentOrigin']['sequence']=2;$this->db()->update('vehicle_bank_payment',['reviewed_proposal'=>json_encode($p)],['id'=>$payment]);}$this->httpClient->request('GET','/api/workspaces/vehicle-financing/'.$id.'/installments');$this->assertResponseStatusCodeSame(409);$this->bankUpdateRequest($id,'/installment-payments',$d);$this->assertResponseStatusCodeSame(409);
    }
    public static function corruptInstallmentProofs(): iterable{yield ['sequence'];yield ['origin'];}
    public function testBankInstallmentAllocationMigrationCannotDiscardSelectedRow(): void
    {
        $s=$this->scope();$r=$this->bankInstallmentLoan($s);$d=$this->installmentPayload($r['id'],$r['account']);$this->bankUpdateRequest($r['id'],'/installment-payments',$d);$this->assertResponseIsSuccessful();require_once dirname(__DIR__,2).'/src/Migrations/Version20261230141940.php';$m=new \DoctrineMigrations\Version20261230141940($this->db(),new \Psr\Log\NullLogger());$this->expectException(\Doctrine\Migrations\Exception\AbortMigration::class);$m->down(new \Doctrine\DBAL\Schema\Schema());
    }

    public function testBankInstallmentStableOriginSurvivesTwoBankRevisionsAndOldRetries(): void
    {
        $s=$this->scope();$r=$this->bankInstallmentLoan($s);$id=$r['id'];$first=$this->installmentPayload($id,$r['account']);$this->bankUpdateRequest($id,'/installment-payments',$first);$this->assertResponseIsSuccessful();$original=$this->body();
        foreach([[1,'1500.00','500.00'],[2,'900.00','100.00']] as [$version,$bankRemaining,$pay]){
            $input=['expectedVersion'=>$version,'scheduleInput'=>['rows'=>[['dueDate'=>'2027-05-15','amount'=>$bankRemaining],['dueDate'=>'2027-01-31','amount'=>'2000.00']]],'installmentOrigins'=>[['scheduleVersion'=>$version,'sequence'=>1],['scheduleVersion'=>$version,'sequence'=>2]]];$this->bankUpdateRequest($id,'/schedule-preview',$input);$this->assertResponseIsSuccessful();$update=$input+['reviewedSchedule'=>$this->body(),'requestKey'=>'stable-bank-revision-'.$version,'reason'=>'Bank confirmed updated remaining amounts'];$this->assertSame(['scheduleVersion'=>1,'sequence'=>1],$update['reviewedSchedule']['installmentOrigins'][0]);$this->bankUpdateRequest($id,'/schedule',$update);$this->assertResponseIsSuccessful();
            $next=$this->installmentPayload($id,$r['account'],amount:$pay,version:$version+1,key:'stable-row-payout-'.$version);$this->bankUpdateRequest($id,'/installment-payments',$next);$this->assertResponseIsSuccessful();$bad=$update;$bad['installmentOrigins'][0]['sequence']=2;$this->bankUpdateRequest($id,'/schedule',$bad);$this->assertResponseStatusCodeSame(409);$this->bankUpdateRequest($id,'/schedule',$update);$this->assertResponseIsSuccessful();
        }
        $b=$this->installmentRows($id);$this->assertSame(3,$b['scheduleVersion']);$this->assertSame('1600.00',$b['items'][0]['paidAmount']);$this->assertSame('800.00',$b['items'][0]['remainingAmount']);$this->assertSame('2800.00',$b['currentRepayment']['outstandingBankObligation']);$this->assertSame('8400.00',$this->db()->fetchOne('SELECT SUM(amount) FROM financial_account_entry WHERE account_id=?',[$r['account']]));$this->bankUpdateRequest($id,'/installment-payments',$first);$this->assertResponseIsSuccessful();$this->assertSame($original,$this->body());
    }
    public function testBankInstallmentSharedSourceUsesOtherAgencyOpeningWithoutGlobalBalanceDisclosure(): void
    {
        $s=$this->scope('accountant',true);$r=$this->bankInstallmentLoan($s);$this->httpClient->setServerParameter('HTTP_X_AGENCY_ID',(string)$s['other']->getId());$this->httpClient->request('POST','/api/shared-bank-accounts',server:['CONTENT_TYPE'=>'application/json'],content:json_encode(['requestKey'=>'shared-installment-funds','name'=>'Bank funds opened in other agency','openingAmount'=>'5000.00','openedAt'=>'2026-01-01T00:00:00Z','reason'=>'Actual shared company bank funds','agencyIds'=>[$s['agency']->getId(),$s['other']->getId()]]));$this->assertResponseIsSuccessful();$bank=$this->body()['id'];$source=(int)$this->db()->fetchOne('SELECT id FROM financial_account WHERE shared_bank_id=? AND bureau_id=?',[$bank,$s['agency']->getId()]);$this->httpClient->setServerParameter('HTTP_X_AGENCY_ID',(string)$s['agency']->getId());$d=$this->installmentPayload($r['id'],$source);$this->assertNull($d['reviewedProposal']['accountBalance']);$this->assertTrue($d['reviewedProposal']['accountBalanceHidden']);$this->bankUpdateRequest($r['id'],'/installment-payments',$d);$this->assertResponseIsSuccessful();$this->assertSame($s['agency']->getId(),$this->body()['agencyId']);$this->assertArrayNotHasKey('accountBalance',$this->body());$this->assertSame('4000.00',$this->db()->fetchOne('SELECT SUM(e.amount) FROM financial_account_entry e JOIN financial_account a ON a.id=e.account_id WHERE a.shared_bank_id=?',[$bank]));$this->assertSame('-1000.00',$this->db()->fetchOne('SELECT SUM(amount) FROM financial_account_entry WHERE account_id=?',[$source]));$b=$this->installmentRows($r['id']);$this->assertSame('1000.00',$b['items'][0]['paidAmount']);$this->assertSame('2000.00',$b['items'][0]['remainingAmount']);$this->assertSame('4000.00',$b['currentRepayment']['outstandingBankObligation']);
    }

    public function testBankInstallmentMigrationKeepsEarlierPayoutAndBankSnapshotShapesReadable(): void
    {
        $s=$this->scope();$r=$this->recordedBankPayment($s);$id=$r['financingId'];$update=$this->updatedBankPayload($id);$this->bankUpdateRequest($id,'/schedule',$update);$this->assertResponseIsSuccessful();$v=$this->body()['schedule']['id'];$oldReview=$r['input']['reviewedProposal'];unset($oldReview['paymentType']);$this->db()->update('vehicle_bank_payment',['reviewed_proposal'=>json_encode($oldReview)],['id'=>$r['payment']['id']]);$oldBank=$update['reviewedSchedule'];unset($oldBank['installmentOrigins'],$oldBank['installmentOriginsInput']);$this->db()->update('vehicle_bank_schedule_version',['snapshot'=>json_encode($oldBank)],['id'=>$v]);
        $this->httpClient->request('GET','/api/workspaces/vehicle-financing/'.$id);$this->assertResponseIsSuccessful();$this->assertSame('1000.00',$this->body()['repayment']['totalPaidAmount']);$this->assertSame('3200.00',$this->body()['repayment']['outstandingBankObligation']);$input=$r['input'];$input['reviewedProposal']=$oldReview;$this->bankUpdateRequest($id,'/early-payments',$input);$this->assertResponseIsSuccessful();$this->assertSame($r['payment']['id'],$this->body()['id']);$this->assertSame('early',$this->body()['paymentType']);$this->assertNull($this->body()['installmentSequence']);$this->assertSame(1,(int)$this->db()->fetchOne('SELECT COUNT(*) FROM vehicle_bank_payment'));$b=$this->installmentRows($id);$this->assertSame('0.00',$b['items'][0]['paidAmount']);
    }
    public function testBankPayoutPickersGiveNarrowDelegatesOnlyNecessaryOwnedMetadataWithoutWrites(): void
    {
        $s=$this->scope();$d=$this->financedPurchasePayload($s);$this->saveFinancing($d);$this->assertResponseIsSuccessful();$f=$this->body();$account=$this->bankPaymentAccount($s);$this->permitBankPayment($s);$this->db()->update('agency_membership',['roles'=>json_encode(['employee'])],['id'=>$s['assignment']->getId()]);
        $before=[];foreach(['financial_account_entry','vehicle_bank_payment','vehicle_bank_schedule_version','activity_log'] as $t)$before[$t]=$this->db()->fetchOne('SELECT COUNT(*) FROM '.$t);
        $this->httpClient->request('GET','/api/workspaces/vehicle-financing/payment-sources?vehicleId='.$s['vehicle']->getId());$this->assertResponseIsSuccessful();$b=$this->body();$this->assertSame(1,$b['total']);$r=$b['items'][0];$this->assertSame($f['id'],$r['financingId']);$this->assertSame('29800.00',$r['outstandingBankObligation']);$this->assertArrayNotHasKey('financingBasis',$r);$this->assertArrayNotHasKey('reason',$r);$this->assertSame(['financingId','vehicleId','companyId','agencyId','vehicleRegistration','bankName','contractReference','scheduleVersion','paymentSequence','outstandingBankObligation','financingClosed'],array_keys($r));$this->assertTrue($b['readOnly']);$this->assertFalse($b['paymentRecorded']);$this->assertSame('0.00',$b['newCashMovement']);$this->assertStringContainsString('no-store',$this->httpClient->getResponse()->headers->get('Cache-Control'));
        $this->httpClient->request('GET','/api/workspaces/vehicle-financing/'.$f['id'].'/payment-options');$this->assertResponseIsSuccessful();$b=$this->body();$this->assertSame($f['id'],$b['financingId']);$this->assertSame([['id'=>$account,'name'=>'Payment source','kind'=>'bank']],$b['items']);$this->assertSame('0.00',$b['newCashMovement']);
        $this->httpClient->request('GET','/api/financial-accounts');$this->assertResponseStatusCodeSame(403);$this->httpClient->request('GET','/api/workspaces/vehicle-financing');$this->assertResponseStatusCodeSame(403);foreach($before as $t=>$n)$this->assertSame($n,$this->db()->fetchOne('SELECT COUNT(*) FROM '.$t));
    }
    public function testBankPayoutPickersRetainOriginalScopeAndExcludeOtherAgencySourcesAndArchivedAccounts(): void
    {
        $s=$this->scope('accountant',true);$first=$this->createBankFinancing($s);$account=$this->bankPaymentAccount($s);$archived=$this->bankPaymentAccount($s,requestKey:'picker-archived-account');$otherAccount=$this->bankPaymentAccount($s,other:true);$this->db()->update('financial_account',['archived_at'=>'2026-12-01 00:00:00'],['id'=>$archived]);$this->permitBankPayment($s);
        $this->httpClient->setServerParameter('HTTP_X_AGENCY_ID',(string)$s['other']->getId());$o=$s;$o['vehicle']=$s['otherVehicle'];$d=$this->financingPayload($o);$d['requestKey']='picker-other-bank-source';$this->saveFinancing($d);$this->assertResponseIsSuccessful();$other=$this->body()['id'];$this->httpClient->setServerParameter('HTTP_X_AGENCY_ID',(string)$s['agency']->getId());
        $this->db()->executeStatement('UPDATE voiture SET bureau_id=?,deleted_at=UTC_TIMESTAMP(),immatriculation=? WHERE id=?',[$s['other']->getId(),'PRIVATE-TRANSFER-REG',$s['vehicle']->getId()]);$this->httpClient->request('GET','/api/workspaces/vehicle-financing/payment-sources');$this->assertResponseIsSuccessful();$b=$this->body();$this->assertSame(1,$b['total']);$this->assertSame($first['id'],$b['items'][0]['financingId']);$this->assertSame('BANK-LOCAL',$b['items'][0]['vehicleRegistration']);$this->assertStringNotContainsString('PRIVATE-TRANSFER-REG',$this->httpClient->getResponse()->getContent());
        $this->httpClient->request('GET','/api/workspaces/vehicle-financing/payment-sources?vehicleId='.$s['otherVehicle']->getId());$this->assertResponseIsSuccessful();$this->assertSame([],$this->body()['items']);$this->httpClient->request('GET','/api/workspaces/vehicle-financing/'.$first['id'].'/payment-options');$this->assertResponseIsSuccessful();$this->assertSame([$account],array_column($this->body()['items'],'id'));$this->assertNotContains($otherAccount,array_column($this->body()['items'],'id'));$this->httpClient->request('GET','/api/workspaces/vehicle-financing/'.$other.'/payment-options');$this->assertResponseStatusCodeSame(404);
    }
    public function testBankPayoutPickerPermissionsAndStrictPaginationDoNotExpandNativeFinancialAccess(): void
    {
        $s=$this->scope('accountant',true);$f=$this->createBankFinancing($s);$this->bankPaymentAccount($s);$this->bankPaymentAccount($s,requestKey:'picker-second-page-account');$this->permitBankPayment($s);$paths=['/api/workspaces/vehicle-financing/payment-sources','/api/workspaces/vehicle-financing/'.$f['id'].'/payment-options'];
        foreach(['financing.payment_record','vehicle.view'] as $grant){$this->db()->update('agency_membership',['denied_permissions'=>json_encode([$grant])],['id'=>$s['assignment']->getId()]);foreach($paths as $path){$this->httpClient->request('GET',$path);$this->assertResponseStatusCodeSame(403);}}$this->db()->update('agency_membership',['denied_permissions'=>'[]'],['id'=>$s['assignment']->getId()]);
        foreach($paths as $path)foreach(['page=0','limit=51','page[]=1','search=private'] as $query){$this->httpClient->request('GET',$path.'?'.$query);$this->assertResponseStatusCodeSame(422);}$this->httpClient->request('GET',$paths[1].'?page=2&limit=1');$this->assertResponseIsSuccessful();$this->assertSame(2,$this->body()['total']);$this->assertCount(1,$this->body()['items']);$this->assertSame(2,$this->body()['page']);
        foreach(['vehicleId[]=1','vehicleId=0','vehicleId=2147483648'] as $query){$this->httpClient->request('GET',$paths[0].'?'.$query);$this->assertResponseStatusCodeSame(422);}
    }
    public function testBankPayoutPickerSharedSourceShowsOnlyItsLocalAccountLabel(): void
    {
        $s=$this->scope('accountant',true);$f=$this->createBankFinancing($s);$this->permitBankPayment($s);$this->httpClient->setServerParameter('HTTP_X_AGENCY_ID',(string)$s['other']->getId());$this->httpClient->request('POST','/api/shared-bank-accounts',server:['CONTENT_TYPE'=>'application/json'],content:json_encode(['requestKey'=>'picker-shared-bank-funds','name'=>'Shared bank','openingAmount'=>'5000.00','openedAt'=>'2026-01-01T00:00:00Z','reason'=>'Actual bank funds','agencyIds'=>[$s['agency']->getId(),$s['other']->getId()]]));$this->assertResponseIsSuccessful();$bank=$this->body()['id'];$source=(int)$this->db()->fetchOne('SELECT id FROM financial_account WHERE shared_bank_id=? AND bureau_id=?',[$bank,$s['agency']->getId()]);$this->httpClient->setServerParameter('HTTP_X_AGENCY_ID',(string)$s['agency']->getId());$this->httpClient->request('GET','/api/workspaces/vehicle-financing/'.$f['id'].'/payment-options');$this->assertResponseIsSuccessful();$this->assertSame([$source],array_column($this->body()['items'],'id'));$this->assertSame(['id','name','kind'],array_keys($this->body()['items'][0]));$this->assertStringNotContainsString('5000.00',$this->httpClient->getResponse()->getContent());$this->assertArrayNotHasKey('sharedBankId',$this->body()['items'][0]);
    }
    public function testBankPayoutPickersRejectCorruptActualPaymentEvidenceWithoutPartialMetadata(): void
    {
        $s=$this->scope();$r=$this->recordedBankPayment($s);$this->db()->update('financial_account_entry',['amount'=>'-1.00'],['id'=>$r['payment']['ledgerEntryId']]);foreach(['/api/workspaces/vehicle-financing/payment-sources','/api/workspaces/vehicle-financing/'.$r['financingId'].'/payment-options'] as $path){$this->httpClient->request('GET',$path);$this->assertResponseStatusCodeSame(409);$this->assertArrayNotHasKey('items',$this->body());}
    }
    public function testBankPayoutPickerKeepsZeroObligationVisibleButCannotOfferAnotherPaymentAccount(): void
    {
        $s=$this->scope();$r=$this->recordedBankPayment($s);$d=$this->zeroBankPayload($r['financingId']);$this->bankUpdateRequest($r['financingId'],'/schedule',$d);$this->assertResponseIsSuccessful();$this->httpClient->request('GET','/api/workspaces/vehicle-financing/payment-sources');$this->assertResponseIsSuccessful();$this->assertSame('0.00',$this->body()['items'][0]['outstandingBankObligation']);$this->assertFalse($this->body()['items'][0]['financingClosed']);$this->httpClient->request('GET','/api/workspaces/vehicle-financing/'.$r['financingId'].'/payment-options');$this->assertResponseStatusCodeSame(409);
    }

}
