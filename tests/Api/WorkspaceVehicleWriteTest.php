<?php
declare(strict_types=1);
namespace App\Tests\Api;
use App\Entity\{ActivityLog,RentalPriceAcceptance};
use App\Service\WorkspaceVehicleWriter;
use App\Tests\Support\WorkspaceFixtures;
use PHPUnit\Framework\Attributes\DataProvider;
use Symfony\Component\HttpFoundation\Request;

final class WorkspaceVehicleWriteTest extends ApiTestCase
{
    use WorkspaceFixtures;
    private function scope(array $roles=['manager']): array
    {
        $company=$this->company('Vehicle profiles');$a=$this->agency($company,'A');$b=$this->agency($company,'B');$foreign=$this->agency($this->company('Foreign'),'Foreign');$user=$this->makeUser('vehicle-writer@test.local',['ROLE_USER'],$foreign);$member=$this->member($company,$user);$assignment=$this->assign($member,$a,$roles);$this->assign($member,$b,['mechanic']);
        $vehicle=$this->makeVoiture($a,'LOCAL-CAR');$other=$this->makeVoiture($foreign,'FOREIGN-CAR');$this->authenticate($this->token($user));$this->httpClient->setServerParameter('HTTP_X_COMPANY_ID',(string)$company->getId());$this->httpClient->setServerParameter('HTTP_X_AGENCY_ID',(string)$a->getId());return compact('company','a','b','foreign','user','member','assignment','vehicle','other');
    }
    private function payload(): array{return ['marque'=>' Dacia ','modele'=>'Sandero','annee'=>2024,'kilometrageActuel'=>15000,'typeCarburant'=>'essence','prixJour'=>'250.00','climatisation'=>true];}
    private function write(array $data,?int $id=null): void{$this->httpClient->request($id===null?'POST':'PUT','/api/workspaces/vehicles'.($id===null?'':'/'.$id),server:['CONTENT_TYPE'=>'application/json'],content:json_encode($data));}
    private function body(): array{return json_decode($this->httpClient->getResponse()->getContent(),true);}
    public function testManagerCreatesInSelectedAgencyWithoutGlobalAdminOrStoredBureauFallback(): void
    {
        $s=$this->scope();$this->write($this->payload());$this->assertResponseStatusCodeSame(201);$id=$this->body()['id'];$this->assertSame($s['company']->getId(),$this->body()['companyId']);$this->assertSame($s['a']->getId(),$this->body()['agencyId']);
        $row=$this->db()->fetchAssociative('SELECT bureau_id,cree_par_id,marque,prix_jour,voiture_status FROM voiture WHERE id=?',[$id]);$this->assertSame($s['a']->getId(),(int)$row['bureau_id']);$this->assertSame($s['user']->getId(),(int)$row['cree_par_id']);$this->assertSame('Dacia',$row['marque']);$this->assertSame('250.00',$row['prix_jour']);$this->assertSame('brouillon',$row['voiture_status']);
        $log=$this->db()->fetchAssociative("SELECT bureau_id,user_id FROM activity_log WHERE entity_type='Voiture' AND entity_id=?",[$id]);$this->assertSame($s['a']->getId(),(int)$log['bureau_id']);$this->assertSame($s['user']->getId(),(int)$log['user_id']);$this->assertStringContainsString('no-store',$this->httpClient->getResponse()->headers->get('Cache-Control'));
    }
    public function testForeignRecordAndAgencySelectionCannotBeOverriddenInBodyOrQuery(): void
    {
        $s=$this->scope();$this->write(['couleur'=>'red'],$s['other']->getId());$this->assertResponseStatusCodeSame(404);$this->write($this->payload()+['bureauId'=>$s['foreign']->getId()]);$this->assertResponseStatusCodeSame(422);
        $this->httpClient->setServerParameter('HTTP_X_AGENCY_ID','');$this->write($this->payload());$this->assertResponseStatusCodeSame(400);$this->assertSame(0,(int)$this->db()->fetchOne("SELECT COUNT(*) FROM activity_log WHERE entity_type='Voiture'"));
    }
    public function testRoleAndPricingDenialsAreSeparateFromBasicMetadataAuthority(): void
    {
        $s=$this->scope();$this->db()->update('agency_membership',['denied_permissions'=>'["pricing.manage"]'],['id'=>$s['assignment']->getId()]);$this->write(['prixJour'=>'999.00'],$s['vehicle']->getId());$this->assertResponseStatusCodeSame(403);$this->write(['couleur'=>'red'],$s['vehicle']->getId());$this->assertResponseIsSuccessful();$this->assertSame('250.00',$this->db()->fetchOne('SELECT prix_jour FROM voiture WHERE id=?',[$s['vehicle']->getId()]));
        $this->db()->update('agency_membership',['denied_permissions'=>'["vehicle.update"]'],['id'=>$s['assignment']->getId()]);$this->write(['couleur'=>'blue'],$s['vehicle']->getId());$this->assertResponseStatusCodeSame(403);$this->assertSame('red',$this->db()->fetchOne('SELECT couleur FROM voiture WHERE id=?',[$s['vehicle']->getId()]));
    }
    public function testEmployeeCannotCreateByGlobalLegacyRouteOrCreateNewVehicleWithoutGrant(): void
    {
        $s=$this->scope(['employee']);$this->write($this->payload());$this->assertResponseStatusCodeSame(403);$this->httpClient->request('POST','/api/voiture');$this->assertResponseStatusCodeSame(403);$this->assertSame(2,(int)$this->db()->fetchOne('SELECT COUNT(*) FROM voiture'));
    }
    public function testOtherAssignedAgencyDoesNotInheritManagerWrites(): void
    {
        $s=$this->scope();$this->httpClient->setServerParameter('HTTP_X_AGENCY_ID',(string)$s['b']->getId());$this->write($this->payload());$this->assertResponseStatusCodeSame(403);
    }
    public function testRateChangePreservesExistingRentalAndAcceptedQuoteEvidence(): void
    {
        $s=$this->scope();$client=$this->makeClientEntity('Original customer');$client->setBureau($s['a']);$this->em->flush();$rental=$this->makeReservation($s['vehicle'],$client);$snapshot=['reservationId'=>$rental->getId(),'draftVersion'=>1,'quote'=>['estimatedTotal'=>'500.00','currency'=>'MAD']];$accepted=new RentalPriceAcceptance($rental,$s['user']->getId(),$s['company']->getId(),$s['a']->getId(),'Original agreement',$snapshot);$rental->recordPriceAcceptance($accepted);$this->em->persist($accepted);$this->em->flush();
        $before=$this->db()->fetchAssociative('SELECT prix_par_jour,total,montant_paye,reservation_status FROM reservation WHERE id=?',[$rental->getId()]);$saved=$this->db()->fetchAssociative('SELECT * FROM rental_price_acceptance WHERE id=?',[$accepted->getId()]);
        $this->write(['prixJour'=>'999.99'],$s['vehicle']->getId());$this->assertResponseIsSuccessful();$this->assertSame('999.99',$this->db()->fetchOne('SELECT prix_jour FROM voiture WHERE id=?',[$s['vehicle']->getId()]));$this->assertSame($before,$this->db()->fetchAssociative('SELECT prix_par_jour,total,montant_paye,reservation_status FROM reservation WHERE id=?',[$rental->getId()]));$this->assertSame($saved,$this->db()->fetchAssociative('SELECT * FROM rental_price_acceptance WHERE id=?',[$accepted->getId()]));$this->assertSame(0,(int)$this->db()->fetchOne('SELECT COUNT(*) FROM financial_account_entry'));
    }
    public function testNoOpUpdateDoesNotDuplicateAuditOrChangeStatus(): void
    {
        $s=$this->scope();$this->write(['couleur'=>'red'],$s['vehicle']->getId());$this->assertResponseIsSuccessful();$stamp=$this->db()->fetchOne('SELECT edit_au FROM voiture WHERE id=?',[$s['vehicle']->getId()]);$this->write(['couleur'=>'red'],$s['vehicle']->getId());$this->assertResponseIsSuccessful();$this->assertSame($stamp,$this->db()->fetchOne('SELECT edit_au FROM voiture WHERE id=?',[$s['vehicle']->getId()]));$this->assertSame(1,(int)$this->db()->fetchOne("SELECT COUNT(*) FROM activity_log WHERE entity_type='Voiture'"));$this->assertSame('disponible',$this->db()->fetchOne('SELECT voiture_status FROM voiture WHERE id=?',[$s['vehicle']->getId()]));
    }
    public function testTechnicalFieldsRoundTripThroughScopedDetailWithoutChangingRates(): void
    {
        $s=$this->scope();$this->write(['vin'=>'TECH-VIN','portes'=>4,'puissanceCv'=>8,'places'=>5,'climatisation'=>false],$s['vehicle']->getId());$this->assertResponseIsSuccessful();$this->httpClient->request('GET','/api/voiture/'.$s['vehicle']->getId());$this->assertResponseIsSuccessful();$row=$this->body();$this->assertSame('TECH-VIN',$row['vin']);$this->assertSame(4,$row['portes']);$this->assertSame(8,$row['puissanceCv']);$this->assertFalse($row['climatisation']);$this->assertSame('250.00',$row['prixJour']);
    }
    public function testRetiredProfileCannotBeChangedThroughGenericWriter(): void
    {
        $s=$this->scope();foreach(['vendu','archive','decommissioned'] as $status){$this->db()->update('voiture',['voiture_status'=>$status],['id'=>$s['vehicle']->getId()]);$this->write(['couleur'=>'red'],$s['vehicle']->getId());$this->assertResponseStatusCodeSame(409);}$this->assertSame(0,(int)$this->db()->fetchOne("SELECT COUNT(*) FROM activity_log WHERE entity_type='Voiture'"));
    }
    public static function invalid(): array
    {
        return [['annee','2024'],['annee',0],['kilometrageActuel',-1],['climatisation','true'],['prixJour',12.345],['prixJour','-1.00'],['prixJour','100000000.00'],['marque',null],['modele',''],['typeCarburant',false],['vin',"bad\0vin"],['voitureStatus','disponible'],['creePar',9],['image','public.jpg'],['prixAchat','10000.00']];
    }
    #[DataProvider('invalid')]
    public function testInvalidOrOwnedFieldsNeverMutateFleet(string $field,mixed $value): void
    {
        $s=$this->scope();$this->write(array_replace($this->payload(),[$field=>$value]));$this->assertResponseStatusCodeSame(422);$this->assertSame(2,(int)$this->db()->fetchOne('SELECT COUNT(*) FROM voiture'));$this->assertSame(0,(int)$this->db()->fetchOne("SELECT COUNT(*) FROM activity_log WHERE entity_type='Voiture'"));
    }
    public static function auditCases(): array{return [[false],[true]];}
    #[DataProvider('auditCases')]
    public function testAuditFailureRollsBackProfileChange(bool $creating): void
    {
        $s=$this->scope();$this->em->getEventManager()->addEventListener(['onFlush'],new class{public function onFlush(\Doctrine\ORM\Event\OnFlushEventArgs $event):void{foreach($event->getObjectManager()->getUnitOfWork()->getScheduledEntityInsertions() as $row)if($row instanceof ActivityLog&&$row->getEntityType()==='Voiture')throw new \RuntimeException('Vehicle audit unavailable');}});
        $request=Request::create('/api/workspaces/vehicles'.($creating?'':'/'.$s['vehicle']->getId()),$creating?'POST':'PUT',content:json_encode($creating?$this->payload():['couleur'=>'red']));$request->headers->set('X-Company-ID',(string)$s['company']->getId());$request->headers->set('X-Agency-ID',(string)$s['a']->getId());
        try{self::getContainer()->get(WorkspaceVehicleWriter::class)->save($s['user'],$request,$creating?null:$s['vehicle']->getId());$this->fail('Missing audit accepted');}catch(\RuntimeException $error){$this->assertSame('Vehicle audit unavailable',$error->getMessage());}$this->assertNull($this->db()->fetchOne('SELECT couleur FROM voiture WHERE id=?',[$s['vehicle']->getId()]));$this->assertSame(2,(int)$this->db()->fetchOne('SELECT COUNT(*) FROM voiture'));$this->assertSame(0,(int)$this->db()->fetchOne("SELECT COUNT(*) FROM activity_log WHERE entity_type='Voiture'"));
    }
    public function testLockedAuthorizationSeesPermissionRevocationAfterAnOlderRepeatableReadSnapshot(): void
    {
        $s=$this->scope();$first=$this->db();$second=\Doctrine\DBAL\DriverManager::getConnection($first->getParams());\App\Tests\Support\TestDatabaseGuard::assertSafe($second,'test');$first->beginTransaction();
        try{
            $first->fetchOne('SELECT denied_permissions FROM agency_membership WHERE id=?',[$s['assignment']->getId()]);$second->update('agency_membership',['denied_permissions'=>'["vehicle.update"]'],['id'=>$s['assignment']->getId()]);
            $request=Request::create('/api/workspaces/vehicles/'.$s['vehicle']->getId(),'PUT',content:json_encode(['couleur'=>'red']));$request->headers->set('X-Company-ID',(string)$s['company']->getId());$request->headers->set('X-Agency-ID',(string)$s['a']->getId());
            try{self::getContainer()->get(WorkspaceVehicleWriter::class)->save($s['user'],$request,$s['vehicle']->getId());$this->fail('Revoked write accepted');}catch(\Symfony\Component\HttpKernel\Exception\AccessDeniedHttpException){$this->assertNull($second->fetchOne('SELECT couleur FROM voiture WHERE id=?',[$s['vehicle']->getId()]));$this->assertSame(0,(int)$second->fetchOne("SELECT COUNT(*) FROM activity_log WHERE entity_type='Voiture'"));}
        }finally{if($first->isTransactionActive())$first->rollBack();$second->close();}
    }
}
