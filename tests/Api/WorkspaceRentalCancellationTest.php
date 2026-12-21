<?php

declare(strict_types=1);
namespace App\Tests\Api;
use App\Entity\ActivityLog;
use App\Entity\RentalPolicy;
use App\Entity\Reservation;
use App\Entity\VehicleDelivery;
use App\Tests\Support\WorkspaceFixtures;
use PHPUnit\Framework\Attributes\DataProvider;
use Symfony\Component\HttpFoundation\Request;

final class WorkspaceRentalCancellationTest extends ApiTestCase
{
    use WorkspaceFixtures;
    private function scope(string $stage = 'confirmed', array $feePolicy = [], array $roles = ['manager']): array
    {
        $company = $this->company('A'); $agency = $this->agency($company, 'A1'); $other = $this->company('B'); $foreign = $this->agency($other, 'B1');
        $user = $this->makeUser('cancel@test.local', ['ROLE_USER'], $foreign); $member = $this->member($company, $user); $assignment = $this->assign($member, $agency, $roles);
        $client = $this->makeClientEntity('Local'); $client->setBureau($agency); $fc = $this->makeClientEntity('Foreign'); $fc->setBureau($foreign);
        $car = $this->makeVoiture($agency, 'CANCEL-LOCAL'); $car->setPrixJour('300.00'); $foreignCar = $this->makeVoiture($foreign, 'CANCEL-FOREIGN');
        $r = $this->makeReservation($car, $client, 'pending'); $fr = $this->makeReservation($foreignCar, $fc);
        $r->setBureau($agency)->setWorkspaceDraftVersion(1)->setPrixParJour('300.00')->setTotal('0.00')->setMontantPaye('0.00')
            ->setDateDebut(new \DateTimeImmutable('2030-01-10 10:00'))->setDateFin(new \DateTimeImmutable('2030-01-12 10:00'));
        if ($feePolicy) { $p = new RentalPolicy($company); $p->setPlatformValues($feePolicy); $this->em->persist($p); }
        $this->em->flush(); $this->authenticate($this->token($user)); $this->httpClient->setServerParameter('HTTP_X_COMPANY_ID', (string) $company->getId()); $this->httpClient->setServerParameter('HTTP_X_AGENCY_ID', (string) $agency->getId());
        $version = 1; $price = null; $decision = null;
        if ($stage !== 'unpriced') {
            $this->post('/api/reservation/'.$r->getId().'/pricing-preview', ['expectedVersion' => 1]); $this->assertResponseIsSuccessful(); $review = $this->body();
            $this->post('/api/reservation/'.$r->getId().'/accept-price', ['expectedVersion' => 1, 'reviewedQuote' => $review, 'reason' => 'Review rental terms']); $this->assertResponseIsSuccessful(); $price = $this->body()['id'];
            $this->post('/api/reservation/'.$r->getId().'/follow-ups', ['expectedVersion' => 2, 'outcome' => 'customer_approved', 'acceptedPriceId' => $price]); $this->assertResponseStatusCodeSame(201); $decision = $this->body()['id']; $version = 3;
            if ($stage === 'confirmed') {
                $this->post('/api/reservation/'.$r->getId().'/confirm', ['expectedVersion' => 3, 'acceptedPriceId' => $price, 'customerDecisionId' => $decision, 'reason' => 'Confirm booking']); $this->assertResponseIsSuccessful(); $version = 4;
            } elseif ($stage === 'review') {
                $this->post('/api/reservation/'.$r->getId().'/revise-agreement', ['expectedVersion' => 3, 'acceptedPriceId' => $price, 'reason' => 'Reopen terms', 'changes' => []]); $this->assertResponseIsSuccessful(); $version = 4;
            }
        }
        return compact('company','agency','foreign','user','member','assignment','client','car','r','fr','price','decision','version');
    }
    private function post(string $url, array $data): void { $this->httpClient->request('POST', $url, server: ['CONTENT_TYPE' => 'application/json'], content: json_encode((object) $data)); }
    private function body(): array { return json_decode($this->httpClient->getResponse()->getContent(), true); }
    private function payload(array $s): array { return ['expectedVersion' => $s['version'], 'initiator' => 'customer', 'reason' => 'Customer cancelled before delivery']; }
    private function cancel(array $s, array $overrides = []): void { $this->post('/api/reservation/'.$s['r']->getId().'/cancel', array_replace($this->payload($s), $overrides)); }
    public function testConfirmedCancellationFreesAvailabilityWithoutRefundOrDeletingAgreement(): void
    {
        $s = $this->scope(); $original = $this->db()->fetchOne('SELECT snapshot FROM rental_price_acceptance WHERE id = ?', [$s['price']]); $car = $this->db()->fetchAssociative('SELECT voiture_status, reservation_status FROM voiture WHERE id = ?', [$s['car']->getId()]);
        $this->cancel($s); $this->assertResponseIsSuccessful(); $proof = $this->body(); $this->assertSame('cancelled', $proof['status']); $this->assertSame('600.00', $proof['originalPostedTotal']); $this->assertSame('0.00', $proof['calculatedFee']); $this->assertFalse($proof['cashRefundRecorded']);
        $this->assertSame(['reservation_status' => 'annulee', 'workspace_draft_version' => 5, 'total' => '0.00', 'montant_paye' => '0.00'], $this->db()->fetchAssociative('SELECT reservation_status, workspace_draft_version, total, montant_paye FROM reservation WHERE id = ?', [$s['r']->getId()]));
        $this->assertSame($original, $this->db()->fetchOne('SELECT snapshot FROM rental_price_acceptance WHERE id = ?', [$s['price']])); $this->assertSame(0, (int) $this->db()->fetchOne('SELECT COUNT(*) FROM paiement'));
        $this->assertSame($car, $this->db()->fetchAssociative('SELECT voiture_status, reservation_status FROM voiture WHERE id = ?', [$s['car']->getId()])); $this->assertSame(1, (int) $this->db()->fetchOne('SELECT COUNT(*) FROM rental_confirmation'));
        $this->httpClient->request('GET', '/api/reservation/'.$s['r']->getId()); $this->assertResponseIsSuccessful(); $this->assertSame('cancelled', $this->body()['pricingStatus']); $this->assertSame($proof, $this->body()['cancellation']);
        $this->httpClient->request('GET', '/api/voiture?availability=disponible&dateDebut=2030-01-10T10:00&dateFin=2030-01-12T10:00'); $this->assertResponseIsSuccessful(); $this->assertSame([$s['car']->getId()], array_column($this->data(), 'id'));
    }
    #[DataProvider('pendingStages')]
    public function testZeroFeePendingStagesCanCancelWithoutRepricingOrConfirming(string $stage): void
    {
        $s = $this->scope($stage); $this->cancel($s); $this->assertResponseIsSuccessful(); $this->assertSame('pending', $this->body()['originalStatus']); $this->assertFalse($this->body()['financialReviewRequired']);
        $this->httpClient->request('GET', '/api/reservation/'.$s['r']->getId()); $this->assertResponseIsSuccessful(); $this->assertSame('cancelled', $this->body()['pricingStatus']); $this->assertArrayNotHasKey('provisionalPricing', $this->body());
    }
    public static function pendingStages(): iterable { yield ['unpriced']; yield ['accepted']; yield ['review']; }
    public function testFrozenFeeIsPendingReviewAndNeverAutomaticallyPostedAsDebt(): void
    {
        $s = $this->scope('confirmed', ['cancellationRulesEnabled' => true, 'cancellationFeeType' => 'fixed', 'cancellationFeeValue' => '100.00']);
        $this->db()->update('rental_policy', ['platform_values' => json_encode(['cancellationRulesEnabled' => false, 'cancellationFeeValue' => '0.00']), 'version' => 2], ['company_id' => $s['company']->getId()]);
        $this->cancel($s); $this->assertResponseIsSuccessful(); $this->assertSame('100.00', $this->body()['feePendingReview']); $this->assertTrue($this->body()['financialReviewRequired']); $this->assertFalse($this->body()['feeDebtPosted']);
        $this->assertSame('0.00', $this->db()->fetchOne('SELECT total FROM reservation WHERE id = ?', [$s['r']->getId()])); $this->httpClient->request('GET', '/api/client/debtors'); $this->assertResponseIsSuccessful(); $this->assertSame([], $this->data());
    }
    public function testCompanyCancellationHasZeroFeeAndDoesNotCreateNoShowOrRefund(): void
    {
        $s = $this->scope('confirmed', ['cancellationRulesEnabled' => true, 'cancellationFeeValue' => '100.00']); $this->cancel($s, ['initiator' => 'company', 'reason' => 'Company unavailable']); $this->assertResponseIsSuccessful();
        $this->assertSame('0.00', $this->body()['calculatedFee']); $this->assertSame('0.00', $this->body()['amountToRefund']); $this->assertFalse($this->body()['cashRefundRecorded']);
    }
    public function testOlderAgreementWithoutFeeFieldsKeepsItsHistoricalZeroDefault(): void
    {
        $s = $this->scope('confirmed', ['cancellationRulesEnabled' => true, 'cancellationFeeValue' => '100.00']); $old = json_decode($this->db()->fetchOne('SELECT snapshot FROM rental_price_acceptance WHERE id = ?', [$s['price']]), true);
        foreach (['cancellationRulesEnabled','cancellationFeeType','cancellationFeeValue'] as $key) unset($old['policySnapshot']['effective'][$key]);
        $this->db()->update('rental_price_acceptance', ['snapshot' => json_encode($old)], ['id' => $s['price']]); $this->cancel($s); $this->assertResponseIsSuccessful(); $this->assertSame('0.00', $this->body()['calculatedFee']);
    }
    #[DataProvider('feePendingStages')]
    public function testPotentialPendingFeesCannotBeSilentlyWaivedByOpeningReview(string $stage): void
    {
        $s = $this->scope($stage, ['cancellationRulesEnabled' => true, 'cancellationFeeValue' => '100.00']); $this->cancel($s); $this->assertResponseStatusCodeSame(409); $this->assertSame(0, (int) $this->db()->fetchOne('SELECT COUNT(*) FROM rental_cancellation'));
    }
    public static function feePendingStages(): iterable { yield ['accepted']; yield ['review']; }
    public function testEmployeeNeedsExplicitGrantToCancelConfirmedRequest(): void
    {
        $s = $this->scope('confirmed', [], ['employee']); $this->cancel($s, ['initiator' => 'company']); $this->assertResponseStatusCodeSame(403); $this->cancel($s); $this->assertResponseStatusCodeSame(403);
        $this->db()->update('agency_membership', ['allowed_permissions'=>json_encode(['rental.cancel_confirmed'])], ['id'=>$s['assignment']->getId()]);
        $this->cancel($s); $this->assertResponseIsSuccessful();
        $this->db()->update('agency_membership', ['denied_permissions'=>json_encode(['rental.cancel_confirmed'])], ['id'=>$s['assignment']->getId()]);
        $this->cancel($s); $this->assertResponseStatusCodeSame(403);
    }
    public function testExactRetriesDoNotDuplicateOrReapplyCancellation(): void
    {
        $s = $this->scope(); $this->cancel($s); $this->assertResponseIsSuccessful(); $first = $this->body(); $this->cancel($s); $this->assertResponseIsSuccessful(); $this->assertSame($first, $this->body());
        $this->assertSame(1, (int) $this->db()->fetchOne('SELECT COUNT(*) FROM rental_cancellation')); $this->assertSame(4, (int) $this->db()->fetchOne('SELECT COUNT(*) FROM activity_log'));
        $this->cancel($s, ['reason' => 'Different decision']); $this->assertResponseStatusCodeSame(409);
    }
    #[DataProvider('denials')]
    public function testDenialsPreventCancellationAndReplay(string $permission): void
    {
        $s = $this->scope(); $this->db()->update('agency_membership', ['denied_permissions' => json_encode([$permission])], ['id' => $s['assignment']->getId()]); $this->cancel($s); $this->assertResponseStatusCodeSame(403);
    }
    public static function denials(): iterable { foreach (['rental.cancel','rental.view','customer.view','vehicle.view','pricing.view','policy.view'] as $p) yield [$p]; }
    #[DataProvider('paidOrDelivered')]
    public function testNoPaidOrDeliveryRecordCanBeCancelledThroughThisUnpaidRoute(string $kind): void
    {
        $s = $this->scope();
        if ($kind === 'paid') $this->db()->update('reservation', ['montant_paye' => '1.00'], ['id' => $s['r']->getId()]);
        else {
            $em = self::getContainer()->get('doctrine')->getManager(); $r = $em->find(Reservation::class, $s['r']->getId());
            $delivery = (new VehicleDelivery())->setReservation($r)->setCreeAu(new \DateTimeImmutable()); $em->persist($delivery); $em->flush();
        }
        $this->cancel($s); $this->assertResponseStatusCodeSame(409);
        $this->assertSame('confirmed', $this->db()->fetchOne('SELECT reservation_status FROM reservation WHERE id = ?', [$s['r']->getId()]));
    }
    public static function paidOrDelivered(): iterable { yield ['paid']; yield ['delivery']; }
    public function testEvenZeroOrArchivedPaymentHistoryRequiresFinancialReview(): void
    {
        $s = $this->scope(); $this->db()->insert('paiement', ['reservation_id' => $s['r']->getId(), 'montant' => '0.00', 'date_paiement' => '2026-01-01', 'cree_au' => '2026-01-01', 'statut' => 'pending', 'deleted_at' => '2026-01-02']); $this->cancel($s); $this->assertResponseStatusCodeSame(409);
    }
    public function testSameJwtRevocationPreventsIdempotentReplay(): void
    {
        $s = $this->scope(); $this->cancel($s); $this->assertResponseIsSuccessful(); $this->db()->update('company_membership', ['active' => 0], ['id' => $s['member']->getId()]); $this->cancel($s); $this->assertResponseStatusCodeSame(404);
    }
    #[DataProvider('invalidPayloads')]
    public function testVersionAndAuthorityPayloadsAreStrict(array $override, int $status): void
    {
        $s = $this->scope(); $this->cancel($s, $override); $this->assertResponseStatusCodeSame($status);
    }
    public static function invalidPayloads(): iterable
    {
        yield [['expectedVersion' => 3], 409]; yield [['expectedVersion' => '4'], 422]; yield [['reason' => ''], 422]; yield [['reason' => str_repeat('a',1001)], 422];
        yield [['initiator' => 'no_show'], 422]; yield [['total' => '0.00'], 422]; yield [['refundAmount' => '300.00'], 422]; yield [['companyId' => 99], 422];
    }
    public function testMissingVersionIsRequired(): void
    {
        $s = $this->scope(); $d = $this->payload($s); unset($d['expectedVersion']); $this->post('/api/reservation/'.$s['r']->getId().'/cancel', $d); $this->assertResponseStatusCodeSame(428);
    }
    public function testForeignSourcesAndInconsistentRelationsCannotCancel(): void
    {
        $s = $this->scope(); $foreign = $s; $foreign['r'] = $s['fr']; $this->cancel($foreign); $this->assertResponseStatusCodeSame(404);
        $this->db()->update('client', ['bureau_id' => $s['foreign']->getId()], ['id' => $s['client']->getId()]); $this->cancel($s); $this->assertResponseStatusCodeSame(404);
    }
    public function testOwnerManagerMayChangeFeeValueButCannotEnablePlatformRules(): void
    {
        $s = $this->scope('unpriced'); $this->httpClient->request('PUT', '/api/workspaces/rental-policy', server: ['CONTENT_TYPE' => 'application/json'], content: '{"scope":"agency","expectedVersion":0,"values":{"cancellationFeeValue":"12.50"}}'); $this->assertResponseIsSuccessful(); $this->assertSame('12.50', $this->body()['effective']['cancellationFeeValue']);
        $this->httpClient->request('PUT', '/api/workspaces/rental-policy', server: ['CONTENT_TYPE' => 'application/json'], content: '{"scope":"agency","expectedVersion":1,"values":{"cancellationRulesEnabled":true}}'); $this->assertResponseStatusCodeSame(403);
    }
    public function testAuditFailureRestoresStatusTotalAndEvidence(): void
    {
        $s = $this->scope(); $em = self::getContainer()->get('doctrine')->getManager(); $user = $em->find(\App\Entity\Utilisateur::class,$s['user']->getId());
        $em->getEventManager()->addEventListener(['onFlush'],new class { public function onFlush(\Doctrine\ORM\Event\OnFlushEventArgs $e): void { foreach($e->getObjectManager()->getUnitOfWork()->getScheduledEntityInsertions() as $x) if($x instanceof ActivityLog) throw new \RuntimeException('Audit unavailable'); } });
        $request = Request::create('/cancel','POST',server:['HTTP_X_COMPANY_ID'=>$s['company']->getId(),'HTTP_X_AGENCY_ID'=>$s['agency']->getId()],content:json_encode($this->payload($s)));
        try { self::getContainer()->get(\App\Service\WorkspaceRentalCancellation::class)->cancel($user,$request,$s['r']->getId()); $this->fail('Audit error ignored.'); } catch(\RuntimeException $e) { $this->assertSame('Audit unavailable',$e->getMessage()); }
        $this->assertSame(0,(int)$this->db()->fetchOne('SELECT COUNT(*) FROM rental_cancellation')); $this->assertSame(['reservation_status'=>'confirmed','total'=>'600.00','workspace_draft_version'=>4],$this->db()->fetchAssociative('SELECT reservation_status,total,workspace_draft_version FROM reservation WHERE id = ?',[$s['r']->getId()]));
    }
    public function testCancelledRequestCannotReenterConfirmationOrOrdinaryEditing(): void
    {
        $s=$this->scope();$this->cancel($s);$this->assertResponseIsSuccessful();
        $this->post('/api/reservation/'.$s['r']->getId().'/confirm',['expectedVersion'=>5,'acceptedPriceId'=>$s['price'],'customerDecisionId'=>$s['decision'],'reason'=>'Try to reopen']);$this->assertResponseStatusCodeSame(409);
        $this->httpClient->request('PUT','/api/reservation/'.$s['r']->getId(),server:['CONTENT_TYPE'=>'application/json'],content:'{"expectedVersion":5,"lieuRetour":"Changed"}');$this->assertResponseStatusCodeSame(409);
    }
    #[DataProvider('committedChanges')]
    public function testCommittedFinancialDeliveryVersionAndCancellationStateWinOverOldSnapshot(string $change): void
    {
        $s = $this->scope(); $first = $this->db(); $second = \Doctrine\DBAL\DriverManager::getConnection($first->getParams());
        \App\Tests\Support\TestDatabaseGuard::assertSafe($second, 'test');
        $em = self::getContainer()->get('doctrine')->getManager(); $user = $em->find(\App\Entity\Utilisateur::class, $s['user']->getId()); $first->beginTransaction();
        try {
            $this->assertSame(4, (int) $first->fetchOne('SELECT workspace_draft_version FROM reservation WHERE id = ?', [$s['r']->getId()]));
            $second->beginTransaction();
            if ($change === 'payment') $second->insert('paiement', ['reservation_id'=>$s['r']->getId(),'montant'=>'0.00','date_paiement'=>'2026-01-01','cree_au'=>'2026-01-01','statut'=>'pending']);
            elseif ($change === 'delivery') $second->insert('vehicle_delivery', ['reservation_id'=>$s['r']->getId(),'cree_au'=>'2026-01-01']);
            elseif ($change === 'cancellation') {
                $d=$this->payload($s); $assessment=['policy'=>['cancellationRulesEnabled'=>false,'cancellationFeeType'=>'fixed','cancellationFeeValue'=>'0.00'],'calculatedFee'=>'0.00','financialReviewRequired'=>false];
                $confirmation=(int)$second->fetchOne('SELECT id FROM rental_confirmation WHERE reservation_id = ?',[$s['r']->getId()]);
                $second->insert('rental_cancellation',['reservation_id'=>$s['r']->getId(),'accepted_price_id'=>$s['price'],'confirmation_id'=>$confirmation,'actor_user_id'=>$s['user']->getId(),'company_id'=>$s['company']->getId(),'bureau_id'=>$s['agency']->getId(),
                    'source_version'=>4,'initiator'=>$d['initiator'],'reason'=>$d['reason'],'original_status'=>'confirmed','original_posted_total'=>'600.00','assessment'=>json_encode($assessment),'cancelled_at'=>'2026-12-21 10:00:00']);
                $second->update('reservation',['reservation_status'=>'annulee','total'=>'0.00','workspace_draft_version'=>5],['id'=>$s['r']->getId()]);
            } else $second->update('reservation',['workspace_draft_version'=>5],['id'=>$s['r']->getId()]);
            $second->commit(); $this->assertSame(4,(int)$first->fetchOne('SELECT workspace_draft_version FROM reservation WHERE id = ?',[$s['r']->getId()]));
            $request=Request::create('/cancel','POST',server:['HTTP_X_COMPANY_ID'=>$s['company']->getId(),'HTTP_X_AGENCY_ID'=>$s['agency']->getId()],content:json_encode($this->payload($s)));
            try {
                $result=self::getContainer()->get(\App\Service\WorkspaceRentalCancellation::class)->cancel($user,$request,$s['r']->getId());
                if($change!=='cancellation') $this->fail('Committed blocking state was missed.');
                $this->assertSame('cancelled',$result['status']);
            } catch(\Symfony\Component\HttpKernel\Exception\ConflictHttpException $e) {
                if($change==='cancellation') throw $e;
                $this->assertStringContainsString(match($change){'payment'=>'Payment history','delivery'=>'Delivery/return',default=>'current pre-delivery'},$e->getMessage());
            }
        } finally { while($first->isTransactionActive())$first->rollBack();$second->close(); }
        $this->assertSame($change==='cancellation'?1:0,(int)$first->fetchOne('SELECT COUNT(*) FROM rental_cancellation'));
    }
    public static function committedChanges(): iterable { yield ['payment'];yield ['delivery'];yield ['version'];yield ['cancellation']; }


