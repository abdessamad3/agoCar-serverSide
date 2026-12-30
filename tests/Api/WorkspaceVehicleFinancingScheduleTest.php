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
}
