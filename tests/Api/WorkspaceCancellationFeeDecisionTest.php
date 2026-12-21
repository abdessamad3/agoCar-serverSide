<?php

declare(strict_types=1);
namespace App\Tests\Api;

use App\Entity\ActivityLog;
use App\Entity\RentalPolicy;
use App\Entity\Utilisateur;
use App\Tests\Support\WorkspaceFixtures;
use PHPUnit\Framework\Attributes\DataProvider;
use Symfony\Component\HttpFoundation\Request;

final class WorkspaceCancellationFeeDecisionTest extends ApiTestCase
{
    use WorkspaceFixtures;

    private function post(string $url, array $data): void
    {
        $this->httpClient->request('POST', $url, server: ['CONTENT_TYPE'=>'application/json'], content: json_encode((object)$data));
    }
    private function body(): array { return json_decode($this->httpClient->getResponse()->getContent(), true); }
    private function scope(bool $owner = true, string $fee = '500.00', string $initiator = 'customer'): array
    {
        $company=$this->company('Fees');$agency=$this->agency($company,'Local');$other=$this->company('Foreign');$foreign=$this->agency($other,'Foreign agency');
        $user=$this->makeUser('fees@test.local',['ROLE_USER'],$foreign);$member=$this->member($company,$user,$owner);$assignment=$this->assign($member,$agency,['manager']);
        $client=$this->makeClientEntity('Fee customer');$client->setBureau($agency);$fc=$this->makeClientEntity('Foreign');$fc->setBureau($foreign);
        $car=$this->makeVoiture($agency,'FEE-LOCAL');$car->setPrixJour('300.00');$foreignCar=$this->makeVoiture($foreign,'FEE-FOREIGN');
        $r=$this->makeReservation($car,$client,'pending');$fr=$this->makeReservation($foreignCar,$fc);
        $r->setBureau($agency)->setWorkspaceDraftVersion(1)->setPrixParJour('300.00')->setTotal('0.00')->setMontantPaye('0.00')
            ->setDateDebut(new \DateTimeImmutable('2030-01-10 10:00'))->setDateFin(new \DateTimeImmutable('2030-01-12 10:00'));
        $policy=new RentalPolicy($company);$policy->setPlatformValues(['cancellationRulesEnabled'=>true,'cancellationFeeValue'=>$fee]);$this->em->persist($policy);$this->em->flush();
        $this->authenticate($this->token($user));$this->httpClient->setServerParameter('HTTP_X_COMPANY_ID',(string)$company->getId());$this->httpClient->setServerParameter('HTTP_X_AGENCY_ID',(string)$agency->getId());
        $url='/api/reservation/'.$r->getId();$this->post($url.'/pricing-preview',['expectedVersion'=>1]);$this->assertResponseIsSuccessful();$quote=$this->body();
        $this->post($url.'/accept-price',['expectedVersion'=>1,'reviewedQuote'=>$quote,'reason'=>'Accept price']);$this->assertResponseIsSuccessful();$price=$this->body()['id'];
        $this->post($url.'/follow-ups',['expectedVersion'=>2,'outcome'=>'customer_approved','acceptedPriceId'=>$price]);$this->assertResponseStatusCodeSame(201);$decision=$this->body()['id'];
        $this->post($url.'/confirm',['expectedVersion'=>3,'acceptedPriceId'=>$price,'customerDecisionId'=>$decision,'reason'=>'Confirm']);$this->assertResponseIsSuccessful();
        $this->post($url.'/cancel',['expectedVersion'=>4,'initiator'=>$initiator,'reason'=>'Customer called']);$this->assertResponseIsSuccessful();$cancellation=$this->body()['id'];
        return compact('company','agency','foreign','user','member','assignment','client','car','r','fr','price','cancellation');
    }
    private function payload(array $s, array $extra = []): array
    {
        return array_replace(['expectedVersion'=>5,'cancellationId'=>$s['cancellation'],'action'=>'approve','reason'=>'Owner reviewed the agreed fee'],$extra);
    }
    private function decide(array $s, array $extra = []): void
    {
        $this->post('/api/reservation/'.$s['r']->getId().'/cancellation-fee-decision',$this->payload($s,$extra));
    }
    public function testApprovalCreatesOneSeparateFeeDebtAndPreservesRentalAndCashHistory(): void
    {
        $s=$this->scope();$proof=$this->db()->fetchAssociative('SELECT * FROM rental_cancellation');$price=$this->db()->fetchOne('SELECT snapshot FROM rental_price_acceptance WHERE id = ?',[$s['price']]);
        $this->httpClient->request('GET','/api/client/debtors');$this->assertSame([],$this->data());
        $this->decide($s);$this->assertResponseIsSuccessful();$d=$this->body();$this->assertSame('500.00',$d['outstandingFeeDebt']);$this->assertTrue($d['feeDebtPosted']);$this->assertFalse($d['cashRefundRecorded']);$this->assertSame(6,$d['requestVersion']);
        $this->assertSame(['total'=>'0.00','montant_paye'=>'0.00','reservation_status'=>'annulee','workspace_draft_version'=>6],$this->db()->fetchAssociative('SELECT total,montant_paye,reservation_status,workspace_draft_version FROM reservation WHERE id = ?',[$s['r']->getId()]));
        $this->assertSame($proof,$this->db()->fetchAssociative('SELECT * FROM rental_cancellation'));$this->assertSame($price,$this->db()->fetchOne('SELECT snapshot FROM rental_price_acceptance WHERE id = ?',[$s['price']]));$this->assertSame(0,(int)$this->db()->fetchOne('SELECT COUNT(*) FROM paiement'));
        foreach(['/api/client/debtors','/api/client?hasDebt=true'] as $path){$this->httpClient->request('GET',$path);$this->assertResponseIsSuccessful();$rows=$this->data();$this->assertSame([$s['client']->getId()],array_column($rows,'id'));$this->assertSame(500.0,(float)$rows[0]['outstandingDebt']);$this->assertSame(500.0,(float)$rows[0]['cancellationFeeDebt']);}
        $this->httpClient->request('GET','/api/client/'.$s['client']->getId());$this->assertResponseIsSuccessful();$this->assertSame(500.0,(float)$this->body()['outstandingDebt']);$this->assertSame(500.0,(float)$this->body()['cancellationFeeDebt']);
        $this->httpClient->request('GET','/api/reservation/'.$s['r']->getId());$this->assertResponseIsSuccessful();$this->assertSame($d,$this->body()['cancellationFeeDecision']);$this->assertSame('0.00',$this->body()['total']);
    }
    public function testWaiverKeepsAssessmentHistoryWithoutDebtOrPayment(): void
    {
        $s=$this->scope();$this->decide($s,['action'=>'waive','reason'=>'Owner waived the remaining fee']);$this->assertResponseIsSuccessful();$this->assertSame('500.00',$this->body()['assessedAmount']);$this->assertSame('0.00',$this->body()['approvedAmount']);$this->assertFalse($this->body()['feeDebtPosted']);
        $this->httpClient->request('GET','/api/client/debtors');$this->assertSame([],$this->data());$this->assertSame(0,(int)$this->db()->fetchOne('SELECT COUNT(*) FROM paiement'));
        $assessment=json_decode($this->db()->fetchOne('SELECT assessment FROM rental_cancellation'),true);$this->assertSame('500.00',$assessment['calculatedFee']);
    }
    public function testOrdinaryRentalDebtAndFeeAreCountedOnceInAllCustomerReads(): void
    {
        $s=$this->scope();$this->decide($s);$this->assertResponseIsSuccessful();
        $row=$this->db()->fetchAssociative('SELECT * FROM reservation WHERE id = ?',[$s['r']->getId()]);unset($row['id']);$row['workspace_draft_version']=null;$row['reservation_status']='confirmed';$row['total']='200.00';$row['active_price_acceptance_id']=null;$this->db()->insert('reservation',$row);
        $this->httpClient->request('GET','/api/client/debtors');$this->assertResponseIsSuccessful();$this->assertSame(700.0,(float)$this->data()[0]['outstandingDebt']);$this->assertSame(500.0,(float)$this->data()[0]['cancellationFeeDebt']);$this->assertSame(700.0,(float)$this->body()['meta']['grandTotal']);
    }
    public function testManagerNeedsPlatformGrantAndRevocationPreventsRetry(): void
    {
        $s=$this->scope(false);$this->decide($s);$this->assertResponseStatusCodeSame(403);
        $this->db()->update('agency_membership',['allowed_permissions'=>json_encode(['rental.cancellation_fee_decide'])],['id'=>$s['assignment']->getId()]);$this->decide($s);$this->assertResponseIsSuccessful();
        $this->db()->update('agency_membership',['denied_permissions'=>json_encode(['rental.cancellation_fee_decide'])],['id'=>$s['assignment']->getId()]);$this->decide($s);$this->assertResponseStatusCodeSame(403);
    }
    public function testExplicitAccountantGrantDoesNotNeedCancellationOrRefundAuthority(): void
    {
        $s=$this->scope(false);$this->db()->update('agency_membership',['roles'=>json_encode(['accountant']),'allowed_permissions'=>json_encode(['rental.cancellation_fee_decide'])],['id'=>$s['assignment']->getId()]);$this->decide($s);$this->assertResponseIsSuccessful();$this->assertFalse($this->body()['cashRefundRecorded']);
    }
    #[DataProvider('requiredPermissions')]
    public function testEveryDenialPreventsDecision(string $permission): void
    {
        $s=$this->scope();$this->db()->update('agency_membership',['denied_permissions'=>json_encode([$permission])],['id'=>$s['assignment']->getId()]);$this->decide($s);$this->assertResponseStatusCodeSame(403);$this->assertSame(0,(int)$this->db()->fetchOne('SELECT COUNT(*) FROM rental_cancellation_fee_decision'));
    }
    public static function requiredPermissions(): iterable {foreach(['rental.cancellation_fee_decide','rental.view','customer.view','vehicle.view','pricing.view','policy.view','report.financial_view'] as $p)yield [$p];}
    public function testExactRetryDoesNotPostDebtOrAuditTwiceAndChangedDecisionConflicts(): void
    {
        $s=$this->scope();$this->decide($s);$this->assertResponseIsSuccessful();$first=$this->body();$audit=(int)$this->db()->fetchOne('SELECT COUNT(*) FROM activity_log');$this->decide($s);$this->assertResponseIsSuccessful();$this->assertSame($first,$this->body());$this->assertSame($audit,(int)$this->db()->fetchOne('SELECT COUNT(*) FROM activity_log'));$this->assertSame(1,(int)$this->db()->fetchOne('SELECT COUNT(*) FROM rental_cancellation_fee_decision'));
        $this->decide($s,['action'=>'waive']);$this->assertResponseStatusCodeSame(409);
        $this->db()->update('company_membership',['active'=>0],['id'=>$s['member']->getId()]);$this->decide($s);$this->assertResponseStatusCodeSame(404);
    }
    #[DataProvider('badInputs')]
    public function testAuthorityAndAmountsCannotBeInjected(array $extra,int $status): void
    {
        $s=$this->scope();$this->decide($s,$extra);$this->assertResponseStatusCodeSame($status);
    }
    public static function badInputs(): iterable
    {
        yield [['expectedVersion'=>4],409];yield [['expectedVersion'=>'5'],422];yield [['cancellationId'=>999999],409];yield [['cancellationId'=>'1'],422];yield [['action'=>'partial'],422];yield [['reason'=>''],422];yield [['reason'=>str_repeat('a',1001)],422];yield [['approvedAmount'=>'1.00'],422];yield [['refundAmount'=>'500.00'],422];yield [['companyId'=>1],422];
    }
    public function testMissingVersionAndForeignRecordAreRejected(): void
    {
        $s=$this->scope();$data=$this->payload($s);unset($data['expectedVersion']);$this->post('/api/reservation/'.$s['r']->getId().'/cancellation-fee-decision',$data);$this->assertResponseStatusCodeSame(428);$s['r']=$s['fr'];$this->decide($s);$this->assertResponseStatusCodeSame(404);
    }
    #[DataProvider('unsupportedStates')]
    public function testPaymentDeliveryOrInconsistentEvidenceRequiresSeparateReview(string $kind): void
    {
        $s=$this->scope();
        if($kind==='paid')$this->db()->update('reservation',['montant_paye'=>'1.00'],['id'=>$s['r']->getId()]);
        elseif($kind==='payment')$this->db()->insert('paiement',['reservation_id'=>$s['r']->getId(),'montant'=>'0.00','date_paiement'=>'2026-01-01','cree_au'=>'2026-01-01','statut'=>'pending']);
        elseif($kind==='delivery')$this->db()->insert('vehicle_delivery',['reservation_id'=>$s['r']->getId(),'cree_au'=>'2026-01-01']);
        elseif($kind==='geometry')$this->db()->update('reservation',['lieu_retour'=>'Changed'],['id'=>$s['r']->getId()]);
        elseif($kind==='active_price')$this->db()->update('reservation',['active_price_acceptance_id'=>null],['id'=>$s['r']->getId()]);
        else $this->db()->update('rental_cancellation',['assessment'=>json_encode(['calculatedFee'=>'501.00','financialReviewRequired'=>true])],['id'=>$s['cancellation']]);
        $this->decide($s);$this->assertResponseStatusCodeSame(409);$this->assertSame(0,(int)$this->db()->fetchOne('SELECT COUNT(*) FROM rental_cancellation_fee_decision'));
    }
    public static function unsupportedStates(): iterable {foreach(['paid','payment','delivery','geometry','active_price','assessment'] as $kind)yield [$kind];}
    #[DataProvider('zeroFees')]
    public function testZeroOrCompanyCancellationHasNoFeeToApprove(string $fee,string $initiator): void
    {
        $s=$this->scope(true,$fee,$initiator);$this->decide($s);$this->assertResponseStatusCodeSame(409);
    }
    public static function zeroFees(): iterable {yield ['0.00','customer'];yield ['500.00','company'];}
    public function testLaterPolicyChangesDoNotRepriceTheFrozenFee(): void
    {
        $s=$this->scope();$this->db()->update('rental_policy',['platform_values'=>json_encode(['cancellationRulesEnabled'=>false,'cancellationFeeValue'=>'0.00'])],['company_id'=>$s['company']->getId()]);$this->decide($s);$this->assertResponseIsSuccessful();$this->assertSame('500.00',$this->body()['approvedAmount']);
    }
    public function testAuditFailureRollsBackDecisionAndVersion(): void
    {
        $s=$this->scope();$em=self::getContainer()->get('doctrine')->getManager();$user=$em->find(Utilisateur::class,$s['user']->getId());
        $em->getEventManager()->addEventListener(['onFlush'],new class{public function onFlush(\Doctrine\ORM\Event\OnFlushEventArgs $e):void{foreach($e->getObjectManager()->getUnitOfWork()->getScheduledEntityInsertions() as $x)if($x instanceof ActivityLog)throw new \RuntimeException('Audit unavailable');}});
        $request=Request::create('/decision','POST',server:['HTTP_X_COMPANY_ID'=>$s['company']->getId(),'HTTP_X_AGENCY_ID'=>$s['agency']->getId()],content:json_encode($this->payload($s)));
        try{self::getContainer()->get(\App\Service\WorkspaceCancellationFeeDecision::class)->decide($user,$request,$s['r']->getId());$this->fail('Audit error ignored');}catch(\RuntimeException $e){$this->assertSame('Audit unavailable',$e->getMessage());}
        $this->assertSame(0,(int)$this->db()->fetchOne('SELECT COUNT(*) FROM rental_cancellation_fee_decision'));$this->assertSame(5,(int)$this->db()->fetchOne('SELECT workspace_draft_version FROM reservation WHERE id = ?',[$s['r']->getId()]));
    }
    #[DataProvider('hiddenDebts')]
    public function testFeeDebtCannotFollowForeignOrInconsistentRelationships(string $kind): void
    {
        $s=$this->scope();$this->decide($s);$this->assertResponseIsSuccessful();
        if($kind==='vehicle')$this->db()->update('voiture',['bureau_id'=>$s['foreign']->getId()],['id'=>$s['car']->getId()]);
        elseif($kind==='scope')$this->db()->update('rental_cancellation_fee_decision',['company_id'=>999999],['cancellation_id'=>$s['cancellation']]);
        else $this->db()->update('rental_cancellation_fee_decision',['client_id'=>999999],['cancellation_id'=>$s['cancellation']]);
        $this->httpClient->request('GET','/api/client/debtors');$this->assertResponseIsSuccessful();$this->assertSame([],$this->data());
        $this->httpClient->request('GET','/api/client?hasDebt=true');$this->assertResponseIsSuccessful();$this->assertSame([],$this->data());
    }
    public static function hiddenDebts(): iterable {yield ['vehicle'];yield ['scope'];yield ['identity'];}
    public function testFinancialDenialHidesDecisionAndCustomerDebt(): void
    {
        $s=$this->scope();$this->decide($s);$this->assertResponseIsSuccessful();$this->db()->update('agency_membership',['denied_permissions'=>json_encode(['report.financial_view'])],['id'=>$s['assignment']->getId()]);
        $this->httpClient->request('GET','/api/reservation/'.$s['r']->getId());$this->assertResponseIsSuccessful();$this->assertArrayNotHasKey('cancellationFeeDecision',$this->body());
        $this->httpClient->request('GET','/api/client/'.$s['client']->getId());$this->assertResponseIsSuccessful();$this->assertArrayNotHasKey('outstandingDebt',$this->body());$this->assertArrayNotHasKey('cancellationFeeDebt',$this->body());
    }
    #[DataProvider('committedStates')]
    public function testCurrentPaymentDeliveryVersionAndDecisionWinOverOldSnapshot(string $kind): void
    {
        $s=$this->scope();$first=$this->db();$second=\Doctrine\DBAL\DriverManager::getConnection($first->getParams());
        \App\Tests\Support\TestDatabaseGuard::assertSafe($second,'test');$em=self::getContainer()->get('doctrine')->getManager();$user=$em->find(Utilisateur::class,$s['user']->getId());$first->beginTransaction();
        try {
            $this->assertSame(5,(int)$first->fetchOne('SELECT workspace_draft_version FROM reservation WHERE id = ?',[$s['r']->getId()]));$second->beginTransaction();
            if($kind==='payment')$second->insert('paiement',['reservation_id'=>$s['r']->getId(),'montant'=>'0.00','date_paiement'=>'2026-01-01','cree_au'=>'2026-01-01','statut'=>'pending']);
            elseif($kind==='delivery')$second->insert('vehicle_delivery',['reservation_id'=>$s['r']->getId(),'cree_au'=>'2026-01-01']);
            elseif($kind==='decision'){
                $d=$this->payload($s);$second->insert('rental_cancellation_fee_decision',['cancellation_id'=>$s['cancellation'],'actor_user_id'=>$s['user']->getId(),'company_id'=>$s['company']->getId(),'bureau_id'=>$s['agency']->getId(),'source_version'=>5,'client_id'=>$s['client']->getId(),'vehicle_id'=>$s['car']->getId(),'action'=>$d['action'],'reason'=>$d['reason'],'assessed_amount'=>'500.00','approved_amount'=>'500.00','decided_at'=>'2026-12-21 12:00:00']);
                $second->update('reservation',['workspace_draft_version'=>6],['id'=>$s['r']->getId()]);
            }else $second->update('reservation',['workspace_draft_version'=>6],['id'=>$s['r']->getId()]);
            $second->commit();$this->assertSame(5,(int)$first->fetchOne('SELECT workspace_draft_version FROM reservation WHERE id = ?',[$s['r']->getId()]));
            $request=Request::create('/decision','POST',server:['HTTP_X_COMPANY_ID'=>$s['company']->getId(),'HTTP_X_AGENCY_ID'=>$s['agency']->getId()],content:json_encode($this->payload($s)));
            try{
                $result=self::getContainer()->get(\App\Service\WorkspaceCancellationFeeDecision::class)->decide($user,$request,$s['r']->getId());
                if($kind!=='decision')$this->fail('Committed blocker was missed');$this->assertSame('500.00',$result['approvedAmount']);
            }catch(\Symfony\Component\HttpKernel\Exception\ConflictHttpException $e){
                if($kind==='decision')throw $e;$this->assertStringContainsString(match($kind){'payment'=>'Payment history','delivery'=>'Delivery/return',default=>'unresolved positive'},$e->getMessage());
            }
        }finally{while($first->isTransactionActive())$first->rollBack();$second->close();}
        $this->assertSame($kind==='decision'?1:0,(int)$first->fetchOne('SELECT COUNT(*) FROM rental_cancellation_fee_decision'));
    }
    public static function committedStates(): iterable {foreach(['payment','delivery','version','decision'] as $kind)yield [$kind];}
    #[DataProvider('feeIncomeActions')]
    public function testUnpaidFeeIncomeOnlyAppearsAfterDecisionWithoutCashCollection(string $action,string $income,string $waived): void
    {
        $s=$this->scope();$this->httpClient->request('GET','/api/workspaces/cancellation-fees');$this->assertResponseIsSuccessful();$this->assertSame('0.00',$this->body()['summary']['recognizedFeeIncome']);$this->assertSame([],$this->data());
        $this->decide($s,['action'=>$action]);$this->assertResponseIsSuccessful();$this->assertSame('unpaid_fee',$this->body()['basis']);$this->httpClient->request('GET','/api/workspaces/cancellation-fees');$this->assertResponseIsSuccessful();$this->assertSame($income,$this->body()['summary']['recognizedFeeIncome']);$this->assertSame($waived,$this->body()['summary']['waivedDifferences']);$this->assertSame('0.00',$this->body()['summary']['newCashMovement']);$this->assertSame(0,(int)$this->db()->fetchOne('SELECT COUNT(*) FROM paiement'));
        $this->httpClient->request('GET','/api/reservation/'.$s['r']->getId());$this->assertResponseIsSuccessful();$this->assertSame($action==='approve'?'cancellation_fee_due':'cancelled_settled',$this->body()['paymentStatus']);
    }
    public static function feeIncomeActions(): iterable {yield ['approve','500.00','0.00'];yield ['waive','0.00','500.00'];}
    public function testUnpaidApprovedFeeCanBeCollectedWithoutCreatingRentalPrincipalPayment(): void
    {
        $s=$this->scope();$this->decide($s);$this->assertResponseIsSuccessful();$decision=$this->body()['id'];$this->post('/api/financial-accounts',['requestKey'=>'unpaid-fee-cash-001','name'=>'Cash','kind'=>'cash','openingAmount'=>'1000.00','openedAt'=>'2026-01-01T00:00:00Z','reason'=>'Existing funds']);$this->assertResponseIsSuccessful();$account=$this->body()['id'];
        $this->post('/api/reservation/'.$s['r']->getId().'/cancellation-fee-payments',['expectedVersion'=>6,'feeDecisionId'=>$decision,'requestKey'=>'unpaid-fee-receipt','accountId'=>$account,'amount'=>'500.00','receivedAt'=>gmdate('Y-m-d\TH:i:s\Z'),'reason'=>'Actual full fee payment']);$this->assertResponseIsSuccessful();$this->assertSame('0.00',$this->body()['outstandingAfterCollection']);$this->assertSame('0.00',$this->db()->fetchOne('SELECT montant_paye FROM reservation WHERE id=?',[$s['r']->getId()]));$this->assertSame(0,(int)$this->db()->fetchOne('SELECT COUNT(*) FROM paiement WHERE reservation_id=?',[$s['r']->getId()]));
        $this->httpClient->request('GET','/api/client/debtors');$this->assertResponseIsSuccessful();$this->assertSame([],$this->data());$this->httpClient->request('GET','/api/workspaces/cancellation-fees');$this->assertSame('500.00',$this->body()['summary']['recognizedFeeIncome']);$this->httpClient->request('GET','/api/financial-accounts/'.$account);$this->assertSame('1500.00',$this->body()['recordedBalance']);
    }
    public function testDowngradeCannotDiscardFeeDecisions(): void
    {
        $s=$this->scope();$this->decide($s);$this->assertResponseIsSuccessful();require_once dirname(__DIR__,2).'/src/Migrations/Version20261221152529.php';$m=new \DoctrineMigrations\Version20261221152529($this->db(),new \Psr\Log\NullLogger());$this->expectException(\Doctrine\Migrations\Exception\AbortMigration::class);$m->down(new \Doctrine\DBAL\Schema\Schema());
    }
}