    private function seedCollected(array $s, string $amount = '300.00'): void
    {
        $this->db()->insert('paiement', ['reservation_id'=>$s['r']->getId(),'montant'=>$amount,'date_paiement'=>'2026-01-01','cree_au'=>'2026-01-01','statut'=>'payee','mode_paiement'=>'especes']);
        $this->db()->update('reservation',['montant_paye'=>$amount],['id'=>$s['r']->getId()]);
    }
    private function cancellationPreview(array $s, array $override = []): void
    {
        $this->post('/api/reservation/'.$s['r']->getId().'/cancellation-preview',array_replace(['expectedVersion'=>$s['version'],'initiator'=>'customer'],$override));
    }
    #[DataProvider('settlementExamples')]
    public function testFinancialPreviewSeparatesPossibleRefundFromActualCashMovement(string $fee, string $initiator, string $refund, string $difference): void
    {
        $s=$this->scope('confirmed',['cancellationRulesEnabled'=>true,'cancellationFeeValue'=>$fee]); $this->seedCollected($s);
        $before=$this->db()->fetchAssociative('SELECT * FROM reservation WHERE id = ?',[$s['r']->getId()]);
        $payment=$this->db()->fetchAllAssociative('SELECT * FROM paiement');$audit=(int)$this->db()->fetchOne('SELECT COUNT(*) FROM activity_log');
        $this->cancellationPreview($s,['initiator'=>$initiator]);$this->assertResponseIsSuccessful();$r=$this->body();
        $this->assertSame($refund,$r['refundableAmount']);$this->assertSame($difference,$r['feeDifferencePendingReview']);
        $this->assertSame('300.00',$r['reconciledCollectedAmount']);$this->assertTrue($r['advisoryOnly']);
        foreach(['executionAvailable','cancellationRecorded','feeDebtPosted','cashRefundRecorded'] as $key)$this->assertFalse($r[$key]);
        $this->assertStringContainsString('no-store',$this->httpClient->getResponse()->headers->get('Cache-Control'));
        $this->assertSame($before,$this->db()->fetchAssociative('SELECT * FROM reservation WHERE id = ?',[$s['r']->getId()]));
        $this->assertSame($payment,$this->db()->fetchAllAssociative('SELECT * FROM paiement'));$this->assertSame($audit,(int)$this->db()->fetchOne('SELECT COUNT(*) FROM activity_log'));
        $this->assertSame(0,(int)$this->db()->fetchOne('SELECT COUNT(*) FROM rental_cancellation'));
        $this->cancel($s);$this->assertResponseStatusCodeSame(409);
    }
    public static function settlementExamples(): iterable
    {
        yield ['100.00','customer','200.00','0.00']; yield ['500.00','customer','0.00','200.00']; yield ['500.00','company','300.00','0.00'];
    }
    public function testPreviewUsesFrozenAgreementAndFlagsUnreconciledPayments(): void
    {
        $s=$this->scope('confirmed',['cancellationRulesEnabled'=>true,'cancellationFeeValue'=>'100.00']);$this->seedCollected($s);
        $this->db()->update('rental_policy',['platform_values'=>json_encode(['cancellationFeeValue'=>'500.00'])],['company_id'=>$s['company']->getId()]);
        $this->cancellationPreview($s);$this->assertResponseIsSuccessful();$this->assertSame('100.00',$this->body()['calculatedFee']);
        $this->db()->update('reservation',['montant_paye'=>'400.00'],['id'=>$s['r']->getId()]);
        $this->cancellationPreview($s);$this->assertResponseIsSuccessful();$this->assertSame('payment_reconciliation_required',$this->body()['reviewStatus']);
        $this->assertNull($this->body()['refundableAmount']);$this->assertContains('paid_total_does_not_match_payment_history',$this->body()['reconciliationIssues']);
    }
    #[DataProvider('previewDenials')]
    public function testFinancialPreviewRequiresEveryPermissionAndCurrentMembership(string $permission): void
    {
        $s=$this->scope();$this->db()->update('agency_membership',['denied_permissions'=>json_encode([$permission])],['id'=>$s['assignment']->getId()]);
        $this->cancellationPreview($s);$this->assertResponseStatusCodeSame(403);
    }
    public static function previewDenials(): iterable
    {
        foreach(['rental.cancel','rental.cancel_confirmed','rental.view','customer.view','vehicle.view','pricing.view','policy.view','report.financial_view'] as $p)yield [$p];
    }
    public function testFinancialPreviewDoesNotGrantRefundOrCancellationRights(): void
    {
        $s=$this->scope();$this->seedCollected($s);$this->cancellationPreview($s);$this->assertResponseIsSuccessful();$this->assertFalse($this->body()['refundPermissionGranted']);
        $this->db()->update('company_membership',['active'=>0],['id'=>$s['member']->getId()]);$this->cancellationPreview($s);$this->assertResponseStatusCodeSame(404);
    }
    public function testPendingEmployeeCanStillCancelUnconfirmedUnpaidRequest(): void
    {
        $s=$this->scope('unpriced',[],['employee']);$this->cancel($s);$this->assertResponseIsSuccessful();
    }
    public function testFinancialPreviewRejectsChangedForeignDeliveredOrCancelledRecords(): void
    {
        $s=$this->scope();$this->cancellationPreview($s,['expectedVersion'=>3]);$this->assertResponseStatusCodeSame(409);
        $foreign=$s;$foreign['r']=$s['fr'];$this->cancellationPreview($foreign);$this->assertResponseStatusCodeSame(404);
        $this->cancel($s);$this->assertResponseIsSuccessful();$this->cancellationPreview($s);$this->assertResponseStatusCodeSame(409);
    }
    #[DataProvider('invalidPreviewPayloads')]
    public function testFinancialPreviewInputCannotRequestFinancialExecution(array $payload,int $status): void
    {
        $s=$this->scope();$this->cancellationPreview($s,$payload);$this->assertResponseStatusCodeSame($status);
    }
    public static function invalidPreviewPayloads(): iterable
    {
        yield [['reason'=>'Cancel now'],422];yield [['refundAmount'=>'300.00'],422];yield [['initiator'=>'no_show'],422];yield [['expectedVersion'=>'4'],422];
    }
    #[DataProvider('ineligiblePreviewRecords')]
    public function testFinancialPreviewRejectsPendingDeliveredAndInconsistentRelationships(string $kind): void
    {
        $s=$this->scope($kind==='pending'?'accepted':'confirmed');
        if($kind==='delivery')$this->db()->insert('vehicle_delivery',['reservation_id'=>$s['r']->getId(),'cree_au'=>'2026-01-01']);
        if($kind==='foreign_client')$this->db()->update('client',['bureau_id'=>$s['foreign']->getId()],['id'=>$s['client']->getId()]);
        $this->cancellationPreview($s);$this->assertResponseStatusCodeSame($kind==='foreign_client'?404:409);
    }
    public static function ineligiblePreviewRecords(): iterable {yield ['pending'];yield ['delivery'];yield ['foreign_client'];}
    public function testFinancialPreviewRequiresVersionEvenThoughItIsAdvisory(): void
    {
        $s=$this->scope();$this->post('/api/reservation/'.$s['r']->getId().'/cancellation-preview',['initiator'=>'customer']);$this->assertResponseStatusCodeSame(428);
    }
    public function testPreviewCurrentPaymentReadWinsAgainstAnOlderTransactionSnapshot(): void
    {
        $s=$this->scope();$first=$this->db();$second=\Doctrine\DBAL\DriverManager::getConnection($first->getParams());
        \App\Tests\Support\TestDatabaseGuard::assertSafe($second,'test');$em=self::getContainer()->get('doctrine')->getManager();$user=$em->find(\App\Entity\Utilisateur::class,$s['user']->getId());
        $first->beginTransaction();
        try {
            $this->assertSame('0.00',$first->fetchOne('SELECT montant_paye FROM reservation WHERE id = ?',[$s['r']->getId()]));
            $second->beginTransaction();$second->insert('paiement',['reservation_id'=>$s['r']->getId(),'montant'=>'300.00','date_paiement'=>'2026-01-01','cree_au'=>'2026-01-01','statut'=>'payee']);
            $second->update('reservation',['montant_paye'=>'300.00'],['id'=>$s['r']->getId()]);$second->commit();
            $this->assertSame('0.00',$first->fetchOne('SELECT montant_paye FROM reservation WHERE id = ?',[$s['r']->getId()]));
            $request=Request::create('/preview','POST',server:['HTTP_X_COMPANY_ID'=>$s['company']->getId(),'HTTP_X_AGENCY_ID'=>$s['agency']->getId()],content:json_encode(['expectedVersion'=>4,'initiator'=>'customer']));
            $r=self::getContainer()->get(\App\Service\WorkspaceRentalCancellation::class)->preview($user,$request,$s['r']->getId());
            $this->assertSame('300.00',$r['refundableAmount']);$this->assertSame(1,$r['paymentRecordCount']);$this->assertFalse($r['cashRefundRecorded']);
        } finally {while($first->isTransactionActive())$first->rollBack();$second->close();}
    }

    public function testDowngradeCannotDiscardCancellationEvidence(): void
    {
        $s=$this->scope();$this->cancel($s);$this->assertResponseIsSuccessful();require_once dirname(__DIR__,2).'/src/Migrations/Version20261221121224.php';
        $m=new \DoctrineMigrations\Version20261221121224($this->db(),new \Psr\Log\NullLogger());$this->expectException(\Doctrine\Migrations\Exception\AbortMigration::class);$m->down(new \Doctrine\DBAL\Schema\Schema());
    }
}
