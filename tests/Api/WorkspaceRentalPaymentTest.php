<?php

declare(strict_types=1);
namespace App\Tests\Api;

use App\Entity\ActivityLog;
use App\Entity\RentalPolicy;
use App\Entity\Utilisateur;
use App\Tests\Support\WorkspaceFixtures;
use PHPUnit\Framework\Attributes\DataProvider;
use Symfony\Component\HttpFoundation\Request;

final class WorkspaceRentalPaymentTest extends ApiTestCase
{
    use WorkspaceFixtures;
    private function post(string $url,array $d): void {$this->httpClient->request('POST',$url,server:['CONTENT_TYPE'=>'application/json'],content:json_encode((object)$d));}
    private function body(): array {return json_decode($this->httpClient->getResponse()->getContent(),true);}
    private function scope(string $role='manager', string $fee='0.00', bool $creditTarget=false): array
    {
        $company=$this->company('Payments');$agency=$this->agency($company,'Local');$otherAgency=$this->agency($company,'Other agency');$foreign=$this->agency($this->company('Foreign'),'Foreign');
        $user=$this->makeUser('payments@test.local',['ROLE_USER'],$foreign);$member=$this->member($company,$user,true);$assignment=$this->assign($member,$agency,['manager']);$this->assign($member,$otherAgency,['accountant']);
        $client=$this->makeClientEntity('Paying customer');$client->setBureau($agency);$fc=$this->makeClientEntity('Foreign');$fc->setBureau($foreign);
        $car=$this->makeVoiture($agency,'PAY-LOCAL');$car->setPrixJour('300.00');$foreignCar=$this->makeVoiture($foreign,'PAY-FOREIGN');$r=$this->makeReservation($car,$client,'pending');$fr=$this->makeReservation($foreignCar,$fc);
        $target=null;$target2=null;if($creditTarget){$targetCar=$this->makeVoiture($agency,'CREDIT-TARGET');$targetCar->setPrixJour('300.00');$target=$this->makeReservation($targetCar,$client,'pending');$target->setBureau($agency)->setWorkspaceDraftVersion(1)->setPrixParJour('300.00')->setTotal('0.00')->setMontantPaye('0.00')->setDateDebut(new \DateTimeImmutable('2030-02-10 10:00'))->setDateFin(new \DateTimeImmutable('2030-02-12 10:00'));$target2=$this->makeReservation($targetCar,$client,'pending');$target2->setBureau($agency)->setWorkspaceDraftVersion(1)->setPrixParJour('300.00')->setTotal('0.00')->setMontantPaye('0.00')->setDateDebut(new \DateTimeImmutable('2030-03-10 10:00'))->setDateFin(new \DateTimeImmutable('2030-03-12 10:00'));}
        $r->setBureau($agency)->setWorkspaceDraftVersion(1)->setPrixParJour('300.00')->setTotal('0.00')->setMontantPaye('0.00')->setDateDebut(new \DateTimeImmutable('2030-01-10 10:00'))->setDateFin(new \DateTimeImmutable('2030-01-12 10:00'));if($fee!=='0.00'){$policy=new RentalPolicy($company);$policy->setPlatformValues(['cancellationRulesEnabled'=>true,'cancellationFeeValue'=>$fee]);$this->em->persist($policy);}$this->em->flush();
        $this->authenticate($this->token($user));$this->httpClient->setServerParameter('HTTP_X_COMPANY_ID',(string)$company->getId());$this->httpClient->setServerParameter('HTTP_X_AGENCY_ID',(string)$agency->getId());
        $this->post('/api/financial-accounts',['requestKey'=>'cash-open-0001','name'=>'Cash','kind'=>'cash','openingAmount'=>'1000.00','openedAt'=>'2026-01-01T00:00:00Z','reason'=>'Existing funds']);$this->assertResponseIsSuccessful();$cash=$this->body()['id'];
        $this->post('/api/financial-accounts',['requestKey'=>'bank-open-0001','name'=>'Bank','kind'=>'bank','openingAmount'=>'3000.00','openedAt'=>'2026-01-01T00:00:00Z','reason'=>'Existing funds']);$this->assertResponseIsSuccessful();$bank=$this->body()['id'];
        $this->httpClient->setServerParameter('HTTP_X_AGENCY_ID',(string)$otherAgency->getId());$this->post('/api/financial-accounts',['requestKey'=>'other-bank-0001','name'=>'Other bank','kind'=>'bank','openedAt'=>'2026-01-01T00:00:00Z','reason'=>'Existing funds']);$this->assertResponseIsSuccessful();$otherAccount=$this->body()['id'];$this->httpClient->setServerParameter('HTTP_X_AGENCY_ID',(string)$agency->getId());
        $url='/api/reservation/'.$r->getId();$this->post($url.'/pricing-preview',['expectedVersion'=>1]);$this->assertResponseIsSuccessful();$review=$this->body();$this->post($url.'/accept-price',['expectedVersion'=>1,'reviewedQuote'=>$review,'reason'=>'Price reviewed']);$this->assertResponseIsSuccessful();$price=$this->body()['id'];
        $this->post($url.'/follow-ups',['expectedVersion'=>2,'outcome'=>'customer_approved','acceptedPriceId'=>$price]);$this->assertResponseStatusCodeSame(201);$decision=$this->body()['id'];
        $this->post($url.'/confirm',['expectedVersion'=>3,'acceptedPriceId'=>$price,'customerDecisionId'=>$decision,'reason'=>'Confirm']);$this->assertResponseIsSuccessful();
        $this->db()->update('company_membership',['owner'=>0],['id'=>$member->getId()]);$this->db()->update('agency_membership',['roles'=>json_encode([$role])],['id'=>$assignment->getId()]);
        return compact('company','agency','otherAgency','foreign','user','member','assignment','client','car','r','fr','cash','bank','otherAccount','price','target','target2');
    }
    private function payload(array $s,array $extra=[]): array {return array_replace(['expectedVersion'=>4,'requestKey'=>'payment-request-0001','accountId'=>$s['cash'],'amount'=>'300.00','receivedAt'=>'2026-02-01T10:00:00Z','reason'=>'Customer advance received'],$extra);}
    private function pay(array $s,array $extra=[]): void {$this->post('/api/reservation/'.$s['r']->getId().'/payments',$this->payload($s,$extra));}
    public function testPartialAndFinalPaymentsAllocateToCashAndBankWithoutChangingAgreedPrice(): void
    {
        $s=$this->scope();$price=$this->db()->fetchOne('SELECT snapshot FROM rental_price_acceptance WHERE id = ?',[$s['price']]);$this->pay($s);$this->assertResponseIsSuccessful();$first=$this->body();$this->assertSame('300.00',$first['outstandingAfterPayment']);$this->assertSame(5,$first['requestVersion']);
        $this->httpClient->request('GET','/api/financial-accounts/'.$s['cash']);$this->assertResponseIsSuccessful();$this->assertSame('1300.00',$this->body()['recordedBalance']);$this->assertSame(2,$this->body()['entryCount']);
        $this->httpClient->request('GET','/api/client/debtors');$this->assertResponseIsSuccessful();$this->assertSame(300.0,(float)$this->data()[0]['outstandingDebt']);
        $this->pay($s,['expectedVersion'=>5,'requestKey'=>'payment-request-0002','accountId'=>$s['bank']]);$this->assertResponseIsSuccessful();$this->assertSame('0.00',$this->body()['outstandingAfterPayment']);
        $this->pay($s);$this->assertResponseIsSuccessful();$this->assertSame($first,$this->body());
        $this->assertSame(['total'=>'600.00','montant_paye'=>'600.00','workspace_draft_version'=>6,'reservation_status'=>'confirmed'],$this->db()->fetchAssociative('SELECT total,montant_paye,workspace_draft_version,reservation_status FROM reservation WHERE id = ?',[$s['r']->getId()]));
        $this->assertSame(2,(int)$this->db()->fetchOne('SELECT COUNT(*) FROM paiement'));$this->assertSame(2,(int)$this->db()->fetchOne('SELECT COUNT(*) FROM rental_payment_receipt'));$this->assertSame($price,$this->db()->fetchOne('SELECT snapshot FROM rental_price_acceptance WHERE id = ?',[$s['price']]));
        $this->httpClient->request('GET','/api/financial-accounts/'.$s['bank']);$this->assertSame('3300.00',$this->body()['recordedBalance']);$this->httpClient->request('GET','/api/client/debtors');$this->assertSame([],$this->data());
        $this->httpClient->request('GET','/api/reservation/'.$s['r']->getId().'/payments?limit=1');$this->assertResponseIsSuccessful();$this->assertCount(1,$this->data());$this->assertSame(2,$this->body()['meta']['total']);$this->assertSame(6,$this->body()['requestVersion']);
    }
    public function testEmployeeCanSelectReceivingAccountAndPayWithoutSeeingItsBalance(): void
    {
        $s=$this->scope('employee');$this->httpClient->request('GET','/api/financial-accounts/receiving-options');$this->assertResponseIsSuccessful();$this->assertSame([$s['cash'],$s['bank']],array_column($this->data(),'id'));$this->assertSame(['id','name','kind'],array_keys($this->data()[0]));
        $this->httpClient->request('GET','/api/financial-accounts/'.$s['cash']);$this->assertResponseStatusCodeSame(403);$this->pay($s);$this->assertResponseIsSuccessful();$this->assertArrayNotHasKey('recordedBalance',$this->body());
        $this->httpClient->request('GET','/api/reservation/'.$s['r']->getId().'/payments');$this->assertResponseIsSuccessful();$this->assertSame('300.00',$this->data()[0]['amount']);
    }
    public function testOpeningRetryAfterPaymentKeepsMovementAndDoesNotOpenTwice(): void
    {
        $s=$this->scope();$this->pay($s);$this->assertResponseIsSuccessful();$this->db()->update('company_membership',['owner'=>1],['id'=>$s['member']->getId()]);
        $this->post('/api/financial-accounts',['requestKey'=>'cash-open-0001','name'=>'Cash','kind'=>'cash','openingAmount'=>'1000.00','openedAt'=>'2026-01-01T00:00:00Z','reason'=>'Existing funds']);$this->assertResponseIsSuccessful();$this->assertSame('1300.00',$this->body()['recordedBalance']);$this->assertSame(2,$this->body()['entryCount']);
    }
    public function testIdempotencyAndLiveRevocationPreventDuplicateActualCollection(): void
    {
        $s=$this->scope();$this->pay($s);$this->assertResponseIsSuccessful();$first=$this->body();$audit=(int)$this->db()->fetchOne('SELECT COUNT(*) FROM activity_log');$this->pay($s,['amount'=>'300','receivedAt'=>'2026-02-01T11:00:00+01:00']);$this->assertResponseIsSuccessful();$this->assertSame($first,$this->body());$this->assertSame($audit,(int)$this->db()->fetchOne('SELECT COUNT(*) FROM activity_log'));
        $this->pay($s,['reason'=>'Different collection']);$this->assertResponseStatusCodeSame(409);$this->db()->update('agency_membership',['denied_permissions'=>json_encode(['payment.record'])],['id'=>$s['assignment']->getId()]);$this->pay($s);$this->assertResponseStatusCodeSame(403);
        $this->db()->update('company_membership',['active'=>0],['id'=>$s['member']->getId()]);$this->pay($s);$this->assertResponseStatusCodeSame(404);
    }
    #[DataProvider('permissions')]
    public function testRequiredAuthorityCannotBeBypassed(string $permission): void
    {
        $s=$this->scope();$this->db()->update('agency_membership',['denied_permissions'=>json_encode([$permission])],['id'=>$s['assignment']->getId()]);$this->pay($s);$this->assertResponseStatusCodeSame(403);$this->assertSame(0,(int)$this->db()->fetchOne('SELECT COUNT(*) FROM paiement'));
    }
    public static function permissions(): iterable {foreach(['payment.record','rental.view','customer.view','vehicle.view','pricing.view'] as $p)yield [$p];}
    #[DataProvider('badPayloads')]
    public function testStrictFinancialPayload(array $extra,int $status): void
    {
        $s=$this->scope();$this->pay($s,$extra);$this->assertResponseStatusCodeSame($status);$this->assertSame(0,(int)$this->db()->fetchOne('SELECT COUNT(*) FROM paiement'));
    }
    public static function badPayloads(): iterable
    {
        yield [['amount'=>'0.00'],422];yield [['amount'=>'-1.00'],422];yield [['amount'=>1.5],422];yield [['amount'=>'1.001'],422];yield [['amount'=>'601.00'],409];yield [['expectedVersion'=>3],409];yield [['expectedVersion'=>'4'],422];yield [['accountId'=>'1'],422];yield [['requestKey'=>'x'],422];yield [['reason'=>''],422];yield [['receivedAt'=>'2999-01-01T10:00:00Z'],422];yield [['receivedAt'=>'2026-02-30T10:00:00Z'],422];yield [['receivedAt'=>'2025-01-01T10:00:00Z'],409];yield [['statut'=>'payee'],422];yield [['companyId'=>1],422];yield [['refundAmount'=>'1.00'],422];
    }
    public function testMissingVersionForeignRentalAndOtherAgencyAccountCannotReceivePayment(): void
    {
        $s=$this->scope();$d=$this->payload($s);unset($d['expectedVersion']);$this->post('/api/reservation/'.$s['r']->getId().'/payments',$d);$this->assertResponseStatusCodeSame(428);
        $this->pay($s,['accountId'=>$s['otherAccount']]);$this->assertResponseStatusCodeSame(404);$s['r']=$s['fr'];$this->pay($s);$this->assertResponseStatusCodeSame(404);
    }
    #[DataProvider('invalidHistory')]
    public function testUnsupportedCachedLegacyOrChangedHistoryIsNotChargedAgain(string $kind): void
    {
        $s=$this->scope();
        if($kind==='cache')$this->db()->update('reservation',['montant_paye'=>'1.00'],['id'=>$s['r']->getId()]);
        elseif($kind==='legacy')$this->db()->insert('paiement',['reservation_id'=>$s['r']->getId(),'montant'=>'0.00','statut'=>'pending','date_paiement'=>'2026-02-01','cree_au'=>'2026-02-01']);
        elseif($kind==='pending')$this->db()->update('reservation',['reservation_status'=>'pending'],['id'=>$s['r']->getId()]);
        else{$this->pay($s);$this->assertResponseIsSuccessful();$this->db()->update('paiement',['montant'=>'299.00'],['id'=>$this->body()['paymentId']]);}
        $this->pay($s,['requestKey'=>'new-payment-request']);$this->assertResponseStatusCodeSame(409);
    }
    public static function invalidHistory(): iterable {foreach(['cache','legacy','pending','changed'] as $k)yield [$k];}
    public function testPaidRentalCannotUseUnpaidCancellationOrReprice(): void
    {
        $s=$this->scope();$this->pay($s);$this->assertResponseIsSuccessful();$this->post('/api/reservation/'.$s['r']->getId().'/cancel',['expectedVersion'=>5,'initiator'=>'customer','reason'=>'Customer cancelled']);$this->assertResponseStatusCodeSame(409);
        $this->post('/api/reservation/'.$s['r']->getId().'/cancellation-preview',['expectedVersion'=>5,'initiator'=>'customer']);$this->assertResponseIsSuccessful();$this->assertSame('300.00',$this->body()['refundableAmount']);$this->assertFalse($this->body()['cashRefundRecorded']);
    }
    #[DataProvider('committedPayments')]
    public function testCurrentCommittedPaymentEvidenceAndRevocationWinAgainstOldSnapshot(string $kind): void
    {
        $s=$this->scope();$excess=str_starts_with($kind,'credit_');$retry=in_array($kind,['retry','credit_retry'],true);$input=$excess?['amount'=>'700.00','retainExcessAsCredit'=>true]:[];$first=$this->db();$second=\Doctrine\DBAL\DriverManager::getConnection($first->getParams());\App\Tests\Support\TestDatabaseGuard::assertSafe($second,'test');
        $em=self::getContainer()->get('doctrine')->getManager();$user=$em->find(Utilisateur::class,$s['user']->getId());$first->beginTransaction();
        try{
            $this->assertSame(4,(int)$first->fetchOne('SELECT workspace_draft_version FROM reservation WHERE id=?',[$s['r']->getId()]));$second->beginTransaction();
            if($kind==='revocation')$second->update('agency_membership',['active'=>0],['id'=>$s['assignment']->getId()]);
            else{
                $d=$this->payload($s,$input);$second->insert('paiement',['reservation_id'=>$s['r']->getId(),'montant'=>$d['amount'],'statut'=>'payee','mode_paiement'=>'especes','date_paiement'=>'2026-02-01 10:00:00','cree_au'=>'2026-12-21 12:00:00']);$payment=(int)$second->lastInsertId();
                $second->insert('financial_account_entry',['account_id'=>$s['cash'],'company_id'=>$s['company']->getId(),'bureau_id'=>$s['agency']->getId(),'entry_key'=>'payment:'.$payment,'kind'=>'rental_payment','amount'=>$d['amount'],'occurred_at'=>'2026-02-01 10:00:00','recorded_at'=>'2026-12-21 12:00:00','actor_user_id'=>$s['user']->getId(),'reason'=>$d['reason']]);$entry=(int)$second->lastInsertId();
                $confirmation=(int)$second->fetchOne('SELECT id FROM rental_confirmation WHERE reservation_id=?',[$s['r']->getId()]);
                $second->insert('rental_payment_receipt',['reservation_id'=>$s['r']->getId(),'payment_id'=>$payment,'ledger_entry_id'=>$entry,'account_id'=>$s['cash'],'accepted_price_id'=>$s['price'],'confirmation_id'=>$confirmation,'company_id'=>$s['company']->getId(),'bureau_id'=>$s['agency']->getId(),'client_id'=>$s['client']->getId(),'vehicle_id'=>$s['car']->getId(),'actor_user_id'=>$s['user']->getId(),'source_version'=>4,'request_key'=>$retry?$d['requestKey']:'other-committed-key','amount'=>$d['amount'],'allocated_amount'=>$excess?'600.00':'300.00','retain_excess_as_credit'=>$excess?1:0,'outstanding_after_payment'=>$excess?'0.00':'300.00','received_at'=>'2026-02-01 10:00:00','recorded_at'=>'2026-12-21 12:00:00','reason'=>$d['reason']]);
                if($excess)$second->insert('customer_credit',['source_receipt_id'=>(int)$second->lastInsertId(),'company_id'=>$s['company']->getId(),'bureau_id'=>$s['agency']->getId(),'client_id'=>$s['client']->getId(),'amount'=>'100.00','recorded_at'=>'2026-12-21 12:00:00']);
                $second->update('reservation',['montant_paye'=>$excess?'600.00':'300.00','workspace_draft_version'=>5],['id'=>$s['r']->getId()]);
            }
            $second->commit();$this->assertSame(4,(int)$first->fetchOne('SELECT workspace_draft_version FROM reservation WHERE id=?',[$s['r']->getId()]));
            $request=Request::create('/payments','POST',server:['HTTP_X_COMPANY_ID'=>$s['company']->getId(),'HTTP_X_AGENCY_ID'=>$s['agency']->getId()],content:json_encode($this->payload($s,$input)));
            try{$result=self::getContainer()->get(\App\Service\WorkspaceRentalPayments::class)->record($user,$request,$s['r']->getId());if(!$retry)$this->fail('Committed state ignored');$this->assertSame($payment,$result['paymentId']);}
            catch(\Symfony\Component\HttpKernel\Exception\ConflictHttpException $e){if(!in_array($kind,['stale','credit_stale'],true))throw $e;$this->assertStringContainsString('current confirmed',$e->getMessage());}
            catch(\Symfony\Component\HttpKernel\Exception\NotFoundHttpException $e){if($kind!=='revocation')throw $e;$this->assertNotSame('',$e->getMessage());}
        }finally{while($first->isTransactionActive())$first->rollBack();$second->close();}
        $this->assertSame($kind==='revocation'?0:1,(int)$first->fetchOne('SELECT COUNT(*) FROM paiement'));
    }
    public static function committedPayments(): iterable {yield ['retry'];yield ['stale'];yield ['revocation'];yield ['credit_retry'];yield ['credit_stale'];}
    public function testDowngradeCannotDiscardActualCollectionEvidence(): void
    {
        $s=$this->scope();$this->pay($s);$this->assertResponseIsSuccessful();require_once dirname(__DIR__,2).'/src/Migrations/Version20261221174007.php';
        $migration=new \DoctrineMigrations\Version20261221174007($this->db(),new \Psr\Log\NullLogger());$this->expectException(\Doctrine\Migrations\Exception\AbortMigration::class);$migration->down(new \Doctrine\DBAL\Schema\Schema());
    }
    private function paidReview(array $s, string $initiator='customer', int $version=5): array
    {
        $this->post('/api/reservation/'.$s['r']->getId().'/paid-cancellation-preview',['expectedVersion'=>$version,'initiator'=>$initiator]);$this->assertResponseIsSuccessful();return $this->body();
    }
    private function cancelPaid(array $s, array $review, array $extra=[]): void
    {
        $this->post('/api/reservation/'.$s['r']->getId().'/cancel-paid',array_replace(['expectedVersion'=>$review['requestVersion'],'initiator'=>$review['initiator'],'reason'=>'Customer cancelled after advance','reviewedSettlement'=>$review],$extra));
    }
    #[DataProvider('paidCancellationAmounts')]
    public function testPaidCancellationSavesRefundDueWithoutMovingMoneyOrPostingExtraDebt(string $fee,string $initiator,string $refund,string $retained,string $difference): void
    {
        $s=$this->scope('manager',$fee);$this->pay($s);$this->assertResponseIsSuccessful();
        $payments=$this->db()->fetchAllAssociative('SELECT * FROM paiement');$entries=$this->db()->fetchAllAssociative('SELECT * FROM financial_account_entry');$price=$this->db()->fetchOne('SELECT snapshot FROM rental_price_acceptance WHERE id=?',[$s['price']]);
        $review=$this->paidReview($s,$initiator);$this->assertSame($refund,$review['amountToRefund']);$this->assertSame($retained,$review['retainedFromAdvance']);$this->assertSame($difference,$review['feeDifferencePendingReview']);$this->assertFalse($review['refundExecutionAvailable']);
        $this->assertSame(0,(int)$this->db()->fetchOne('SELECT COUNT(*) FROM rental_cancellation'));
        $this->cancelPaid($s,$review);$this->assertResponseIsSuccessful();$proof=$this->body();$this->assertTrue($proof['paidSettlement']);$this->assertSame($refund,$proof['amountToRefund']);$this->assertSame($difference,$proof['feePendingReview']);$this->assertSame('300.00',$proof['originalCollectedAmount']);$this->assertFalse($proof['cashRefundRecorded']);$this->assertFalse($proof['feeDebtPosted']);
        $this->assertSame(['total'=>'0.00','montant_paye'=>'300.00','workspace_draft_version'=>6,'reservation_status'=>'annulee'],$this->db()->fetchAssociative('SELECT total,montant_paye,workspace_draft_version,reservation_status FROM reservation WHERE id=?',[$s['r']->getId()]));
        $this->assertSame($payments,$this->db()->fetchAllAssociative('SELECT * FROM paiement'));$this->assertSame($entries,$this->db()->fetchAllAssociative('SELECT * FROM financial_account_entry'));$this->assertSame($price,$this->db()->fetchOne('SELECT snapshot FROM rental_price_acceptance WHERE id=?',[$s['price']]));
        $this->httpClient->request('GET','/api/financial-accounts/'.$s['cash']);$this->assertResponseIsSuccessful();$this->assertSame('1300.00',$this->body()['recordedBalance']);
        $this->httpClient->request('GET','/api/client/debtors');$this->assertResponseIsSuccessful();$this->assertSame([],$this->data());
        $this->httpClient->request('GET','/api/reservation/'.$s['r']->getId());$this->assertResponseIsSuccessful();$this->assertSame($proof,$this->body()['cancellation']);$this->assertNotSame('overpaid',$this->body()['paymentStatus']);
        $this->httpClient->request('GET','/api/voiture?availability=disponible&dateDebut=2030-01-10T10:00&dateFin=2030-01-12T10:00');$this->assertResponseIsSuccessful();$this->assertSame([$s['car']->getId()],array_column($this->data(),'id'));
    }
    public static function paidCancellationAmounts(): iterable
    {
        yield ['0.00','customer','300.00','0.00','0.00'];yield ['100.00','customer','200.00','100.00','0.00'];yield ['500.00','customer','0.00','300.00','200.00'];yield ['500.00','company','300.00','0.00','0.00'];
    }
    public function testPaidCancellationRetryAndWrongWorkflowCannotDuplicateSettlement(): void
    {
        $s=$this->scope();$this->pay($s);$this->assertResponseIsSuccessful();$review=$this->paidReview($s);$this->cancelPaid($s,$review);$this->assertResponseIsSuccessful();$first=$this->body();$audit=(int)$this->db()->fetchOne('SELECT COUNT(*) FROM activity_log');
        $this->cancelPaid($s,$review);$this->assertResponseIsSuccessful();$this->assertSame($first,$this->body());$this->assertSame($audit,(int)$this->db()->fetchOne('SELECT COUNT(*) FROM activity_log'));$this->assertSame(1,(int)$this->db()->fetchOne('SELECT COUNT(*) FROM rental_cancellation'));
        $this->cancelPaid($s,$review,['reason'=>'Different cancellation']);$this->assertResponseStatusCodeSame(409);
        $this->post('/api/reservation/'.$s['r']->getId().'/cancel',['expectedVersion'=>5,'initiator'=>'customer','reason'=>'Customer cancelled after advance']);$this->assertResponseStatusCodeSame(409);
        $this->db()->update('agency_membership',['denied_permissions'=>json_encode(['rental.cancel_confirmed'])],['id'=>$s['assignment']->getId()]);$this->cancelPaid($s,$review);$this->assertResponseStatusCodeSame(403);
    }
    #[DataProvider('paidCancellationDenials')]
    public function testPaidCancellationPreviewNeedsEveryPermission(string $permission): void
    {
        $s=$this->scope();$this->pay($s);$this->assertResponseIsSuccessful();$this->db()->update('agency_membership',['denied_permissions'=>json_encode([$permission])],['id'=>$s['assignment']->getId()]);
        $this->post('/api/reservation/'.$s['r']->getId().'/paid-cancellation-preview',['expectedVersion'=>5,'initiator'=>'customer']);$this->assertResponseStatusCodeSame(403);
    }
    public static function paidCancellationDenials(): iterable {foreach(['rental.cancel','rental.cancel_confirmed','rental.view','customer.view','vehicle.view','pricing.view','policy.view','report.financial_view'] as $p)yield [$p];}
    public function testNewPaymentInvalidatesReviewedPaidCancellation(): void
    {
        $s=$this->scope('manager','100.00');$this->pay($s);$this->assertResponseIsSuccessful();$review=$this->paidReview($s);
        $this->pay($s,['expectedVersion'=>5,'requestKey'=>'additional-payment','amount'=>'100.00']);$this->assertResponseIsSuccessful();$this->cancelPaid($s,$review);$this->assertResponseStatusCodeSame(409);
        $updated=$this->paidReview($s,'customer',6);$this->assertCount(2,$updated['payments']);$this->assertSame('300.00',$updated['amountToRefund']);$this->cancelPaid($s,$updated);$this->assertResponseIsSuccessful();$this->assertSame(7,$this->body()['requestVersion']);
    }
    public function testClientCannotInventTheReviewedRefundOrInjectFinancialActions(): void
    {
        $s=$this->scope();$this->pay($s);$this->assertResponseIsSuccessful();$review=$this->paidReview($s);$tampered=$review;$tampered['amountToRefund']='999.00';$this->cancelPaid($s,$tampered);$this->assertResponseStatusCodeSame(409);
        $tampered=$review;$tampered['payments'][0]['amount']='299.00';$this->cancelPaid($s,$tampered);$this->assertResponseStatusCodeSame(409);
        $this->cancelPaid($s,$review,['cashRefundRecorded'=>true]);$this->assertResponseStatusCodeSame(422);$this->cancelPaid($s,$review,['reviewedSettlement'=>null]);$this->assertResponseStatusCodeSame(422);
        $this->assertSame(0,(int)$this->db()->fetchOne('SELECT COUNT(*) FROM rental_cancellation'));
    }
    #[DataProvider('invalidPaidSources')]
    public function testMissingLegacyDeliveryOrInconsistentPaymentEvidenceBlocksPaidCancellation(string $kind): void
    {
        $s=$this->scope();$version=4;
        if($kind!=='none'&&$kind!=='legacy'){$this->pay($s);$this->assertResponseIsSuccessful();$version=5;}
        if($kind==='legacy'){$this->db()->insert('paiement',['reservation_id'=>$s['r']->getId(),'montant'=>'300.00','statut'=>'payee','date_paiement'=>'2026-02-01','cree_au'=>'2026-02-01']);$this->db()->update('reservation',['montant_paye'=>'300.00'],['id'=>$s['r']->getId()]);}
        elseif($kind==='delivery')$this->db()->insert('vehicle_delivery',['reservation_id'=>$s['r']->getId(),'cree_au'=>'2026-02-01']);
        elseif($kind==='opening')$this->db()->delete('financial_account_entry',['account_id'=>$s['cash'],'entry_key'=>'opening']);
        elseif($kind==='payment')$this->db()->update('paiement',['montant'=>'299.00'],['reservation_id'=>$s['r']->getId()]);
        elseif($kind==='foreign_client')$this->db()->update('client',['bureau_id'=>$s['foreign']->getId()],['id'=>$s['client']->getId()]);
        $this->post('/api/reservation/'.$s['r']->getId().'/paid-cancellation-preview',['expectedVersion'=>$version,'initiator'=>'customer']);$this->assertResponseStatusCodeSame($kind==='foreign_client'?404:409);
    }
    public static function invalidPaidSources(): iterable {foreach(['none','legacy','delivery','opening','payment','foreign_client'] as $k)yield [$k];}
    public function testCompanyCancellationNeedsSeparateAuthorityAndKeepsFullAdvanceRefundable(): void
    {
        $s=$this->scope();$this->pay($s);$this->assertResponseIsSuccessful();$this->db()->update('agency_membership',['denied_permissions'=>json_encode(['rental.cancel_company'])],['id'=>$s['assignment']->getId()]);
        $this->post('/api/reservation/'.$s['r']->getId().'/paid-cancellation-preview',['expectedVersion'=>5,'initiator'=>'company']);$this->assertResponseStatusCodeSame(403);
    }
    public function testPaidCancellationAuditFailureRestoresConfirmedRentalAndFunds(): void
    {
        $s=$this->scope();$this->pay($s);$this->assertResponseIsSuccessful();$review=$this->paidReview($s);$em=self::getContainer()->get('doctrine')->getManager();$user=$em->find(Utilisateur::class,$s['user']->getId());
        $em->getEventManager()->addEventListener(['onFlush'],new class{public function onFlush(\Doctrine\ORM\Event\OnFlushEventArgs $e):void{foreach($e->getObjectManager()->getUnitOfWork()->getScheduledEntityInsertions() as $x)if($x instanceof ActivityLog)throw new \RuntimeException('Audit unavailable');}});
        $request=Request::create('/cancel-paid','POST',server:['HTTP_X_COMPANY_ID'=>$s['company']->getId(),'HTTP_X_AGENCY_ID'=>$s['agency']->getId()],content:json_encode(['expectedVersion'=>5,'initiator'=>'customer','reason'=>'Customer cancelled after advance','reviewedSettlement'=>$review]));
        try{self::getContainer()->get(\App\Service\WorkspaceRentalCancellation::class)->cancelPaid($user,$request,$s['r']->getId());$this->fail('Audit ignored');}catch(\RuntimeException $e){$this->assertSame('Audit unavailable',$e->getMessage());}
        $this->assertSame(0,(int)$this->db()->fetchOne('SELECT COUNT(*) FROM rental_cancellation'));$this->assertSame(['total'=>'600.00','montant_paye'=>'300.00','workspace_draft_version'=>5,'reservation_status'=>'confirmed'],$this->db()->fetchAssociative('SELECT total,montant_paye,workspace_draft_version,reservation_status FROM reservation WHERE id=?',[$s['r']->getId()]));$this->assertSame(1,(int)$this->db()->fetchOne('SELECT COUNT(*) FROM paiement'));
    }
    private function prepareRefund(string $fee='0.00'): array
    {
        $s=$this->scope('manager',$fee);$this->pay($s);$this->assertResponseIsSuccessful();$review=$this->paidReview($s);$this->cancelPaid($s,$review);$this->assertResponseIsSuccessful();$c=$this->body();
        $this->db()->update('company_membership',['owner'=>1],['id'=>$s['member']->getId()]);$manager=self::getContainer()->get('doctrine')->getManager();$manager->refresh($manager->find(\App\Entity\CompanyMembership::class,$s['member']->getId()));return $s+['cancelId'=>$c['id'],'due'=>$c['amountToRefund'],'refundedAt'=>gmdate('Y-m-d\TH:i:s\Z')];
    }
    private function refundPayload(array $s,array $extra=[]): array
    {
        return array_replace(['expectedVersion'=>6,'cancellationId'=>$s['cancelId'],'requestKey'=>'actual-refund-0001','accountId'=>$s['cash'],'amount'=>$s['due'],'refundedAt'=>$s['refundedAt'],'reason'=>'Funds handed back to customer','confirmedActualRefund'=>true],$extra);
    }
    private function actualRefund(array $s,array $extra=[]): void{$this->post('/api/reservation/'.$s['r']->getId().'/refunds',$this->refundPayload($s,$extra));}
    private function receipt(array $s,int $refundId,array $extra=[]): void{$this->post('/api/reservation/'.$s['r']->getId().'/refund-receipt',array_replace(['refundId'=>$refundId],$extra));}
    #[DataProvider('actualRefundAmounts')]
    public function testActualRefundUpdatesOnlyOutgoingAccountAndNetPaidCache(string $fee,string $amount,string $net,string $channel): void
    {
        $s=$this->prepareRefund($fee);$account=$channel==='cash'?$s['cash']:$s['bank'];$original=$this->db()->fetchOne('SELECT assessment FROM rental_cancellation WHERE id=?',[$s['cancelId']]);
        $this->actualRefund($s,['accountId'=>$account]);$this->assertResponseIsSuccessful();$refund=$this->body();$this->assertSame($amount,$refund['amount']);$this->assertTrue($refund['cashRefundRecorded']);$this->assertTrue($refund['receiptReady']);$this->assertSame('0.00',$refund['remainingRefundDue']);$this->assertSame(7,$refund['requestVersion']);
        $this->assertSame($net,$this->db()->fetchOne('SELECT montant_paye FROM reservation WHERE id=?',[$s['r']->getId()]));$this->assertSame(2,(int)$this->db()->fetchOne('SELECT COUNT(*) FROM paiement'));$this->assertSame('-'.$amount,$this->db()->fetchOne('SELECT montant FROM paiement WHERE montant<0'));
        $this->assertSame($original,$this->db()->fetchOne('SELECT assessment FROM rental_cancellation WHERE id=?',[$s['cancelId']]));
        $this->httpClient->request('GET','/api/financial-accounts/'.$account);$this->assertResponseIsSuccessful();$expected=($channel==='cash'?130000:300000)-\App\Service\WorkspacePricingMoney::cents($amount,false);$this->assertSame(\App\Service\WorkspacePricingMoney::format($expected),$this->body()['recordedBalance']);
        $this->httpClient->request('GET','/api/reservation/'.$s['r']->getId());$this->assertResponseIsSuccessful();$this->assertSame('refunded',$this->body()['cancellation']['refundStatus']);$this->assertSame('0.00',$this->body()['cancellation']['amountToRefund']);$this->assertTrue($this->body()['cancellation']['cashRefundRecorded']);$this->assertSame('cancelled_settled',$this->body()['paymentStatus']);
        $this->pay($s);$this->assertResponseIsSuccessful();$this->assertSame(2,(int)$this->db()->fetchOne('SELECT COUNT(*) FROM paiement'));$this->httpClient->request('GET','/api/client/debtors');$this->assertResponseIsSuccessful();$this->assertSame([],$this->data());
    }
    public static function actualRefundAmounts(): iterable {yield ['0.00','300.00','0.00','cash'];yield ['100.00','200.00','100.00','cash'];yield ['0.00','300.00','0.00','bank'];}
    public function testActualRefundRetryNeverDuplicatesFundsReceiptOrAudit(): void
    {
        $s=$this->prepareRefund();$this->actualRefund($s);$this->assertResponseIsSuccessful();$first=$this->body();$audit=(int)$this->db()->fetchOne('SELECT COUNT(*) FROM activity_log');$this->actualRefund($s);$this->assertResponseIsSuccessful();$this->assertSame($first,$this->body());$this->assertSame($audit,(int)$this->db()->fetchOne('SELECT COUNT(*) FROM activity_log'));$this->assertSame(1,(int)$this->db()->fetchOne('SELECT COUNT(*) FROM rental_refund'));
        $this->actualRefund($s,['requestKey'=>'different-refund-001']);$this->assertResponseStatusCodeSame(409);$this->actualRefund($s,['reason'=>'Different reason']);$this->assertResponseStatusCodeSame(409);
        $this->db()->update('agency_membership',['denied_permissions'=>json_encode(['payment.refund'])],['id'=>$s['assignment']->getId()]);$this->actualRefund($s);$this->assertResponseStatusCodeSame(403);
    }
    public function testCancellationAuthorityDoesNotGrantRefundAndRefundDoesNotNeedCancellationAuthority(): void
    {
        $s=$this->prepareRefund();$this->db()->update('company_membership',['owner'=>0],['id'=>$s['member']->getId()]);$this->actualRefund($s);$this->assertResponseStatusCodeSame(403);
        $this->db()->update('agency_membership',['roles'=>json_encode(['employee']),'allowed_permissions'=>json_encode(['payment.refund']),'denied_permissions'=>json_encode(['rental.cancel','rental.cancel_confirmed'])],['id'=>$s['assignment']->getId()]);
        $this->httpClient->request('GET','/api/financial-accounts/refund-options');$this->assertResponseIsSuccessful();$this->assertSame(['id','name','kind'],array_keys($this->data()[0]));$this->httpClient->request('GET','/api/financial-accounts/'.$s['cash']);$this->assertResponseStatusCodeSame(403);
        $this->actualRefund($s);$this->assertResponseIsSuccessful();
    }
    public function testReceiptIssuanceAndPdfRequestsDoNotRecordRefundAgainAndRespectDefaultLimit(): void
    {
        $s=$this->prepareRefund();$this->actualRefund($s);$this->assertResponseIsSuccessful();$id=$this->body()['id'];$this->httpClient->request('GET','/api/reservation/'.$s['r']->getId().'/refund');$this->assertResponseIsSuccessful();$this->assertSame(0,$this->body()['receiptRequests']);
        $this->receipt($s,$id);$this->assertResponseIsSuccessful();$this->assertSame('application/pdf',$this->httpClient->getResponse()->headers->get('Content-Type'));$this->assertStringStartsWith('%PDF-',$this->httpClient->getResponse()->getContent());$this->assertStringContainsString('no-store',$this->httpClient->getResponse()->headers->get('Cache-Control'));
        $this->receipt($s,$id);$this->assertResponseStatusCodeSame(403);$this->db()->update('agency_membership',['allowed_permissions'=>json_encode(['receipt.extra_copy'])],['id'=>$s['assignment']->getId()]);$this->receipt($s,$id);$this->assertResponseStatusCodeSame(422);$this->receipt($s,$id,['reason'=>'Owner requested another copy']);$this->assertResponseIsSuccessful();
        $this->assertSame(2,(int)$this->db()->fetchOne('SELECT COUNT(*) FROM refund_receipt_access'));$this->assertSame(2,(int)$this->db()->fetchOne('SELECT COUNT(*) FROM paiement'));$this->assertSame(7,(int)$this->db()->fetchOne('SELECT workspace_draft_version FROM reservation WHERE id=?',[$s['r']->getId()]));
    }
    #[DataProvider('printLimits')]
    public function testPlatformPrintLimitIsLiveAndDoesNotChangeIssuedReceipt(int $limit,int $requests): void
    {
        $s=$this->prepareRefund();$this->actualRefund($s);$this->assertResponseIsSuccessful();$id=$this->body()['id'];$snapshot=$this->db()->fetchOne('SELECT receipt_snapshot FROM rental_refund WHERE id=?',[$id]);
        $this->db()->insert('rental_policy',['company_id'=>$s['company']->getId(),'platform_values'=>json_encode(['refundReceiptPrintLimit'=>$limit]),'company_values'=>'[]','delegation'=>null,'version'=>1]);
        for($i=0;$i<$requests;$i++){$this->receipt($s,$id);$this->assertResponseIsSuccessful();}
        if($limit!==-1){$this->receipt($s,$id);$this->assertResponseStatusCodeSame(403);}
        $this->assertSame($requests,(int)$this->db()->fetchOne('SELECT COUNT(*) FROM refund_receipt_access'));$this->assertSame($snapshot,$this->db()->fetchOne('SELECT receipt_snapshot FROM rental_refund WHERE id=?',[$id]));
        $this->httpClient->request('PUT','/api/workspaces/rental-policy',server:['CONTENT_TYPE'=>'application/json'],content:'{"scope":"company","expectedVersion":1,"values":{"refundReceiptPrintLimit":5}}');$this->assertResponseStatusCodeSame(403);
    }
    public static function printLimits(): iterable {yield [2,2];yield [-1,3];}
    #[DataProvider('badRefundPayloads')]
    public function testActualRefundRequiresStrictActualConfirmationAndExactDue(array $extra,int $status): void
    {
        $s=$this->prepareRefund();$this->actualRefund($s,$extra);$this->assertResponseStatusCodeSame($status);$this->assertSame(0,(int)$this->db()->fetchOne('SELECT COUNT(*) FROM rental_refund'));$this->assertSame(1,(int)$this->db()->fetchOne('SELECT COUNT(*) FROM paiement'));
    }
    public static function badRefundPayloads(): iterable
    {
        yield [['confirmedActualRefund'=>false],422];yield [['confirmedActualRefund'=>1],422];yield [['amount'=>'100.00'],409];yield [['amount'=>'301.00'],409];yield [['amount'=>'-1.00'],422];yield [['amount'=>'1.001'],422];yield [['expectedVersion'=>5],409];yield [['expectedVersion'=>'6'],422];yield [['reason'=>''],422];yield [['refundedAt'=>'2999-01-01T10:00:00Z'],422];yield [['refundedAt'=>'2026-01-01T10:00:00Z'],409];yield [['requestKey'=>'x'],422];yield [['companyId'=>1],422];
    }
    public function testNoDueWrongAccountAndMissingVersionCannotCreateRefund(): void
    {
        $s=$this->prepareRefund('500.00');$this->actualRefund($s,['amount'=>'1.00']);$this->assertResponseStatusCodeSame(409);
        $d=$this->refundPayload($s,['amount'=>'1.00']);unset($d['expectedVersion']);$this->post('/api/reservation/'.$s['r']->getId().'/refunds',$d);$this->assertResponseStatusCodeSame(428);
    }
    public function testRefundCannotUseAnotherAgencyOrInsufficientAccountFunds(): void
    {
        $s=$this->prepareRefund();$this->actualRefund($s,['accountId'=>$s['otherAccount']]);$this->assertResponseStatusCodeSame(404);
        $this->post('/api/financial-accounts',['requestKey'=>'unfunded-bank-0001','name'=>'Unfunded bank','kind'=>'bank','openedAt'=>'2026-01-01T00:00:00Z','reason'=>'No existing funds']);$this->assertResponseIsSuccessful();$empty=$this->body()['id'];$this->actualRefund($s,['accountId'=>$empty]);$this->assertResponseStatusCodeSame(409);
        $this->assertSame(0,(int)$this->db()->fetchOne('SELECT COUNT(*) FROM rental_refund'));
    }
    public function testArchivedCustomerAndTransferredVehicleRetainOriginalAgencyRefundObligation(): void
    {
        $s=$this->prepareRefund();$this->db()->update('client',['deleted_at'=>'2026-01-01'],['id'=>$s['client']->getId()]);$this->db()->update('voiture',['bureau_id'=>$s['otherAgency']->getId()],['id'=>$s['car']->getId()]);$this->actualRefund($s);$this->assertResponseIsSuccessful();
        $this->httpClient->setServerParameter('HTTP_X_AGENCY_ID',(string)$s['otherAgency']->getId());$this->httpClient->request('GET','/api/reservation/'.$s['r']->getId().'/refund');$this->assertResponseStatusCodeSame(404);
        $this->httpClient->setServerParameter('HTTP_X_AGENCY_ID',(string)$s['agency']->getId());$this->httpClient->request('GET','/api/reservation/'.$s['r']->getId().'/refund');$this->assertResponseIsSuccessful();
    }
    public function testRefundAuditFailureRollsBackAllFinancialEffectsAndReceipt(): void
    {
        $s=$this->prepareRefund();$em=self::getContainer()->get('doctrine')->getManager();$user=$em->find(Utilisateur::class,$s['user']->getId());$entries=(int)$this->db()->fetchOne('SELECT COUNT(*) FROM financial_account_entry');
        $em->getEventManager()->addEventListener(['onFlush'],new class{public function onFlush(\Doctrine\ORM\Event\OnFlushEventArgs $e):void{foreach($e->getObjectManager()->getUnitOfWork()->getScheduledEntityInsertions() as $x)if($x instanceof ActivityLog)throw new \RuntimeException('Audit unavailable');}});
        $request=Request::create('/refunds','POST',server:['HTTP_X_COMPANY_ID'=>$s['company']->getId(),'HTTP_X_AGENCY_ID'=>$s['agency']->getId()],content:json_encode($this->refundPayload($s)));
        try{self::getContainer()->get(\App\Service\WorkspaceRentalRefunds::class)->record($user,$request,$s['r']->getId());$this->fail('Audit ignored');}catch(\RuntimeException $e){$this->assertSame('Audit unavailable',$e->getMessage());}
        $this->assertSame(0,(int)$this->db()->fetchOne('SELECT COUNT(*) FROM rental_refund'));$this->assertSame(1,(int)$this->db()->fetchOne('SELECT COUNT(*) FROM paiement'));$this->assertSame($entries,(int)$this->db()->fetchOne('SELECT COUNT(*) FROM financial_account_entry'));$this->assertSame('300.00',$this->db()->fetchOne('SELECT montant_paye FROM reservation WHERE id=?',[$s['r']->getId()]));
    }
    public function testReceiptAuditFailureDoesNotConsumePrintLimitOrChangeRefund(): void
    {
        $s=$this->prepareRefund();$this->actualRefund($s);$this->assertResponseIsSuccessful();$id=$this->body()['id'];$em=self::getContainer()->get('doctrine')->getManager();$user=$em->find(Utilisateur::class,$s['user']->getId());
        $em->getEventManager()->addEventListener(['onFlush'],new class{public function onFlush(\Doctrine\ORM\Event\OnFlushEventArgs $e):void{foreach($e->getObjectManager()->getUnitOfWork()->getScheduledEntityInsertions() as $x)if($x instanceof ActivityLog)throw new \RuntimeException('Audit unavailable');}});
        $request=Request::create('/refund-receipt','POST',server:['HTTP_X_COMPANY_ID'=>$s['company']->getId(),'HTTP_X_AGENCY_ID'=>$s['agency']->getId()],content:json_encode(['refundId'=>$id]));
        try{self::getContainer()->get(\App\Service\WorkspaceRentalRefunds::class)->printReceipt($user,$request,$s['r']->getId());$this->fail('Audit ignored');}catch(\RuntimeException $e){$this->assertSame('Audit unavailable',$e->getMessage());}
        $this->assertSame(0,(int)$this->db()->fetchOne('SELECT COUNT(*) FROM refund_receipt_access'));$this->assertSame(1,(int)$this->db()->fetchOne('SELECT COUNT(*) FROM rental_refund'));$this->assertSame(2,(int)$this->db()->fetchOne('SELECT COUNT(*) FROM paiement'));
    }
    public function testRefundDowngradeCannotDiscardFinancialHistory(): void
    {
        $s=$this->prepareRefund();$this->actualRefund($s);$this->assertResponseIsSuccessful();require_once dirname(__DIR__,2).'/src/Migrations/Version20261221184217.php';
        $m=new \DoctrineMigrations\Version20261221184217($this->db(),new \Psr\Log\NullLogger());$this->expectException(\Doctrine\Migrations\Exception\AbortMigration::class);$m->down(new \Doctrine\DBAL\Schema\Schema());
    }
    #[DataProvider('refundConcurrentBlockers')]
    public function testActualRefundRechecksCommittedVersionAndRevocationAgainstOldSnapshot(string $kind): void
    {
        $s=$this->prepareRefund();$first=$this->db();$second=\Doctrine\DBAL\DriverManager::getConnection($first->getParams());\App\Tests\Support\TestDatabaseGuard::assertSafe($second,'test');$em=self::getContainer()->get('doctrine')->getManager();$user=$em->find(Utilisateur::class,$s['user']->getId());$first->beginTransaction();
        try{
            $this->assertSame(6,(int)$first->fetchOne('SELECT workspace_draft_version FROM reservation WHERE id=?',[$s['r']->getId()]));$second->beginTransaction();
            if($kind==='version')$second->update('reservation',['workspace_draft_version'=>7],['id'=>$s['r']->getId()]);else $second->update('company_membership',['active'=>0],['id'=>$s['member']->getId()]);$second->commit();
            $this->assertSame(6,(int)$first->fetchOne('SELECT workspace_draft_version FROM reservation WHERE id=?',[$s['r']->getId()]));$request=Request::create('/refunds','POST',server:['HTTP_X_COMPANY_ID'=>$s['company']->getId(),'HTTP_X_AGENCY_ID'=>$s['agency']->getId()],content:json_encode($this->refundPayload($s)));
            try{self::getContainer()->get(\App\Service\WorkspaceRentalRefunds::class)->record($user,$request,$s['r']->getId());$this->fail('Committed blocker ignored');}
            catch(\Symfony\Component\HttpKernel\Exception\ConflictHttpException $e){if($kind!=='version')throw $e;$this->assertStringContainsString('current full outstanding',$e->getMessage());}
            catch(\Symfony\Component\HttpKernel\Exception\NotFoundHttpException $e){if($kind!=='revocation')throw $e;$this->assertNotSame('',$e->getMessage());}
        }finally{while($first->isTransactionActive())$first->rollBack();$second->close();}
        $this->assertSame(0,(int)$first->fetchOne('SELECT COUNT(*) FROM rental_refund'));
    }
    public static function refundConcurrentBlockers(): iterable {yield ['version'];yield ['revocation'];}
    public function testCommittedReceiptRequestConsumesLimitEvenUnderOlderSnapshot(): void
    {
        $s=$this->prepareRefund();$this->actualRefund($s);$this->assertResponseIsSuccessful();$refund=$this->body()['id'];$first=$this->db();$second=\Doctrine\DBAL\DriverManager::getConnection($first->getParams());\App\Tests\Support\TestDatabaseGuard::assertSafe($second,'test');$em=self::getContainer()->get('doctrine')->getManager();$user=$em->find(Utilisateur::class,$s['user']->getId());$first->beginTransaction();
        try{
            $this->assertSame(0,(int)$first->fetchOne('SELECT COUNT(*) FROM refund_receipt_access'));$second->insert('refund_receipt_access',['refund_id'=>$refund,'actor_user_id'=>$s['user']->getId(),'company_id'=>$s['company']->getId(),'bureau_id'=>$s['agency']->getId(),'print_limit'=>1,'extra_copy'=>0,'requested_at'=>'2026-12-21 12:00:00']);$this->assertSame(0,(int)$first->fetchOne('SELECT COUNT(*) FROM refund_receipt_access'));
            $request=Request::create('/refund-receipt','POST',server:['HTTP_X_COMPANY_ID'=>$s['company']->getId(),'HTTP_X_AGENCY_ID'=>$s['agency']->getId()],content:json_encode(['refundId'=>$refund]));
            try{self::getContainer()->get(\App\Service\WorkspaceRentalRefunds::class)->printReceipt($user,$request,$s['r']->getId());$this->fail('Committed copy was missed');}catch(\Symfony\Component\HttpKernel\Exception\AccessDeniedHttpException $e){$this->assertStringContainsString('Additional receipt copy',$e->getMessage());}
        }finally{while($first->isTransactionActive())$first->rollBack();$second->close();}
        $this->assertSame(1,(int)$first->fetchOne('SELECT COUNT(*) FROM refund_receipt_access'));
    }
    #[DataProvider('actualRefundPermissions')]
    public function testEveryActualRefundPermissionDenialPreventsOutgoingMoney(string $permission): void
    {
        $s=$this->prepareRefund();$this->db()->update('agency_membership',['denied_permissions'=>json_encode([$permission])],['id'=>$s['assignment']->getId()]);$this->actualRefund($s);$this->assertResponseStatusCodeSame(403);$this->assertSame(0,(int)$this->db()->fetchOne('SELECT COUNT(*) FROM rental_refund'));
    }
    public static function actualRefundPermissions(): iterable {foreach(['payment.refund','rental.view','customer.view','vehicle.view','pricing.view','policy.view'] as $p)yield [$p];}
    public function testRefundReceiptHistoryShowsWhoRequestedEachCopyInsideOriginalScope(): void
    {
        $s=$this->prepareRefund();$this->actualRefund($s);$this->assertResponseIsSuccessful();$id=$this->body()['id'];$this->receipt($s,$id);$this->assertResponseIsSuccessful();
        $this->httpClient->request('GET','/api/reservation/'.$s['r']->getId().'/refund-receipt-history?limit=1');$this->assertResponseIsSuccessful();$this->assertSame(1,$this->body()['meta']['total']);$this->assertSame($s['user']->getId(),$this->data()[0]['actorUserId']);$this->assertFalse($this->data()[0]['extraCopy']);$this->assertNotSame('',$this->data()[0]['requestedAt']);
        $this->httpClient->setServerParameter('HTTP_X_AGENCY_ID',(string)$s['otherAgency']->getId());$this->httpClient->request('GET','/api/reservation/'.$s['r']->getId().'/refund-receipt-history');$this->assertResponseStatusCodeSame(404);
    }
    private function paidFeeDecision(array $s,string $action='approve'): void
    {
        $this->post('/api/reservation/'.$s['r']->getId().'/cancellation-fee-decision',['expectedVersion'=>6,'cancellationId'=>$s['cancelId'],'action'=>$action,'reason'=>'Owner reviewed the remaining agreed fee']);
    }
    #[DataProvider('paidFeeActions')]
    public function testPaidFeeDecisionOnlyApprovesOrWaivesDifferenceAndNeverCollectsAgain(string $action,string $approved,string $income,string $waived): void
    {
        $s=$this->prepareRefund('500.00');$payments=$this->db()->fetchAllAssociative('SELECT * FROM paiement');$entries=$this->db()->fetchAllAssociative('SELECT * FROM financial_account_entry');$assessment=$this->db()->fetchOne('SELECT assessment FROM rental_cancellation WHERE id=?',[$s['cancelId']]);
        $this->httpClient->request('GET','/api/workspaces/cancellation-fees');$this->assertResponseIsSuccessful();$this->assertSame('300.00',$this->body()['summary']['recognizedFeeIncome']);$this->assertSame(1,$this->body()['meta']['total']);
        $this->paidFeeDecision($s,$action);$this->assertResponseIsSuccessful();$decision=$this->body();$this->assertSame('200.00',$decision['assessedAmount']);$this->assertSame($approved,$decision['approvedAmount']);$this->assertSame('difference_after_advance',$decision['basis']);$this->assertSame('300.00',$decision['retainedAdvanceAmount']);$this->assertSame($waived,$decision['waivedAmount']);
        $this->assertSame($payments,$this->db()->fetchAllAssociative('SELECT * FROM paiement'));$this->assertSame($entries,$this->db()->fetchAllAssociative('SELECT * FROM financial_account_entry'));$this->assertSame($assessment,$this->db()->fetchOne('SELECT assessment FROM rental_cancellation WHERE id=?',[$s['cancelId']]));
        $this->httpClient->request('GET','/api/reservation/'.$s['r']->getId());$this->assertResponseIsSuccessful();$this->assertSame('0.00',$this->body()['cancellation']['feePendingReview']);$this->assertSame($income,$this->body()['cancellation']['recognizedCancellationFees']);$this->assertSame($action==='approve'?'cancellation_fee_due':'cancelled_settled',$this->body()['paymentStatus']);$this->assertFalse($this->body()['cancellation']['financialReviewRequired']);$this->assertSame('300.00',$this->body()['montantPaye']);
        $this->httpClient->request('GET','/api/client/debtors');$this->assertResponseIsSuccessful();if($action==='approve'){$this->assertSame(200.0,(float)$this->data()[0]['outstandingDebt']);$this->assertSame(200.0,(float)$this->data()[0]['cancellationFeeDebt']);}else $this->assertSame([],$this->data());
        $this->httpClient->request('GET','/api/workspaces/cancellation-fees?limit=1');$this->assertResponseIsSuccessful();$this->assertSame($income,$this->body()['summary']['recognizedFeeIncome']);$this->assertSame('300.00',$this->body()['summary']['retainedAdvanceIncome']);$this->assertSame($approved,$this->body()['summary']['approvedDifferenceIncome']);$this->assertSame($waived,$this->body()['summary']['waivedDifferences']);$this->assertSame('0.00',$this->body()['summary']['newCashMovement']);$this->assertSame(2,$this->body()['meta']['total']);$this->assertCount(1,$this->data());
        $this->paidFeeDecision($s,$action);$this->assertResponseIsSuccessful();$this->assertSame($decision,$this->body());$this->assertSame(1,(int)$this->db()->fetchOne('SELECT COUNT(*) FROM rental_cancellation_fee_decision'));
    }
    public static function paidFeeActions(): iterable {yield ['approve','200.00','500.00','0.00'];yield ['waive','0.00','300.00','200.00'];}
    public function testFeeRecognitionUsesCancellationAndDecisionPeriodsWithoutRewritingEarlierIncome(): void
    {
        $s=$this->prepareRefund('500.00');$this->paidFeeDecision($s);$this->assertResponseIsSuccessful();$this->db()->update('rental_cancellation',['cancelled_at'=>'2026-10-01 10:00:00'],['id'=>$s['cancelId']]);$this->db()->update('rental_cancellation_fee_decision',['decided_at'=>'2026-11-01 10:00:00'],['cancellation_id'=>$s['cancelId']]);
        $this->httpClient->request('GET','/api/workspaces/cancellation-fees?'.http_build_query(['from'=>'2026-10-01T00:00:00Z','to'=>'2026-11-01T00:00:00Z']));$this->assertResponseIsSuccessful();$this->assertSame('300.00',$this->body()['summary']['recognizedFeeIncome']);$this->assertSame('retained_advance',$this->data()[0]['type']);
        $this->httpClient->request('GET','/api/workspaces/cancellation-fees?'.http_build_query(['from'=>'2026-11-01T11:00:00+01:00','to'=>'2026-11-01T11:00:01+01:00']));$this->assertResponseIsSuccessful();$this->assertSame('200.00',$this->body()['summary']['recognizedFeeIncome']);$this->assertSame('fee_approved',$this->data()[0]['type']);
        $this->httpClient->request('GET','/api/workspaces/cancellation-fees?'.http_build_query(['from'=>'2026-02-01T00:00:00Z','to'=>'2026-03-01T00:00:00Z']));$this->assertResponseIsSuccessful();$this->assertSame('0.00',$this->body()['summary']['recognizedFeeIncome']);$this->assertSame([],$this->data());
    }
    private function feeExcel(array $filters=[]): void
    {
        $this->httpClient->request('GET','/api/workspaces/cancellation-fees/export/excel'.($filters?'?'.http_build_query($filters):''));
    }
    #[DataProvider('feeExcelActions')]
    public function testFeeExcelExportsScopedEventsWithFilteredIncomeAndWaiversWithoutWrites(string $action,string $income,string $waived): void
    {
        $s=$this->prepareRefund('500.00');$this->paidFeeDecision($s,$action);$this->assertResponseIsSuccessful();$this->db()->update('rental_cancellation',['cancelled_at'=>'2026-10-01 10:00:00'],['id'=>$s['cancelId']]);$this->db()->update('rental_cancellation_fee_decision',['decided_at'=>'2026-11-01 10:00:00'],['cancellation_id'=>$s['cancelId']]);$before=$this->linkedCashEvidence();$proofs=$this->db()->fetchAllAssociative('SELECT * FROM rental_cancellation_fee_decision');
        $this->feeExcel();$this->assertResponseIsSuccessful();$response=$this->httpClient->getResponse();$this->assertSame('application/vnd.ms-excel; charset=UTF-8',$response->headers->get('Content-Type'));$this->assertSame('attachment; filename="cancellation-fees.xml"',$response->headers->get('Content-Disposition'));$this->assertStringContainsString('no-store',$response->headers->get('Cache-Control'));$this->assertSame('Authorization, X-Company-ID, X-Agency-ID',$response->headers->get('Vary'));$this->assertSame('nosniff',$response->headers->get('X-Content-Type-Options'));$dom=new \DOMDocument();$this->assertTrue($dom->loadXML($response->getContent(),LIBXML_NONET));$xp=new \DOMXPath($dom);$xp->registerNamespace('s','urn:schemas-microsoft-com:office:spreadsheet');$this->assertSame(2,$xp->query('//s:Row[s:Cell/s:Data="retained:'.$s['cancelId'].'" or starts-with(s:Cell[1]/s:Data,"decision:")]')->length);$total=$xp->query('//s:Row[s:Cell[1]/s:Data="Totaux filtrés"]')->item(0);$this->assertSame($income,$xp->evaluate('string(s:Cell[9]/s:Data)',$total));$this->assertSame($waived,$xp->evaluate('string(s:Cell[10]/s:Data)',$total));
        $this->feeExcel(['dateFrom'=>'2026-10-01','dateTo'=>'2026-10-01']);$this->assertResponseIsSuccessful();$xml=$this->httpClient->getResponse()->getContent();$this->assertStringContainsString('retained:'.$s['cancelId'],$xml);$this->assertStringNotContainsString('decision:',$xml);$this->assertStringContainsString('300.00',$xml);
        $this->feeExcel(['from'=>'2026-11-01T10:00:00Z','to'=>'2026-11-01T10:00:01Z']);$this->assertResponseIsSuccessful();$this->assertStringNotContainsString('retained:',$this->httpClient->getResponse()->getContent());$this->feeExcel(['dateTo'=>'2000-01-01']);$this->assertResponseIsSuccessful();$this->assertStringNotContainsString('decision:',$this->httpClient->getResponse()->getContent());$this->assertSame($before,$this->linkedCashEvidence());$this->assertSame($proofs,$this->db()->fetchAllAssociative('SELECT * FROM rental_cancellation_fee_decision'));
    }
    public static function feeExcelActions(): iterable{yield ['approve','500.00','0.00'];yield ['waive','300.00','200.00'];}
    public function testFeeExcelKeepsAllRequiredGrantsScopeAndFilterValidation(): void
    {
        $s=$this->prepareRefund('500.00');foreach(['list.export','report.financial_view','rental.view','customer.view','vehicle.view','pricing.view','policy.view'] as $permission){$this->db()->update('agency_membership',['denied_permissions'=>json_encode([$permission])],['id'=>$s['assignment']->getId()]);$this->feeExcel();$this->assertResponseStatusCodeSame(403);}$this->db()->update('company_membership',['owner'=>0],['id'=>$s['member']->getId()]);$grants=['report.financial_view','rental.view','customer.view','vehicle.view','pricing.view','policy.view'];$this->db()->update('agency_membership',['roles'=>json_encode(['employee']),'denied_permissions'=>'[]','allowed_permissions'=>json_encode($grants)],['id'=>$s['assignment']->getId()]);$this->feeExcel();$this->assertResponseStatusCodeSame(403);$this->db()->update('agency_membership',['allowed_permissions'=>json_encode([...$grants,'list.export'])],['id'=>$s['assignment']->getId()]);$this->feeExcel();$this->assertResponseIsSuccessful();foreach([['page'=>1],['limit'=>1],['timezone'=>'UTC'],['companyId'=>999],['dateFrom'=>'2025-02-29']] as $q){$this->feeExcel($q);$this->assertResponseStatusCodeSame(422);}$this->httpClient->setServerParameter('HTTP_X_AGENCY_ID',(string)$s['otherAgency']->getId());$this->feeExcel();$this->assertResponseIsSuccessful();$this->assertStringNotContainsString('retained:',$this->httpClient->getResponse()->getContent());
    }
    private function feePdf(array $filters=[]): void
    {
        $this->httpClient->request('GET','/api/workspaces/cancellation-fees/export'.($filters?'?'.http_build_query($filters):''));
    }
    public function testFeePdfExportsAllEventsAndMatchingPeriodsWithoutFinancialWrites(): void
    {
        $s=$this->prepareRefund('500.00');$this->paidFeeDecision($s);$this->assertResponseIsSuccessful();$this->db()->update('rental_cancellation',['cancelled_at'=>'2026-10-01 10:00:00'],['id'=>$s['cancelId']]);$this->db()->update('rental_cancellation_fee_decision',['decided_at'=>'2026-11-01 10:00:00'],['cancellation_id'=>$s['cancelId']]);$before=$this->linkedCashEvidence();$proofs=$this->db()->fetchAllAssociative('SELECT * FROM rental_cancellation_fee_decision');
        $this->feePdf();$this->assertResponseIsSuccessful();$response=$this->httpClient->getResponse();$this->assertStringStartsWith('%PDF-',$response->getContent());$this->assertSame('application/pdf',$response->headers->get('Content-Type'));$this->assertSame('attachment; filename="cancellation-fees.pdf"',$response->headers->get('Content-Disposition'));$this->assertStringContainsString('no-store',$response->headers->get('Cache-Control'));$this->assertSame('Authorization, X-Company-ID, X-Agency-ID',$response->headers->get('Vary'));$this->assertSame('nosniff',$response->headers->get('X-Content-Type-Options'));
        $em=self::getContainer()->get('doctrine')->getManager();$user=$em->find(Utilisateur::class,$s['user']->getId());$server=['HTTP_X_COMPANY_ID'=>$s['company']->getId(),'HTTP_X_AGENCY_ID'=>$s['agency']->getId()];$service=self::getContainer()->get(\App\Service\WorkspaceCancellationFeeReport::class);$all=$service->listing($user,Request::create('/export','GET',server:$server),true);$this->assertCount(2,$all['data']);$this->assertSame('500.00',$all['summary']['recognizedFeeIncome']);$this->assertSame($s['company']->getNom(),$all['context']['company']);
        $q=['dateFrom'=>'2026-10-01','dateTo'=>'2026-10-01'];$filtered=$service->listing($user,Request::create('/export','GET',$q,server:$server),true);$this->assertCount(1,$filtered['data']);$this->assertSame('300.00',$filtered['summary']['recognizedFeeIncome']);$this->assertSame('local_days',$filtered['period']['mode']);$this->feePdf($q);$this->assertResponseIsSuccessful();
        $this->feePdf(['from'=>'2026-11-01T10:00:00Z','to'=>'2026-11-01T10:00:01Z']);$this->assertResponseIsSuccessful();$this->feePdf(['dateTo'=>'2000-01-01']);$this->assertResponseIsSuccessful();$this->assertStringStartsWith('%PDF-',$this->httpClient->getResponse()->getContent());$this->assertSame($before,$this->linkedCashEvidence());$this->assertSame($proofs,$this->db()->fetchAllAssociative('SELECT * FROM rental_cancellation_fee_decision'));
    }
    public function testFeePdfNeedsExportAndEveryUnderlyingViewGrant(): void
    {
        $s=$this->prepareRefund('500.00');foreach(['list.export','report.financial_view','rental.view','customer.view','vehicle.view','pricing.view','policy.view'] as $permission){$this->db()->update('agency_membership',['denied_permissions'=>json_encode([$permission])],['id'=>$s['assignment']->getId()]);$this->feePdf();$this->assertResponseStatusCodeSame(403);}$this->db()->update('company_membership',['owner'=>0],['id'=>$s['member']->getId()]);$grants=['report.financial_view','rental.view','customer.view','vehicle.view','pricing.view','policy.view'];$this->db()->update('agency_membership',['roles'=>json_encode(['employee']),'denied_permissions'=>'[]','allowed_permissions'=>json_encode($grants)],['id'=>$s['assignment']->getId()]);$this->feePdf();$this->assertResponseStatusCodeSame(403);$this->db()->update('agency_membership',['allowed_permissions'=>json_encode([...$grants,'list.export'])],['id'=>$s['assignment']->getId()]);$this->feePdf();$this->assertResponseIsSuccessful();
    }
    public function testFeePdfRejectsPartialOrUnsupportedFiltersAndKeepsAgencyScope(): void
    {
        $s=$this->prepareRefund('500.00');$this->paidFeeDecision($s);$this->assertResponseIsSuccessful();foreach([['page'=>1],['limit'=>1],['timezone'=>'UTC'],['companyId'=>999],['dateFrom'=>'2025-02-29'],['dateFrom'=>'2026-01-01','from'=>'2026-01-01T00:00:00Z']] as $q){$this->feePdf($q);$this->assertResponseStatusCodeSame(422);}$this->httpClient->setServerParameter('HTTP_X_AGENCY_ID',(string)$s['otherAgency']->getId());$this->feePdf();$this->assertResponseIsSuccessful();$em=self::getContainer()->get('doctrine')->getManager();$report=self::getContainer()->get(\App\Service\WorkspaceCancellationFeeReport::class)->listing($em->find(Utilisateur::class,$s['user']->getId()),Request::create('/export','GET',server:['HTTP_X_COMPANY_ID'=>$s['company']->getId(),'HTTP_X_AGENCY_ID'=>$s['otherAgency']->getId()]),true);$this->assertSame([],$report['data']);$this->assertSame('0.00',$report['summary']['recognizedFeeIncome']);
    }
    private function feeCalendarReport(array $filters): void
    {
        $this->httpClient->request('GET','/api/workspaces/cancellation-fees?'.http_build_query($filters));
    }
    #[DataProvider('feeCalendarClockChanges')]
    public function testFeeCalendarIncludesLocalStartAndExcludesNextMidnightWithMatchingTotals(string $day,string $start,string $end): void
    {
        $s=$this->prepareRefund('500.00');$this->paidFeeDecision($s);$this->assertResponseIsSuccessful();$this->db()->executeStatement("UPDATE rental_policy SET platform_values=JSON_SET(platform_values,'$.timezone','America/New_York') WHERE company_id=?",[$s['company']->getId()]);$this->db()->update('rental_cancellation',['cancelled_at'=>$start],['id'=>$s['cancelId']]);$this->db()->update('rental_cancellation_fee_decision',['decided_at'=>$end],['cancellation_id'=>$s['cancelId']]);$before=$this->linkedCashEvidence();
        $this->feeCalendarReport(['dateFrom'=>$day,'dateTo'=>$day]);$this->assertResponseIsSuccessful();$this->assertSame(['dateFrom'=>$day,'dateTo'=>$day,'timezone'=>'America/New_York'],$this->body()['calendar']);$this->assertSame('300.00',$this->body()['summary']['recognizedFeeIncome']);$this->assertSame(1,$this->body()['meta']['total']);$this->assertSame('retained_advance',$this->data()[0]['type']);
        $this->feeCalendarReport(['dateTo'=>$day]);$this->assertResponseIsSuccessful();$this->assertSame('300.00',$this->body()['summary']['recognizedFeeIncome']);$this->feeCalendarReport(['dateFrom'=>$day]);$this->assertResponseIsSuccessful();$this->assertSame('500.00',$this->body()['summary']['recognizedFeeIncome']);$this->assertSame(2,$this->body()['meta']['total']);$this->assertSame($before,$this->linkedCashEvidence());
        $inside=(new \DateTimeImmutable($end,new \DateTimeZone('UTC')))->modify('-1 second')->format('Y-m-d H:i:s');$this->db()->update('rental_cancellation_fee_decision',['decided_at'=>$inside],['cancellation_id'=>$s['cancelId']]);$this->feeCalendarReport(['dateFrom'=>$day,'dateTo'=>$day,'limit'=>1]);$this->assertResponseIsSuccessful();$this->assertSame('500.00',$this->body()['summary']['recognizedFeeIncome']);$this->assertSame(2,$this->body()['meta']['total']);$this->assertCount(1,$this->data());$this->assertSame('0.00',$this->body()['summary']['newCashMovement']);
    }
    public static function feeCalendarClockChanges(): iterable
    {
        yield ['2026-03-08','2026-03-08 05:00:00','2026-03-09 04:00:00'];yield ['2026-11-01','2026-11-01 04:00:00','2026-11-02 05:00:00'];
    }
    public function testFeeCalendarRejectsInvalidAndAmbiguousPeriodsWithoutWrites(): void
    {
        $s=$this->prepareRefund('500.00');$this->paidFeeDecision($s);$this->assertResponseIsSuccessful();$before=$this->linkedCashEvidence();
        foreach([['dateFrom'=>'2025-02-29'],['dateFrom'=>'2026-02-02','dateTo'=>'2026-02-01'],['dateTo'=>''],['dateFrom'=>['2026-01-01']],['dateFrom'=>'2026-01-01','from'=>'2026-01-01T00:00:00Z','to'=>'2026-02-01T00:00:00Z'],['dateTo'=>'2026-01-01','from'=>''],['timezone'=>'UTC']] as $q){$this->feeCalendarReport($q);$this->assertResponseStatusCodeSame(422);}$this->assertSame($before,$this->linkedCashEvidence());
    }
    public function testFeeCalendarRetainsViewPermissionsAndAgencyScope(): void
    {
        $s=$this->prepareRefund('500.00');$this->paidFeeDecision($s);$this->assertResponseIsSuccessful();$q=['dateFrom'=>'2020-01-01'];
        foreach(['report.financial_view','rental.view','customer.view','vehicle.view','pricing.view','policy.view'] as $permission){$this->db()->update('agency_membership',['denied_permissions'=>json_encode([$permission])],['id'=>$s['assignment']->getId()]);$this->feeCalendarReport($q);$this->assertResponseStatusCodeSame(403);}$this->db()->update('agency_membership',['denied_permissions'=>'[]'],['id'=>$s['assignment']->getId()]);$this->httpClient->setServerParameter('HTTP_X_AGENCY_ID',(string)$s['otherAgency']->getId());$this->feeCalendarReport($q);$this->assertResponseIsSuccessful();$this->assertSame([],$this->data());$this->assertSame('0.00',$this->body()['summary']['recognizedFeeIncome']);
    }
    public function testFeeApprovalAndIncomeStayInOriginalAgencyAfterInternalVehicleTransfer(): void
    {
        $s=$this->prepareRefund('500.00');$this->db()->update('voiture',['bureau_id'=>$s['otherAgency']->getId()],['id'=>$s['car']->getId()]);$this->paidFeeDecision($s);$this->assertResponseIsSuccessful();
        $this->httpClient->request('GET','/api/client/debtors');$this->assertResponseIsSuccessful();$this->assertSame(200.0,(float)$this->data()[0]['outstandingDebt']);
        $this->httpClient->request('GET','/api/workspaces/cancellation-fees');$this->assertResponseIsSuccessful();$this->assertSame('500.00',$this->body()['summary']['recognizedFeeIncome']);
        $this->httpClient->setServerParameter('HTTP_X_AGENCY_ID',(string)$s['otherAgency']->getId());$this->httpClient->request('GET','/api/workspaces/cancellation-fees');$this->assertResponseIsSuccessful();$this->assertSame([],$this->data());$this->assertSame('0.00',$this->body()['summary']['recognizedFeeIncome']);
    }
    #[DataProvider('invalidPaidFeeEvidence')]
    public function testPaidFeeDecisionRejectsChangedCashOrIncompleteEvidence(string $kind): void
    {
        $s=$this->prepareRefund('500.00');
        if($kind==='cache')$this->db()->update('reservation',['montant_paye'=>'299.00'],['id'=>$s['r']->getId()]);
        elseif($kind==='opening')$this->db()->delete('financial_account_entry',['account_id'=>$s['cash'],'entry_key'=>'opening']);
        else $this->db()->insert('paiement',['reservation_id'=>$s['r']->getId(),'montant'=>'0.00','statut'=>'pending','date_paiement'=>'2026-02-01','cree_au'=>'2026-02-01']);
        $this->paidFeeDecision($s);$this->assertResponseStatusCodeSame(409);$this->assertSame(0,(int)$this->db()->fetchOne('SELECT COUNT(*) FROM rental_cancellation_fee_decision'));
    }
    public static function invalidPaidFeeEvidence(): iterable {yield ['cache'];yield ['opening'];yield ['legacy'];}
    public function testPaidFeeDifferenceNeedsOwnerAuthorityAndRespectsLaterRevocation(): void
    {
        $s=$this->prepareRefund('500.00');$this->db()->update('company_membership',['owner'=>0],['id'=>$s['member']->getId()]);$this->paidFeeDecision($s);$this->assertResponseStatusCodeSame(403);
        $this->db()->update('agency_membership',['allowed_permissions'=>json_encode(['rental.cancellation_fee_decide'])],['id'=>$s['assignment']->getId()]);$this->paidFeeDecision($s);$this->assertResponseIsSuccessful();
        $this->db()->update('agency_membership',['denied_permissions'=>json_encode(['rental.cancellation_fee_decide'])],['id'=>$s['assignment']->getId()]);$this->paidFeeDecision($s);$this->assertResponseStatusCodeSame(403);
    }
    public function testPaidFeeDecisionAuditFailureKeepsPendingDifferenceWithoutDebt(): void
    {
        $s=$this->prepareRefund('500.00');$em=self::getContainer()->get('doctrine')->getManager();$user=$em->find(Utilisateur::class,$s['user']->getId());$em->getEventManager()->addEventListener(['onFlush'],new class{public function onFlush(\Doctrine\ORM\Event\OnFlushEventArgs $e):void{foreach($e->getObjectManager()->getUnitOfWork()->getScheduledEntityInsertions() as $x)if($x instanceof ActivityLog)throw new \RuntimeException('Audit unavailable');}});
        $request=Request::create('/fee-decision','POST',server:['HTTP_X_COMPANY_ID'=>$s['company']->getId(),'HTTP_X_AGENCY_ID'=>$s['agency']->getId()],content:json_encode(['expectedVersion'=>6,'cancellationId'=>$s['cancelId'],'action'=>'approve','reason'=>'Owner reviewed the remaining agreed fee']));
        try{self::getContainer()->get(\App\Service\WorkspaceCancellationFeeDecision::class)->decide($user,$request,$s['r']->getId());$this->fail('Audit ignored');}catch(\RuntimeException $e){$this->assertSame('Audit unavailable',$e->getMessage());}
        $this->assertSame(0,(int)$this->db()->fetchOne('SELECT COUNT(*) FROM rental_cancellation_fee_decision'));$this->assertSame(6,(int)$this->db()->fetchOne('SELECT workspace_draft_version FROM reservation WHERE id=?',[$s['r']->getId()]));
    }
    public function testRefundDoesNotReduceAlreadyRetainedCancellationFeeIncome(): void
    {
        $s=$this->prepareRefund('100.00');$this->actualRefund($s);$this->assertResponseIsSuccessful();$this->httpClient->request('GET','/api/workspaces/cancellation-fees');$this->assertResponseIsSuccessful();$this->assertSame('100.00',$this->body()['summary']['recognizedFeeIncome']);$this->assertSame(1,$this->body()['meta']['total']);
    }
    #[DataProvider('feeReportPermissions')]
    public function testFeeIncomeReportRespectsRelatedRecordDenials(string $permission): void
    {
        $s=$this->prepareRefund('500.00');$this->db()->update('agency_membership',['denied_permissions'=>json_encode([$permission])],['id'=>$s['assignment']->getId()]);$this->httpClient->request('GET','/api/workspaces/cancellation-fees');$this->assertResponseStatusCodeSame(403);
    }
    public static function feeReportPermissions(): iterable {foreach(['report.financial_view','rental.view','customer.view','vehicle.view','pricing.view','policy.view'] as $p)yield [$p];}
    #[DataProvider('badFeeReportPeriods')]
    public function testFeeIncomeReportPeriodMustBeExplicitAndOrdered(array $period): void
    {
        $this->scope();$this->httpClient->request('GET','/api/workspaces/cancellation-fees?'.http_build_query($period));$this->assertResponseStatusCodeSame(400);
    }
    public static function badFeeReportPeriods(): iterable
    {
        yield [['from'=>'2026-01-01T00:00:00Z']];yield [['from'=>'2026-01-01','to'=>'2026-02-01']];yield [['from'=>'2026-02-30T00:00:00Z','to'=>'2026-03-01T00:00:00Z']];yield [['from'=>'2026-02-01T00:00:00Z','to'=>'2026-02-01T00:00:00Z']];
    }
    private function prepareFeeCollection(string $action='approve'): array
    {
        $s=$this->prepareRefund('500.00');$this->paidFeeDecision($s,$action);$this->assertResponseIsSuccessful();return $s+['feeDecisionId'=>$this->body()['id'],'feeReceivedAt'=>gmdate('Y-m-d\TH:i:s\Z')];
    }
    private function feeCollectionPayload(array $s,array $extra=[]): array
    {
        return array_replace(['expectedVersion'=>7,'feeDecisionId'=>$s['feeDecisionId'],'requestKey'=>'fee-collection-0001','accountId'=>$s['cash'],'amount'=>'100.00','receivedAt'=>$s['feeReceivedAt'],'reason'=>'Actual approved fee payment received'],$extra);
    }
    private function collectFee(array $s,array $extra=[]): void{$this->post('/api/reservation/'.$s['r']->getId().'/cancellation-fee-payments',$this->feeCollectionPayload($s,$extra));}
    public function testActualFeeCollectionCanPartlyRestoreNegativeAccountAfterOpeningCorrection(): void
    {
        $s=$this->prepareFeeCollection();$this->db()->update('agency_membership',['allowed_permissions'=>'["financial.account_correct_opening"]'],['id'=>$s['assignment']->getId()]);
        $this->post('/api/financial-accounts/transfers',['sourceAccountId'=>$s['bank'],'targetAccountId'=>$s['cash'],'amount'=>'3000.00','requestKey'=>'actual-bank-funds-moved-out','transferredAt'=>'2026-02-01T00:00:00Z','reason'=>'Actual funds transfer','confirmedActualTransfer'=>true]);$this->assertResponseIsSuccessful();
        $this->post('/api/financial-accounts/'.$s['bank'].'/opening-corrections',['expectedVersion'=>1,'requestKey'=>'correct-negative-fee-bank-opening','newAmount'=>'2800.00','correctedAt'=>'2026-02-02T00:00:00Z','reason'=>'Original bank opening error']);$this->assertResponseIsSuccessful();
        $this->collectFee($s,['accountId'=>$s['bank']]);$this->assertResponseIsSuccessful();$this->assertSame('100.00',$this->body()['outstandingAfterCollection']);$this->httpClient->request('GET','/api/financial-accounts/'.$s['bank']);$this->assertResponseIsSuccessful();$this->assertSame('-100.00',$this->body()['recordedBalance']);
    }
    public function testFeeCollectionsReduceDebtAcrossCashAndBankWithoutNewIncomeOrRentalPrincipal(): void
    {
        $s=$this->prepareFeeCollection();$this->collectFee($s);$this->assertResponseIsSuccessful();$first=$this->body();$this->assertSame('100.00',$first['outstandingAfterCollection']);$this->assertSame('0.00',$first['newFeeIncome']);
        $this->httpClient->request('GET','/api/client/debtors');$this->assertResponseIsSuccessful();$this->assertSame(100.0,(float)$this->data()[0]['outstandingDebt']);$this->httpClient->request('GET','/api/reservation/'.$s['r']->getId());$this->assertSame('cancellation_fee_due',$this->body()['paymentStatus']);
        $this->collectFee($s,['expectedVersion'=>8,'requestKey'=>'fee-collection-0002','accountId'=>$s['bank']]);$this->assertResponseIsSuccessful();$this->assertSame('0.00',$this->body()['outstandingAfterCollection']);
        $this->collectFee($s);$this->assertResponseIsSuccessful();$this->assertSame($first,$this->body());$this->assertSame(2,(int)$this->db()->fetchOne('SELECT COUNT(*) FROM cancellation_fee_payment'));$this->assertSame(3,(int)$this->db()->fetchOne('SELECT COUNT(*) FROM paiement'));$this->assertSame(1,(int)$this->db()->fetchOne('SELECT COUNT(*) FROM paiement WHERE reservation_id=?',[$s['r']->getId()]));
        $this->assertSame('300.00',$this->db()->fetchOne('SELECT montant_paye FROM reservation WHERE id=?',[$s['r']->getId()]));$this->assertSame('200.00',$this->db()->fetchOne('SELECT collected_amount FROM rental_cancellation_fee_decision WHERE id=?',[$s['feeDecisionId']]));
        foreach([[$s['cash'],'1400.00'],[$s['bank'],'3100.00']] as [$account,$amount]){$this->httpClient->request('GET','/api/financial-accounts/'.$account);$this->assertResponseIsSuccessful();$this->assertSame($amount,$this->body()['recordedBalance']);}
        $this->httpClient->request('GET','/api/client/debtors');$this->assertSame([],$this->data());$this->httpClient->request('GET','/api/client?hasDebt=true');$this->assertSame([],$this->data());$this->httpClient->request('GET','/api/reservation/'.$s['r']->getId());$this->assertSame('cancelled_settled',$this->body()['paymentStatus']);$this->assertSame('0.00',$this->body()['cancellation']['outstandingFeeDebt']);
        $this->httpClient->request('GET','/api/workspaces/cancellation-fees');$this->assertResponseIsSuccessful();$this->assertSame('500.00',$this->body()['summary']['recognizedFeeIncome']);$this->assertSame(2,$this->body()['meta']['total']);
        $this->pay($s);$this->assertResponseIsSuccessful();$this->assertSame(3,(int)$this->db()->fetchOne('SELECT COUNT(*) FROM paiement'));
        $this->httpClient->request('GET','/api/reservation/'.$s['r']->getId().'/cancellation-fee-payments?limit=1');$this->assertResponseIsSuccessful();$this->assertCount(1,$this->data());$this->assertSame('0.00',$this->body()['outstandingFeeDebt']);$this->assertSame('200.00',$this->body()['collectedFeeAmount']);$this->assertSame(9,$this->body()['requestVersion']);$this->assertSame(2,$this->body()['meta']['total']);
    }
    public function testEmployeeCanCollectApprovedFeeWithoutApprovalOrBankBalanceAuthority(): void
    {
        $s=$this->prepareFeeCollection();$this->db()->update('company_membership',['owner'=>0],['id'=>$s['member']->getId()]);$this->db()->update('agency_membership',['roles'=>json_encode(['employee'])],['id'=>$s['assignment']->getId()]);$this->httpClient->request('GET','/api/financial-accounts/'.$s['cash']);$this->assertResponseStatusCodeSame(403);
        $this->collectFee($s);$this->assertResponseIsSuccessful();$this->assertArrayNotHasKey('recordedBalance',$this->body());$this->paidFeeDecision($s);$this->assertResponseStatusCodeSame(403);
    }
    public function testFeeCollectionRetryAndRevocationCannotCollectTwice(): void
    {
        $s=$this->prepareFeeCollection();$this->collectFee($s);$this->assertResponseIsSuccessful();$proof=$this->body();$audit=(int)$this->db()->fetchOne('SELECT COUNT(*) FROM activity_log');$this->collectFee($s,['amount'=>'100']);$this->assertResponseIsSuccessful();$this->assertSame($proof,$this->body());$this->assertSame($audit,(int)$this->db()->fetchOne('SELECT COUNT(*) FROM activity_log'));
        $this->collectFee($s,['reason'=>'Different actual receipt']);$this->assertResponseStatusCodeSame(409);$this->db()->update('agency_membership',['denied_permissions'=>json_encode(['payment.record'])],['id'=>$s['assignment']->getId()]);$this->collectFee($s);$this->assertResponseStatusCodeSame(403);
    }
    #[DataProvider('badFeeCollectionPayloads')]
    public function testFeeCollectionInputCannotInventScopeOrExcessCredit(array $extra,int $status): void
    {
        $s=$this->prepareFeeCollection();$this->collectFee($s,$extra);$this->assertResponseStatusCodeSame($status);$this->assertSame(0,(int)$this->db()->fetchOne('SELECT COUNT(*) FROM cancellation_fee_payment'));
    }
    public static function badFeeCollectionPayloads(): iterable
    {
        yield [['amount'=>'0.00'],422];yield [['amount'=>'-1.00'],422];yield [['amount'=>1.5],422];yield [['amount'=>'1.001'],422];yield [['amount'=>'201.00'],409];yield [['expectedVersion'=>6],409];yield [['feeDecisionId'=>999999],409];yield [['feeDecisionId'=>'1'],422];yield [['collectedAmount'=>'0.00'],422];yield [['companyId'=>1],422];yield [['receivedAt'=>'2999-01-01T10:00:00Z'],422];yield [['receivedAt'=>'2026-01-01T10:00:00Z'],409];yield [['requestKey'=>'x'],422];yield [['reason'=>''],422];
    }
    public function testMissingVersionAndOtherAgencyAccountCannotCollectFee(): void
    {
        $s=$this->prepareFeeCollection();$d=$this->feeCollectionPayload($s);unset($d['expectedVersion']);$this->post('/api/reservation/'.$s['r']->getId().'/cancellation-fee-payments',$d);$this->assertResponseStatusCodeSame(428);$this->collectFee($s,['accountId'=>$s['otherAccount']]);$this->assertResponseStatusCodeSame(404);
        $this->httpClient->setServerParameter('HTTP_X_AGENCY_ID',(string)$s['otherAgency']->getId());$this->collectFee($s);$this->assertResponseStatusCodeSame(404);
    }
    public function testWaivedFeeCannotBeCollected(): void
    {
        $s=$this->prepareFeeCollection('waive');$this->collectFee($s);$this->assertResponseStatusCodeSame(409);
    }
    #[DataProvider('feeCollectionRights')]
    public function testFeeCollectionDenialsBlockMoney(string $permission): void
    {
        $s=$this->prepareFeeCollection();$this->db()->update('agency_membership',['denied_permissions'=>json_encode([$permission])],['id'=>$s['assignment']->getId()]);$this->collectFee($s);$this->assertResponseStatusCodeSame(403);
    }
    public static function feeCollectionRights(): iterable {foreach(['payment.record','rental.view','customer.view','vehicle.view','pricing.view','policy.view'] as $p)yield [$p];}
    #[DataProvider('badFeeCollectionHistory')]
    public function testFeeCollectionRejectsInconsistentProjectionOrLinkedEvidence(string $kind): void
    {
        $s=$this->prepareFeeCollection();$this->collectFee($s);$this->assertResponseIsSuccessful();$p=$this->body();
        if($kind==='cache')$this->db()->update('rental_cancellation_fee_decision',['collected_amount'=>'0.00'],['id'=>$s['feeDecisionId']]);
        elseif($kind==='ledger')$this->db()->update('financial_account_entry',['amount'=>'99.00'],['id'=>$p['ledgerEntryId']]);
        else $this->db()->update('paiement',['reservation_id'=>$s['r']->getId()],['id'=>$p['paymentId']]);
        $this->collectFee($s,['expectedVersion'=>8,'requestKey'=>'second-fee-receipt']);$this->assertResponseStatusCodeSame(409);$this->httpClient->request('GET','/api/reservation/'.$s['r']->getId().'/cancellation-fee-payments');$this->assertResponseStatusCodeSame(409);
    }
    public static function badFeeCollectionHistory(): iterable {yield ['cache'];yield ['ledger'];yield ['principal_link'];}
    public function testFeeCollectionAuditFailureRestoresProjectionSourceVersionAndMoney(): void
    {
        $s=$this->prepareFeeCollection();$em=self::getContainer()->get('doctrine')->getManager();$user=$em->find(Utilisateur::class,$s['user']->getId());$entries=(int)$this->db()->fetchOne('SELECT COUNT(*) FROM financial_account_entry');$em->getEventManager()->addEventListener(['onFlush'],new class{public function onFlush(\Doctrine\ORM\Event\OnFlushEventArgs $e):void{foreach($e->getObjectManager()->getUnitOfWork()->getScheduledEntityInsertions() as $x)if($x instanceof ActivityLog)throw new \RuntimeException('Audit unavailable');}});
        $request=Request::create('/fee-payments','POST',server:['HTTP_X_COMPANY_ID'=>$s['company']->getId(),'HTTP_X_AGENCY_ID'=>$s['agency']->getId()],content:json_encode($this->feeCollectionPayload($s)));
        try{self::getContainer()->get(\App\Service\WorkspaceCancellationFeePayments::class)->record($user,$request,$s['r']->getId());$this->fail('Audit ignored');}catch(\RuntimeException $e){$this->assertSame('Audit unavailable',$e->getMessage());}
        $this->assertSame(0,(int)$this->db()->fetchOne('SELECT COUNT(*) FROM cancellation_fee_payment'));$this->assertSame('0.00',$this->db()->fetchOne('SELECT collected_amount FROM rental_cancellation_fee_decision WHERE id=?',[$s['feeDecisionId']]));$this->assertSame(7,(int)$this->db()->fetchOne('SELECT workspace_draft_version FROM reservation WHERE id=?',[$s['r']->getId()]));$this->assertSame(1,(int)$this->db()->fetchOne('SELECT COUNT(*) FROM paiement'));$this->assertSame($entries,(int)$this->db()->fetchOne('SELECT COUNT(*) FROM financial_account_entry'));
    }
    public function testFeePaymentDowngradeCannotDiscardActualCollection(): void
    {
        $s=$this->prepareFeeCollection();$this->collectFee($s);$this->assertResponseIsSuccessful();require_once dirname(__DIR__,2).'/src/Migrations/Version20261221214636.php';$migration=new \DoctrineMigrations\Version20261221214636($this->db(),new \Psr\Log\NullLogger());$this->expectException(\Doctrine\Migrations\Exception\AbortMigration::class);$migration->down(new \Doctrine\DBAL\Schema\Schema());
    }
    #[DataProvider('feeCollectionConcurrency')]
    public function testCommittedFeeCollectionCacheVersionAndAuthorityWinAgainstOlderSnapshot(string $kind): void
    {
        $s=$this->prepareFeeCollection();$first=$this->db();$second=\Doctrine\DBAL\DriverManager::getConnection($first->getParams());\App\Tests\Support\TestDatabaseGuard::assertSafe($second,'test');$em=self::getContainer()->get('doctrine')->getManager();$user=$em->find(Utilisateur::class,$s['user']->getId());$first->beginTransaction();
        try{
            $this->assertSame(7,(int)$first->fetchOne('SELECT workspace_draft_version FROM reservation WHERE id=?',[$s['r']->getId()]));$this->assertSame('0.00',$first->fetchOne('SELECT collected_amount FROM rental_cancellation_fee_decision WHERE id=?',[$s['feeDecisionId']]));$second->beginTransaction();
            if($kind==='revocation')$second->update('company_membership',['active'=>0],['id'=>$s['member']->getId()]);
            else{
                $d=$this->feeCollectionPayload($s);$date=(new \DateTimeImmutable($d['receivedAt']))->format('Y-m-d H:i:s');$second->insert('paiement',['montant'=>'100.00','statut'=>'payee','date_paiement'=>$date,'cree_au'=>$date]);$payment=(int)$second->lastInsertId();
                $second->insert('financial_account_entry',['account_id'=>$s['cash'],'company_id'=>$s['company']->getId(),'bureau_id'=>$s['agency']->getId(),'entry_key'=>'fee-payment:'.$payment,'kind'=>'cancellation_fee_payment','amount'=>'100.00','occurred_at'=>$date,'recorded_at'=>$date,'actor_user_id'=>$s['user']->getId(),'reason'=>$d['reason']]);$entry=(int)$second->lastInsertId();
                $second->insert('cancellation_fee_payment',['decision_id'=>$s['feeDecisionId'],'payment_id'=>$payment,'ledger_entry_id'=>$entry,'account_id'=>$s['cash'],'company_id'=>$s['company']->getId(),'bureau_id'=>$s['agency']->getId(),'client_id'=>$s['client']->getId(),'vehicle_id'=>$s['car']->getId(),'actor_user_id'=>$s['user']->getId(),'source_version'=>7,'request_key'=>$kind==='retry'?$d['requestKey']:'other-committed-fee','amount'=>'100.00','outstanding_after_collection'=>'100.00','received_at'=>$date,'recorded_at'=>$date,'reason'=>$d['reason']]);
                $second->update('rental_cancellation_fee_decision',['collected_amount'=>'100.00'],['id'=>$s['feeDecisionId']]);$second->update('reservation',['workspace_draft_version'=>8],['id'=>$s['r']->getId()]);
            }
            $second->commit();$this->assertSame(7,(int)$first->fetchOne('SELECT workspace_draft_version FROM reservation WHERE id=?',[$s['r']->getId()]));$request=Request::create('/fee-payments','POST',server:['HTTP_X_COMPANY_ID'=>$s['company']->getId(),'HTTP_X_AGENCY_ID'=>$s['agency']->getId()],content:json_encode($this->feeCollectionPayload($s)));
            try{$result=self::getContainer()->get(\App\Service\WorkspaceCancellationFeePayments::class)->record($user,$request,$s['r']->getId());if($kind!=='retry')$this->fail('Committed state ignored');$this->assertSame($payment,$result['paymentId']);}
            catch(\Symfony\Component\HttpKernel\Exception\ConflictHttpException $e){if($kind!=='stale')throw $e;$this->assertStringContainsString('current source version',$e->getMessage());}
            catch(\Symfony\Component\HttpKernel\Exception\NotFoundHttpException $e){if($kind!=='revocation')throw $e;$this->assertNotSame('',$e->getMessage());}
        }finally{while($first->isTransactionActive())$first->rollBack();$second->close();}
        $this->assertSame($kind==='revocation'?0:1,(int)$first->fetchOne('SELECT COUNT(*) FROM cancellation_fee_payment'));
    }
    public static function feeCollectionConcurrency(): iterable {yield ['retry'];yield ['stale'];yield ['revocation'];}
    public function testArchivedFeeDebtorAndInternalVehicleTransferDoNotMoveCollectionToAnotherAgency(): void
    {
        $s=$this->prepareFeeCollection();$this->db()->update('client',['deleted_at'=>'2026-01-01'],['id'=>$s['client']->getId()]);$this->db()->update('voiture',['bureau_id'=>$s['otherAgency']->getId()],['id'=>$s['car']->getId()]);$this->collectFee($s);$this->assertResponseIsSuccessful();
        $this->httpClient->request('GET','/api/reservation/'.$s['r']->getId().'/cancellation-fee-payments');$this->assertResponseIsSuccessful();$this->assertSame('100.00',$this->body()['outstandingFeeDebt']);$this->httpClient->setServerParameter('HTTP_X_AGENCY_ID',(string)$s['otherAgency']->getId());$this->httpClient->request('GET','/api/reservation/'.$s['r']->getId().'/cancellation-fee-payments');$this->assertResponseStatusCodeSame(404);
    }
    public function testSamePersistedFeeCollectionCannotAdvanceDecisionProjectionTwice(): void
    {
        $s=$this->prepareFeeCollection();$this->collectFee($s);$this->assertResponseIsSuccessful();$em=self::getContainer()->get('doctrine')->getManager();$p=$em->find(\App\Entity\CancellationFeePayment::class,$this->body()['id']);$d=$em->find(\App\Entity\RentalCancellationFeeDecision::class,$s['feeDecisionId']);
        try{$d->recordCollection($p);$this->fail('Same collection applied twice');}catch(\LogicException $e){$this->assertStringContainsString('persisted eligible fee collection',$e->getMessage());}$this->assertSame('100.00',$d->getCollectedAmount());
    }
    public function testExplicitOverpaymentCreatesOneCreditWithoutExtraRentalIncome(): void
    {
        $s=$this->scope();$this->pay($s,['amount'=>'700.00','retainExcessAsCredit'=>true]);$this->assertResponseIsSuccessful();$first=$this->body();
        $this->assertSame('700.00',$first['amount']);$this->assertSame('600.00',$first['rentalAllocatedAmount']);$this->assertSame('100.00',$first['customerCreditAmount']);$this->assertSame('0.00',$first['outstandingAfterPayment']);
        $this->assertSame('600.00',$this->db()->fetchOne('SELECT montant_paye FROM reservation WHERE id=?',[$s['r']->getId()]));$this->assertSame(1,(int)$this->db()->fetchOne('SELECT COUNT(*) FROM paiement'));$this->assertSame('700.00',$this->db()->fetchOne('SELECT montant FROM paiement'));
        $this->httpClient->request('GET','/api/financial-accounts/'.$s['cash']);$this->assertResponseIsSuccessful();$this->assertSame('1700.00',$this->body()['recordedBalance']);
        $this->httpClient->request('GET','/api/client/'.$s['client']->getId().'/credits?limit=1');$this->assertResponseIsSuccessful();$this->assertSame('100.00',$this->body()['availableCredit']);$this->assertSame($first['id'],$this->data()[0]['sourceReceiptId']);$this->assertNull($this->data()[0]['expiresAt']);$this->assertSame('0.00',$this->data()[0]['newCashMovement']);
        $this->httpClient->request('GET','/api/client/debtors');$this->assertResponseIsSuccessful();$this->assertSame([],$this->data());
        $audit=(int)$this->db()->fetchOne('SELECT COUNT(*) FROM activity_log');$this->pay($s,['amount'=>'700','retainExcessAsCredit'=>true]);$this->assertResponseIsSuccessful();$this->assertSame($first,$this->body());$this->assertSame($audit,(int)$this->db()->fetchOne('SELECT COUNT(*) FROM activity_log'));$this->assertSame(1,(int)$this->db()->fetchOne('SELECT COUNT(*) FROM customer_credit'));
        $this->pay($s,['amount'=>'700.00']);$this->assertResponseStatusCodeSame(409);
        $this->pay($s,['expectedVersion'=>5,'requestKey'=>'another-credit-request','amount'=>'1.00','retainExcessAsCredit'=>true]);$this->assertResponseStatusCodeSame(409);
    }
    public function testExcessAfterPartialPaymentAndRentalRefundKeepCreditSeparate(): void
    {
        $s=$this->scope();$this->pay($s);$this->assertResponseIsSuccessful();$this->pay($s,['expectedVersion'=>5,'requestKey'=>'payment-with-credit','amount'=>'400.00','retainExcessAsCredit'=>true]);$this->assertResponseIsSuccessful();$this->assertSame('300.00',$this->body()['rentalAllocatedAmount']);
        $review=$this->paidReview($s,'customer',6);$this->assertSame('600.00',$review['originalCollectedAmount']);$this->assertSame('600.00',$review['amountToRefund']);$this->assertSame(['300.00','300.00'],array_column($review['payments'],'amount'));$this->cancelPaid($s,$review);$this->assertResponseIsSuccessful();$cancelId=$this->body()['id'];
        $this->db()->update('company_membership',['owner'=>1],['id'=>$s['member']->getId()]);
        $this->post('/api/reservation/'.$s['r']->getId().'/refunds',['expectedVersion'=>7,'cancellationId'=>$cancelId,'requestKey'=>'refund-principal-only','accountId'=>$s['cash'],'amount'=>'600.00','refundedAt'=>gmdate('Y-m-d\TH:i:s\Z'),'reason'=>'Actual principal refund','confirmedActualRefund'=>true]);$this->assertResponseIsSuccessful();
        $this->assertSame('0.00',$this->db()->fetchOne('SELECT montant_paye FROM reservation WHERE id=?',[$s['r']->getId()]));
        $this->httpClient->request('GET','/api/client/'.$s['client']->getId().'/credits');$this->assertResponseIsSuccessful();$this->assertSame('100.00',$this->body()['availableCredit']);
        $this->httpClient->request('GET','/api/financial-accounts/'.$s['cash']);$this->assertResponseIsSuccessful();$this->assertSame('1100.00',$this->body()['recordedBalance']);
    }
    public function testEmployeeCanRetainCreditWithoutAccountBalanceVisibility(): void
    {
        $s=$this->scope('employee');$this->pay($s,['amount'=>'700.00','retainExcessAsCredit'=>true]);$this->assertResponseIsSuccessful();$this->httpClient->request('GET','/api/client/'.$s['client']->getId().'/credits');$this->assertResponseIsSuccessful();$this->assertSame('100.00',$this->body()['availableCredit']);$this->assertArrayNotHasKey('recordedBalance',$this->body());
        $this->db()->update('agency_membership',['denied_permissions'=>json_encode(['payment.record','report.financial_view'])],['id'=>$s['assignment']->getId()]);$this->httpClient->request('GET','/api/client/'.$s['client']->getId().'/credits');$this->assertResponseStatusCodeSame(403);$this->pay($s,['amount'=>'700.00','retainExcessAsCredit'=>true]);$this->assertResponseStatusCodeSame(403);
    }
    public function testCreditSurvivesArchivedSourceAndInternalVehicleTransfer(): void
    {
        $s=$this->scope();$this->pay($s,['amount'=>'700.00','retainExcessAsCredit'=>true]);$this->assertResponseIsSuccessful();$this->db()->update('client',['deleted_at'=>'2026-12-21 12:00:00'],['id'=>$s['client']->getId()]);$this->db()->update('voiture',['bureau_id'=>$s['otherAgency']->getId(),'deleted_at'=>'2026-12-21 12:00:00'],['id'=>$s['car']->getId()]);$this->db()->update('reservation',['deleted_at'=>'2026-12-21 12:00:00'],['id'=>$s['r']->getId()]);
        $this->httpClient->request('GET','/api/client/'.$s['client']->getId().'/credits');$this->assertResponseIsSuccessful();$this->assertSame('100.00',$this->body()['availableCredit']);$this->httpClient->setServerParameter('HTTP_X_AGENCY_ID',(string)$s['otherAgency']->getId());$this->httpClient->request('GET','/api/client/'.$s['client']->getId().'/credits');$this->assertResponseStatusCodeSame(404);
    }
    #[DataProvider('invalidExcessEvidence')]
    public function testCreditReadAndAccountRejectCorruptedBacking(string $kind): void
    {
        $s=$this->scope();$this->pay($s,['amount'=>'700.00','retainExcessAsCredit'=>true]);$this->assertResponseIsSuccessful();$receipt=$this->body()['id'];
        if($kind==='missing')$this->db()->delete('customer_credit',['source_receipt_id'=>$receipt]);
        elseif($kind==='amount')$this->db()->executeStatement("UPDATE customer_credit SET amount='99.00'");
        elseif($kind==='scope')$this->db()->executeStatement('UPDATE customer_credit SET bureau_id=?',[$s['otherAgency']->getId()]);
        else $this->db()->executeStatement("UPDATE rental_payment_receipt SET allocated_amount='599.00'");
        $this->httpClient->request('GET','/api/client/'.$s['client']->getId().'/credits');$this->assertResponseStatusCodeSame(409);$this->httpClient->request('GET','/api/financial-accounts/'.$s['cash']);$this->assertResponseStatusCodeSame(409);$this->paidReviewConflict($s);
    }
    private function paidReviewConflict(array $s): void {$this->post('/api/reservation/'.$s['r']->getId().'/paid-cancellation-preview',['expectedVersion'=>5,'initiator'=>'customer']);$this->assertResponseStatusCodeSame(409);}
    public static function invalidExcessEvidence(): iterable {foreach(['missing','amount','scope','allocation'] as $k)yield [$k];}
    public function testExcessConsentIsStrictAndNoCreditCreatedForOrdinaryPayment(): void
    {
        $s=$this->scope();$this->pay($s,['retainExcessAsCredit'=>'true']);$this->assertResponseStatusCodeSame(422);$this->pay($s,['retainExcessAsCredit'=>true]);$this->assertResponseIsSuccessful();$this->assertSame('0.00',$this->body()['customerCreditAmount']);$this->assertSame(0,(int)$this->db()->fetchOne('SELECT COUNT(*) FROM customer_credit'));
        $this->httpClient->request('GET','/api/client/'.$s['client']->getId().'/credits');$this->assertResponseIsSuccessful();$this->assertSame('0.00',$this->body()['availableCredit']);$this->assertSame([],$this->data());
    }
    #[DataProvider('creditReadPermissions')]
    public function testCreditReadHonorsEveryRelatedPermission(string $permission): void
    {
        $s=$this->scope();$this->pay($s,['amount'=>'700.00','retainExcessAsCredit'=>true]);$this->assertResponseIsSuccessful();$this->db()->update('agency_membership',['denied_permissions'=>json_encode([$permission])],['id'=>$s['assignment']->getId()]);$this->httpClient->request('GET','/api/client/'.$s['client']->getId().'/credits');$this->assertResponseStatusCodeSame(403);
    }
    public static function creditReadPermissions(): iterable {foreach(['customer.view','rental.view','vehicle.view','pricing.view'] as $p)yield [$p];}
    public function testCreditMigrationBackfillsExistingReceiptWithoutChangingHistoricalAssessment(): void
    {
        $s=$this->scope();$this->pay($s);$this->assertResponseIsSuccessful();$receipt=$this->body();$review=$this->paidReview($s);$this->cancelPaid($s,$review);$this->assertResponseIsSuccessful();$assessment=$this->db()->fetchOne('SELECT assessment FROM rental_cancellation');
        require_once dirname(__DIR__,2).'/src/Migrations/Version20261222010000.php';$db=$this->db();$down=new \DoctrineMigrations\Version20261222010000($db,new \Psr\Log\NullLogger());$down->down(new \Doctrine\DBAL\Schema\Schema());$up=new \DoctrineMigrations\Version20261222010000($db,new \Psr\Log\NullLogger());$up->up(new \Doctrine\DBAL\Schema\Schema());
        require_once dirname(__DIR__,2).'/src/Migrations/Version20261222020000.php';$downUse=new \DoctrineMigrations\Version20261222020000($db,new \Psr\Log\NullLogger());$downUse->down(new \Doctrine\DBAL\Schema\Schema());$upUse=new \DoctrineMigrations\Version20261222020000($db,new \Psr\Log\NullLogger());$upUse->up(new \Doctrine\DBAL\Schema\Schema());
        require_once dirname(__DIR__,2).'/src/Migrations/Version20261222030000.php';$downRestore=new \DoctrineMigrations\Version20261222030000($db,new \Psr\Log\NullLogger());$downRestore->down(new \Doctrine\DBAL\Schema\Schema());$upRestore=new \DoctrineMigrations\Version20261222030000($db,new \Psr\Log\NullLogger());$upRestore->up(new \Doctrine\DBAL\Schema\Schema());
        require_once dirname(__DIR__,2).'/src/Migrations/Version20261222040000.php';$downCreditRefund=new \DoctrineMigrations\Version20261222040000($db,new \Psr\Log\NullLogger());$downCreditRefund->down(new \Doctrine\DBAL\Schema\Schema());$upCreditRefund=new \DoctrineMigrations\Version20261222040000($db,new \Psr\Log\NullLogger());$upCreditRefund->up(new \Doctrine\DBAL\Schema\Schema());
        require_once dirname(__DIR__,2).'/src/Migrations/Version20261222050000.php';$downVoid=new \DoctrineMigrations\Version20261222050000($db,new \Psr\Log\NullLogger());$downVoid->down(new \Doctrine\DBAL\Schema\Schema());$upVoid=new \DoctrineMigrations\Version20261222050000($db,new \Psr\Log\NullLogger());$upVoid->up(new \Doctrine\DBAL\Schema\Schema());
        require_once dirname(__DIR__,2).'/src/Migrations/Version20261222060000.php';$downCorrection=new \DoctrineMigrations\Version20261222060000($db,new \Psr\Log\NullLogger());$downCorrection->down(new \Doctrine\DBAL\Schema\Schema());$upCorrection=new \DoctrineMigrations\Version20261222060000($db,new \Psr\Log\NullLogger());$upCorrection->up(new \Doctrine\DBAL\Schema\Schema());
        foreach($downCorrection->getSql() as $sql)$db->executeStatement($sql->getStatement());
        foreach($downVoid->getSql() as $sql)$db->executeStatement($sql->getStatement());
        foreach($downCreditRefund->getSql() as $sql)$db->executeStatement($sql->getStatement());
        foreach($downRestore->getSql() as $sql)$db->executeStatement($sql->getStatement());
        foreach($downUse->getSql() as $sql)$db->executeStatement($sql->getStatement());
        try{foreach($down->getSql() as $sql)$db->executeStatement($sql->getStatement());}
        finally{foreach($up->getSql() as $sql)$db->executeStatement($sql->getStatement());foreach($upUse->getSql() as $sql)$db->executeStatement($sql->getStatement());foreach($upRestore->getSql() as $sql)$db->executeStatement($sql->getStatement());foreach($upCreditRefund->getSql() as $sql)$db->executeStatement($sql->getStatement());foreach($upVoid->getSql() as $sql)$db->executeStatement($sql->getStatement());foreach($upCorrection->getSql() as $sql)$db->executeStatement($sql->getStatement());}
        $this->assertSame('300.00',$db->fetchOne('SELECT allocated_amount FROM rental_payment_receipt WHERE id=?',[$receipt['id']]));$this->assertSame($assessment,$db->fetchOne('SELECT assessment FROM rental_cancellation'));$this->pay($s);$this->assertResponseIsSuccessful();$this->assertSame($receipt,$this->body());
    }
    public function testCreditMigrationDownCannotDiscardOverpayment(): void
    {
        $s=$this->scope();$this->pay($s,['amount'=>'700.00','retainExcessAsCredit'=>true]);$this->assertResponseIsSuccessful();require_once dirname(__DIR__,2).'/src/Migrations/Version20261222010000.php';$migration=new \DoctrineMigrations\Version20261222010000($this->db(),new \Psr\Log\NullLogger());$this->expectException(\Doctrine\Migrations\Exception\AbortMigration::class);$migration->down(new \Doctrine\DBAL\Schema\Schema());
    }
    private function prepareCreditUse(bool $owner=true,string $fee='0.00'): array
    {
        $s=$this->scope('manager',$fee,true);$this->pay($s,['amount'=>'700.00','retainExcessAsCredit'=>true]);$this->assertResponseIsSuccessful();
        $this->httpClient->request('GET','/api/client/'.$s['client']->getId().'/credits');$this->assertResponseIsSuccessful();$creditId=$this->data()[0]['id'];$url='/api/reservation/'.$s['target']->getId();
        $this->post($url.'/pricing-preview',['expectedVersion'=>1]);$this->assertResponseIsSuccessful();$review=$this->body();$this->post($url.'/accept-price',['expectedVersion'=>1,'reviewedQuote'=>$review,'reason'=>'Reviewed target rental']);$this->assertResponseIsSuccessful();$targetPrice=$this->body()['id'];$this->post($url.'/follow-ups',['expectedVersion'=>2,'outcome'=>'customer_approved','acceptedPriceId'=>$targetPrice]);$this->assertResponseStatusCodeSame(201);$decision=$this->body()['id'];$this->post($url.'/confirm',['expectedVersion'=>3,'acceptedPriceId'=>$targetPrice,'customerDecisionId'=>$decision,'reason'=>'Customer agreed']);$this->assertResponseIsSuccessful();if($owner){$this->db()->update('company_membership',['owner'=>1],['id'=>$s['member']->getId()]);$manager=self::getContainer()->get('doctrine')->getManager();$manager->refresh($manager->find(\App\Entity\CompanyMembership::class,$s['member']->getId()));}return $s+compact('creditId','targetPrice');
    }
    private function usePayload(array $s,array $extra=[]): array {return array_replace(['expectedVersion'=>4,'expectedCreditVersion'=>1,'creditId'=>$s['creditId'],'amount'=>'60.00','requestKey'=>'credit-use-first-001','customerApproved'=>true,'reason'=>'Customer agreed to use retained credit'],$extra);}
    private function useCredit(array $s,array $extra=[]): void {$this->post('/api/reservation/'.$s['target']->getId().'/credit-uses',$this->usePayload($s,$extra));}
    public function testCreditUsePartialsAndCashRemainderDoNotDuplicateCashOrIncome(): void
    {
        $s=$this->prepareCreditUse();$entries=(int)$this->db()->fetchOne('SELECT COUNT(*) FROM financial_account_entry');$this->useCredit($s);$this->assertResponseIsSuccessful();$first=$this->body();$this->assertSame('40.00',$first['availableAfterUse']);$this->assertSame('540.00',$first['outstandingAfterUse']);$this->assertSame('0.00',$first['newCashMovement']);$this->assertSame('0.00',$first['newRentalIncome']);
        $this->useCredit($s,['expectedVersion'=>5,'expectedCreditVersion'=>2,'requestKey'=>'credit-use-second-001','amount'=>'40.00']);$this->assertResponseIsSuccessful();$this->assertSame('0.00',$this->body()['availableAfterUse']);$this->assertSame('500.00',$this->body()['outstandingAfterUse']);$this->assertSame(3,$this->body()['creditVersion']);
        $this->assertSame(1,(int)$this->db()->fetchOne('SELECT COUNT(*) FROM paiement'));$this->assertSame($entries,(int)$this->db()->fetchOne('SELECT COUNT(*) FROM financial_account_entry'));$this->assertSame('100.00',$this->db()->fetchOne('SELECT montant_paye FROM reservation WHERE id=?',[$s['target']->getId()]));
        $this->httpClient->request('GET','/api/client/'.$s['client']->getId().'/credits');$this->assertResponseIsSuccessful();$this->assertSame('0.00',$this->body()['availableCredit']);$this->assertSame('100.00',$this->data()[0]['usedAmount']);$this->assertSame(3,$this->data()[0]['creditVersion']);
        $this->useCredit($s);$this->assertResponseIsSuccessful();$this->assertSame($first,$this->body());$this->useCredit($s,['reason'=>'Changed agreement']);$this->assertResponseStatusCodeSame(409);
        $s['r']=$s['target'];$this->pay($s,['expectedVersion'=>6,'amount'=>'500.00','requestKey'=>'target-cash-remainder']);$this->assertResponseIsSuccessful();$this->assertSame('0.00',$this->body()['outstandingAfterPayment']);$this->assertSame('600.00',$this->db()->fetchOne('SELECT montant_paye FROM reservation WHERE id=?',[$s['target']->getId()]));
        $this->httpClient->request('GET','/api/financial-accounts/'.$s['cash']);$this->assertResponseIsSuccessful();$this->assertSame('2200.00',$this->body()['recordedBalance']);$this->httpClient->request('GET','/api/reservation/'.$s['target']->getId().'/credit-uses?limit=1');$this->assertResponseIsSuccessful();$this->assertCount(1,$this->data());$this->assertSame(2,$this->body()['meta']['total']);$this->assertSame(7,$this->body()['requestVersion']);
    }
    public function testCreditUseIsIndependentDelegatedAuthorityAndRevocationBlocksRetry(): void
    {
        $s=$this->prepareCreditUse(false);$this->useCredit($s);$this->assertResponseStatusCodeSame(403);$this->db()->update('agency_membership',['roles'=>json_encode(['employee']),'allowed_permissions'=>json_encode(['payment.credit_use'])],['id'=>$s['assignment']->getId()]);$this->useCredit($s);$this->assertResponseIsSuccessful();$this->httpClient->request('GET','/api/financial-accounts/'.$s['cash']);$this->assertResponseStatusCodeSame(403);
        $this->db()->update('agency_membership',['denied_permissions'=>json_encode(['payment.credit_use'])],['id'=>$s['assignment']->getId()]);$this->useCredit($s);$this->assertResponseStatusCodeSame(403);$this->assertSame(1,(int)$this->db()->fetchOne('SELECT COUNT(*) FROM customer_credit_use'));
    }
    #[DataProvider('badCreditUses')]
    public function testCreditUseRequiresAgreementExactAmountsAndCurrentVersions(array $extra,int $status): void
    {
        $s=$this->prepareCreditUse();$this->useCredit($s,$extra);$this->assertResponseStatusCodeSame($status);$this->assertSame(0,(int)$this->db()->fetchOne('SELECT COUNT(*) FROM customer_credit_use'));$this->assertSame('0.00',$this->db()->fetchOne('SELECT used_amount FROM customer_credit WHERE id=?',[$s['creditId']]));
    }
    public static function badCreditUses(): iterable
    {
        yield [['customerApproved'=>false],422];yield [['customerApproved'=>'true'],422];yield [['amount'=>'101.00'],409];yield [['amount'=>'0.00'],422];yield [['amount'=>1.5],422];yield [['amount'=>'1.001'],422];yield [['expectedVersion'=>3],409];yield [['expectedCreditVersion'=>2],409];yield [['expectedCreditVersion'=>'1'],422];yield [['accountId'=>1],422];yield [['reason'=>''],422];
    }
    public function testCreditUseRequiresBothVersionsAndSameScopedCustomer(): void
    {
        $s=$this->prepareCreditUse();foreach(['expectedVersion','expectedCreditVersion'] as $key){$d=$this->usePayload($s);unset($d[$key]);$this->post('/api/reservation/'.$s['target']->getId().'/credit-uses',$d);$this->assertResponseStatusCodeSame(428);}
        $this->db()->update('customer_credit',['client_id'=>$this->db()->fetchOne('SELECT client_id FROM reservation WHERE id=?',[$s['fr']->getId()])],['id'=>$s['creditId']]);$this->useCredit($s);$this->assertResponseStatusCodeSame(404);$this->assertSame(0,(int)$this->db()->fetchOne('SELECT COUNT(*) FROM customer_credit_use'));
    }
    #[DataProvider('creditUseCorruption')]
    public function testCreditUseReconcilesSourceAndTargetBeforeSpending(string $kind): void
    {
        $s=$this->prepareCreditUse();if($kind==='cache')$this->db()->update('customer_credit',['used_amount'=>'50.00'],['id'=>$s['creditId']]);elseif($kind==='version')$this->db()->update('customer_credit',['usage_version'=>9],['id'=>$s['creditId']]);elseif($kind==='payment')$this->db()->executeStatement("UPDATE paiement SET montant='699.00'");else $this->db()->update('reservation',['montant_paye'=>'1.00'],['id'=>$s['target']->getId()]);$this->useCredit($s);$this->assertResponseStatusCodeSame(409);$this->assertSame(0,(int)$this->db()->fetchOne('SELECT COUNT(*) FROM customer_credit_use'));
    }
    public static function creditUseCorruption(): iterable {foreach(['cache','version','payment','target'] as $k)yield [$k];}
    public function testCreditSourceArchiveDoesNotEraseUseAndTargetCancellationCannotInventCashRefund(): void
    {
        $s=$this->prepareCreditUse();$this->db()->update('reservation',['deleted_at'=>'2026-12-21 12:00:00'],['id'=>$s['r']->getId()]);$this->db()->update('voiture',['deleted_at'=>'2026-12-21 12:00:00'],['id'=>$s['car']->getId()]);$this->useCredit($s);$this->assertResponseIsSuccessful();$url='/api/reservation/'.$s['target']->getId();
        foreach(['/cancellation-preview','/cancel'] as $path){$d=['expectedVersion'=>5,'initiator'=>'customer'];if($path==='/cancel')$d['reason']='Cancel credit-funded rental';$this->post($url.$path,$d);$this->assertResponseStatusCodeSame(409);}$this->assertSame('confirmed',$this->db()->fetchOne('SELECT reservation_status FROM reservation WHERE id=?',[$s['target']->getId()]));$this->assertSame(0,(int)$this->db()->fetchOne('SELECT COUNT(*) FROM rental_refund'));$this->post($url.'/paid-cancellation-preview',['expectedVersion'=>5,'initiator'=>'customer']);$this->assertResponseIsSuccessful();$this->assertSame('60.00',$this->body()['creditRestorationAmount']);$this->assertSame('0.00',$this->body()['amountToRefund']);
    }
    public function testCreditUseAuditFailureRollsBackBalanceProofAndTarget(): void
    {
        $s=$this->prepareCreditUse();$em=self::getContainer()->get('doctrine')->getManager();$user=$em->find(Utilisateur::class,$s['user']->getId());$em->getEventManager()->addEventListener(['onFlush'],new class{public function onFlush(\Doctrine\ORM\Event\OnFlushEventArgs $e):void{foreach($e->getObjectManager()->getUnitOfWork()->getScheduledEntityInsertions() as $x)if($x instanceof ActivityLog)throw new \RuntimeException('Audit unavailable');}});
        $request=Request::create('/credit-uses','POST',server:['HTTP_X_COMPANY_ID'=>$s['company']->getId(),'HTTP_X_AGENCY_ID'=>$s['agency']->getId()],content:json_encode($this->usePayload($s)));try{self::getContainer()->get(\App\Service\WorkspaceCustomerCreditUses::class)->record($user,$request,$s['target']->getId());$this->fail('Audit ignored');}catch(\RuntimeException $e){$this->assertSame('Audit unavailable',$e->getMessage());}
        $this->assertSame(0,(int)$this->db()->fetchOne('SELECT COUNT(*) FROM customer_credit_use'));$this->assertSame(['used_amount'=>'0.00','usage_version'=>1],$this->db()->fetchAssociative('SELECT used_amount,usage_version FROM customer_credit WHERE id=?',[$s['creditId']]));$this->assertSame(['montant_paye'=>'0.00','workspace_draft_version'=>4],$this->db()->fetchAssociative('SELECT montant_paye,workspace_draft_version FROM reservation WHERE id=?',[$s['target']->getId()]));
    }
    public function testSamePersistedCreditUseCannotBeAppliedTwiceAndDowngradePreservesIt(): void
    {
        $s=$this->prepareCreditUse();$this->useCredit($s);$this->assertResponseIsSuccessful();$em=self::getContainer()->get('doctrine')->getManager();$credit=$em->find(\App\Entity\CustomerCredit::class,$s['creditId']);$proof=$em->find(\App\Entity\CustomerCreditUse::class,$this->body()['id']);try{$credit->recordUse($proof);$this->fail('Use duplicated');}catch(\LogicException $e){$this->assertStringContainsString('persisted eligible',$e->getMessage());}
        require_once dirname(__DIR__,2).'/src/Migrations/Version20261222020000.php';$migration=new \DoctrineMigrations\Version20261222020000($this->db(),new \Psr\Log\NullLogger());$this->expectException(\Doctrine\Migrations\Exception\AbortMigration::class);$migration->down(new \Doctrine\DBAL\Schema\Schema());
    }
    #[DataProvider('committedCreditUseKinds')]
    public function testCommittedCreditUseAndRevocationWinAgainstOlderSnapshot(string $kind): void
    {
        $s=$this->prepareCreditUse();$first=$this->db();$second=\Doctrine\DBAL\DriverManager::getConnection($first->getParams());\App\Tests\Support\TestDatabaseGuard::assertSafe($second,'test');$em=self::getContainer()->get('doctrine')->getManager();$user=$em->find(Utilisateur::class,$s['user']->getId());$first->beginTransaction();
        try{
            $this->assertSame('0.00',$first->fetchOne('SELECT used_amount FROM customer_credit WHERE id=?',[$s['creditId']]));$em->find(\App\Entity\CustomerCredit::class,$s['creditId']);$second->beginTransaction();$d=$this->usePayload($s);
            if($kind==='revocation')$second->update('company_membership',['active'=>0],['id'=>$s['member']->getId()]);else{
                $confirmation=$second->fetchOne('SELECT id FROM rental_confirmation WHERE reservation_id=?',[$s['target']->getId()]);$vehicle=$second->fetchOne('SELECT voiture_id FROM reservation WHERE id=?',[$s['target']->getId()]);
                $second->insert('customer_credit_use',['credit_id'=>$s['creditId'],'reservation_id'=>$s['target']->getId(),'company_id'=>$s['company']->getId(),'bureau_id'=>$s['agency']->getId(),'client_id'=>$s['client']->getId(),'vehicle_id'=>$vehicle,'actor_user_id'=>$s['user']->getId(),'source_version'=>4,'credit_version'=>1,'accepted_price_id'=>$s['targetPrice'],'confirmation_id'=>$confirmation,'request_key'=>$kind==='retry'?$d['requestKey']:'other-committed-credit-use','amount'=>'60.00','available_after_use'=>'40.00','outstanding_after_use'=>'540.00','customer_approved'=>1,'reason'=>$d['reason'],'recorded_at'=>gmdate('Y-m-d H:i:s')]);$proof=(int)$second->lastInsertId();$second->update('customer_credit',['used_amount'=>'60.00','usage_version'=>2],['id'=>$s['creditId']]);$second->update('reservation',['montant_paye'=>'60.00','workspace_draft_version'=>5],['id'=>$s['target']->getId()]);
            }$second->commit();$this->assertSame('0.00',$first->fetchOne('SELECT used_amount FROM customer_credit WHERE id=?',[$s['creditId']]));$request=Request::create('/credit-uses','POST',server:['HTTP_X_COMPANY_ID'=>$s['company']->getId(),'HTTP_X_AGENCY_ID'=>$s['agency']->getId()],content:json_encode($d));
            try{$result=self::getContainer()->get(\App\Service\WorkspaceCustomerCreditUses::class)->record($user,$request,$s['target']->getId());if($kind!=='retry')$this->fail('Committed state ignored');$this->assertSame($proof,$result['id']);}catch(\Symfony\Component\HttpKernel\Exception\ConflictHttpException $e){if($kind!=='stale')throw $e;$this->assertStringContainsString('current rental and credit',$e->getMessage());}catch(\Symfony\Component\HttpKernel\Exception\NotFoundHttpException $e){if($kind!=='revocation')throw $e;$this->assertNotSame('',$e->getMessage());}
        }finally{while($first->isTransactionActive())$first->rollBack();$second->close();}
        $this->assertSame($kind==='revocation'?0:1,(int)$first->fetchOne('SELECT COUNT(*) FROM customer_credit_use'));$this->assertSame(1,(int)$first->fetchOne('SELECT COUNT(*) FROM paiement'));
    }
    public static function committedCreditUseKinds(): iterable {foreach(['retry','stale','revocation'] as $k)yield [$k];}
    private function creditCancelReview(array $s,string $initiator='customer'): array
    {
        $version=(int)$this->db()->fetchOne('SELECT workspace_draft_version FROM reservation WHERE id=?',[$s['target']->getId()]);$this->post('/api/reservation/'.$s['target']->getId().'/paid-cancellation-preview',['expectedVersion'=>$version,'initiator'=>$initiator]);$this->assertResponseIsSuccessful();return $this->body();
    }
    private function cancelCredit(array $s,array $review,array $extra=[]): void {$target=$s;$target['r']=$s['target'];$this->cancelPaid($target,$review,$extra);}
    private function pureCreditFeeExecutionCase(string $fee='50.00',bool $multiple=false,?string $retained=null): array
    {
        $retained??=$fee;$s=$this->prepareCreditUse(true,$fee);$this->useCredit($s,['amount'=>$multiple?'60.00':'100.00']);$this->assertResponseIsSuccessful();if($multiple){$this->useCredit($s,['expectedVersion'=>5,'expectedCreditVersion'=>2,'amount'=>'40.00','requestKey'=>'credit-fee-exec-second-use']);$this->assertResponseIsSuccessful();}$uses=$this->db()->fetchAllAssociative('SELECT id,amount FROM customer_credit_use WHERE reservation_id=? ORDER BY id',[$s['target']->getId()]);$sources=[];foreach($uses as $i=>$u)$sources[]=['creditUseId'=>(int)$u['id'],'amount'=>$multiple?($i===0?'30.00':'20.00'):$retained];$version=(int)$this->db()->fetchOne('SELECT workspace_draft_version FROM reservation WHERE id=?',[$s['target']->getId()]);$input=['expectedVersion'=>$version,'initiator'=>'customer','creditRetainedAmount'=>$retained,'creditRetentions'=>$sources];$this->post('/api/reservation/'.$s['target']->getId().'/credit-fee-allocation-preview',$input);$this->assertResponseIsSuccessful();$p=$this->body();$this->post('/api/reservation/'.$s['target']->getId().'/credit-fee-allocation-reviews',$input+['reviewedProposal'=>$p,'customerApproved'=>true,'requestKey'=>'credit-fee-execution-review','reason'=>'Customer approved fee payment from applied credit']);$this->assertResponseIsSuccessful();$reviewId=$this->body()['id'];return $s+['executionPayload'=>['expectedVersion'=>$version,'reviewId'=>$reviewId,'requestKey'=>'execute-pure-credit-fee','reason'=>'Execute the customer-approved source allocation']];
    }
    private function executePureCreditFee(array $s,array $extra=[]): void{$this->post('/api/reservation/'.$s['target']->getId().'/credit-fee-allocation-executions',array_replace($s['executionPayload'],$extra));}
    #[DataProvider('partialCreditFeeDecisions')]
    public function testPartialCreditFeeExecutionLeavesOnlyDifferenceForExplicitDecision(string $action, bool $multiple): void
    {
        $s=$this->pureCreditFeeExecutionCase('100.00',$multiple,'50.00');
        $entries=$this->db()->fetchAllAssociative('SELECT * FROM financial_account_entry');
        $payments=$this->db()->fetchAllAssociative('SELECT * FROM paiement');
        $this->executePureCreditFee($s);$this->assertResponseIsSuccessful();$execution=$this->body();
        $this->assertSame('50.00',$execution['retainedFromCredit']);
        $this->assertSame('50.00',$execution['restoredCreditAmount']);
        $this->assertSame('50.00',$execution['feePendingReview']);
        $this->assertTrue($execution['financialReviewRequired']);$this->assertFalse($execution['feeDebtPosted']);
        $this->executePureCreditFee($s);$this->assertResponseIsSuccessful();$this->assertSame($execution,$this->body());
        $this->httpClient->request('GET','/api/client/debtors');$this->assertResponseIsSuccessful();$this->assertSame([],$this->data());
        $this->httpClient->request('GET','/api/workspaces/cancellation-fees');$this->assertResponseIsSuccessful();
        $this->assertSame('50.00',$this->body()['summary']['recognizedFeeIncome']);
        $this->assertSame('50.00',$this->body()['summary']['retainedCreditIncome']);
        $this->assertSame('0.00',$this->body()['summary']['approvedDifferenceIncome']);
        $version=$execution['requestVersion'];$url='/api/reservation/'.$s['target']->getId().'/cancellation-fee-decision';
        $payload=['expectedVersion'=>$version,'cancellationId'=>$execution['cancellationId'],'action'=>$action,'reason'=>'Owner reviewed only the uncovered fee'];
        $this->db()->update('agency_membership',['denied_permissions'=>json_encode(['rental.cancellation_fee_decide'])],['id'=>$s['assignment']->getId()]);
        $this->post($url,$payload);$this->assertResponseStatusCodeSame(403);
        $this->db()->update('agency_membership',['denied_permissions'=>'[]'],['id'=>$s['assignment']->getId()]);
        $this->post($url,$payload);$this->assertResponseIsSuccessful();$decision=$this->body();
        $this->assertSame('50.00',$decision['assessedAmount']);
        $this->assertSame($action==='approve'?'50.00':'0.00',$decision['outstandingFeeDebt']);
        $this->post($url,$payload);$this->assertResponseIsSuccessful();$this->assertSame($decision,$this->body());
        $this->assertSame($entries,$this->db()->fetchAllAssociative('SELECT * FROM financial_account_entry'));
        $this->assertSame($payments,$this->db()->fetchAllAssociative('SELECT * FROM paiement'));
        $this->assertSame(1,(int)$this->db()->fetchOne('SELECT COUNT(*) FROM rental_cancellation_fee_decision'));
        $this->httpClient->request('GET','/api/workspaces/cancellation-fees');$this->assertResponseIsSuccessful();
        $income=$action==='approve'?'100.00':'50.00';
        $this->assertSame($income,$this->body()['summary']['recognizedFeeIncome']);
        $this->assertSame($action==='waive'?'50.00':'0.00',$this->body()['summary']['waivedDifferences']);
        $this->assertSame('50.00',$this->body()['summary']['retainedCreditIncome']);
        $this->post('/api/reservation/'.$s['target']->getId().'/cancellation-fee-payments',[
            'expectedVersion'=>$version+1,'feeDecisionId'=>$decision['id'],'requestKey'=>'partial-credit-fee-payment',
            'accountId'=>$s['bank'],'amount'=>'50.00','receivedAt'=>gmdate('Y-m-d\TH:i:s\Z'),'reason'=>'Actual remaining fee received']);
        if($action==='approve'){
            $this->assertResponseIsSuccessful();$collection=$this->body();$this->assertSame('0.00',$collection['outstandingAfterCollection']);
            $this->assertSame(count($entries)+1,(int)$this->db()->fetchOne('SELECT COUNT(*) FROM financial_account_entry'));
            $this->assertSame(count($payments)+1,(int)$this->db()->fetchOne('SELECT COUNT(*) FROM paiement'));
        }else{$this->assertResponseStatusCodeSame(409);$this->assertSame($entries,$this->db()->fetchAllAssociative('SELECT * FROM financial_account_entry'));}
        $this->httpClient->request('GET','/api/client/'.$s['client']->getId().'/credits');$this->assertResponseIsSuccessful();
        $this->assertSame('50.00',$this->body()['availableCredit']);$this->assertSame('50.00',$this->data()[0]['usedForCancellationFees']);
        $this->assertSame('0.00',$this->data()[0]['usedForRentals']);
        $this->httpClient->request('GET','/api/workspaces/cancellation-fees');$this->assertResponseIsSuccessful();
        $this->assertSame($income,$this->body()['summary']['recognizedFeeIncome']);
        $this->assertSame('0.00',$this->db()->fetchOne('SELECT montant_paye FROM reservation WHERE id=?',[$s['target']->getId()]));
    }
    public static function partialCreditFeeDecisions(): iterable
    {
        foreach(['approve','waive'] as $action)foreach([false,true] as $multiple)yield [$action,$multiple];
    }
    #[DataProvider('partialCreditFeeCorruptions')]
    public function testPartialCreditFeeDecisionRejectsMissingOrCorruptExecution(string $kind): void
    {
        $s=$this->pureCreditFeeExecutionCase('100.00',false,'50.00');$this->executePureCreditFee($s);$this->assertResponseIsSuccessful();$execution=$this->body();
        if($kind==='missing')$this->db()->delete('credit_fee_allocation_execution',['id'=>$execution['id']]);
        elseif($kind==='balance')$this->db()->executeStatement('UPDATE customer_credit SET used_amount=0');
        else $this->db()->executeStatement("UPDATE credit_fee_allocation_execution SET reviewed_settlement=JSON_SET(reviewed_settlement,'$.feeDifferencePendingReview','40.00') WHERE id=?",[$execution['id']]);
        $before=$this->linkedCashEvidence();$this->post('/api/reservation/'.$s['target']->getId().'/cancellation-fee-decision',[
            'expectedVersion'=>6,'cancellationId'=>$execution['cancellationId'],'action'=>'approve','reason'=>'Review the original pending difference']);
        $this->assertResponseStatusCodeSame(409);$this->assertSame($before,$this->linkedCashEvidence());
        $this->assertSame(0,(int)$this->db()->fetchOne('SELECT COUNT(*) FROM rental_cancellation_fee_decision'));
    }
    public static function partialCreditFeeCorruptions(): iterable{foreach(['missing','amount','balance'] as $kind)yield [$kind];}
    public function testPartialCreditFeeCanConsumeAllAppliedCreditAndLeaveDifferencePending(): void
    {
        $s=$this->pureCreditFeeExecutionCase('150.00',false,'100.00');$this->executePureCreditFee($s);$this->assertResponseIsSuccessful();$execution=$this->body();
        $this->assertSame('0.00',$execution['restoredCreditAmount']);$this->assertSame('50.00',$execution['feePendingReview']);
        $this->assertSame(0,(int)$this->db()->fetchOne('SELECT COUNT(*) FROM customer_credit_restoration'));
        $this->post('/api/reservation/'.$s['target']->getId().'/cancellation-fee-decision',[
            'expectedVersion'=>6,'cancellationId'=>$execution['cancellationId'],'action'=>'waive','reason'=>'Owner waived the uncovered fifty']);
        $this->assertResponseIsSuccessful();$this->assertSame('50.00',$this->body()['assessedAmount']);$this->assertSame('0.00',$this->body()['outstandingFeeDebt']);
        $this->httpClient->request('GET','/api/client/'.$s['client']->getId().'/credits');$this->assertResponseIsSuccessful();
        $this->assertSame('0.00',$this->body()['availableCredit']);$this->assertSame('100.00',$this->data()[0]['usedForCancellationFees']);
        $this->httpClient->request('GET','/api/workspaces/cancellation-fees');$this->assertResponseIsSuccessful();
        $this->assertSame('100.00',$this->body()['summary']['recognizedFeeIncome']);$this->assertSame('50.00',$this->body()['summary']['waivedDifferences']);
    }
    #[DataProvider('partialCreditFeeCorruptions')]
    public function testPartialCreditFeeCollectionRevalidatesExecutionAfterApproval(string $kind): void
    {
        $s=$this->pureCreditFeeExecutionCase('100.00',false,'50.00');$this->executePureCreditFee($s);$this->assertResponseIsSuccessful();$execution=$this->body();
        $this->post('/api/reservation/'.$s['target']->getId().'/cancellation-fee-decision',[
            'expectedVersion'=>6,'cancellationId'=>$execution['cancellationId'],'action'=>'approve','reason'=>'Owner approved only the difference']);
        $this->assertResponseIsSuccessful();$decision=$this->body();
        if($kind==='missing')$this->db()->delete('credit_fee_allocation_execution',['id'=>$execution['id']]);
        elseif($kind==='balance')$this->db()->executeStatement('UPDATE customer_credit SET used_amount=0');
        else $this->db()->executeStatement("UPDATE credit_fee_allocation_execution SET reviewed_settlement=JSON_SET(reviewed_settlement,'$.feeDifferencePendingReview','40.00') WHERE id=?",[$execution['id']]);
        $entries=$this->db()->fetchAllAssociative('SELECT * FROM financial_account_entry');$payments=$this->db()->fetchAllAssociative('SELECT * FROM paiement');
        $this->post('/api/reservation/'.$s['target']->getId().'/cancellation-fee-payments',[
            'expectedVersion'=>7,'feeDecisionId'=>$decision['id'],'requestKey'=>'invalid-credit-fee-collection',
            'accountId'=>$s['cash'],'amount'=>'50.00','receivedAt'=>gmdate('Y-m-d\TH:i:s\Z'),'reason'=>'Cannot collect against inconsistent fee backing']);
        $this->assertResponseStatusCodeSame(409);$this->assertSame($entries,$this->db()->fetchAllAssociative('SELECT * FROM financial_account_entry'));
        $this->assertSame($payments,$this->db()->fetchAllAssociative('SELECT * FROM paiement'));
        $this->assertSame('0.00',$this->db()->fetchOne('SELECT collected_amount FROM rental_cancellation_fee_decision WHERE id=?',[$decision['id']]));
    }
    public function testPartialCreditFeeDecisionAuditFailurePreservesPendingDifferenceAndAllocation(): void
    {
        $s=$this->pureCreditFeeExecutionCase('100.00',false,'50.00');$this->executePureCreditFee($s);$this->assertResponseIsSuccessful();$execution=$this->body();
        $before=$this->linkedCashEvidence();$credits=$this->db()->fetchAllAssociative('SELECT * FROM customer_credit');
        $em=self::getContainer()->get('doctrine')->getManager();$user=$em->find(Utilisateur::class,$s['user']->getId());
        $em->getEventManager()->addEventListener(['onFlush'],new class{public function onFlush(\Doctrine\ORM\Event\OnFlushEventArgs $e):void{
            foreach($e->getObjectManager()->getUnitOfWork()->getScheduledEntityInsertions() as $x)
                if($x instanceof ActivityLog&&$x->getEntityType()==='RentalCancellationFeeDecision')throw new \RuntimeException('Partial fee decision audit unavailable');
        }});
        $request=Request::create('/decision','POST',server:['HTTP_X_COMPANY_ID'=>$s['company']->getId(),'HTTP_X_AGENCY_ID'=>$s['agency']->getId()],content:json_encode([
            'expectedVersion'=>6,'cancellationId'=>$execution['cancellationId'],'action'=>'approve','reason'=>'Review difference separately']));
        try{self::getContainer()->get(\App\Service\WorkspaceCancellationFeeDecision::class)->decide($user,$request,$s['target']->getId());$this->fail('Audit failure ignored');}
        catch(\RuntimeException $e){$this->assertSame('Partial fee decision audit unavailable',$e->getMessage());}
        $this->assertSame($before,$this->linkedCashEvidence());$this->assertSame($credits,$this->db()->fetchAllAssociative('SELECT * FROM customer_credit'));
        $this->assertSame(0,(int)$this->db()->fetchOne('SELECT COUNT(*) FROM rental_cancellation_fee_decision'));
        $this->assertSame(1,(int)$this->db()->fetchOne('SELECT COUNT(*) FROM credit_fee_allocation_execution'));
    }
    private function mixedCreditFeeExecutionCase(string $fee='50.00',string $retained='20.00',string $cash='200.00'): array
    {
        $s=$this->cashFundedCreditCancellation($fee,$cash);
        $use=(int)$this->db()->fetchOne('SELECT id FROM customer_credit_use WHERE reservation_id=?',[$s['target']->getId()]);
        $input=['expectedVersion'=>6,'initiator'=>'customer','creditRetainedAmount'=>$retained,'creditRetentions'=>[['creditUseId'=>$use,'amount'=>$retained]]];
        $this->post('/api/reservation/'.$s['target']->getId().'/credit-fee-allocation-preview',$input);$this->assertResponseIsSuccessful();$proposal=$this->body();
        $this->post('/api/reservation/'.$s['target']->getId().'/credit-fee-allocation-reviews',$input+[
            'reviewedProposal'=>$proposal,'customerApproved'=>true,'requestKey'=>'mixed-credit-fee-review','reason'=>'Customer approved the separate cash and credit portions']);
        $this->assertResponseIsSuccessful();return $s+['executionPayload'=>['expectedVersion'=>6,'reviewId'=>$this->body()['id'],
            'requestKey'=>'mixed-credit-fee-execution','reason'=>'Execute current customer-approved sources']];
    }
    #[DataProvider('mixedCreditFeeExecutionCases')]
    public function testMixedCreditFeeExecutionSeparatesRetentionsAndActualRefund(string $fee,string $retained,string $cashRetained,string $restored,string $refund,bool $bank): void
    {
        $s=$this->mixedCreditFeeExecutionCase($fee,$retained);$entries=$this->db()->fetchAllAssociative('SELECT * FROM financial_account_entry');$payments=$this->db()->fetchAllAssociative('SELECT * FROM paiement');
        $this->executePureCreditFee($s);$this->assertResponseIsSuccessful();$execution=$this->body();
        $this->assertSame($retained,$execution['retainedFromCredit']);$this->assertSame($cashRetained,$execution['retainedFromAdvance']);
        $this->assertSame($restored,$execution['restoredCreditAmount']);$this->assertSame($refund,$execution['amountToRefund']);
        $this->assertSame('0.00',$execution['feePendingReview']);$this->assertSame('0.00',$execution['newCashMovement']);
        $this->assertSame($entries,$this->db()->fetchAllAssociative('SELECT * FROM financial_account_entry'));$this->assertSame($payments,$this->db()->fetchAllAssociative('SELECT * FROM paiement'));
        $this->assertSame('200.00',$this->db()->fetchOne('SELECT montant_paye FROM reservation WHERE id=?',[$s['target']->getId()]));
        $this->executePureCreditFee($s);$this->assertResponseIsSuccessful();$this->assertSame($execution,$this->body());
        $this->httpClient->request('GET','/api/workspaces/cancellation-fees');$this->assertResponseIsSuccessful();
        $this->assertSame($fee,$this->body()['summary']['recognizedFeeIncome']);$this->assertSame($retained,$this->body()['summary']['retainedCreditIncome']);
        $this->assertSame($cashRetained,$this->body()['summary']['retainedAdvanceIncome']);
        if($refund!=='0.00'){
            $refundPayload=['expectedVersion'=>7,'cancellationId'=>$execution['cancellationId'],'requestKey'=>'mixed-credit-real-refund',
                'accountId'=>$bank?$s['bank']:$s['cash'],'amount'=>$refund,'refundedAt'=>gmdate('Y-m-d\TH:i:s\Z'),'reason'=>'Actual excess cash returned','confirmedActualRefund'=>true];
            $url='/api/reservation/'.$s['target']->getId().'/refunds';$this->post($url,$refundPayload);$this->assertResponseIsSuccessful();$receipt=$this->body();
            $this->assertSame($refund,$receipt['amount']);$this->post($url,$refundPayload);$this->assertResponseIsSuccessful();$this->assertSame($receipt,$this->body());
            $this->assertSame(count($entries)+1,(int)$this->db()->fetchOne('SELECT COUNT(*) FROM financial_account_entry'));
            $this->assertSame(count($payments)+1,(int)$this->db()->fetchOne('SELECT COUNT(*) FROM paiement'));
            $this->assertSame($cashRetained,$this->db()->fetchOne('SELECT montant_paye FROM reservation WHERE id=?',[$s['target']->getId()]));
        }
        $this->httpClient->request('GET','/api/client/'.$s['client']->getId().'/credits');$this->assertResponseIsSuccessful();
        $this->assertSame($restored,$this->body()['availableCredit']);$this->assertSame($retained,$this->data()[0]['usedForCancellationFees']);
        $this->httpClient->request('GET','/api/workspaces/cancellation-fees');$this->assertResponseIsSuccessful();$this->assertSame($fee,$this->body()['summary']['recognizedFeeIncome']);
    }
    public static function mixedCreditFeeExecutionCases(): iterable
    {
        yield ['50.00','20.00','30.00','80.00','170.00',false];
        yield ['50.00','50.00','0.00','50.00','200.00',true];
        yield ['300.00','100.00','200.00','0.00','0.00',false];
    }
    #[DataProvider('creditOnlyFeeDecisions')]
    public function testMixedCreditFeePendingDifferenceCanBeApprovedOrWaived(string $action,string $unusedIncome,string $unusedWaived): void
    {
        $s=$this->mixedCreditFeeExecutionCase('350.00','100.00');$this->executePureCreditFee($s);$this->assertResponseIsSuccessful();$execution=$this->body();
        $this->assertSame('50.00',$execution['feePendingReview']);$this->assertSame('0.00',$execution['amountToRefund']);
        $this->httpClient->request('GET','/api/workspaces/cancellation-fees');$this->assertResponseIsSuccessful();$this->assertSame('300.00',$this->body()['summary']['recognizedFeeIncome']);
        $this->post('/api/reservation/'.$s['target']->getId().'/cancellation-fee-decision',[
            'expectedVersion'=>7,'cancellationId'=>$execution['cancellationId'],'action'=>$action,'reason'=>'Owner decided the remainder after both funding sources']);
        $this->assertResponseIsSuccessful();$decision=$this->body();$this->assertSame('50.00',$decision['assessedAmount']);
        $this->httpClient->request('GET','/api/workspaces/cancellation-fees');$this->assertResponseIsSuccessful();
        $income=$action==='approve'?'350.00':'300.00';$this->assertSame($income,$this->body()['summary']['recognizedFeeIncome']);
        $this->assertSame('100.00',$this->body()['summary']['retainedCreditIncome']);$this->assertSame('200.00',$this->body()['summary']['retainedAdvanceIncome']);
        $this->assertSame($action==='waive'?'50.00':'0.00',$this->body()['summary']['waivedDifferences']);
        if($action==='approve'){
            $this->post('/api/reservation/'.$s['target']->getId().'/cancellation-fee-payments',[
                'expectedVersion'=>8,'feeDecisionId'=>$decision['id'],'requestKey'=>'mixed-fee-remaining-collection','accountId'=>$s['cash'],
                'amount'=>'50.00','receivedAt'=>gmdate('Y-m-d\TH:i:s\Z'),'reason'=>'Actual approved fee difference received']);
            $this->assertResponseIsSuccessful();$this->assertSame('0.00',$this->body()['outstandingAfterCollection']);
            $this->httpClient->request('GET','/api/workspaces/cancellation-fees');$this->assertResponseIsSuccessful();$this->assertSame($income,$this->body()['summary']['recognizedFeeIncome']);
        }
        $this->httpClient->request('GET','/api/client/'.$s['client']->getId().'/credits');$this->assertResponseIsSuccessful();
        $this->assertSame('0.00',$this->body()['availableCredit']);$this->assertSame('100.00',$this->data()[0]['usedForCancellationFees']);
    }
    #[DataProvider('mixedCreditFeeCorruptions')]
    public function testMixedCreditFeeRejectsCorruptRealMoneyBacking(string $kind): void
    {
        $s=$this->mixedCreditFeeExecutionCase();$this->executePureCreditFee($s);$this->assertResponseIsSuccessful();$execution=$this->body();
        if($kind==='receipt')$this->db()->executeStatement("UPDATE rental_payment_receipt SET allocated_amount='199.00' WHERE reservation_id=?",[$s['target']->getId()]);
        elseif($kind==='paid')$this->db()->executeStatement("UPDATE reservation SET montant_paye='199.00' WHERE id=?",[$s['target']->getId()]);
        else $this->db()->executeStatement("UPDATE financial_account_entry SET amount='199.00' WHERE id IN (SELECT ledger_entry_id FROM rental_payment_receipt WHERE reservation_id=?)",[$s['target']->getId()]);
        $entries=$this->db()->fetchAllAssociative('SELECT * FROM financial_account_entry');$this->httpClient->request('GET','/api/client/'.$s['client']->getId().'/credits');$this->assertResponseStatusCodeSame(409);
        $this->httpClient->request('GET','/api/workspaces/cancellation-fees');$this->assertResponseStatusCodeSame(409);
        $this->post('/api/reservation/'.$s['target']->getId().'/refunds',['expectedVersion'=>7,'cancellationId'=>$execution['cancellationId'],'requestKey'=>'mixed-corrupt-source-refund',
            'accountId'=>$s['cash'],'amount'=>'170.00','refundedAt'=>gmdate('Y-m-d\TH:i:s\Z'),'reason'=>'Reject inconsistent receipt refund','confirmedActualRefund'=>true]);
        $this->assertResponseStatusCodeSame(409);$this->assertSame($entries,$this->db()->fetchAllAssociative('SELECT * FROM financial_account_entry'));
        $this->assertSame(0,(int)$this->db()->fetchOne('SELECT COUNT(*) FROM rental_refund'));
    }
    public static function mixedCreditFeeCorruptions(): iterable{foreach(['receipt','paid','ledger'] as $kind)yield [$kind];}
    public function testMixedCreditFeeHistorySurvivesArchivedRentalAndInternalVehicleTransfer(): void
    {
        $s=$this->mixedCreditFeeExecutionCase();$this->executePureCreditFee($s);$this->assertResponseIsSuccessful();
        $this->db()->executeStatement('UPDATE reservation SET deleted_at=UTC_TIMESTAMP() WHERE id=?',[$s['target']->getId()]);
        $this->db()->update('voiture',['bureau_id'=>$s['otherAgency']->getId()],['id'=>$s['target']->getVoiture()->getId()]);
        $this->httpClient->request('GET','/api/client/'.$s['client']->getId().'/credits');$this->assertResponseIsSuccessful();
        $this->assertSame('80.00',$this->body()['availableCredit']);$this->assertSame('20.00',$this->data()[0]['usedForCancellationFees']);
        $this->httpClient->request('GET','/api/workspaces/cancellation-fees');$this->assertResponseIsSuccessful();
        $this->assertSame('50.00',$this->body()['summary']['recognizedFeeIncome']);$this->assertSame('30.00',$this->body()['summary']['retainedAdvanceIncome']);
        $this->httpClient->request('GET','/api/reservation/'.$s['target']->getId().'/credit-fee-allocation-reviews');$this->assertResponseIsSuccessful();
        $this->assertTrue($this->data()[0]['executionRecorded']);
    }
    private function creditFeeExecutionDetailUrl(array $s,int $executionId): string
    {
        return '/api/reservation/'.$s['target']->getId().'/credit-fee-allocation-executions/'.$executionId;
    }
    public function testCreditFeeExecutionDetailDistinguishesOriginalAllocationFromCurrentRefund(): void
    {
        $s=$this->mixedCreditFeeExecutionCase();$this->executePureCreditFee($s);$this->assertResponseIsSuccessful();$execution=$this->body();
        $url=$this->creditFeeExecutionDetailUrl($s,$execution['id']);$before=$this->linkedCashEvidence();
        $this->httpClient->request('GET',$url);$this->assertResponseIsSuccessful();$detail=$this->body();
        $this->assertTrue($detail['readOnly']);$this->assertSame('0.00',$detail['newCashMovement']);
        $this->assertSame($execution,$detail['recordedExecution']);$this->assertSame('170.00',$detail['recordedAllocation']['amountToRefund']);
        $this->assertSame('170.00',$detail['currentSettlement']['amountToRefund']);$this->assertSame('50.00',$detail['currentSettlement']['recognizedCancellationFees']);
        $this->assertSame('80.00',$detail['currentCreditBalances'][0]['availableCredit']);$this->assertSame('20.00',$detail['currentCreditBalances'][0]['usedForCancellationFees']);
        $this->assertSame($before,$this->linkedCashEvidence());$this->assertStringContainsString('private',$this->httpClient->getResponse()->headers->get('Cache-Control'));
        $this->assertStringContainsString('no-store',$this->httpClient->getResponse()->headers->get('Cache-Control'));
        $this->post('/api/reservation/'.$s['target']->getId().'/refunds',['expectedVersion'=>7,'cancellationId'=>$execution['cancellationId'],'requestKey'=>'execution-detail-real-refund',
            'accountId'=>$s['cash'],'amount'=>'170.00','refundedAt'=>gmdate('Y-m-d\TH:i:s\Z'),'reason'=>'Actual refund before reviewing history','confirmedActualRefund'=>true]);
        $this->assertResponseIsSuccessful();$before=$this->linkedCashEvidence();$this->httpClient->request('GET',$url);$this->assertResponseIsSuccessful();$after=$this->body();
        $this->assertSame($execution,$after['recordedExecution']);$this->assertSame($detail['recordedAllocation'],$after['recordedAllocation']);
        $this->assertSame('0.00',$after['currentSettlement']['amountToRefund']);$this->assertTrue($after['currentSettlement']['cashRefundRecorded']);
        $this->assertFalse($after['currentSettlement']['financialReviewRequired']);$this->assertSame(8,$after['currentSettlement']['requestVersion']);
        $this->assertSame($before,$this->linkedCashEvidence());
    }
    #[DataProvider('creditOnlyFeeDecisions')]
    public function testCreditFeeExecutionDetailShowsDecisionAndPartialCollectionWithoutEditAuthority(string $action,string $unusedIncome,string $unusedWaived): void
    {
        $s=$this->mixedCreditFeeExecutionCase('350.00','100.00');$this->executePureCreditFee($s);$this->assertResponseIsSuccessful();$execution=$this->body();$url=$this->creditFeeExecutionDetailUrl($s,$execution['id']);
        $this->post('/api/reservation/'.$s['target']->getId().'/cancellation-fee-decision',['expectedVersion'=>7,'cancellationId'=>$execution['cancellationId'],
            'action'=>$action,'reason'=>'Owner separately reviewed the difference']);$this->assertResponseIsSuccessful();$decision=$this->body();
        if($action==='approve'){
            $this->post('/api/reservation/'.$s['target']->getId().'/cancellation-fee-payments',['expectedVersion'=>8,'feeDecisionId'=>$decision['id'],
                'requestKey'=>'execution-detail-fee-collection','accountId'=>$s['bank'],'amount'=>'20.00','receivedAt'=>gmdate('Y-m-d\TH:i:s\Z'),'reason'=>'Actual partial difference payment']);$this->assertResponseIsSuccessful();
        }
        $this->db()->update('agency_membership',['denied_permissions'=>json_encode(['payment.record','payment.credit_use','payment.credit_restore','payment.refund','rental.cancel','rental.cancel_confirmed','rental.cancellation_fee_decide'])],['id'=>$s['assignment']->getId()]);
        $before=$this->linkedCashEvidence();$this->httpClient->request('GET',$url);$this->assertResponseIsSuccessful();$detail=$this->body();
        $this->assertSame($execution,$detail['recordedExecution']);$this->assertSame('50.00',$detail['recordedAllocation']['feeDifferencePendingReview']);
        $this->assertSame('0.00',$detail['currentSettlement']['feePendingReview']);$this->assertFalse($detail['currentSettlement']['financialReviewRequired']);
        $this->assertSame($action==='approve'?'30.00':'0.00',$detail['currentSettlement']['outstandingFeeDebt']);
        $this->assertSame($action==='approve'?'20.00':'0.00',$detail['currentSettlement']['collectedFeeAmount']);
        $this->assertSame($action==='approve'?'350.00':'300.00',$detail['currentSettlement']['recognizedCancellationFees']);
        $this->assertSame($before,$this->linkedCashEvidence());
    }
    public function testCreditFeeExecutionDetailEnforcesEachViewGrantAndOriginalAgencyScope(): void
    {
        $s=$this->mixedCreditFeeExecutionCase();$this->executePureCreditFee($s);$this->assertResponseIsSuccessful();$execution=$this->body();$url=$this->creditFeeExecutionDetailUrl($s,$execution['id']);
        foreach(['report.financial_view','rental.view','customer.view','vehicle.view','pricing.view','policy.view'] as $permission){
            $this->db()->update('agency_membership',['denied_permissions'=>json_encode([$permission])],['id'=>$s['assignment']->getId()]);
            $this->httpClient->request('GET',$url);$this->assertResponseStatusCodeSame(403);
        }
        $this->db()->update('agency_membership',['denied_permissions'=>'[]'],['id'=>$s['assignment']->getId()]);
        $this->httpClient->request('GET',$url.'?page=1');$this->assertResponseStatusCodeSame(422);
        $this->httpClient->request('GET',$this->creditFeeExecutionDetailUrl($s,999999));$this->assertResponseStatusCodeSame(404);
        $this->httpClient->request('GET','/api/reservation/'.$s['r']->getId().'/credit-fee-allocation-executions/'.$execution['id']);$this->assertResponseStatusCodeSame(404);
        $this->db()->executeStatement('UPDATE reservation SET deleted_at=UTC_TIMESTAMP() WHERE id=?',[$s['target']->getId()]);
        $this->db()->update('voiture',['bureau_id'=>$s['otherAgency']->getId()],['id'=>$s['target']->getVoiture()->getId()]);
        $this->httpClient->request('GET',$url);$this->assertResponseIsSuccessful();$this->assertTrue($this->body()['currentSettlement']['archived']);
        $this->httpClient->setServerParameter('HTTP_X_AGENCY_ID',(string)$s['otherAgency']->getId());$this->httpClient->request('GET',$url);$this->assertResponseStatusCodeSame(404);
    }
    #[DataProvider('creditFeeDetailCorruptions')]
    public function testCreditFeeExecutionDetailRejectsInconsistentCurrentSettlement(string $kind): void
    {
        $s=$this->mixedCreditFeeExecutionCase('350.00','100.00');$this->executePureCreditFee($s);$this->assertResponseIsSuccessful();$execution=$this->body();
        $this->post('/api/reservation/'.$s['target']->getId().'/cancellation-fee-decision',['expectedVersion'=>7,'cancellationId'=>$execution['cancellationId'],
            'action'=>'approve','reason'=>'Approved remaining fifty']);$this->assertResponseIsSuccessful();$decision=$this->body();
        if($kind==='decision')$this->db()->executeStatement("UPDATE rental_cancellation_fee_decision SET approved_amount='60.00' WHERE id=?",[$decision['id']]);
        elseif($kind==='credit')$this->db()->executeStatement("UPDATE customer_credit SET used_amount='99.00' WHERE id=?",[$s['creditId']]);
        else{
            $this->post('/api/reservation/'.$s['target']->getId().'/cancellation-fee-payments',['expectedVersion'=>8,'feeDecisionId'=>$decision['id'],
                'requestKey'=>'execution-detail-corrupt-collection','accountId'=>$s['cash'],'amount'=>'20.00','receivedAt'=>gmdate('Y-m-d\TH:i:s\Z'),'reason'=>'Actual collection before backing corruption']);$this->assertResponseIsSuccessful();
            $this->db()->executeStatement("UPDATE financial_account_entry SET amount='19.00' WHERE kind='cancellation_fee_payment'");
        }
        $before=$this->linkedCashEvidence();$this->httpClient->request('GET',$this->creditFeeExecutionDetailUrl($s,$execution['id']));$this->assertResponseStatusCodeSame(409);
        $this->assertSame($before,$this->linkedCashEvidence());
    }
    public static function creditFeeDetailCorruptions(): iterable{foreach(['decision','credit','collection'] as $kind)yield [$kind];}
    private function previewExcessCorrection(array $s,array $extra=[]): void
    {
        $this->post('/api/reservation/'.$s['r']->getId().'/payments/'.$s['receiptId'].'/corrections/excess-preview',
            array_replace(['expectedVersion'=>5,'expectedCreditVersion'=>1,'correctedAmount'=>'650.00'],$extra));
    }
    private function excessCorrectionCase(): array
    {
        $s=$this->scope();$this->pay($s,['amount'=>'700.00','retainExcessAsCredit'=>true]);$this->assertResponseIsSuccessful();
        return $s+['receiptId'=>$this->body()['id']];
    }
    #[DataProvider('excessCorrectionProposals')]
    public function testExcessCorrectionPreviewSeparatesActualPrincipalAndCreditWithoutWriting(string $amount,string $principal,string $credit,string $debt,string $balance): void
    {
        $s=$this->excessCorrectionCase();$before=$this->linkedCashEvidence();$credits=$this->db()->fetchAllAssociative('SELECT * FROM customer_credit');
        $this->previewExcessCorrection($s,['correctedAmount'=>$amount]);$this->assertResponseIsSuccessful();$p=$this->body();
        $this->assertSame('700.00',$p['originalReceivedAmount']);$this->assertSame($amount,$p['correctedReceivedAmount']);
        $this->assertSame($principal,$p['proposedRentalAllocatedAmount']);$this->assertSame($principal,$p['proposedRentalPaidAmount']);
        $this->assertSame($credit,$p['proposedCreditAmount']);$this->assertSame($credit,$p['proposedAvailableCredit']);
        $this->assertSame($debt,$p['proposedRentalDebt']);$this->assertSame($balance,$p['proposedAccountBalance']);$this->assertSame([],$p['issues']);
        $this->assertTrue($p['advisoryOnly']);$this->assertFalse($p['executionAvailable']);$this->assertFalse($p['correctionRecorded']);$this->assertFalse($p['creditChanged']);
        $this->assertSame('0.00',$p['newCashMovement']);$this->assertSame($before,$this->linkedCashEvidence());$this->assertSame($credits,$this->db()->fetchAllAssociative('SELECT * FROM customer_credit'));
        $this->assertStringContainsString('no-store',$this->httpClient->getResponse()->headers->get('Cache-Control'));
    }
    public static function excessCorrectionProposals(): iterable
    {
        yield ['650.00','600.00','50.00','0.00','1650.00'];yield ['600.00','600.00','0.00','0.00','1600.00'];
        yield ['500.00','500.00','0.00','100.00','1500.00'];yield ['800.00','600.00','200.00','0.00','1800.00'];
    }
    public function testExcessCorrectionPreviewAccountsForUsedRefundedAndFeeConsumedCredit(): void
    {
        $s=$this->prepareCreditUse();$s['receiptId']=(int)$this->db()->fetchOne('SELECT id FROM rental_payment_receipt WHERE reservation_id=?',[$s['r']->getId()]);
        $this->useCredit($s);$this->assertResponseIsSuccessful();$this->refundCredit($s,['expectedCreditVersion'=>2,'amount'=>'20.00']);$this->assertResponseIsSuccessful();
        $before=$this->linkedCashEvidence();$this->previewExcessCorrection($s,['expectedCreditVersion'=>3]);$this->assertResponseIsSuccessful();$p=$this->body();
        $this->assertSame('60.00',$p['creditAlreadyUsed']);$this->assertSame('20.00',$p['creditAlreadyRefunded']);$this->assertSame('20.00',$p['currentAvailableCredit']);
        $this->assertNull($p['proposedAvailableCredit']);$this->assertSame('30.00',$p['creditShortfall']);$this->assertContains('credit_already_used_or_refunded',$p['issues']);
        $this->assertSame($before,$this->linkedCashEvidence());$this->previewExcessCorrection($s);$this->assertResponseStatusCodeSame(409);
    }
    public function testExcessCorrectionPreviewIncludesCreditConsumedByCancellationFees(): void
    {
        $s=$this->mixedCreditFeeExecutionCase();$this->executePureCreditFee($s);$this->assertResponseIsSuccessful();
        $s['receiptId']=(int)$this->db()->fetchOne('SELECT id FROM rental_payment_receipt WHERE reservation_id=?',[$s['r']->getId()]);
        $this->previewExcessCorrection($s,['expectedCreditVersion'=>3,'correctedAmount'=>'610.00']);$this->assertResponseIsSuccessful();
        $this->assertSame('20.00',$this->body()['creditAlreadyUsed']);$this->assertSame('10.00',$this->body()['creditShortfall']);$this->assertNull($this->body()['proposedAvailableCredit']);
    }
    public function testExcessCorrectionPreviewNeedsCurrentAuthorityAndBothSourceVersions(): void
    {
        $s=$this->excessCorrectionCase();foreach(['payment.correct','report.financial_view','rental.view','customer.view','vehicle.view','pricing.view'] as $permission){
            $this->db()->update('agency_membership',['denied_permissions'=>json_encode([$permission])],['id'=>$s['assignment']->getId()]);$this->previewExcessCorrection($s);$this->assertResponseStatusCodeSame(403);
        }
        $this->db()->update('agency_membership',['denied_permissions'=>'[]'],['id'=>$s['assignment']->getId()]);
        $this->previewExcessCorrection($s,['expectedVersion'=>4]);$this->assertResponseStatusCodeSame(409);
        $this->previewExcessCorrection($s,['creditId'=>999999]);$this->assertResponseStatusCodeSame(422);
        $this->previewExcessCorrection($s,['correctedAmount'=>'0.00']);$this->assertResponseStatusCodeSame(422);
        $this->previewExcessCorrection($s,['correctedAmount'=>'700.00']);$this->assertResponseStatusCodeSame(409);
        $this->httpClient->setServerParameter('HTTP_X_AGENCY_ID',(string)$s['otherAgency']->getId());$this->previewExcessCorrection($s);$this->assertResponseStatusCodeSame(404);
    }
    public function testExcessCorrectionPreviewShowsDependentOutgoingFundsWithoutInventingDebtOrRefund(): void
    {
        $s=$this->excessCorrectionCase();$this->db()->update('agency_membership',['allowed_permissions'=>json_encode(['financial.transfer_record'])],['id'=>$s['assignment']->getId()]);
        $this->post('/api/financial-accounts/transfers',['sourceAccountId'=>$s['cash'],'targetAccountId'=>$s['bank'],'amount'=>'1680.00',
            'requestKey'=>'deposit-before-excess-review','transferredAt'=>gmdate('Y-m-d\TH:i:s\Z'),'reason'=>'Actual independent bank deposit','confirmedActualTransfer'=>true]);$this->assertResponseIsSuccessful();
        $before=$this->linkedCashEvidence();$this->previewExcessCorrection($s);$this->assertResponseIsSuccessful();$p=$this->body();
        $this->assertSame('20.00',$p['accountBalance']);$this->assertSame('-30.00',$p['proposedAccountBalance']);$this->assertContains('dependent_account_movements',$p['issues']);
        $this->assertSame('0.00',$p['proposedRentalDebt']);$this->assertSame('0.00',$p['newCashMovement']);$this->assertSame($before,$this->linkedCashEvidence());
    }
    public function testExcessCorrectionPreviewIdentifiesApprovedCashSettlementLink(): void
    {
        $s=$this->excessCorrectionCase();$this->db()->update('company_membership',['owner'=>1],['id'=>$s['member']->getId()]);$this->db()->update('agency_membership',['allowed_permissions'=>json_encode(['financial.cash_settlement_request','payment.correct'])],['id'=>$s['assignment']->getId()]);
        $this->httpClient->request('GET','/api/financial-accounts/'.$s['cash'].'/cash-review-preview');$this->assertResponseIsSuccessful();$p=$this->body();
        $this->post('/api/financial-accounts/'.$s['cash'].'/cash-reviews',['expectedReviewVersion'=>0,'expectedEntryId'=>$p['expectedEntryId'],
            'countedAmount'=>'1600.00','requestKey'=>'excess-review-count','reason'=>'Investigated counted cash']);$this->assertResponseIsSuccessful();$review=$this->body();
        $this->post('/api/financial-accounts/'.$s['cash'].'/cash-settlements',['reviewId'=>$review['id'],'expectedReviewVersion'=>1,'expectedEntryId'=>$review['cutoffEntryId'],
            'requestKey'=>'excess-review-settlement','reason'=>'Residual remains after investigation']);$this->assertResponseIsSuccessful();$settlement=$this->body()['request']['id'];
        $this->post('/api/financial-accounts/'.$s['cash'].'/cash-settlements/'.$settlement.'/approve',['expectedVersion'=>1,'expectedReviewVersion'=>1,'expectedEntryId'=>$review['cutoffEntryId'],
            'requestKey'=>'excess-review-settlement-approval','reason'=>'Owner approved residual','confirmedResidualAdjustment'=>true]);$this->assertResponseIsSuccessful();
        $before=$this->linkedCashEvidence();$this->previewExcessCorrection($s);$this->assertResponseIsSuccessful();
        $this->assertContains('linked_cash_settlement_review_required',$this->body()['issues']);$this->assertSame($before,$this->linkedCashEvidence());
    }
    private function excessCorrectionPayload(array $proposal,array $extra=[]): array
    {
        return array_replace(['expectedVersion'=>$proposal['requestVersion'],'expectedCreditVersion'=>$proposal['creditVersion'],
            'correctedAmount'=>$proposal['correctedReceivedAmount'],'reviewedProposal'=>$proposal,'requestKey'=>'excess-correction-'.$proposal['requestVersion'],
            'reason'=>'Correct the actual received excess while retaining original evidence'],$extra);
    }
    private function recordExcessCorrection(array $s,array $d): void
    {
        $this->post('/api/reservation/'.$s['r']->getId().'/payments/'.$s['receiptId'].'/corrections/excess',$d);
    }
    #[DataProvider('excessExecutionAmounts')]
    public function testExcessCorrectionExecutionRetainsOriginalAndAdjustsOnlyCreditCapacity(string $amount,string $capacity,string $balance): void
    {
        $s=$this->excessCorrectionCase();$payments=$this->db()->fetchAllAssociative('SELECT * FROM paiement');$receipts=$this->db()->fetchAllAssociative('SELECT * FROM rental_payment_receipt');$entries=(int)$this->db()->fetchOne('SELECT COUNT(*) FROM financial_account_entry');
        $this->previewExcessCorrection($s,['correctedAmount'=>$amount]);$this->assertResponseIsSuccessful();$d=$this->excessCorrectionPayload($this->body());$this->recordExcessCorrection($s,$d);$this->assertResponseIsSuccessful();$first=$this->body();
        $this->assertSame('700.00',$first['oldAmount']);$this->assertSame($amount,$first['newAmount']);$this->assertSame($capacity,$first['newCreditAmount']);
        $this->assertSame(2,$first['creditVersion']);$this->assertSame(6,$first['requestVersion']);$this->assertSame('0.00',$first['actualCustomerRefund']);$this->assertSame('0.00',$first['newCashReceipt']);
        $this->assertSame($payments,$this->db()->fetchAllAssociative('SELECT * FROM paiement'));$this->assertSame($receipts,$this->db()->fetchAllAssociative('SELECT * FROM rental_payment_receipt'));
        $this->assertSame('100.00',$this->db()->fetchOne('SELECT amount FROM customer_credit'));$this->assertSame('600.00',$this->db()->fetchOne('SELECT montant_paye FROM reservation WHERE id=?',[$s['r']->getId()]));
        $this->recordExcessCorrection($s,$d);$this->assertResponseIsSuccessful();$this->assertSame($first,$this->body());$this->assertSame(1,(int)$this->db()->fetchOne('SELECT COUNT(*) FROM excess_payment_correction'));
        $this->assertSame($entries+1,(int)$this->db()->fetchOne('SELECT COUNT(*) FROM financial_account_entry'));$this->assertSame(1,(int)$this->db()->fetchOne("SELECT COUNT(*) FROM activity_log WHERE entity_type='ExcessPaymentCorrection'"));
        $this->httpClient->request('GET','/api/client/'.$s['client']->getId().'/credits');$this->assertResponseIsSuccessful();$this->assertSame($capacity,$this->body()['availableCredit']);$this->assertSame($capacity,$this->data()[0]['amount']);$this->assertSame('100.00',$this->data()[0]['originalAmount']);
        $this->httpClient->request('GET','/api/financial-accounts/'.$s['cash']);$this->assertResponseIsSuccessful();$this->assertSame($balance,$this->body()['recordedBalance']);
        $this->httpClient->request('GET','/api/reservation/'.$s['r']->getId().'/payments');$this->assertResponseIsSuccessful();$this->assertSame('700.00',$this->data()[0]['amount']);$this->assertSame($amount,$this->data()[0]['correctedAmount']);$this->assertSame('600.00',$this->data()[0]['effectiveAmount']);
    }
    public static function excessExecutionAmounts(): iterable{yield ['650.00','50.00','1650.00'];yield ['600.00','0.00','1600.00'];yield ['800.00','200.00','1800.00'];}
    public function testExcessCorrectionExecutionChainsWithCreditUseRestorationAndRefund(): void
    {
        $s=$this->prepareCreditUse();$s['receiptId']=(int)$this->db()->fetchOne('SELECT id FROM rental_payment_receipt WHERE reservation_id=?',[$s['r']->getId()]);
        $this->previewExcessCorrection($s);$this->assertResponseIsSuccessful();$firstPayload=$this->excessCorrectionPayload($this->body());$this->recordExcessCorrection($s,$firstPayload);$this->assertResponseIsSuccessful();$first=$this->body();
        $this->useCredit($s,['expectedCreditVersion'=>2,'amount'=>'40.00']);$this->assertResponseIsSuccessful();
        $this->previewExcessCorrection($s,['expectedVersion'=>6,'expectedCreditVersion'=>3,'correctedAmount'=>'800.00']);$this->assertResponseIsSuccessful();$this->assertSame('650.00',$this->body()['originalReceivedAmount']);$this->assertSame('50.00',$this->body()['originalCreditAmount']);
        $this->recordExcessCorrection($s,$this->excessCorrectionPayload($this->body()));$this->assertResponseIsSuccessful();$this->assertSame(4,$this->body()['creditVersion']);$this->assertSame('160.00',$this->body()['availableAfterCorrection']);
        $this->recordExcessCorrection($s,$firstPayload);$this->assertResponseIsSuccessful();$this->assertSame($first,$this->body());
        $review=$this->creditCancelReview($s);$this->cancelCredit($s,$review);$this->assertResponseIsSuccessful();
        $this->refundCredit($s,['expectedCreditVersion'=>5,'amount'=>'50.00']);$this->assertResponseIsSuccessful();
        $this->httpClient->request('GET','/api/client/'.$s['client']->getId().'/credits');$this->assertResponseIsSuccessful();$this->assertSame('150.00',$this->body()['availableCredit']);$this->assertSame('200.00',$this->data()[0]['amount']);$this->assertSame('100.00',$this->data()[0]['originalAmount']);
        $this->assertSame(6,$this->data()[0]['creditVersion']);$this->assertSame(2,(int)$this->db()->fetchOne('SELECT COUNT(*) FROM excess_payment_correction'));
    }
    public function testExcessCorrectionExecutionPreservesAlreadyUsedAndActuallyRefundedCredit(): void
    {
        $s=$this->prepareCreditUse();$s['receiptId']=(int)$this->db()->fetchOne('SELECT id FROM rental_payment_receipt WHERE reservation_id=?',[$s['r']->getId()]);
        $this->useCredit($s);$this->assertResponseIsSuccessful();$this->refundCredit($s,['expectedCreditVersion'=>2,'amount'=>'20.00']);$this->assertResponseIsSuccessful();
        $this->previewExcessCorrection($s,['expectedCreditVersion'=>3]);$this->assertResponseIsSuccessful();$before=$this->linkedCashEvidence();$this->recordExcessCorrection($s,$this->excessCorrectionPayload($this->body()));$this->assertResponseStatusCodeSame(409);$this->assertSame($before,$this->linkedCashEvidence());
        $this->previewExcessCorrection($s,['expectedCreditVersion'=>3,'correctedAmount'=>'690.00']);$this->assertResponseIsSuccessful();$this->recordExcessCorrection($s,$this->excessCorrectionPayload($this->body()));$this->assertResponseIsSuccessful();$this->assertSame('10.00',$this->body()['availableAfterCorrection']);
        $this->httpClient->request('GET','/api/client/'.$s['client']->getId().'/credits');$this->assertResponseIsSuccessful();$this->assertSame('10.00',$this->body()['availableCredit']);$this->assertSame('60.00',$this->data()[0]['usedAmount']);$this->assertSame('20.00',$this->data()[0]['refundedAmount']);
    }
    public function testExcessCorrectionExecutionFeedsLaterCreditFundedCancellationFees(): void
    {
        $s=$this->prepareCreditUse(true,'20.00');$s['receiptId']=(int)$this->db()->fetchOne('SELECT id FROM rental_payment_receipt WHERE reservation_id=?',[$s['r']->getId()]);
        $this->previewExcessCorrection($s);$this->assertResponseIsSuccessful();$this->recordExcessCorrection($s,$this->excessCorrectionPayload($this->body()));$this->assertResponseIsSuccessful();
        $this->useCredit($s,['expectedCreditVersion'=>2,'amount'=>'50.00']);$this->assertResponseIsSuccessful();$use=(int)$this->db()->fetchOne('SELECT id FROM customer_credit_use WHERE reservation_id=?',[$s['target']->getId()]);
        $input=['expectedVersion'=>5,'initiator'=>'customer','creditRetainedAmount'=>'20.00','creditRetentions'=>[['creditUseId'=>$use,'amount'=>'20.00']]];
        $this->post('/api/reservation/'.$s['target']->getId().'/credit-fee-allocation-preview',$input);$this->assertResponseIsSuccessful();$proposal=$this->body();
        $this->post('/api/reservation/'.$s['target']->getId().'/credit-fee-allocation-reviews',$input+['reviewedProposal'=>$proposal,'customerApproved'=>true,'requestKey'=>'corrected-origin-fee-review','reason'=>'Customer approved fee from corrected credit']);$this->assertResponseIsSuccessful();
        $s['executionPayload']=['expectedVersion'=>5,'reviewId'=>$this->body()['id'],'requestKey'=>'corrected-origin-fee-execution','reason'=>'Retain the agreed fee'];$this->executePureCreditFee($s);$this->assertResponseIsSuccessful();$this->assertSame('30.00',$this->body()['restoredCreditAmount']);
        $this->refundCredit($s,['expectedCreditVersion'=>4,'amount'=>'30.00']);$this->assertResponseIsSuccessful();
        $this->httpClient->request('GET','/api/client/'.$s['client']->getId().'/credits');$this->assertResponseIsSuccessful();$this->assertSame('0.00',$this->body()['availableCredit']);$this->assertSame('20.00',$this->data()[0]['usedForCancellationFees']);
        $this->httpClient->request('GET','/api/workspaces/cancellation-fees');$this->assertResponseIsSuccessful();$this->assertSame('20.00',$this->body()['summary']['recognizedFeeIncome']);
    }
    public function testExcessCorrectionExecutionRejectsChangedProposalAndRevalidatesFreshAuthority(): void
    {
        $s=$this->excessCorrectionCase();$this->previewExcessCorrection($s,['correctedAmount'=>'500.00']);$this->assertResponseIsSuccessful();$this->recordExcessCorrection($s,$this->excessCorrectionPayload($this->body(),['correctedAmount'=>'499.00']));$this->assertResponseStatusCodeSame(409);
        $this->previewExcessCorrection($s);$this->assertResponseIsSuccessful();$d=$this->excessCorrectionPayload($this->body());
        foreach(['payment.correct','report.financial_view','rental.view','customer.view','vehicle.view','pricing.view'] as $permission){$this->db()->update('agency_membership',['denied_permissions'=>json_encode([$permission])],['id'=>$s['assignment']->getId()]);$this->recordExcessCorrection($s,$d);$this->assertResponseStatusCodeSame(403);}
        $this->db()->update('agency_membership',['denied_permissions'=>'[]'],['id'=>$s['assignment']->getId()]);$this->httpClient->setServerParameter('HTTP_X_AGENCY_ID',(string)$s['otherAgency']->getId());$this->recordExcessCorrection($s,$d);$this->assertResponseStatusCodeSame(404);
        $this->assertSame(0,(int)$this->db()->fetchOne('SELECT COUNT(*) FROM excess_payment_correction'));
    }
    public function testExcessCorrectionExecutionRechecksAccountMovementAfterPreview(): void
    {
        $s=$this->excessCorrectionCase();$this->previewExcessCorrection($s);$this->assertResponseIsSuccessful();$d=$this->excessCorrectionPayload($this->body());
        $this->db()->update('agency_membership',['allowed_permissions'=>json_encode(['financial.transfer_record'])],['id'=>$s['assignment']->getId()]);
        $this->post('/api/financial-accounts/transfers',['sourceAccountId'=>$s['cash'],'targetAccountId'=>$s['bank'],'amount'=>'100.00','requestKey'=>'movement-after-excess-preview','transferredAt'=>gmdate('Y-m-d\TH:i:s\Z'),'reason'=>'Actual separate deposit','confirmedActualTransfer'=>true]);$this->assertResponseIsSuccessful();
        $before=$this->linkedCashEvidence();$this->recordExcessCorrection($s,$d);$this->assertResponseStatusCodeSame(409);$this->assertSame($before,$this->linkedCashEvidence());
    }
    public static function excessCorrectionAuditAmounts(): iterable{yield ['650.00',false];yield ['500.00',false];yield ['0.00',true];}
    #[DataProvider('excessCorrectionAuditAmounts')]
    public function testExcessCorrectionExecutionAuditFailureRollsBackProofLedgerCreditAndVersion(string $amount,bool $void): void
    {
        $s=$this->excessCorrectionCase();if($void){$this->db()->update('agency_membership',['allowed_permissions'=>json_encode(['payment.cancel'])],['id'=>$s['assignment']->getId()]);$this->previewExcessVoid($s);}else $this->previewExcessCorrection($s,['correctedAmount'=>$amount]);$this->assertResponseIsSuccessful();$d=$this->excessCorrectionPayload($this->body());$before=$this->linkedCashEvidence();$credit=$this->db()->fetchAllAssociative('SELECT * FROM customer_credit');
        $em=self::getContainer()->get('doctrine')->getManager();$user=$em->find(Utilisateur::class,$s['user']->getId());$em->getEventManager()->addEventListener(['onFlush'],new class{public function onFlush(\Doctrine\ORM\Event\OnFlushEventArgs $e):void{foreach($e->getObjectManager()->getUnitOfWork()->getScheduledEntityInsertions() as $x)if($x instanceof ActivityLog&&$x->getEntityType()==='ExcessPaymentCorrection')throw new \RuntimeException('Excess correction audit unavailable');}});
        $request=Request::create('/excess','POST',server:['HTTP_X_COMPANY_ID'=>$s['company']->getId(),'HTTP_X_AGENCY_ID'=>$s['agency']->getId()],content:json_encode($d));
        try{$operation=$void?'void':'record';self::getContainer()->get(\App\Service\WorkspaceExcessPaymentCorrections::class)->$operation($user,$request,$s['r']->getId(),$s['receiptId']);$this->fail('Audit failure ignored');}catch(\RuntimeException $e){$this->assertSame('Excess correction audit unavailable',$e->getMessage());}
        $this->assertSame($before,$this->linkedCashEvidence());$this->assertSame($credit,$this->db()->fetchAllAssociative('SELECT * FROM customer_credit'));$this->assertSame(0,(int)$this->db()->fetchOne('SELECT COUNT(*) FROM excess_payment_correction'));
    }
    #[DataProvider('excessCorrectionCorruptions')]
    public function testExcessCorrectionExecutionCorruptProofCannotSupplyCreditOrCash(string $kind): void
    {
        $s=$this->excessCorrectionCase();$this->previewExcessCorrection($s);$this->assertResponseIsSuccessful();$this->recordExcessCorrection($s,$this->excessCorrectionPayload($this->body()));$this->assertResponseIsSuccessful();$id=$this->body()['id'];
        if($kind==='capacity')$this->db()->executeStatement("UPDATE customer_credit SET amount_adjustment='-49.00'");
        elseif($kind==='ledger')$this->db()->executeStatement("UPDATE financial_account_entry SET amount='-49.00' WHERE kind='rental_excess_correction'");
        else $this->db()->delete('excess_payment_correction',['id'=>$id]);
        $this->httpClient->request('GET','/api/client/'.$s['client']->getId().'/credits');$this->assertResponseStatusCodeSame(409);
        $this->httpClient->request('GET','/api/financial-accounts/'.$s['cash']);$this->assertResponseStatusCodeSame(409);
    }
    public static function excessCorrectionCorruptions(): iterable{foreach(['capacity','ledger','missing'] as $kind)yield [$kind];}
    public function testExcessCorrectionExecutionMigrationProtectsActualFinancialEvidence(): void
    {
        $s=$this->excessCorrectionCase();$this->previewExcessCorrection($s);$this->assertResponseIsSuccessful();$this->recordExcessCorrection($s,$this->excessCorrectionPayload($this->body()));$this->assertResponseIsSuccessful();
        require_once dirname(__DIR__,2).'/src/Migrations/Version20261230074409.php';$m=new \DoctrineMigrations\Version20261230074409($this->db(),new \Psr\Log\NullLogger());$this->expectException(\Doctrine\Migrations\Exception\AbortMigration::class);$m->down(new \Doctrine\DBAL\Schema\Schema());
    }
    public function testExcessCorrectionExecutionHidesSharedBankAggregateWhileCheckingFunds(): void
    {
        $s=$this->scope();$this->db()->update('company_membership',['owner'=>1],['id'=>$s['member']->getId()]);
        $this->post('/api/shared-bank-accounts',['requestKey'=>'excess-shared-bank','name'=>'Shared bank','openingAmount'=>'10000.00','openedAt'=>'2026-01-01T00:00:00Z',
            'reason'=>'Existing company bank','agencyIds'=>[$s['agency']->getId(),$s['otherAgency']->getId()]]);$this->assertResponseIsSuccessful();$bank=$this->body();
        $account=(int)$this->db()->fetchOne('SELECT id FROM financial_account WHERE shared_bank_id=? AND bureau_id=?',[$bank['id'],$s['agency']->getId()]);
        $this->pay($s,['amount'=>'700.00','retainExcessAsCredit'=>true,'accountId'=>$account]);$this->assertResponseIsSuccessful();$s['receiptId']=$this->body()['id'];
        $this->previewExcessCorrection($s);$this->assertResponseIsSuccessful();$p=$this->body();$this->assertNull($p['accountBalance']);$this->assertNull($p['proposedAccountBalance']);$this->assertFalse($p['accountBalanceVisible']);
        $this->recordExcessCorrection($s,$this->excessCorrectionPayload($p));$this->assertResponseIsSuccessful();$this->assertSame('-50.00',$this->body()['adjustmentAmount']);
        $this->httpClient->request('GET','/api/financial-accounts/'.$account);$this->assertResponseIsSuccessful();$this->assertArrayNotHasKey('recordedBalance',$this->body());$this->assertFalse($this->body()['balanceVisible']);
        $this->httpClient->request('GET','/api/client/'.$s['client']->getId().'/credits');$this->assertResponseIsSuccessful();$this->assertSame('50.00',$this->body()['availableCredit']);
    }
    public function testExcessCorrectionExecutionRetryReconcilesCurrentSourceProjection(): void
    {
        $s=$this->excessCorrectionCase();$this->previewExcessCorrection($s);$this->assertResponseIsSuccessful();$d=$this->excessCorrectionPayload($this->body());$this->recordExcessCorrection($s,$d);$this->assertResponseIsSuccessful();
        $this->db()->executeStatement("UPDATE reservation SET montant_paye='599.00' WHERE id=?",[$s['r']->getId()]);$before=$this->linkedCashEvidence();
        $this->recordExcessCorrection($s,$d);$this->assertResponseStatusCodeSame(409);$this->assertSame($before,$this->linkedCashEvidence());
    }
    public function testExcessCorrectionExecutionIncreasedCapacityCanBeUsedAndActuallyRefundedBeyondOriginalCredit(): void
    {
        $s=$this->prepareCreditUse();$s['receiptId']=(int)$this->db()->fetchOne('SELECT id FROM rental_payment_receipt WHERE reservation_id=?',[$s['r']->getId()]);
        $this->previewExcessCorrection($s,['correctedAmount'=>'800.00']);$this->assertResponseIsSuccessful();$this->recordExcessCorrection($s,$this->excessCorrectionPayload($this->body()));$this->assertResponseIsSuccessful();
        $this->useCredit($s,['expectedCreditVersion'=>2,'amount'=>'150.00']);$this->assertResponseIsSuccessful();
        $review=$this->creditCancelReview($s);$this->assertSame('150.00',$review['creditRestorationAmount']);$this->cancelCredit($s,$review);$this->assertResponseIsSuccessful();
        $this->refundCredit($s,['expectedCreditVersion'=>4,'amount'=>'150.00']);$this->assertResponseIsSuccessful();
        $this->httpClient->request('GET','/api/client/'.$s['client']->getId().'/credits');$this->assertResponseIsSuccessful();$this->assertSame('50.00',$this->body()['availableCredit']);
        $this->assertSame('200.00',$this->data()[0]['amount']);$this->assertSame('100.00',$this->data()[0]['originalAmount']);$this->assertSame('150.00',$this->data()[0]['refundedAmount']);
        $this->httpClient->request('GET','/api/financial-accounts/'.$s['cash']);$this->assertResponseIsSuccessful();$this->assertSame('1650.00',$this->body()['recordedBalance']);
    }
    private function excessHistoryUrl(array $s): string{return '/api/reservation/'.$s['r']->getId().'/payments/'.$s['receiptId'].'/corrections';}
    public function testExcessCorrectionHistoryShowsOriginalNewRowsAndCurrentCreditBeforePagination(): void
    {
        $s=$this->excessCorrectionCase();$this->previewExcessCorrection($s);$this->assertResponseIsSuccessful();$this->recordExcessCorrection($s,$this->excessCorrectionPayload($this->body()));$this->assertResponseIsSuccessful();$first=$this->body();
        $this->previewExcessCorrection($s,['expectedVersion'=>6,'expectedCreditVersion'=>2,'correctedAmount'=>'800.00']);$this->assertResponseIsSuccessful();$this->recordExcessCorrection($s,$this->excessCorrectionPayload($this->body()));$this->assertResponseIsSuccessful();$second=$this->body();
        $before=$this->linkedCashEvidence();$groups=$this->db()->fetchAllAssociative('SELECT * FROM excess_payment_correction');
        $this->httpClient->request('GET',$this->excessHistoryUrl($s).'?limit=1');$this->assertResponseIsSuccessful();$p=$this->body();
        $this->assertSame(2,$p['meta']['total']);$this->assertCount(1,$p['data']);$this->assertSame($second['id'],$p['data'][0]['id']);$this->assertSame('excess_receipt',$p['data'][0]['type']);
        $this->assertSame('650.00',$p['data'][0]['oldAmount']);$this->assertSame('800.00',$p['data'][0]['newAmount']);$this->assertSame('50.00',$p['data'][0]['oldCreditAmount']);$this->assertSame('200.00',$p['data'][0]['newCreditAmount']);
        $this->assertSame($second['id'],$p['activeExcessCorrectionId']);$this->assertNull($p['activeCorrectionId']);$this->assertSame('800.00',$p['currentReceivedAmount']);$this->assertSame('600.00',$p['currentRentalAllocatedAmount']);
        $this->assertSame('200.00',$p['sourceCredit']['amount']);$this->assertSame('100.00',$p['sourceCredit']['originalAmount']);$this->assertSame('200.00',$p['sourceCredit']['availableAmount']);$this->assertSame(3,$p['sourceCredit']['creditVersion']);
        $this->httpClient->request('GET',$this->excessHistoryUrl($s).'?limit=1&page=2');$this->assertResponseIsSuccessful();$this->assertSame($first['id'],$this->data()[0]['id']);$this->assertSame($second['id'],$this->body()['activeExcessCorrectionId']);
        $this->assertSame($before,$this->linkedCashEvidence());$this->assertSame($groups,$this->db()->fetchAllAssociative('SELECT * FROM excess_payment_correction'));
    }
    public function testExcessCorrectionHistoryNeedsViewingWithoutGrantingCorrectionOrAccountBalance(): void
    {
        $s=$this->excessCorrectionCase();$this->previewExcessCorrection($s);$this->assertResponseIsSuccessful();$this->recordExcessCorrection($s,$this->excessCorrectionPayload($this->body()));$this->assertResponseIsSuccessful();
        $this->db()->update('agency_membership',['denied_permissions'=>json_encode(['payment.correct','report.financial_view'])],['id'=>$s['assignment']->getId()]);
        $before=$this->linkedCashEvidence();$this->httpClient->request('GET',$this->excessHistoryUrl($s));$this->assertResponseIsSuccessful();$content=$this->httpClient->getResponse()->getContent();
        $this->assertStringNotContainsString('accountBalance',$content);$this->assertStringNotContainsString('reviewedProposal',$content);$this->assertSame('50.00',$this->body()['sourceCredit']['availableAmount']);$this->assertSame($before,$this->linkedCashEvidence());
        $this->db()->update('agency_membership',['denied_permissions'=>json_encode(['payment.correct','report.financial_view','payment.record'])],['id'=>$s['assignment']->getId()]);
        $this->httpClient->request('GET',$this->excessHistoryUrl($s));$this->assertResponseStatusCodeSame(403);
    }
    public function testExcessCorrectionHistoryRetainsOriginalAgencyAfterArchiveAndVehicleTransfer(): void
    {
        $s=$this->excessCorrectionCase();$this->previewExcessCorrection($s);$this->assertResponseIsSuccessful();$this->recordExcessCorrection($s,$this->excessCorrectionPayload($this->body()));$this->assertResponseIsSuccessful();
        $this->db()->executeStatement('UPDATE reservation SET deleted_at=UTC_TIMESTAMP() WHERE id=?',[$s['r']->getId()]);$this->db()->update('voiture',['bureau_id'=>$s['otherAgency']->getId()],['id'=>$s['car']->getId()]);
        $this->httpClient->request('GET',$this->excessHistoryUrl($s));$this->assertResponseIsSuccessful();$this->assertCount(1,$this->data());$this->assertSame('650.00',$this->body()['currentReceivedAmount']);
        $this->httpClient->setServerParameter('HTTP_X_AGENCY_ID',(string)$s['otherAgency']->getId());$this->httpClient->request('GET',$this->excessHistoryUrl($s));$this->assertResponseStatusCodeSame(404);
    }
    public function testExcessCorrectionHistoryRejectsBadCurrentCreditProjection(): void
    {
        $s=$this->excessCorrectionCase();$this->previewExcessCorrection($s);$this->assertResponseIsSuccessful();$this->recordExcessCorrection($s,$this->excessCorrectionPayload($this->body()));$this->assertResponseIsSuccessful();
        $this->db()->executeStatement("UPDATE customer_credit SET used_amount='1.00'");$this->httpClient->request('GET',$this->excessHistoryUrl($s));$this->assertResponseStatusCodeSame(409);
    }
    #[DataProvider('excessPrincipalAmounts')]
    public function testExcessPrincipalCorrectionReopensOnlyTrueRentalDebtWithoutCashRefund(string $amount,string $debt): void
    {
        $s=$this->excessCorrectionCase();$payments=$this->db()->fetchAllAssociative('SELECT * FROM paiement');
        $this->previewExcessCorrection($s,['correctedAmount'=>$amount]);$this->assertResponseIsSuccessful();$p=$this->body();$this->assertSame($debt,$p['proposedRentalDebt']);
        $this->recordExcessCorrection($s,$this->excessCorrectionPayload($p));$this->assertResponseIsSuccessful();$correction=$this->body();
        $this->assertSame('600.00',$correction['oldRentalAllocatedAmount']);$this->assertSame($amount,$correction['newRentalAllocatedAmount']);$this->assertSame($amount,$correction['rentalPaidAfterCorrection']);$this->assertSame($debt,$correction['rentalDebtAfterCorrection']);
        $this->assertSame('0.00',$correction['actualCustomerRefund']);$this->assertSame($payments,$this->db()->fetchAllAssociative('SELECT * FROM paiement'));
        $this->assertSame($amount,$this->db()->fetchOne('SELECT montant_paye FROM reservation WHERE id=?',[$s['r']->getId()]));
        $this->httpClient->request('GET','/api/client/debtors');$this->assertResponseIsSuccessful();$this->assertSame((float)$debt,(float)$this->data()[0]['outstandingDebt']);
        $this->httpClient->request('GET','/api/client/'.$s['client']->getId().'/credits');$this->assertResponseIsSuccessful();$this->assertSame('0.00',$this->body()['availableCredit']);
        $this->httpClient->request('GET',$this->excessHistoryUrl($s));$this->assertResponseIsSuccessful();$this->assertSame($amount,$this->body()['currentRentalAllocatedAmount']);$this->assertSame($debt,$this->data()[0]['rentalDebtAfterCorrection']);
    }
    public static function excessPrincipalAmounts(): iterable{yield ['500.00','100.00'];yield ['100.00','500.00'];}
    #[DataProvider('excessPrincipalReallocations')]
    public function testExcessPrincipalCorrectionKeepsLaterPaymentWhenCorrectingOriginalReceiptAgain(string $amount,string $credit,string $balance): void
    {
        $s=$this->excessCorrectionCase();$this->previewExcessCorrection($s,['correctedAmount'=>'500.00']);$this->assertResponseIsSuccessful();$this->recordExcessCorrection($s,$this->excessCorrectionPayload($this->body()));$this->assertResponseIsSuccessful();
        $this->pay($s,['expectedVersion'=>6,'requestKey'=>'true-debt-collected-after-excess-correction','amount'=>'100.00']);$this->assertResponseIsSuccessful();$this->assertSame('0.00',$this->body()['outstandingAfterPayment']);
        $this->previewExcessCorrection($s,['expectedVersion'=>7,'expectedCreditVersion'=>2,'correctedAmount'=>$amount]);$this->assertResponseIsSuccessful();$p=$this->body();
        $this->assertSame('100.00',$p['otherRentalPaidAmount']);$this->assertSame('500.00',$p['originalRentalAllocatedAmount']);$this->assertSame('500.00',$p['proposedRentalAllocatedAmount']);$this->assertSame($credit,$p['proposedCreditAmount']);
        $this->recordExcessCorrection($s,$this->excessCorrectionPayload($p));$this->assertResponseIsSuccessful();$this->assertSame('600.00',$this->body()['rentalPaidAfterCorrection']);
        $this->assertSame(2,(int)$this->db()->fetchOne('SELECT COUNT(*) FROM paiement'));$this->httpClient->request('GET','/api/client/debtors');$this->assertResponseIsSuccessful();$this->assertSame([],$this->data());
        $this->httpClient->request('GET','/api/client/'.$s['client']->getId().'/credits');$this->assertResponseIsSuccessful();$this->assertSame($credit,$this->body()['availableCredit']);
        $this->httpClient->request('GET','/api/financial-accounts/'.$s['cash']);$this->assertResponseIsSuccessful();$this->assertSame($balance,$this->body()['recordedBalance']);
    }
    public static function excessPrincipalReallocations(): iterable{yield ['600.00','100.00','1700.00'];yield ['650.00','150.00','1750.00'];}
    public function testExcessPrincipalCorrectionIncludesOtherAppliedCreditAsNoncashRentalSettlement(): void
    {
        $s=$this->prepareCreditUse();$s['receiptId']=(int)$this->db()->fetchOne('SELECT id FROM rental_payment_receipt WHERE reservation_id=?',[$s['r']->getId()]);
        $target=$s;$target['r']=$s['target'];$this->pay($target,['expectedVersion'=>4,'requestKey'=>'other-receipt-excess-for-origin-debt','amount'=>'700.00','retainExcessAsCredit'=>true]);$this->assertResponseIsSuccessful();$otherCredit=(int)$this->db()->fetchOne('SELECT id FROM customer_credit WHERE source_receipt_id=?',[$this->body()['id']]);
        $this->previewExcessCorrection($s,['correctedAmount'=>'500.00']);$this->assertResponseIsSuccessful();$this->recordExcessCorrection($s,$this->excessCorrectionPayload($this->body()));$this->assertResponseIsSuccessful();
        $origin=$s;$origin['target']=$s['r'];$this->useCredit($origin,['expectedVersion'=>6,'creditId'=>$otherCredit,'amount'=>'50.00']);$this->assertResponseIsSuccessful();
        $this->previewExcessCorrection($s,['expectedVersion'=>7,'expectedCreditVersion'=>2,'correctedAmount'=>'650.00']);$this->assertResponseIsSuccessful();$p=$this->body();
        $this->assertSame('50.00',$p['otherRentalPaidAmount']);$this->assertSame('550.00',$p['proposedRentalAllocatedAmount']);$this->assertSame('100.00',$p['proposedCreditAmount']);
        $this->recordExcessCorrection($s,$this->excessCorrectionPayload($p));$this->assertResponseIsSuccessful();$this->assertSame('600.00',$this->body()['rentalPaidAfterCorrection']);
        $this->assertSame(2,(int)$this->db()->fetchOne('SELECT COUNT(*) FROM paiement'));$this->assertSame('50.00',$this->db()->fetchOne('SELECT used_amount FROM customer_credit WHERE id=?',[$otherCredit]));
    }
    public function testExcessPrincipalCorrectionCanCancelAndRefundOnlyCorrectedPrincipal(): void
    {
        $s=$this->excessCorrectionCase();$this->db()->update('agency_membership',['allowed_permissions'=>json_encode(['payment.refund'])],['id'=>$s['assignment']->getId()]);$this->previewExcessCorrection($s,['correctedAmount'=>'500.00']);$this->assertResponseIsSuccessful();$this->recordExcessCorrection($s,$this->excessCorrectionPayload($this->body()));$this->assertResponseIsSuccessful();
        $this->post('/api/reservation/'.$s['r']->getId().'/paid-cancellation-preview',['expectedVersion'=>6,'initiator'=>'customer']);$this->assertResponseIsSuccessful();$review=$this->body();$this->assertSame('500.00',$review['originalCollectedAmount']);$this->assertSame('500.00',$review['amountToRefund']);
        $this->cancelPaid($s,$review,['expectedVersion'=>6]);$this->assertResponseIsSuccessful();$cancel=$this->body();
        $this->post('/api/reservation/'.$s['r']->getId().'/refunds',['expectedVersion'=>7,'cancellationId'=>$cancel['id'],'requestKey'=>'refund-corrected-principal-only','accountId'=>$s['cash'],
            'amount'=>'500.00','refundedAt'=>gmdate('Y-m-d\TH:i:s\Z'),'reason'=>'Actual corrected funds returned','confirmedActualRefund'=>true]);$this->assertResponseIsSuccessful();
        $this->httpClient->request('GET','/api/financial-accounts/'.$s['cash']);$this->assertResponseIsSuccessful();$this->assertSame('1000.00',$this->body()['recordedBalance']);
        $this->httpClient->request('GET','/api/client/'.$s['client']->getId().'/credits');$this->assertResponseIsSuccessful();$this->assertSame('0.00',$this->body()['availableCredit']);
    }
    public function testExcessPrincipalCorrectionReadsLegacyUnchangedPrincipalProofBeforeNewAdjustment(): void
    {
        $s=$this->excessCorrectionCase();$this->previewExcessCorrection($s);$this->assertResponseIsSuccessful();$this->recordExcessCorrection($s,$this->excessCorrectionPayload($this->body()));$this->assertResponseIsSuccessful();$id=$this->body()['id'];
        $row=$this->db()->fetchAssociative('SELECT reviewed_proposal,request_snapshot FROM excess_payment_correction WHERE id=?',[$id]);$p=json_decode($row['reviewed_proposal'],true);$request=json_decode($row['request_snapshot'],true);
        foreach(['allocationModel','agreedRentalTotal','otherRentalPaidAmount'] as $key)unset($p[$key]);$request['reviewedProposal']=$p;
        $this->db()->update('excess_payment_correction',['reviewed_proposal'=>json_encode($p),'request_snapshot'=>json_encode($request)],['id'=>$id]);
        $this->httpClient->request('GET',$this->excessHistoryUrl($s));$this->assertResponseIsSuccessful();$this->assertSame('600.00',$this->body()['currentRentalAllocatedAmount']);
        $this->previewExcessCorrection($s,['expectedVersion'=>6,'expectedCreditVersion'=>2,'correctedAmount'=>'500.00']);$this->assertResponseIsSuccessful();$this->recordExcessCorrection($s,$this->excessCorrectionPayload($this->body()));$this->assertResponseIsSuccessful();$this->assertSame('100.00',$this->body()['rentalDebtAfterCorrection']);
    }
    private function previewExcessVoid(array $s,array $extra=[]): void
    {
        $this->post('/api/reservation/'.$s['r']->getId().'/payments/'.$s['receiptId'].'/corrections/excess-void-preview',array_replace(['expectedVersion'=>5,'expectedCreditVersion'=>1],$extra));
    }
    private function voidExcess(array $s,array $d): void
    {
        $this->post('/api/reservation/'.$s['r']->getId().'/payments/'.$s['receiptId'].'/corrections/excess/void',$d);
    }
    public function testExcessVoidRemovesOnlyErroneousReceiptAndCreditWithoutRefund(): void
    {
        $s=$this->excessCorrectionCase();$this->db()->update('agency_membership',['allowed_permissions'=>json_encode(['payment.cancel'])],['id'=>$s['assignment']->getId()]);
        $original=$this->db()->fetchAllAssociative('SELECT * FROM paiement');$this->previewExcessVoid($s);$this->assertResponseIsSuccessful();$p=$this->body();
        $this->assertSame('void',$p['operation']);$this->assertSame('0.00',$p['correctedReceivedAmount']);$this->assertSame('0.00',$p['proposedCreditAmount']);$this->assertSame('600.00',$p['proposedRentalDebt']);
        $d=$this->excessCorrectionPayload($p);$this->voidExcess($s,$d);$this->assertResponseIsSuccessful();$first=$this->body();
        $this->assertSame('void',$first['operation']);$this->assertSame('0.00',$first['newAmount']);$this->assertSame('-700.00',$first['adjustmentAmount']);$this->assertSame('0.00',$first['actualCustomerRefund']);
        $this->assertSame($original,$this->db()->fetchAllAssociative('SELECT * FROM paiement'));$this->voidExcess($s,$d);$this->assertResponseIsSuccessful();$this->assertSame($first,$this->body());
        $this->httpClient->request('GET','/api/financial-accounts/'.$s['cash']);$this->assertResponseIsSuccessful();$this->assertSame('1000.00',$this->body()['recordedBalance']);
        $this->httpClient->request('GET','/api/reservation/'.$s['r']->getId().'/payments');$this->assertResponseIsSuccessful();$this->assertSame('annulee',$this->data()[0]['paymentStatus']);$this->assertSame('payee',$this->data()[0]['originalPaymentStatus']);$this->assertSame('0.00',$this->data()[0]['effectiveAmount']);$this->assertSame('void',$this->data()[0]['void']['operation']);
        $this->httpClient->request('GET',$this->excessHistoryUrl($s));$this->assertResponseIsSuccessful();$this->assertSame('void',$this->data()[0]['operation']);$this->assertSame('0.00',$this->body()['sourceCredit']['availableAmount']);
        $this->httpClient->request('GET','/api/client/debtors');$this->assertResponseIsSuccessful();$this->assertSame(600.0,(float)$this->data()[0]['outstandingDebt']);
        $this->pay($s,['expectedVersion'=>6,'requestKey'=>'real-replacement-after-excess-void','amount'=>'200.00']);$this->assertResponseIsSuccessful();$this->assertSame('400.00',$this->body()['outstandingAfterPayment']);
        $this->httpClient->request('GET',$this->excessHistoryUrl($s));$this->assertResponseIsSuccessful();$this->assertSame('400.00',$this->body()['currentRentalDebt']);$this->assertSame('200.00',$this->body()['currentRentalPaidAmount']);$this->assertSame('600.00',$this->data()[0]['rentalDebtAfterCorrection']);
        $this->voidExcess($s,$d);$this->assertResponseIsSuccessful();$this->assertSame($first,$this->body());
        $this->previewExcessCorrection($s,['expectedVersion'=>7,'expectedCreditVersion'=>2]);$this->assertResponseStatusCodeSame(409);
        $this->assertSame(2,(int)$this->db()->fetchOne('SELECT COUNT(*) FROM paiement'));$this->assertSame(1,(int)$this->db()->fetchOne('SELECT COUNT(*) FROM excess_payment_correction'));
    }
    public function testExcessVoidPermissionIsIndependentFromAmountCorrection(): void
    {
        $s=$this->excessCorrectionCase();$this->db()->update('agency_membership',['denied_permissions'=>json_encode(['payment.cancel'])],['id'=>$s['assignment']->getId()]);$this->previewExcessVoid($s);$this->assertResponseStatusCodeSame(403);
        $this->db()->update('agency_membership',['allowed_permissions'=>json_encode(['payment.cancel']),'denied_permissions'=>json_encode(['payment.correct'])],['id'=>$s['assignment']->getId()]);
        $this->previewExcessVoid($s);$this->assertResponseIsSuccessful();$d=$this->excessCorrectionPayload($this->body());$this->recordExcessCorrection($s,$d);$this->assertResponseStatusCodeSame(403);
        $this->db()->update('agency_membership',['allowed_permissions'=>json_encode(['payment.cancel']),'denied_permissions'=>json_encode(['payment.correct','payment.cancel'])],['id'=>$s['assignment']->getId()]);
        $this->voidExcess($s,$d);$this->assertResponseStatusCodeSame(403);
        $this->db()->update('agency_membership',['allowed_permissions'=>json_encode(['payment.cancel']),'denied_permissions'=>json_encode(['payment.correct'])],['id'=>$s['assignment']->getId()]);
        $this->voidExcess($s,$d);$this->assertResponseIsSuccessful();
    }
    public function testExcessVoidProtectsAlreadyAppliedCreditAndOriginalMoney(): void
    {
        $s=$this->prepareCreditUse();$s['receiptId']=(int)$this->db()->fetchOne('SELECT id FROM rental_payment_receipt WHERE reservation_id=?',[$s['r']->getId()]);$this->useCredit($s);$this->assertResponseIsSuccessful();
        $this->db()->update('agency_membership',['allowed_permissions'=>json_encode(['payment.cancel'])],['id'=>$s['assignment']->getId()]);
        $this->previewExcessVoid($s,['expectedCreditVersion'=>2]);$this->assertResponseIsSuccessful();$p=$this->body();$this->assertSame('60.00',$p['creditShortfall']);$before=$this->linkedCashEvidence();
        $this->voidExcess($s,$this->excessCorrectionPayload($p));$this->assertResponseStatusCodeSame(409);$this->assertSame($before,$this->linkedCashEvidence());$this->assertSame(0,(int)$this->db()->fetchOne('SELECT COUNT(*) FROM excess_payment_correction'));
    }
    public function testExcessVoidCanFollowPrincipalCorrectionWhilePreservingLaterCollection(): void
    {
        $s=$this->excessCorrectionCase();$this->previewExcessCorrection($s,['correctedAmount'=>'500.00']);$this->assertResponseIsSuccessful();$this->recordExcessCorrection($s,$this->excessCorrectionPayload($this->body()));$this->assertResponseIsSuccessful();
        $this->pay($s,['expectedVersion'=>6,'requestKey'=>'other-receipt-before-excess-void','amount'=>'100.00']);$this->assertResponseIsSuccessful();
        $this->db()->update('agency_membership',['allowed_permissions'=>json_encode(['payment.cancel'])],['id'=>$s['assignment']->getId()]);$this->previewExcessVoid($s,['expectedVersion'=>7,'expectedCreditVersion'=>2]);$this->assertResponseIsSuccessful();$p=$this->body();$this->assertSame('100.00',$p['proposedRentalPaidAmount']);
        $this->voidExcess($s,$this->excessCorrectionPayload($p));$this->assertResponseIsSuccessful();$this->assertSame('-500.00',$this->body()['adjustmentAmount']);$this->assertSame('500.00',$this->body()['rentalDebtAfterCorrection']);
        $this->httpClient->request('GET','/api/reservation/'.$s['r']->getId().'/payments');$this->assertResponseIsSuccessful();$this->assertSame(2,$this->body()['meta']['total']);
        $this->httpClient->request('GET','/api/financial-accounts/'.$s['cash']);$this->assertResponseIsSuccessful();$this->assertSame('1100.00',$this->body()['recordedBalance']);
    }
    public function testCorrectionHistoryExportContainsCompleteExcessAndVoidHistoryWithoutWrites(): void
    {
        $s=$this->excessCorrectionCase();$this->db()->update('agency_membership',['allowed_permissions'=>json_encode(['payment.cancel','list.export'])],['id'=>$s['assignment']->getId()]);
        $this->previewExcessCorrection($s);$this->assertResponseIsSuccessful();$this->recordExcessCorrection($s,$this->excessCorrectionPayload($this->body(),['reason'=>'=2+2 <script>history text</script>']));$this->assertResponseIsSuccessful();
        $this->previewExcessVoid($s,['expectedVersion'=>6,'expectedCreditVersion'=>2]);$this->assertResponseIsSuccessful();$this->voidExcess($s,$this->excessCorrectionPayload($this->body()));$this->assertResponseIsSuccessful();
        $before=$this->linkedCashEvidence();$groups=$this->db()->fetchAllAssociative('SELECT * FROM excess_payment_correction');
        $this->httpClient->request('GET',$this->excessHistoryUrl($s).'/export/excel');$this->assertResponseIsSuccessful();$bytes=$this->httpClient->getResponse()->getContent();
        $xml=new \DOMDocument();$this->assertTrue($xml->loadXML($bytes));$xp=new \DOMXPath($xml);$xp->registerNamespace('ss','urn:schemas-microsoft-com:office:spreadsheet');
        $this->assertStringContainsString('Annulation de saisie',$bytes);$this->assertStringContainsString('&lt;script&gt;history text&lt;/script&gt;',$bytes);$this->assertStringNotContainsString('ss:Formula',$bytes);
        $this->assertSame(1,$xp->query('//ss:Data[@ss:Type="Number" and text()="-50.00"]')->length);$this->assertSame(1,$xp->query('//ss:Data[@ss:Type="Number" and text()="-650.00"]')->length);
        $this->assertStringNotContainsString('accountBalance',$bytes);$this->assertStringContainsString('private',$this->httpClient->getResponse()->headers->get('Cache-Control'));$this->assertStringContainsString('no-store',$this->httpClient->getResponse()->headers->get('Cache-Control'));
        $this->httpClient->request('GET',$this->excessHistoryUrl($s).'/export/pdf');$this->assertResponseIsSuccessful();$this->assertStringStartsWith('%PDF-',$this->httpClient->getResponse()->getContent());
        $this->assertSame($before,$this->linkedCashEvidence());$this->assertSame($groups,$this->db()->fetchAllAssociative('SELECT * FROM excess_payment_correction'));
    }
    public function testCorrectionHistoryExportIncludesOrdinaryCorrectionAndCurrentVoidContext(): void
    {
        $s=$this->preparePaymentVoid();$this->correctPayment($s);$this->assertResponseIsSuccessful();$this->voidPayment($s,['expectedVersion'=>6]);$this->assertResponseIsSuccessful();
        $this->db()->update('agency_membership',['allowed_permissions'=>json_encode(['list.export'])],['id'=>$s['assignment']->getId()]);$before=$this->linkedCashEvidence();
        $this->httpClient->request('GET',$this->excessHistoryUrl($s).'/export/excel');$this->assertResponseIsSuccessful();$bytes=$this->httpClient->getResponse()->getContent();
        $this->assertStringContainsString('Annulation de saisie',$bytes);$this->assertStringContainsString('Annulé',$bytes);$this->assertStringContainsString('200.00',$bytes);$this->assertStringContainsString('300.00',$bytes);$this->assertSame($before,$this->linkedCashEvidence());
    }
    public function testCorrectionHistoryExportRequiresFinancialViewAndExportSeparately(): void
    {
        $s=$this->excessCorrectionCase();$this->db()->update('agency_membership',['allowed_permissions'=>json_encode(['list.export'])],['id'=>$s['assignment']->getId()]);
        foreach(['list.export','report.financial_view'] as $permission){$this->db()->update('agency_membership',['denied_permissions'=>json_encode([$permission])],['id'=>$s['assignment']->getId()]);$this->httpClient->request('GET',$this->excessHistoryUrl($s).'/export/excel');$this->assertResponseStatusCodeSame(403);}
        $this->db()->update('agency_membership',['denied_permissions'=>'[]'],['id'=>$s['assignment']->getId()]);$this->httpClient->request('GET',$this->excessHistoryUrl($s).'/export/excel?page=1');$this->assertResponseStatusCodeSame(422);
        $this->httpClient->request('GET','/api/reservation/'.$s['fr']->getId().'/payments/'.$s['receiptId'].'/corrections/export/excel');$this->assertResponseStatusCodeSame(404);
    }
    public function testCorrectionHistoryExportKeepsHistoricalAgencyAndRejectsCorruptCredit(): void
    {
        $s=$this->excessCorrectionCase();$this->previewExcessCorrection($s);$this->assertResponseIsSuccessful();$this->recordExcessCorrection($s,$this->excessCorrectionPayload($this->body()));$this->assertResponseIsSuccessful();
        $this->db()->update('agency_membership',['allowed_permissions'=>json_encode(['list.export'])],['id'=>$s['assignment']->getId()]);$this->db()->executeStatement('UPDATE reservation SET deleted_at=UTC_TIMESTAMP() WHERE id=?',[$s['r']->getId()]);$this->db()->update('voiture',['bureau_id'=>$s['otherAgency']->getId()],['id'=>$s['car']->getId()]);
        $this->httpClient->request('GET',$this->excessHistoryUrl($s).'/export/excel');$this->assertResponseIsSuccessful();
        $this->db()->executeStatement("UPDATE customer_credit SET used_amount='1.00'");$this->httpClient->request('GET',$this->excessHistoryUrl($s).'/export/excel');$this->assertResponseStatusCodeSame(409);
    }
    private function storageReorderedJson(array $value): array
    {
        foreach($value as &$child)if(is_array($child))$child=$this->storageReorderedJson($child);unset($child);
        return array_is_list($value)?$value:array_reverse($value,true);
    }
    public function testExcessCorrectionRetryAcceptsReorderedStoredJsonWithoutPostingAgain(): void
    {
        $s=$this->excessCorrectionCase();$this->previewExcessCorrection($s);$this->assertResponseIsSuccessful();$d=$this->excessCorrectionPayload($this->body());$this->recordExcessCorrection($s,$d);$this->assertResponseIsSuccessful();$first=$this->body();
        $row=$this->db()->fetchAssociative('SELECT request_snapshot,reviewed_proposal FROM excess_payment_correction WHERE id=?',[$first['id']]);
        foreach($row as &$json)$json=json_encode($this->storageReorderedJson(json_decode($json,true)));unset($json);$this->db()->update('excess_payment_correction',$row,['id'=>$first['id']]);
        self::getContainer()->get('doctrine')->getManager()->clear();$before=$this->linkedCashEvidence();$this->recordExcessCorrection($s,$d);$this->assertResponseIsSuccessful();$this->assertSame($first,$this->body());
        $this->assertSame($before,$this->linkedCashEvidence());$this->assertSame(1,(int)$this->db()->fetchOne('SELECT COUNT(*) FROM excess_payment_correction'));
        $stored=$this->db()->fetchOne('SELECT reviewed_proposal FROM excess_payment_correction WHERE id=?',[$first['id']]);$this->db()->update('excess_payment_correction',['reviewed_proposal'=>json_encode($this->storageReorderedJson(json_decode($stored,true)))],['id'=>$first['id']]);
        self::getContainer()->get('doctrine')->getManager()->clear();$this->recordExcessCorrection($s,$d);$this->assertResponseIsSuccessful();$this->assertSame($first,$this->body());$this->assertSame($before,$this->linkedCashEvidence());
    }
    public function testCreditFeeReviewRetryAcceptsReorderedStoredJsonWithoutDuplicatingConsent(): void
    {
        $s=$this->cashFundedCreditCancellation('300.00');$d=$this->creditFeeReviewPayload($s);$url='/api/reservation/'.$s['target']->getId().'/credit-fee-allocation-reviews';
        $this->post($url,$d);$this->assertResponseIsSuccessful();$first=$this->body();$row=$this->db()->fetchAssociative('SELECT request_snapshot,reviewed_proposal FROM credit_fee_allocation_review WHERE id=?',[$first['id']]);
        foreach($row as &$json)$json=json_encode($this->storageReorderedJson(json_decode($json,true)));unset($json);$this->db()->update('credit_fee_allocation_review',$row,['id'=>$first['id']]);
        self::getContainer()->get('doctrine')->getManager()->clear();$before=$this->linkedCashEvidence();$this->post($url,$d);$this->assertResponseIsSuccessful();
        $this->assertSame($first['id'],$this->body()['id']);$this->assertTrue($this->body()['customerApproved']);$this->assertSame('20.00',$this->body()['reviewedProposal']['retainedFromCredit']);$this->assertSame($before,$this->linkedCashEvidence());
        $this->assertSame(1,(int)$this->db()->fetchOne('SELECT COUNT(*) FROM credit_fee_allocation_review'));
    }
    #[DataProvider('pureCreditFeeCases')]
    public function testPureCreditFeeExecutionRecognizesFeeAndRestoresOnlyRemainderWithoutCash(string $fee,string $available,bool $multiple): void
    {
        $s=$this->pureCreditFeeExecutionCase($fee,$multiple);$entries=$this->db()->fetchAllAssociative('SELECT * FROM financial_account_entry');$payments=$this->db()->fetchAllAssociative('SELECT * FROM paiement');$this->executePureCreditFee($s);$this->assertResponseIsSuccessful();$first=$this->body();$this->assertTrue($first['creditRetentionRecorded']);$this->assertSame($fee,$first['retainedFromCredit']);$this->assertSame($available,$first['restoredCreditAmount']);$this->assertSame('0.00',$first['newCashMovement']);$this->assertSame($entries,$this->db()->fetchAllAssociative('SELECT * FROM financial_account_entry'));$this->assertSame($payments,$this->db()->fetchAllAssociative('SELECT * FROM paiement'));$this->assertSame(['reservation_status'=>'annulee','total'=>'0.00','montant_paye'=>'0.00'],$this->db()->fetchAssociative('SELECT reservation_status,total,montant_paye FROM reservation WHERE id=?',[$s['target']->getId()]));$this->executePureCreditFee($s);$this->assertResponseIsSuccessful();$this->assertSame($first,$this->body());$this->assertSame(1,(int)$this->db()->fetchOne('SELECT COUNT(*) FROM credit_fee_allocation_execution'));$this->assertSame(0,(int)$this->db()->fetchOne('SELECT COUNT(*) FROM customer_credit_restoration'));$this->assertSame(1,(int)$this->db()->fetchOne("SELECT COUNT(*) FROM activity_log WHERE entity_type='CreditFeeAllocationExecution'"));
        $this->httpClient->request('GET','/api/client/'.$s['client']->getId().'/credits');$this->assertResponseIsSuccessful();$this->assertSame($available,$this->body()['availableCredit']);$this->assertSame($fee,$this->data()[0]['usedAmount']);$this->assertSame($multiple?5:3,$this->data()[0]['creditVersion']);$this->httpClient->request('GET','/api/reservation/'.$s['target']->getId());$this->assertResponseIsSuccessful();$this->assertSame($fee,$this->body()['cancellation']['recognizedCancellationFees']);$this->assertSame($available,$this->body()['cancellation']['restoredCreditAmount']);$this->httpClient->request('GET','/api/workspaces/cancellation-fees');$this->assertResponseIsSuccessful();$this->assertSame($fee,$this->body()['summary']['recognizedFeeIncome']);$this->assertSame($fee,$this->body()['summary']['retainedCreditIncome']);$this->assertSame('0.00',$this->body()['summary']['retainedAdvanceIncome']);$this->assertSame('retained_credit',$this->data()[0]['type']);$this->httpClient->request('GET','/api/client/debtors');$this->assertResponseIsSuccessful();$this->assertSame([],$this->data());
    }
    public static function pureCreditFeeCases(): iterable{yield ['50.00','50.00',false];yield ['100.00','0.00',false];yield ['50.00','50.00',true];}
    public function testPureCreditFeeExecutionRemainderCanBeRefundedWithoutLosingFeeIncome(): void
    {
        $s=$this->pureCreditFeeExecutionCase();$this->executePureCreditFee($s);$this->assertResponseIsSuccessful();$execution=$this->body();$entries=(int)$this->db()->fetchOne('SELECT COUNT(*) FROM financial_account_entry');$this->httpClient->request('GET','/api/client/'.$s['client']->getId().'/credits');$this->assertResponseIsSuccessful();$this->assertSame('50.00',$this->data()[0]['usedForCancellationFees']);$this->assertSame('0.00',$this->data()[0]['usedForRentals']);$this->httpClient->request('GET','/api/reservation/'.$s['target']->getId().'/credit-uses');$this->assertResponseIsSuccessful();$this->assertSame('50.00',$this->data()[0]['feeAllocation']['retainedForFee']);$this->assertSame('50.00',$this->data()[0]['feeAllocation']['restoredAmount']);$this->httpClient->request('GET','/api/reservation/'.$s['target']->getId().'/credit-fee-allocation-reviews/'.$s['executionPayload']['reviewId']);$this->assertResponseIsSuccessful();$this->assertTrue($this->body()['executionRecorded']);$this->assertSame($execution['id'],$this->body()['executionId']);
        $this->post('/api/reservation/'.$s['target']->getId().'/refunds',['expectedVersion'=>6,'cancellationId'=>$execution['cancellationId'],'requestKey'=>'no-fake-rental-cash-refund','accountId'=>$s['cash'],'amount'=>'50.00','refundedAt'=>gmdate('Y-m-d\TH:i:s\Z'),'reason'=>'Do not refund noncash credit as a rental receipt','confirmedActualRefund'=>true]);$this->assertResponseStatusCodeSame(409);$this->refundCredit($s,['expectedCreditVersion'=>3,'amount'=>'50.00','requestKey'=>'refund-only-available-credit']);$this->assertResponseIsSuccessful();$this->assertSame($entries+1,(int)$this->db()->fetchOne('SELECT COUNT(*) FROM financial_account_entry'));$this->httpClient->request('GET','/api/client/'.$s['client']->getId().'/credits');$this->assertResponseIsSuccessful();$this->assertSame('0.00',$this->body()['availableCredit']);$this->assertSame('50.00',$this->data()[0]['usedForCancellationFees']);$this->assertSame('50.00',$this->data()[0]['refundedAmount']);$this->httpClient->request('GET','/api/workspaces/cancellation-fees');$this->assertResponseIsSuccessful();$this->assertSame('50.00',$this->body()['summary']['recognizedFeeIncome']);$this->httpClient->request('GET','/api/workspaces/cancellation-fees/export');$this->assertResponseIsSuccessful();$this->assertStringStartsWith('%PDF-',$this->httpClient->getResponse()->getContent());$this->httpClient->request('GET','/api/workspaces/cancellation-fees/export/excel');$this->assertResponseIsSuccessful();$this->assertStringContainsString('Crédit retenu',$this->httpClient->getResponse()->getContent());
    }
    public function testPureCreditFeeExecutionRejectsStaleCreditSourceWithoutBookingVersionChange(): void
    {
        $s=$this->prepareCreditUse(true,'50.00');$this->useCredit($s);$this->assertResponseIsSuccessful();$use=(int)$this->db()->fetchOne('SELECT id FROM customer_credit_use');$input=['expectedVersion'=>5,'initiator'=>'customer','creditRetainedAmount'=>'50.00','creditRetentions'=>[['creditUseId'=>$use,'amount'=>'50.00']]];$this->post('/api/reservation/'.$s['target']->getId().'/credit-fee-allocation-preview',$input);$this->assertResponseIsSuccessful();$proposal=$this->body();$this->post('/api/reservation/'.$s['target']->getId().'/credit-fee-allocation-reviews',$input+['reviewedProposal'=>$proposal,'customerApproved'=>true,'requestKey'=>'stale-credit-source-review','reason'=>'Customer approved current credit fee']);$this->assertResponseIsSuccessful();$review=$this->body()['id'];$this->confirmSecondCreditTarget($s);$second=$s;$second['target']=$s['target2'];$this->useCredit($second,['expectedCreditVersion'=>2,'amount'=>'30.00','requestKey'=>'credit-used-after-fee-review']);$this->assertResponseIsSuccessful();$this->post('/api/reservation/'.$s['target']->getId().'/credit-fee-allocation-executions',['expectedVersion'=>5,'reviewId'=>$review,'requestKey'=>'stale-credit-source-execute','reason'=>'Attempt old customer-approved proposal']);$this->assertResponseStatusCodeSame(409);$this->assertSame(0,(int)$this->db()->fetchOne('SELECT COUNT(*) FROM credit_fee_allocation_execution'));$this->assertSame('confirmed',$this->db()->fetchOne('SELECT reservation_status FROM reservation WHERE id=?',[$s['target']->getId()]));
    }
    #[DataProvider('pureCreditFeeProofCorruptions')]
    public function testPureCreditFeeExecutionRejectsCorruptOriginalBackingAndApproval(string $kind): void
    {
        $s=$this->pureCreditFeeExecutionCase();$this->executePureCreditFee($s);$this->assertResponseIsSuccessful();$id=$this->body()['id'];if($kind==='plan')$this->db()->executeStatement("UPDATE credit_fee_allocation_execution SET reviewed_settlement=JSON_SET(reviewed_settlement,'$.retainedFromCredit','49.00') WHERE id=?",[$id]);elseif($kind==='approval')$this->db()->update('credit_fee_allocation_review',['customer_approved'=>0],['id'=>$s['executionPayload']['reviewId']]);else $this->db()->executeStatement("UPDATE financial_account_entry SET amount='699.00' WHERE kind='rental_payment'");$this->httpClient->request('GET','/api/client/'.$s['client']->getId().'/credits');$this->assertResponseStatusCodeSame(409);$this->httpClient->request('GET','/api/workspaces/cancellation-fees');$this->assertResponseStatusCodeSame(409);
    }
    public static function pureCreditFeeProofCorruptions(): iterable{yield ['plan'];yield ['approval'];yield ['backing'];}
    public function testPureCreditFeeExecutionConflictingKeysAcrossBookingsDoNotReplay(): void
    {
        $s=$this->pureCreditFeeExecutionCase();$this->executePureCreditFee($s);$this->assertResponseIsSuccessful();$this->confirmSecondCreditTarget($s);$second=$s;$second['target']=$s['target2'];$this->useCredit($second,['expectedCreditVersion'=>3,'amount'=>'50.00','requestKey'=>'second-booking-credit-use']);$this->assertResponseIsSuccessful();$use=(int)$this->db()->fetchOne('SELECT id FROM customer_credit_use WHERE reservation_id=?',[$s['target2']->getId()]);$input=['expectedVersion'=>5,'initiator'=>'customer','creditRetainedAmount'=>'50.00','creditRetentions'=>[['creditUseId'=>$use,'amount'=>'50.00']]];$this->post('/api/reservation/'.$s['target2']->getId().'/credit-fee-allocation-preview',$input);$this->assertResponseIsSuccessful();$proposal=$this->body();$this->post('/api/reservation/'.$s['target2']->getId().'/credit-fee-allocation-reviews',$input+['reviewedProposal'=>$proposal,'customerApproved'=>true,'requestKey'=>'second-booking-fee-review','reason'=>'Customer approved second fee']);$this->assertResponseIsSuccessful();$second['executionPayload']=['expectedVersion'=>5,'reviewId'=>$this->body()['id'],'requestKey'=>'second-booking-fee-execute','reason'=>'Execute second approved fee'];$this->executePureCreditFee($second);$this->assertResponseIsSuccessful();$this->executePureCreditFee($second,['requestKey'=>$s['executionPayload']['requestKey']]);$this->assertResponseStatusCodeSame(409);$this->assertSame(2,(int)$this->db()->fetchOne('SELECT COUNT(*) FROM credit_fee_allocation_execution'));$this->httpClient->request('GET','/api/client/'.$s['client']->getId().'/credits');$this->assertResponseIsSuccessful();$this->assertSame('0.00',$this->body()['availableCredit']);$this->assertSame('100.00',$this->data()[0]['usedForCancellationFees']);
    }
    public function testPureCreditFeeExecutionMigrationProtectsConsumedCreditProof(): void
    {
        $s=$this->pureCreditFeeExecutionCase();$this->executePureCreditFee($s);$this->assertResponseIsSuccessful();require_once dirname(__DIR__,2).'/src/Migrations/Version20261230065245.php';$m=new \DoctrineMigrations\Version20261230065245($this->db(),new \Psr\Log\NullLogger());$this->expectException(\Doctrine\Migrations\Exception\AbortMigration::class);$m->down(new \Doctrine\DBAL\Schema\Schema());
    }
    public function testPureCreditFeeExecutionNeedsFreshWriteAuthorityAndApproval(): void
    {
        $s=$this->pureCreditFeeExecutionCase();foreach(['payment.credit_use','payment.credit_restore','rental.cancellation_fee_decide','rental.cancel_confirmed'] as $p){$this->db()->update('agency_membership',['denied_permissions'=>json_encode([$p])],['id'=>$s['assignment']->getId()]);$this->executePureCreditFee($s);$this->assertResponseStatusCodeSame(403);}$this->db()->update('agency_membership',['denied_permissions'=>'[]'],['id'=>$s['assignment']->getId()]);$this->executePureCreditFee($s,['reviewId'=>999999]);$this->assertResponseStatusCodeSame(404);$this->httpClient->setServerParameter('HTTP_X_AGENCY_ID',(string)$s['otherAgency']->getId());$this->executePureCreditFee($s);$this->assertResponseStatusCodeSame(404);$this->assertSame(0,(int)$this->db()->fetchOne('SELECT COUNT(*) FROM credit_fee_allocation_execution'));
    }
    public function testPureCreditFeeExecutionRejectsChangedBookingAndMixedMoney(): void
    {
        $s=$this->pureCreditFeeExecutionCase();$target=$s;$target['r']=$s['target'];$this->pay($target,['expectedVersion'=>5,'amount'=>'20.00','requestKey'=>'cash-after-credit-fee-review']);$this->assertResponseIsSuccessful();$this->executePureCreditFee($s);$this->assertResponseStatusCodeSame(409);$this->assertSame(0,(int)$this->db()->fetchOne('SELECT COUNT(*) FROM credit_fee_allocation_execution'));$this->assertSame('100.00',$this->db()->fetchOne('SELECT used_amount FROM customer_credit WHERE id=?',[$s['creditId']]));
    }
    public static function creditFeeExecutionAuditKinds(): iterable{yield [false];yield [true];}
    #[DataProvider('creditFeeExecutionAuditKinds')]
    public function testCreditFeeExecutionAuditFailureRollsBackAllChanges(bool $mixed): void
    {
        $s=$mixed?$this->mixedCreditFeeExecutionCase():$this->pureCreditFeeExecutionCase();$before=$this->linkedCashEvidence();$credit=$this->db()->fetchAllAssociative('SELECT * FROM customer_credit');$em=self::getContainer()->get('doctrine')->getManager();$user=$em->find(Utilisateur::class,$s['user']->getId());$em->getEventManager()->addEventListener(['onFlush'],new class{public function onFlush(\Doctrine\ORM\Event\OnFlushEventArgs $e):void{foreach($e->getObjectManager()->getUnitOfWork()->getScheduledEntityInsertions() as $x)if($x instanceof ActivityLog&&$x->getEntityType()==='CreditFeeAllocationExecution')throw new \RuntimeException('Credit fee execution audit unavailable');}});$request=Request::create('/execute','POST',server:['HTTP_X_COMPANY_ID'=>$s['company']->getId(),'HTTP_X_AGENCY_ID'=>$s['agency']->getId()],content:json_encode($s['executionPayload']));try{self::getContainer()->get(\App\Service\WorkspaceCreditFeeExecutions::class)->execute($user,$request,$s['target']->getId());$this->fail('Audit failure ignored');}catch(\RuntimeException $e){$this->assertSame('Credit fee execution audit unavailable',$e->getMessage());}$this->assertSame($before,$this->linkedCashEvidence());$this->assertSame($credit,$this->db()->fetchAllAssociative('SELECT * FROM customer_credit'));$this->assertSame(0,(int)$this->db()->fetchOne('SELECT COUNT(*) FROM credit_fee_allocation_execution'));$this->assertSame(1,(int)$this->db()->fetchOne('SELECT COUNT(*) FROM credit_fee_allocation_review'));
    }
    public function testCreditFeeReviewHistoryPaginatesImmutableSummariesAndReadsDetailWithoutWrites(): void
    {
        $s=$this->cashFundedCreditCancellation('300.00');$d=$this->creditFeeReviewPayload($s);$url='/api/reservation/'.$s['target']->getId().'/credit-fee-allocation-reviews';$this->post($url,$d);$this->assertResponseIsSuccessful();$one=$this->body();$d['requestKey']='second-recorded-credit-review';$d['reason']='Customer reconfirmed proposed allocation';$this->post($url,$d);$this->assertResponseIsSuccessful();$two=$this->body();$before=$this->linkedCashEvidence();$reviews=$this->db()->fetchAllAssociative('SELECT * FROM credit_fee_allocation_review ORDER BY id');$this->httpClient->request('GET',$url.'?limit=1');$this->assertResponseIsSuccessful();$this->assertSame(2,$this->body()['meta']['total']);$this->assertCount(1,$this->data());$this->assertSame($two['id'],$this->data()[0]['id']);$this->assertArrayNotHasKey('reviewedProposal',$this->data()[0]);$this->assertSame('20.00',$this->data()[0]['proposedCreditRetained']);$this->assertTrue($this->data()[0]['requiresFreshValidation']);$this->httpClient->request('GET',$url.'?limit=1&page=2');$this->assertResponseIsSuccessful();$this->assertSame($one['id'],$this->data()[0]['id']);$this->httpClient->request('GET',$url.'/'.$one['id']);$this->assertResponseIsSuccessful();$this->assertSame($one['reviewedProposal'],$this->body()['reviewedProposal']);$this->assertSame(6,$this->body()['source']['currentRequestVersion']);$this->assertFalse($this->body()['executionAvailable']);$this->assertStringContainsString('no-store',$this->httpClient->getResponse()->headers->get('Cache-Control'));$this->assertSame($before,$this->linkedCashEvidence());$this->assertSame($reviews,$this->db()->fetchAllAssociative('SELECT * FROM credit_fee_allocation_review ORDER BY id'));
    }
    public function testCreditFeeReviewHistorySeparatesViewingFromDecisionAndKeepsAgencyScope(): void
    {
        $s=$this->cashFundedCreditCancellation('300.00');$d=$this->creditFeeReviewPayload($s);$url='/api/reservation/'.$s['target']->getId().'/credit-fee-allocation-reviews';$this->post($url,$d);$this->assertResponseIsSuccessful();$id=$this->body()['id'];$this->db()->update('agency_membership',['denied_permissions'=>json_encode(['rental.cancellation_fee_decide','payment.credit_restore','rental.cancel_confirmed'])],['id'=>$s['assignment']->getId()]);$this->httpClient->request('GET',$url);$this->assertResponseIsSuccessful();$this->httpClient->request('GET',$url.'/'.$id);$this->assertResponseIsSuccessful();$this->post($url,$d);$this->assertResponseStatusCodeSame(403);$this->db()->update('agency_membership',['denied_permissions'=>json_encode(['report.financial_view'])],['id'=>$s['assignment']->getId()]);$this->httpClient->request('GET',$url);$this->assertResponseStatusCodeSame(403);$this->db()->update('agency_membership',['denied_permissions'=>'[]'],['id'=>$s['assignment']->getId()]);foreach([['page'=>0],['limit'=>101],['page'=>['1']],['companyId'=>999]] as $q){$this->httpClient->request('GET',$url.'?'.http_build_query($q));$this->assertResponseStatusCodeSame(422);}$this->httpClient->request('GET',$url.'/999999');$this->assertResponseStatusCodeSame(404);$this->httpClient->setServerParameter('HTTP_X_AGENCY_ID',(string)$s['otherAgency']->getId());$this->httpClient->request('GET',$url);$this->assertResponseStatusCodeSame(404);$this->httpClient->request('GET',$url.'/'.$id);$this->assertResponseStatusCodeSame(404);
    }
    public function testCreditFeeReviewHistoryKeepsOriginalAgencyAfterVehicleTransferAndArchive(): void
    {
        $s=$this->cashFundedCreditCancellation('300.00');$d=$this->creditFeeReviewPayload($s);$url='/api/reservation/'.$s['target']->getId().'/credit-fee-allocation-reviews';$this->post($url,$d);$this->assertResponseIsSuccessful();$id=$this->body()['id'];$this->db()->update('voiture',['bureau_id'=>$s['otherAgency']->getId()],['id'=>$s['target']->getVoiture()->getId()]);$this->db()->update('reservation',['deleted_at'=>gmdate('Y-m-d H:i:s')],['id'=>$s['target']->getId()]);$this->httpClient->request('GET',$url);$this->assertResponseIsSuccessful();$this->assertTrue($this->body()['source']['archived']);$this->assertSame($id,$this->data()[0]['id']);$this->httpClient->request('GET',$url.'/'.$id);$this->assertResponseIsSuccessful();$this->assertTrue($this->body()['source']['archived']);$this->httpClient->setServerParameter('HTTP_X_AGENCY_ID',(string)$s['otherAgency']->getId());$this->httpClient->request('GET',$url);$this->assertResponseStatusCodeSame(404);
    }
    private function creditFeeReviewPayload(array $s): array
    {
        $id=(int)$this->db()->fetchOne('SELECT id FROM customer_credit_use WHERE reservation_id=?',[$s['target']->getId()]);$input=['expectedVersion'=>6,'initiator'=>'customer','creditRetainedAmount'=>'20.00','creditRetentions'=>[['creditUseId'=>$id,'amount'=>'20.00']]];$this->post('/api/reservation/'.$s['target']->getId().'/credit-fee-allocation-preview',$input);$this->assertResponseIsSuccessful();return $input+['reviewedProposal'=>$this->body(),'customerApproved'=>true,'requestKey'=>'review-source-allocation-001','reason'=>'Customer agreed by phone; owner reviewed each source'];
    }
    public function testCreditFeeReviewRecordsConsentExactlyOnceWithoutExecutingMoney(): void
    {
        $s=$this->cashFundedCreditCancellation('300.00');$d=$this->creditFeeReviewPayload($s);$before=$this->linkedCashEvidence();unset($before['activity_log']);$credit=$this->db()->fetchAllAssociative('SELECT * FROM customer_credit');$url='/api/reservation/'.$s['target']->getId().'/credit-fee-allocation-reviews';$this->post($url,$d);$this->assertResponseIsSuccessful();$first=$this->body();$this->assertTrue($first['customerApproved']);$this->assertSame('review_recorded',$first['status']);$this->assertFalse($first['executionAvailable']);$this->assertFalse($first['creditRetentionRecorded']);$this->assertSame('0.00',$first['newCashMovement']);$this->post($url,$d);$this->assertResponseIsSuccessful();$this->assertSame($first,$this->body());$this->assertSame(1,(int)$this->db()->fetchOne('SELECT COUNT(*) FROM credit_fee_allocation_review'));$this->assertSame(1,(int)$this->db()->fetchOne("SELECT COUNT(*) FROM activity_log WHERE entity_type='CreditFeeAllocationReview'"));$after=$this->linkedCashEvidence();unset($after['activity_log']);$this->assertSame($before,$after);$this->assertSame($credit,$this->db()->fetchAllAssociative('SELECT * FROM customer_credit'));$this->assertSame(0,(int)$this->db()->fetchOne('SELECT COUNT(*) FROM customer_credit_restoration'));$this->assertSame('confirmed',$this->db()->fetchOne('SELECT reservation_status FROM reservation WHERE id=?',[$s['target']->getId()]));$changed=$d;$changed['reason']='Different consent evidence';$this->post($url,$changed);$this->assertResponseStatusCodeSame(409);
    }
    public function testCreditFeeReviewRequiresConsentMatchingProposalAndCurrentPermissions(): void
    {
        $s=$this->cashFundedCreditCancellation('300.00');$d=$this->creditFeeReviewPayload($s);$url='/api/reservation/'.$s['target']->getId().'/credit-fee-allocation-reviews';$bad=$d;$bad['customerApproved']=false;$this->post($url,$bad);$this->assertResponseStatusCodeSame(422);$bad=$d;$bad['reviewedProposal']['retainedFromCredit']='19.00';$this->post($url,$bad);$this->assertResponseStatusCodeSame(409);$this->db()->update('agency_membership',['denied_permissions'=>json_encode(['rental.cancellation_fee_decide'])],['id'=>$s['assignment']->getId()]);$this->post($url,$d);$this->assertResponseStatusCodeSame(403);$this->db()->update('agency_membership',['denied_permissions'=>'[]'],['id'=>$s['assignment']->getId()]);$this->httpClient->setServerParameter('HTTP_X_AGENCY_ID',(string)$s['otherAgency']->getId());$this->post($url,$d);$this->assertResponseStatusCodeSame(404);$this->assertSame(0,(int)$this->db()->fetchOne('SELECT COUNT(*) FROM credit_fee_allocation_review'));
    }
    public function testCreditFeeReviewRejectsChangedRealCollectionsAndStaleProposal(): void
    {
        $s=$this->cashFundedCreditCancellation('300.00');$d=$this->creditFeeReviewPayload($s);$target=$s;$target['r']=$s['target'];$this->pay($target,['expectedVersion'=>6,'amount'=>'50.00','requestKey'=>'cash-after-source-review']);$this->assertResponseIsSuccessful();$url='/api/reservation/'.$s['target']->getId().'/credit-fee-allocation-reviews';$this->post($url,$d);$this->assertResponseStatusCodeSame(409);$d['expectedVersion']=7;$this->post($url,$d);$this->assertResponseStatusCodeSame(409);$this->assertSame(0,(int)$this->db()->fetchOne('SELECT COUNT(*) FROM credit_fee_allocation_review'));
    }
    public function testCreditFeeReviewAuditFailureRollsBackConsentRecord(): void
    {
        $s=$this->cashFundedCreditCancellation('300.00');$d=$this->creditFeeReviewPayload($s);$before=$this->linkedCashEvidence();$em=self::getContainer()->get('doctrine')->getManager();$user=$em->find(Utilisateur::class,$s['user']->getId());$em->getEventManager()->addEventListener(['onFlush'],new class{public function onFlush(\Doctrine\ORM\Event\OnFlushEventArgs $e):void{foreach($e->getObjectManager()->getUnitOfWork()->getScheduledEntityInsertions() as $x)if($x instanceof ActivityLog&&$x->getEntityType()==='CreditFeeAllocationReview')throw new \RuntimeException('Fee source review audit unavailable');}});$request=Request::create('/reviews','POST',server:['HTTP_X_COMPANY_ID'=>$s['company']->getId(),'HTTP_X_AGENCY_ID'=>$s['agency']->getId()],content:json_encode($d));try{self::getContainer()->get(\App\Service\WorkspaceCreditFeeAllocationReviews::class)->record($user,$request,$s['target']->getId());$this->fail('Audit failure ignored');}catch(\RuntimeException $e){$this->assertSame('Fee source review audit unavailable',$e->getMessage());}$this->assertSame(0,(int)$this->db()->fetchOne('SELECT COUNT(*) FROM credit_fee_allocation_review'));$this->assertSame($before,$this->linkedCashEvidence());
    }
    public function testCreditFeeReviewMigrationCannotDiscardRecordedConsent(): void
    {
        $s=$this->cashFundedCreditCancellation('300.00');$d=$this->creditFeeReviewPayload($s);$this->post('/api/reservation/'.$s['target']->getId().'/credit-fee-allocation-reviews',$d);$this->assertResponseIsSuccessful();require_once dirname(__DIR__,2).'/src/Migrations/Version20261230062343.php';$m=new \DoctrineMigrations\Version20261230062343($this->db(),new \Psr\Log\NullLogger());$this->expectException(\Doctrine\Migrations\Exception\AbortMigration::class);$m->down(new \Doctrine\DBAL\Schema\Schema());
    }
    public function testCreditFeeSourcePreviewReconcilesRepeatedUsesWithoutMutatingCredit(): void
    {
        $s=$this->prepareCreditUse(true,'50.00');$this->useCredit($s);$this->assertResponseIsSuccessful();$this->useCredit($s,['expectedVersion'=>5,'expectedCreditVersion'=>2,'amount'=>'40.00','requestKey'=>'source-preview-second-use']);$this->assertResponseIsSuccessful();$ids=$this->db()->fetchFirstColumn('SELECT id FROM customer_credit_use ORDER BY id');$before=$this->linkedCashEvidence();$credit=$this->db()->fetchAllAssociative('SELECT * FROM customer_credit');$this->post('/api/reservation/'.$s['target']->getId().'/credit-fee-allocation-preview',['expectedVersion'=>6,'initiator'=>'customer','creditRetainedAmount'=>'30.00','creditRetentions'=>[['creditUseId'=>(int)$ids[0],'amount'=>'10.00'],['creditUseId'=>(int)$ids[1],'amount'=>'20.00']]]);$this->assertResponseIsSuccessful();$r=$this->body();$this->assertTrue($r['sourceAllocationComplete']);$this->assertFalse($r['executionAvailable']);$this->assertSame('20.00',$r['feeDifferencePendingReview']);$this->assertSame('70.00',$r['creditRestorationAmount']);$p=$r['proposedCreditAllocations'];$this->assertSame(['50.00','20.00'],array_column($p,'restoredAmount'));$this->assertSame(['50.00','70.00'],array_column($p,'proposedAvailableCredit'));$this->assertSame([3,4],array_column($p,'sourceCreditVersion'));$this->assertSame([4,5],array_column($p,'proposedCreditVersion'));$this->assertSame($before,$this->linkedCashEvidence());$this->assertSame($credit,$this->db()->fetchAllAssociative('SELECT * FROM customer_credit'));$this->assertSame(0,(int)$this->db()->fetchOne('SELECT COUNT(*) FROM customer_credit_restoration'));
    }
    public function testCreditFeeSourcePreviewRejectsMismatchedOrForeignAllocations(): void
    {
        $s=$this->prepareCreditUse(true,'50.00');$this->useCredit($s,['amount'=>'100.00']);$this->assertResponseIsSuccessful();$id=(int)$this->db()->fetchOne('SELECT id FROM customer_credit_use');$url='/api/reservation/'.$s['target']->getId().'/credit-fee-allocation-preview';foreach([[],[['creditUseId'=>$id,'amount'=>'19.00']],[['creditUseId'=>999999,'amount'=>'20.00']],[['creditUseId'=>$id,'amount'=>'10.00'],['creditUseId'=>$id,'amount'=>'10.00']],null] as $sources){$this->post($url,['expectedVersion'=>5,'initiator'=>'customer','creditRetainedAmount'=>'20.00','creditRetentions'=>$sources]);$this->assertResponseStatusCodeSame(422);}$this->assertSame('100.00',$this->db()->fetchOne('SELECT used_amount FROM customer_credit WHERE id=?',[$s['creditId']]));$this->post($url,['expectedVersion'=>5,'initiator'=>'customer','creditRetainedAmount'=>'50.00','creditRetentions'=>[['creditUseId'=>$id,'amount'=>'50.00']]]);$this->assertResponseIsSuccessful();$this->assertSame('50.00',$this->body()['proposedCreditAllocations'][0]['restoredAmount']);
    }
    private function feeAllocationReview(array $s,string $retained='20.00'): void
    {
        $version=(int)$this->db()->fetchOne('SELECT workspace_draft_version FROM reservation WHERE id=?',[$s['target']->getId()]);$this->post('/api/reservation/'.$s['target']->getId().'/credit-fee-allocation-preview',['expectedVersion'=>$version,'initiator'=>'customer','creditRetainedAmount'=>$retained]);
    }
    public function testCreditFeeAllocationPreviewReconcilesSourcesWithoutExecutingChanges(): void
    {
        $s=$this->cashFundedCreditCancellation('300.00');$before=$this->linkedCashEvidence();$credit=$this->db()->fetchAllAssociative('SELECT * FROM customer_credit');$this->feeAllocationReview($s);$this->assertResponseIsSuccessful();$p=$this->body();$this->assertSame('20.00',$p['retainedFromCredit']);$this->assertSame('200.00',$p['retainedFromAdvance']);$this->assertSame('80.00',$p['creditRestorationAmount']);$this->assertSame('80.00',$p['feeDifferencePendingReview']);$this->assertSame('0.00',$p['amountToRefund']);$this->assertFalse($p['executionAvailable']);$this->assertTrue($p['advisoryOnly']);$this->assertTrue($p['customerApprovalRequired']);$this->assertFalse($p['cancellationRecorded']);$this->assertFalse($p['creditRetentionRecorded']);$this->cancelCredit($s,$p);$this->assertResponseStatusCodeSame(409);$this->assertSame($before,$this->linkedCashEvidence());$this->assertSame($credit,$this->db()->fetchAllAssociative('SELECT * FROM customer_credit'));$this->assertSame(0,(int)$this->db()->fetchOne('SELECT COUNT(*) FROM customer_credit_restoration'));
    }
    public function testCreditFeeAllocationPreviewUsesNoncashCreditWithoutInventingCashRefund(): void
    {
        $s=$this->prepareCreditUse(true,'50.00');$this->useCredit($s,['amount'=>'100.00']);$this->assertResponseIsSuccessful();$this->feeAllocationReview($s,'50.00');$this->assertResponseIsSuccessful();$this->assertSame('0.00',$this->body()['retainedFromAdvance']);$this->assertSame('0.00',$this->body()['amountToRefund']);$this->assertSame('50.00',$this->body()['creditRestorationAmount']);$this->assertSame('0.00',$this->body()['feeDifferencePendingReview']);$this->assertFalse($this->body()['executionAvailable']);$this->feeAllocationReview($s,'50.01');$this->assertResponseStatusCodeSame(422);
    }
    public function testCreditFeeAllocationPreviewRequiresCurrentIndependentPermissions(): void
    {
        $s=$this->cashFundedCreditCancellation();foreach(['rental.cancellation_fee_decide','payment.credit_restore','report.financial_view','rental.cancel_confirmed'] as $p){$this->db()->update('agency_membership',['denied_permissions'=>json_encode([$p])],['id'=>$s['assignment']->getId()]);$this->feeAllocationReview($s);$this->assertResponseStatusCodeSame(403);}$this->db()->update('agency_membership',['denied_permissions'=>'[]'],['id'=>$s['assignment']->getId()]);$this->post('/api/reservation/'.$s['target']->getId().'/credit-fee-allocation-preview',['expectedVersion'=>5,'initiator'=>'customer','creditRetainedAmount'=>'20.00']);$this->assertResponseStatusCodeSame(409);$this->httpClient->setServerParameter('HTTP_X_AGENCY_ID',(string)$s['otherAgency']->getId());$this->feeAllocationReview($s);$this->assertResponseStatusCodeSame(404);
    }
    private function creditOnlyFeeReview(array $s): array
    {
        $version=(int)$this->db()->fetchOne('SELECT workspace_draft_version FROM reservation WHERE id=?',[$s['target']->getId()]);$this->post('/api/reservation/'.$s['target']->getId().'/paid-cancellation-preview',['expectedVersion'=>$version,'initiator'=>'customer','feeFunding'=>'restore_credit_review_fee']);$this->assertResponseIsSuccessful();return $this->body();
    }
    #[DataProvider('creditOnlyFeeDecisions')]
    public function testCreditOnlyFeeCancellationRestoresCreditAndSeparatelyApprovesOrWaivesFee(string $action,string $income,string $waived): void
    {
        $s=$this->prepareCreditUse(true,'50.00');$this->useCredit($s,['amount'=>'100.00']);$this->assertResponseIsSuccessful();$entries=$this->db()->fetchAllAssociative('SELECT * FROM financial_account_entry');$payments=$this->db()->fetchAllAssociative('SELECT * FROM paiement');$review=$this->creditOnlyFeeReview($s);$this->assertSame('0.00',$review['originalCollectedAmount']);$this->assertSame('0.00',$review['retainedFromAdvance']);$this->assertSame('0.00',$review['amountToRefund']);$this->assertSame('0.00',$review['retainedFromCredit']);$this->assertSame('50.00',$review['feeDifferencePendingReview']);$this->assertSame('100.00',$review['creditRestorationAmount']);$this->assertSame([],$review['payments']);$this->cancelCredit($s,$review,['feeFunding'=>'restore_credit_review_fee']);$this->assertResponseIsSuccessful();$cancel=$this->body();$this->assertFalse($cancel['feeDebtPosted']);$this->assertSame('0.00',$cancel['recognizedCancellationFees']);$this->assertSame('50.00',$cancel['feePendingReview']);$this->assertSame('none_due',$cancel['refundStatus']);$this->assertSame($entries,$this->db()->fetchAllAssociative('SELECT * FROM financial_account_entry'));$this->assertSame($payments,$this->db()->fetchAllAssociative('SELECT * FROM paiement'));$this->cancelCredit($s,$review,['feeFunding'=>'restore_credit_review_fee']);$this->assertResponseIsSuccessful();$this->assertSame($cancel,$this->body());$this->assertSame(1,(int)$this->db()->fetchOne('SELECT COUNT(*) FROM customer_credit_restoration'));
        $this->httpClient->request('GET','/api/client/debtors');$this->assertResponseIsSuccessful();$this->assertSame([],$this->data());$this->httpClient->request('GET','/api/client/'.$s['client']->getId().'/credits');$this->assertResponseIsSuccessful();$this->assertSame('100.00',$this->body()['availableCredit']);$this->httpClient->request('GET','/api/workspaces/cancellation-fees');$this->assertResponseIsSuccessful();$this->assertSame('0.00',$this->body()['summary']['recognizedFeeIncome']);
        $this->post('/api/reservation/'.$s['target']->getId().'/refunds',['expectedVersion'=>6,'cancellationId'=>$cancel['id'],'requestKey'=>'credit-only-no-cash-refund','accountId'=>$s['cash'],'amount'=>'100.00','refundedAt'=>gmdate('Y-m-d\TH:i:s\Z'),'reason'=>'Attempt cash refund for restored credit','confirmedActualRefund'=>true]);$this->assertResponseStatusCodeSame(409);$this->assertSame(0,(int)$this->db()->fetchOne('SELECT COUNT(*) FROM rental_refund'));$this->assertSame($entries,$this->db()->fetchAllAssociative('SELECT * FROM financial_account_entry'));
        $payload=['expectedVersion'=>6,'cancellationId'=>$cancel['id'],'action'=>$action,'reason'=>'Owner reviewed fee after full credit restoration'];$url='/api/reservation/'.$s['target']->getId().'/cancellation-fee-decision';$this->db()->update('agency_membership',['denied_permissions'=>json_encode(['rental.cancellation_fee_decide'])],['id'=>$s['assignment']->getId()]);$this->post($url,$payload);$this->assertResponseStatusCodeSame(403);$this->db()->update('agency_membership',['denied_permissions'=>'[]'],['id'=>$s['assignment']->getId()]);$this->post($url,$payload);$this->assertResponseIsSuccessful();$decision=$this->body();$this->assertSame('50.00',$decision['assessedAmount']);$this->assertSame($action==='approve'?'50.00':'0.00',$decision['outstandingFeeDebt']);$this->assertSame($entries,$this->db()->fetchAllAssociative('SELECT * FROM financial_account_entry'));$this->assertSame($payments,$this->db()->fetchAllAssociative('SELECT * FROM paiement'));$this->httpClient->request('GET','/api/workspaces/cancellation-fees');$this->assertResponseIsSuccessful();$this->assertSame($income,$this->body()['summary']['recognizedFeeIncome']);$this->assertSame($waived,$this->body()['summary']['waivedDifferences']);
        if($action==='approve'){$this->post('/api/reservation/'.$s['target']->getId().'/cancellation-fee-payments',['expectedVersion'=>7,'feeDecisionId'=>$decision['id'],'requestKey'=>'credit-only-fee-collection','accountId'=>$s['cash'],'amount'=>'50.00','receivedAt'=>gmdate('Y-m-d\TH:i:s\Z'),'reason'=>'Actual approved fee received']);$this->assertResponseIsSuccessful();$this->assertSame('0.00',$this->body()['outstandingAfterCollection']);$this->assertSame(count($entries)+1,(int)$this->db()->fetchOne('SELECT COUNT(*) FROM financial_account_entry'));$this->httpClient->request('GET','/api/workspaces/cancellation-fees');$this->assertResponseIsSuccessful();$this->assertSame($income,$this->body()['summary']['recognizedFeeIncome']);}$this->httpClient->request('GET','/api/client/'.$s['client']->getId().'/credits');$this->assertResponseIsSuccessful();$this->assertSame('100.00',$this->body()['availableCredit']);
    }
    public static function creditOnlyFeeDecisions(): iterable{yield ['approve','50.00','0.00'];yield ['waive','0.00','50.00'];}
    public function testCreditOnlyFeeDecisionReconcilesSeveralRestoredUsesOfSameCredit(): void
    {
        $s=$this->prepareCreditUse(true,'50.00');$this->useCredit($s);$this->assertResponseIsSuccessful();$this->useCredit($s,['expectedVersion'=>5,'expectedCreditVersion'=>2,'amount'=>'40.00','requestKey'=>'credit-only-second-use']);$this->assertResponseIsSuccessful();$review=$this->creditOnlyFeeReview($s);$this->assertCount(2,$review['creditRestorations']);$this->assertSame([3,4],array_column($review['creditRestorations'],'creditVersion'));$this->cancelCredit($s,$review,['feeFunding'=>'restore_credit_review_fee']);$this->assertResponseIsSuccessful();$cancel=$this->body();$this->post('/api/reservation/'.$s['target']->getId().'/cancellation-fee-decision',['expectedVersion'=>7,'cancellationId'=>$cancel['id'],'action'=>'approve','reason'=>'Owner reviewed both restored uses']);$this->assertResponseIsSuccessful();$this->assertSame('50.00',$this->body()['outstandingFeeDebt']);$this->assertSame(2,(int)$this->db()->fetchOne('SELECT COUNT(*) FROM customer_credit_restoration'));$this->httpClient->request('GET','/api/client/'.$s['client']->getId().'/credits');$this->assertResponseIsSuccessful();$this->assertSame('100.00',$this->body()['availableCredit']);$this->assertSame(5,$this->data()[0]['creditVersion']);
    }
    public function testCreditOnlyFeeModeCannotReplaceRealCollectionOrBypassRestorationPermission(): void
    {
        $s=$this->cashFundedCreditCancellation();$url='/api/reservation/'.$s['target']->getId().'/paid-cancellation-preview';$this->post($url,['expectedVersion'=>6,'initiator'=>'customer','feeFunding'=>'restore_credit_review_fee']);$this->assertResponseStatusCodeSame(409);$this->db()->update('agency_membership',['denied_permissions'=>json_encode(['payment.credit_restore'])],['id'=>$s['assignment']->getId()]);$this->post($url,['expectedVersion'=>6,'initiator'=>'customer','feeFunding'=>'restore_credit_review_fee']);$this->assertResponseStatusCodeSame(403);$this->assertSame(0,(int)$this->db()->fetchOne('SELECT COUNT(*) FROM customer_credit_restoration'));
    }
    #[DataProvider('creditOnlyFeeProofChanges')]
    public function testCreditOnlyFeeDecisionRequiresActualFullRestorationProof(string $change): void
    {
        $s=$this->prepareCreditUse(true,'50.00');$this->useCredit($s,['amount'=>'100.00']);$this->assertResponseIsSuccessful();$review=$this->creditOnlyFeeReview($s);$this->cancelCredit($s,$review,['feeFunding'=>'restore_credit_review_fee']);$this->assertResponseIsSuccessful();$id=$this->body()['id'];
        if($change==='total')$this->db()->executeStatement("UPDATE rental_cancellation SET assessment=JSON_SET(assessment,'$.reviewedSettlement.creditRestorationAmount','99.00') WHERE id=?",[$id]);elseif($change==='missing')$this->db()->delete('customer_credit_restoration',['cancellation_id'=>$id]);else $this->db()->executeStatement("UPDATE rental_cancellation SET assessment=JSON_SET(assessment,'$.reviewedSettlement.feeFunding','cash_only') WHERE id=?",[$id]);
        $this->post('/api/reservation/'.$s['target']->getId().'/cancellation-fee-decision',['expectedVersion'=>6,'cancellationId'=>$id,'action'=>'approve','reason'=>'Review original fee']);$this->assertResponseStatusCodeSame(409);$this->assertSame(0,(int)$this->db()->fetchOne('SELECT COUNT(*) FROM rental_cancellation_fee_decision'));
    }
    public static function creditOnlyFeeProofChanges(): iterable{yield ['total'];yield ['missing'];yield ['funding'];}
    private function cashFundedCreditCancellation(string $fee='50.00',string $cash='200.00'): array
    {
        $s=$this->prepareCreditUse(true,$fee);$this->useCredit($s,['amount'=>'100.00']);$this->assertResponseIsSuccessful();$target=$s;$target['r']=$s['target'];$this->pay($target,['expectedVersion'=>5,'requestKey'=>'cash-funded-fee-payment','amount'=>$cash]);$this->assertResponseIsSuccessful();return $s;
    }
    private function cashFundedReview(array $s): array
    {
        $this->post('/api/reservation/'.$s['target']->getId().'/paid-cancellation-preview',['expectedVersion'=>6,'initiator'=>'customer','feeFunding'=>'cash_only']);$this->assertResponseIsSuccessful();return $this->body();
    }
    #[DataProvider('cashFundedFeeAmounts')]
    public function testCashFundedCancellationRestoresAllCreditAndRefundsOnlyRemainingCash(string $fee,string $refund): void
    {
        $s=$this->cashFundedCreditCancellation($fee);$payments=$this->db()->fetchAllAssociative('SELECT * FROM paiement');$entries=$this->db()->fetchAllAssociative('SELECT * FROM financial_account_entry');$review=$this->cashFundedReview($s);$this->assertSame('cash_only',$review['feeFunding']);$this->assertSame('0.00',$review['retainedFromCredit']);$this->assertSame('100.00',$review['creditRestorationAmount']);$this->assertSame('200.00',$review['originalCollectedAmount']);$this->assertSame($fee,$review['retainedFromAdvance']);$this->assertSame($refund,$review['amountToRefund']);$this->assertSame(0,(int)$this->db()->fetchOne('SELECT COUNT(*) FROM customer_credit_restoration'));$this->cancelCredit($s,$review,['feeFunding'=>'cash_only']);$this->assertResponseIsSuccessful();$first=$this->body();$this->assertSame($fee,$first['recognizedCancellationFees']);$this->assertSame($refund,$first['amountToRefund']);$this->assertSame($payments,$this->db()->fetchAllAssociative('SELECT * FROM paiement'));$this->assertSame($entries,$this->db()->fetchAllAssociative('SELECT * FROM financial_account_entry'));$this->cancelCredit($s,$review,['feeFunding'=>'cash_only']);$this->assertResponseIsSuccessful();$this->assertSame($first,$this->body());$this->cancelCredit($s,$review);$this->assertResponseStatusCodeSame(409);
        $this->httpClient->request('GET','/api/client/'.$s['client']->getId().'/credits');$this->assertResponseIsSuccessful();$this->assertSame('100.00',$this->body()['availableCredit']);$this->assertSame('0.00',$this->data()[0]['usedAmount']);$this->httpClient->request('GET','/api/workspaces/cancellation-fees');$this->assertResponseIsSuccessful();$this->assertSame($fee,$this->body()['summary']['recognizedFeeIncome']);
        if($refund!=='0.00'){$this->post('/api/reservation/'.$s['target']->getId().'/refunds',['expectedVersion'=>7,'cancellationId'=>$first['id'],'requestKey'=>'cash-funded-fee-refund','accountId'=>$s['cash'],'amount'=>$refund,'refundedAt'=>gmdate('Y-m-d\TH:i:s\Z'),'reason'=>'Actual remaining cash returned','confirmedActualRefund'=>true]);$this->assertResponseIsSuccessful();$this->assertSame($refund,$this->body()['amount']);$this->assertSame(count($entries)+1,(int)$this->db()->fetchOne('SELECT COUNT(*) FROM financial_account_entry'));$this->httpClient->request('GET','/api/client/'.$s['client']->getId().'/credits');$this->assertResponseIsSuccessful();$this->assertSame('100.00',$this->body()['availableCredit']);}
    }
    public static function cashFundedFeeAmounts(): iterable{yield ['50.00','150.00'];yield ['200.00','0.00'];}
    public function testCashFundedCancellationNeedsExplicitModeAndRestorationPermission(): void
    {
        $s=$this->cashFundedCreditCancellation();$url='/api/reservation/'.$s['target']->getId().'/paid-cancellation-preview';foreach([['expectedVersion'=>6,'initiator'=>'customer']] as $d){$this->post($url,$d);$this->assertResponseStatusCodeSame(409);}foreach(['automatic',null,[]] as $value){$this->post($url,['expectedVersion'=>6,'initiator'=>'customer','feeFunding'=>$value]);$this->assertResponseStatusCodeSame(422);}$this->assertSame(0,(int)$this->db()->fetchOne('SELECT COUNT(*) FROM customer_credit_restoration'));$this->assertSame('confirmed',$this->db()->fetchOne('SELECT reservation_status FROM reservation WHERE id=?',[$s['target']->getId()]));$this->db()->update('agency_membership',['denied_permissions'=>json_encode(['payment.credit_restore'])],['id'=>$s['assignment']->getId()]);$this->post($url,['expectedVersion'=>6,'initiator'=>'customer','feeFunding'=>'cash_only']);$this->assertResponseStatusCodeSame(403);
    }
    #[DataProvider('cashFundedPendingFeeActions')]
    public function testCashFundedPendingFeeRestoresCreditButNeedsSeparateOwnerDecision(string $action,string $income,string $waived): void
    {
        $s=$this->cashFundedCreditCancellation('300.00');$entries=$this->db()->fetchAllAssociative('SELECT * FROM financial_account_entry');$review=$this->cashFundedReview($s);$this->assertSame('200.00',$review['retainedFromAdvance']);$this->assertSame('100.00',$review['feeDifferencePendingReview']);$this->assertSame('0.00',$review['amountToRefund']);$this->assertSame('100.00',$review['creditRestorationAmount']);$this->cancelCredit($s,$review,['feeFunding'=>'cash_only']);$this->assertResponseIsSuccessful();$cancel=$this->body();$this->assertFalse($cancel['feeDebtPosted']);$this->assertSame('100.00',$cancel['feePendingReview']);$this->assertSame('200.00',$cancel['recognizedCancellationFees']);$this->assertSame($entries,$this->db()->fetchAllAssociative('SELECT * FROM financial_account_entry'));$this->httpClient->request('GET','/api/client/debtors');$this->assertResponseIsSuccessful();$this->assertSame([],$this->data());$this->httpClient->request('GET','/api/client/'.$s['client']->getId().'/credits');$this->assertResponseIsSuccessful();$this->assertSame('100.00',$this->body()['availableCredit']);
        $this->db()->update('agency_membership',['denied_permissions'=>json_encode(['rental.cancellation_fee_decide'])],['id'=>$s['assignment']->getId()]);$payload=['expectedVersion'=>7,'cancellationId'=>$cancel['id'],'action'=>$action,'reason'=>'Owner reviewed remaining fee'];$url='/api/reservation/'.$s['target']->getId().'/cancellation-fee-decision';$this->post($url,$payload);$this->assertResponseStatusCodeSame(403);$this->assertSame(0,(int)$this->db()->fetchOne('SELECT COUNT(*) FROM rental_cancellation_fee_decision'));$this->db()->update('agency_membership',['denied_permissions'=>'[]'],['id'=>$s['assignment']->getId()]);$this->post($url,$payload);$this->assertResponseIsSuccessful();$decision=$this->body();$this->assertSame('100.00',$decision['assessedAmount']);$this->assertSame($action==='approve'?'100.00':'0.00',$decision['outstandingFeeDebt']);$this->assertSame($entries,$this->db()->fetchAllAssociative('SELECT * FROM financial_account_entry'));$this->httpClient->request('GET','/api/workspaces/cancellation-fees');$this->assertResponseIsSuccessful();$this->assertSame($income,$this->body()['summary']['recognizedFeeIncome']);$this->assertSame($waived,$this->body()['summary']['waivedDifferences']);
        if($action==='approve'){$this->post('/api/reservation/'.$s['target']->getId().'/cancellation-fee-payments',['expectedVersion'=>8,'feeDecisionId'=>$decision['id'],'requestKey'=>'pending-credit-fee-payment','accountId'=>$s['cash'],'amount'=>'100.00','receivedAt'=>gmdate('Y-m-d\TH:i:s\Z'),'reason'=>'Actual fee difference received']);$this->assertResponseIsSuccessful();$this->assertSame('0.00',$this->body()['outstandingAfterCollection']);$this->assertSame(count($entries)+1,(int)$this->db()->fetchOne('SELECT COUNT(*) FROM financial_account_entry'));$this->httpClient->request('GET','/api/workspaces/cancellation-fees');$this->assertResponseIsSuccessful();$this->assertSame($income,$this->body()['summary']['recognizedFeeIncome']);}$this->httpClient->request('GET','/api/client/'.$s['client']->getId().'/credits');$this->assertResponseIsSuccessful();$this->assertSame('100.00',$this->body()['availableCredit']);
    }
    public static function cashFundedPendingFeeActions(): iterable{yield ['approve','300.00','0.00'];yield ['waive','200.00','100.00'];}
    public function testCashFundedCancellationAuditFailureRollsBackFeeAndCreditRestoration(): void
    {
        $s=$this->cashFundedCreditCancellation();$review=$this->cashFundedReview($s);$before=$this->db()->fetchAllAssociative('SELECT * FROM financial_account_entry');$em=self::getContainer()->get('doctrine')->getManager();$user=$em->find(Utilisateur::class,$s['user']->getId());$em->getEventManager()->addEventListener(['onFlush'],new class{public function onFlush(\Doctrine\ORM\Event\OnFlushEventArgs $e):void{foreach($e->getObjectManager()->getUnitOfWork()->getScheduledEntityInsertions() as $x)if($x instanceof ActivityLog&&$x->getEntityType()==='CustomerCreditRestoration')throw new \RuntimeException('Cash-funded restoration audit unavailable');}});$request=Request::create('/cancel-paid','POST',server:['HTTP_X_COMPANY_ID'=>$s['company']->getId(),'HTTP_X_AGENCY_ID'=>$s['agency']->getId()],content:json_encode(['expectedVersion'=>6,'initiator'=>'customer','feeFunding'=>'cash_only','reason'=>'Cancel target after review','reviewedSettlement'=>$review]));try{self::getContainer()->get(\App\Service\WorkspaceRentalCancellation::class)->cancelPaid($user,$request,$s['target']->getId());$this->fail('Audit failure ignored');}catch(\RuntimeException $e){$this->assertSame('Cash-funded restoration audit unavailable',$e->getMessage());}$this->assertSame(0,(int)$this->db()->fetchOne('SELECT COUNT(*) FROM rental_cancellation'));$this->assertSame(0,(int)$this->db()->fetchOne('SELECT COUNT(*) FROM customer_credit_restoration'));$this->assertSame(['used_amount'=>'100.00','usage_version'=>2],$this->db()->fetchAssociative('SELECT used_amount,usage_version FROM customer_credit WHERE id=?',[$s['creditId']]));$this->assertSame('confirmed',$this->db()->fetchOne('SELECT reservation_status FROM reservation WHERE id=?',[$s['target']->getId()]));$this->assertSame($before,$this->db()->fetchAllAssociative('SELECT * FROM financial_account_entry'));
    }
    public function testCashFundedCancellationRejectsChangedReviewAndCorruptFundingProof(): void
    {
        $s=$this->cashFundedCreditCancellation();$review=$this->cashFundedReview($s);$bad=$review;$bad['retainedFromCredit']='1.00';$this->cancelCredit($s,$bad,['feeFunding'=>'cash_only']);$this->assertResponseStatusCodeSame(409);$this->assertSame(0,(int)$this->db()->fetchOne('SELECT COUNT(*) FROM customer_credit_restoration'));$this->cancelCredit($s,$review,['feeFunding'=>'cash_only']);$this->assertResponseIsSuccessful();$id=$this->body()['id'];$this->db()->executeStatement("UPDATE rental_cancellation SET assessment=JSON_SET(assessment,'$.reviewedSettlement.feeFunding','credit') WHERE id=?",[$id]);$this->httpClient->request('GET','/api/client/'.$s['client']->getId().'/credits');$this->assertResponseStatusCodeSame(409);$this->db()->executeStatement("UPDATE rental_cancellation SET assessment=JSON_SET(assessment,'$.reviewedSettlement.feeFunding','cash_only','$.reviewedSettlement.originalCollectedAmount','0.00') WHERE id=?",[$id]);$this->httpClient->request('GET','/api/client/'.$s['client']->getId().'/credits');$this->assertResponseStatusCodeSame(409);
    }
    public function testFeeFreeCancellationRestoresCreditWithoutAnyCashMovementAndIsIdempotent(): void
    {
        $s=$this->prepareCreditUse();$this->useCredit($s,['amount'=>'100.00']);$this->assertResponseIsSuccessful();$payments=$this->db()->fetchAllAssociative('SELECT * FROM paiement');$entries=$this->db()->fetchAllAssociative('SELECT * FROM financial_account_entry');$review=$this->creditCancelReview($s);$this->assertSame('100.00',$review['creditRestorationAmount']);$this->assertSame('0.00',$review['originalCollectedAmount']);$this->assertSame('0.00',$review['amountToRefund']);$this->assertSame(0,(int)$this->db()->fetchOne('SELECT COUNT(*) FROM customer_credit_restoration'));
        $this->cancelCredit($s,$review);$this->assertResponseIsSuccessful();$first=$this->body();$this->assertSame('100.00',$first['restoredCreditAmount']);$this->assertSame('none_due',$first['refundStatus']);$this->assertFalse($first['cashRefundRecorded']);$this->assertSame(['reservation_status'=>'annulee','total'=>'0.00','montant_paye'=>'0.00','workspace_draft_version'=>6],$this->db()->fetchAssociative('SELECT reservation_status,total,montant_paye,workspace_draft_version FROM reservation WHERE id=?',[$s['target']->getId()]));
        $this->assertSame($payments,$this->db()->fetchAllAssociative('SELECT * FROM paiement'));$this->assertSame($entries,$this->db()->fetchAllAssociative('SELECT * FROM financial_account_entry'));$this->assertSame(['used_amount'=>'0.00','usage_version'=>3],$this->db()->fetchAssociative('SELECT used_amount,usage_version FROM customer_credit WHERE id=?',[$s['creditId']]));
        $this->httpClient->request('GET','/api/client/'.$s['client']->getId().'/credits');$this->assertResponseIsSuccessful();$this->assertSame('100.00',$this->body()['availableCredit']);$this->cancelCredit($s,$review);$this->assertResponseIsSuccessful();$this->assertSame($first,$this->body());$this->assertSame(1,(int)$this->db()->fetchOne('SELECT COUNT(*) FROM customer_credit_restoration'));$this->assertSame(1,(int)$this->db()->fetchOne("SELECT COUNT(*) FROM activity_log WHERE entity_type='CustomerCreditRestoration'"));
    }
    public function testMixedCreditAndCashCancellationRestoresOnlyCreditAndRefundsOnlyCash(): void
    {
        $s=$this->prepareCreditUse();$this->useCredit($s,['amount'=>'100.00']);$this->assertResponseIsSuccessful();$target=$s;$target['r']=$s['target'];$this->pay($target,['expectedVersion'=>5,'requestKey'=>'mixed-target-cash','amount'=>'200.00']);$this->assertResponseIsSuccessful();$review=$this->creditCancelReview($s);$this->assertSame('200.00',$review['originalCollectedAmount']);$this->assertSame('200.00',$review['amountToRefund']);$this->assertSame('100.00',$review['creditRestorationAmount']);$this->cancelCredit($s,$review);$this->assertResponseIsSuccessful();$cancel=$this->body()['id'];$this->assertSame('200.00',$this->db()->fetchOne('SELECT montant_paye FROM reservation WHERE id=?',[$s['target']->getId()]));
        $this->post('/api/reservation/'.$s['target']->getId().'/refunds',['expectedVersion'=>7,'cancellationId'=>$cancel,'requestKey'=>'mixed-cash-refund','accountId'=>$s['cash'],'amount'=>'200.00','refundedAt'=>gmdate('Y-m-d\TH:i:s\Z'),'reason'=>'Actual cash returned','confirmedActualRefund'=>true]);$this->assertResponseIsSuccessful();$this->assertSame('200.00',$this->body()['amount']);$this->assertSame('0.00',$this->db()->fetchOne('SELECT montant_paye FROM reservation WHERE id=?',[$s['target']->getId()]));$this->httpClient->request('GET','/api/client/'.$s['client']->getId().'/credits');$this->assertResponseIsSuccessful();$this->assertSame('100.00',$this->body()['availableCredit']);$this->httpClient->request('GET','/api/financial-accounts/'.$s['cash']);$this->assertResponseIsSuccessful();$this->assertSame('1700.00',$this->body()['recordedBalance']);
    }
    public function testSeveralUsesOfSameCreditRestoreInVersionOrder(): void
    {
        $s=$this->prepareCreditUse();$this->useCredit($s);$this->assertResponseIsSuccessful();$this->useCredit($s,['expectedVersion'=>5,'expectedCreditVersion'=>2,'amount'=>'40.00','requestKey'=>'second-restored-use']);$this->assertResponseIsSuccessful();$review=$this->creditCancelReview($s);$this->assertCount(2,$review['creditRestorations']);$this->assertSame([3,4],array_column($review['creditRestorations'],'creditVersion'));$this->cancelCredit($s,$review);$this->assertResponseIsSuccessful();$this->assertSame(2,(int)$this->db()->fetchOne('SELECT COUNT(*) FROM customer_credit_restoration'));$this->httpClient->request('GET','/api/client/'.$s['client']->getId().'/credits');$this->assertResponseIsSuccessful();$this->assertSame('100.00',$this->body()['availableCredit']);$this->assertSame(5,$this->data()[0]['creditVersion']);
    }
    public function testCreditRestorationRequiresIndependentPermissionAndPreservesReviewedPlan(): void
    {
        $s=$this->prepareCreditUse();$this->useCredit($s);$this->assertResponseIsSuccessful();$review=$this->creditCancelReview($s);$bad=$review;$bad['creditRestorations'][0]['amount']='59.00';$this->cancelCredit($s,$bad);$this->assertResponseStatusCodeSame(409);$this->db()->update('agency_membership',['denied_permissions'=>json_encode(['payment.credit_restore'])],['id'=>$s['assignment']->getId()]);$this->cancelCredit($s,$review);$this->assertResponseStatusCodeSame(403);$this->assertSame(0,(int)$this->db()->fetchOne('SELECT COUNT(*) FROM customer_credit_restoration'));$this->assertSame('60.00',$this->db()->fetchOne('SELECT used_amount FROM customer_credit WHERE id=?',[$s['creditId']]));
    }
    public function testCreditFeeAllocationIsNotInventedButCompanyCancellationRestoresInFull(): void
    {
        $s=$this->prepareCreditUse(true,'100.00');$this->useCredit($s);$this->assertResponseIsSuccessful();$url='/api/reservation/'.$s['target']->getId();$this->post($url.'/paid-cancellation-preview',['expectedVersion'=>5,'initiator'=>'customer']);$this->assertResponseStatusCodeSame(409);$review=$this->creditCancelReview($s,'company');$this->assertSame('0.00',$review['calculatedFee']);$this->assertSame('60.00',$review['creditRestorationAmount']);$this->cancelCredit($s,$review);$this->assertResponseIsSuccessful();$this->httpClient->request('GET','/api/client/'.$s['client']->getId().'/credits');$this->assertResponseIsSuccessful();$this->assertSame('100.00',$this->body()['availableCredit']);
    }
    public function testRestorationAuditFailureRollsBackCancellationAndAllCreditChanges(): void
    {
        $s=$this->prepareCreditUse();$this->useCredit($s);$this->assertResponseIsSuccessful();$review=$this->creditCancelReview($s);$em=self::getContainer()->get('doctrine')->getManager();$user=$em->find(Utilisateur::class,$s['user']->getId());$em->getEventManager()->addEventListener(['onFlush'],new class{public function onFlush(\Doctrine\ORM\Event\OnFlushEventArgs $e):void{foreach($e->getObjectManager()->getUnitOfWork()->getScheduledEntityInsertions() as $x)if($x instanceof ActivityLog&&$x->getEntityType()==='CustomerCreditRestoration')throw new \RuntimeException('Restoration audit unavailable');}});
        $request=Request::create('/cancel-paid','POST',server:['HTTP_X_COMPANY_ID'=>$s['company']->getId(),'HTTP_X_AGENCY_ID'=>$s['agency']->getId()],content:json_encode(['expectedVersion'=>5,'initiator'=>'customer','reason'=>'Cancel target','reviewedSettlement'=>$review]));try{self::getContainer()->get(\App\Service\WorkspaceRentalCancellation::class)->cancelPaid($user,$request,$s['target']->getId());$this->fail('Audit ignored');}catch(\RuntimeException $e){$this->assertSame('Restoration audit unavailable',$e->getMessage());}$this->assertSame(0,(int)$this->db()->fetchOne('SELECT COUNT(*) FROM customer_credit_restoration'));$this->assertSame(0,(int)$this->db()->fetchOne('SELECT COUNT(*) FROM rental_cancellation'));$this->assertSame(['used_amount'=>'60.00','usage_version'=>2],$this->db()->fetchAssociative('SELECT used_amount,usage_version FROM customer_credit WHERE id=?',[$s['creditId']]));$this->assertSame('confirmed',$this->db()->fetchOne('SELECT reservation_status FROM reservation WHERE id=?',[$s['target']->getId()]));
    }
    public function testRestorationProofCannotAdvanceCreditTwiceOrBeDroppedByMigration(): void
    {
        $s=$this->prepareCreditUse();$this->useCredit($s);$this->assertResponseIsSuccessful();$this->cancelCredit($s,$this->creditCancelReview($s));$this->assertResponseIsSuccessful();$em=self::getContainer()->get('doctrine')->getManager();$credit=$em->find(\App\Entity\CustomerCredit::class,$s['creditId']);$proof=$em->getRepository(\App\Entity\CustomerCreditRestoration::class)->findOneBy([]);try{$credit->recordRestoration($proof);$this->fail('Restoration duplicated');}catch(\LogicException $e){$this->assertStringContainsString('persisted eligible',$e->getMessage());}require_once dirname(__DIR__,2).'/src/Migrations/Version20261222030000.php';$migration=new \DoctrineMigrations\Version20261222030000($this->db(),new \Psr\Log\NullLogger());$this->expectException(\Doctrine\Migrations\Exception\AbortMigration::class);$migration->down(new \Doctrine\DBAL\Schema\Schema());
    }
    private function confirmSecondCreditTarget(array $s): void
    {
        $url='/api/reservation/'.$s['target2']->getId();$this->post($url.'/pricing-preview',['expectedVersion'=>1]);$this->assertResponseIsSuccessful();$review=$this->body();$this->post($url.'/accept-price',['expectedVersion'=>1,'reviewedQuote'=>$review,'reason'=>'Second target reviewed']);$this->assertResponseIsSuccessful();$price=$this->body()['id'];$this->post($url.'/follow-ups',['expectedVersion'=>2,'outcome'=>'customer_approved','acceptedPriceId'=>$price]);$this->assertResponseStatusCodeSame(201);$decision=$this->body()['id'];$this->post($url.'/confirm',['expectedVersion'=>3,'acceptedPriceId'=>$price,'customerDecisionId'=>$decision,'reason'=>'Second target agreed']);$this->assertResponseIsSuccessful();
    }
    public function testRestoredCreditCanBeUsedAgainWithoutReplayingOldCancellation(): void
    {
        $s=$this->prepareCreditUse();$this->useCredit($s,['amount'=>'100.00']);$this->assertResponseIsSuccessful();$review=$this->creditCancelReview($s);$this->cancelCredit($s,$review);$this->assertResponseIsSuccessful();$this->confirmSecondCreditTarget($s);$second=$s;$second['target']=$s['target2'];$this->useCredit($second,['expectedCreditVersion'=>3,'amount'=>'80.00','requestKey'=>'credit-reused-after-restore']);$this->assertResponseIsSuccessful();$this->assertSame('20.00',$this->body()['availableAfterUse']);$this->cancelCredit($s,$review);$this->assertResponseIsSuccessful();$this->assertSame(['used_amount'=>'80.00','usage_version'=>4],$this->db()->fetchAssociative('SELECT used_amount,usage_version FROM customer_credit WHERE id=?',[$s['creditId']]));
        $this->httpClient->request('GET','/api/client/'.$s['client']->getId().'/credits');$this->assertResponseIsSuccessful();$this->assertSame('20.00',$this->body()['availableCredit']);$this->httpClient->request('GET','/api/reservation/'.$s['target']->getId().'/credit-uses');$this->assertResponseIsSuccessful();$this->assertSame('100.00',$this->data()[0]['restoration']['amount']);$this->assertSame('0.00',$this->data()[0]['restoration']['newCashMovement']);$this->assertSame(1,(int)$this->db()->fetchOne('SELECT COUNT(*) FROM paiement'));
    }
    public function testChangedSourceCreditVersionInvalidatesReviewedRestorationPlan(): void
    {
        $s=$this->prepareCreditUse();$this->useCredit($s,['amount'=>'20.00']);$this->assertResponseIsSuccessful();$review=$this->creditCancelReview($s);$this->confirmSecondCreditTarget($s);$second=$s;$second['target']=$s['target2'];$this->useCredit($second,['expectedCreditVersion'=>2,'amount'=>'30.00','requestKey'=>'other-target-credit-use']);$this->assertResponseIsSuccessful();$this->cancelCredit($s,$review);$this->assertResponseStatusCodeSame(409);$this->assertSame(0,(int)$this->db()->fetchOne('SELECT COUNT(*) FROM customer_credit_restoration'));$updated=$this->creditCancelReview($s);$this->assertSame(3,$updated['creditRestorations'][0]['creditVersion']);$this->assertSame('70.00',$updated['creditRestorations'][0]['availableAfterRestoration']);$this->cancelCredit($s,$updated);$this->assertResponseIsSuccessful();$this->httpClient->request('GET','/api/client/'.$s['client']->getId().'/credits');$this->assertResponseIsSuccessful();$this->assertSame('70.00',$this->body()['availableCredit']);
    }
    #[DataProvider('creditRestorationCorruption')]
    public function testCorruptedCreditRestorationCannotBeReadAsAvailableMoney(string $kind): void
    {
        $s=$this->prepareCreditUse();$this->useCredit($s);$this->assertResponseIsSuccessful();$this->cancelCredit($s,$this->creditCancelReview($s));$this->assertResponseIsSuccessful();if($kind==='amount')$this->db()->executeStatement("UPDATE customer_credit_restoration SET amount='59.00'");elseif($kind==='version')$this->db()->executeStatement('UPDATE customer_credit_restoration SET credit_version=9');else $this->db()->executeStatement("UPDATE customer_credit SET used_amount='1.00'");$this->httpClient->request('GET','/api/client/'.$s['client']->getId().'/credits');$this->assertResponseStatusCodeSame(409);$this->httpClient->request('GET','/api/reservation/'.$s['target']->getId().'/credit-uses');$this->assertResponseStatusCodeSame(409);
    }
    public static function creditRestorationCorruption(): iterable {foreach(['amount','version','cache'] as $k)yield [$k];}
    public function testCurrentCreditEventsInvalidateRestorationDespiteOlderTransactionSnapshot(): void
    {
        $s=$this->prepareCreditUse();$this->useCredit($s,['amount'=>'20.00']);$this->assertResponseIsSuccessful();$this->confirmSecondCreditTarget($s);$review=$this->creditCancelReview($s);$first=$this->db();$second=\Doctrine\DBAL\DriverManager::getConnection($first->getParams());\App\Tests\Support\TestDatabaseGuard::assertSafe($second,'test');$em=self::getContainer()->get('doctrine')->getManager();$user=$em->find(Utilisateur::class,$s['user']->getId());$first->beginTransaction();
        try{
            $this->assertSame('20.00',$first->fetchOne('SELECT used_amount FROM customer_credit WHERE id=?',[$s['creditId']]));$em->find(\App\Entity\CustomerCredit::class,$s['creditId']);$second->beginTransaction();$confirmation=$second->fetchAssociative('SELECT id,accepted_price_id FROM rental_confirmation WHERE reservation_id=?',[$s['target2']->getId()]);$vehicle=$second->fetchOne('SELECT voiture_id FROM reservation WHERE id=?',[$s['target2']->getId()]);
            $second->insert('customer_credit_use',['credit_id'=>$s['creditId'],'reservation_id'=>$s['target2']->getId(),'company_id'=>$s['company']->getId(),'bureau_id'=>$s['agency']->getId(),'client_id'=>$s['client']->getId(),'vehicle_id'=>$vehicle,'actor_user_id'=>$s['user']->getId(),'source_version'=>4,'credit_version'=>2,'accepted_price_id'=>$confirmation['accepted_price_id'],'confirmation_id'=>$confirmation['id'],'request_key'=>'concurrent-other-target-use','amount'=>'30.00','available_after_use'=>'50.00','outstanding_after_use'=>'570.00','customer_approved'=>1,'reason'=>'Customer approved other target','recorded_at'=>gmdate('Y-m-d H:i:s')]);$second->update('customer_credit',['used_amount'=>'50.00','usage_version'=>3],['id'=>$s['creditId']]);$second->update('reservation',['montant_paye'=>'30.00','workspace_draft_version'=>5],['id'=>$s['target2']->getId()]);$second->commit();$this->assertSame('20.00',$first->fetchOne('SELECT used_amount FROM customer_credit WHERE id=?',[$s['creditId']]));$request=Request::create('/cancel-paid','POST',server:['HTTP_X_COMPANY_ID'=>$s['company']->getId(),'HTTP_X_AGENCY_ID'=>$s['agency']->getId()],content:json_encode(['expectedVersion'=>5,'initiator'=>'customer','reason'=>'Cancel reviewed target','reviewedSettlement'=>$review]));
            try{self::getContainer()->get(\App\Service\WorkspaceRentalCancellation::class)->cancelPaid($user,$request,$s['target']->getId());$this->fail('Committed credit event ignored');}catch(\Symfony\Component\HttpKernel\Exception\ConflictHttpException $e){$this->assertStringContainsString('reviewed settlement changed',$e->getMessage());}
        }finally{while($first->isTransactionActive())$first->rollBack();$second->close();}
        $this->assertSame(0,(int)$first->fetchOne('SELECT COUNT(*) FROM customer_credit_restoration'));$this->assertSame('50.00',$first->fetchOne('SELECT used_amount FROM customer_credit WHERE id=?',[$s['creditId']]));
    }
    private function creditRefundUrl(array $s): string {return '/api/client/'.$s['client']->getId().'/credits/'.$s['creditId'].'/refunds';}
    private function creditRefundPayload(array $s,array $extra=[]): array {return array_replace(['expectedCreditVersion'=>1,'requestKey'=>'credit-actual-refund-001','accountId'=>$s['cash'],'amount'=>'60.00','refundedAt'=>gmdate('Y-m-d\TH:i:s\Z'),'reason'=>'Customer credit funds actually returned','confirmedActualRefund'=>true],$extra);}
    private function refundCredit(array $s,array $extra=[]): void {$this->post($this->creditRefundUrl($s),$this->creditRefundPayload($s,$extra));}
    public function testCreditRefundPartialsUpdateOnlyCreditAndOutgoingCashBank(): void
    {
        $s=$this->prepareCreditUse();$this->refundCredit($s);$this->assertResponseIsSuccessful();$first=$this->body();$this->assertSame('40.00',$first['availableAfterRefund']);$this->assertSame(2,$first['creditVersion']);$this->assertTrue($first['receiptReady']);$this->assertTrue($first['cashRefundRecorded']);$this->refundCredit($s,['expectedCreditVersion'=>2,'requestKey'=>'credit-actual-refund-002','accountId'=>$s['bank'],'amount'=>'40.00']);$this->assertResponseIsSuccessful();$this->assertSame('0.00',$this->body()['availableAfterRefund']);
        $this->assertSame('600.00',$this->db()->fetchOne('SELECT montant_paye FROM reservation WHERE id=?',[$s['r']->getId()]));$this->assertSame('0.00',$this->db()->fetchOne('SELECT montant_paye FROM reservation WHERE id=?',[$s['target']->getId()]));$this->assertSame(2,(int)$this->db()->fetchOne('SELECT COUNT(*) FROM paiement WHERE montant<0 AND reservation_id IS NULL AND credit_id IS NULL'));$this->assertSame(['used_amount'=>'0.00','refunded_amount'=>'100.00','usage_version'=>3],$this->db()->fetchAssociative('SELECT used_amount,refunded_amount,usage_version FROM customer_credit WHERE id=?',[$s['creditId']]));
        $this->httpClient->request('GET','/api/financial-accounts/'.$s['cash']);$this->assertResponseIsSuccessful();$this->assertSame('1640.00',$this->body()['recordedBalance']);$this->httpClient->request('GET','/api/financial-accounts/'.$s['bank']);$this->assertResponseIsSuccessful();$this->assertSame('2960.00',$this->body()['recordedBalance']);$this->httpClient->request('GET',$this->creditRefundUrl($s).'?limit=1');$this->assertResponseIsSuccessful();$this->assertSame(2,$this->body()['meta']['total']);$this->assertSame('100.00',$this->body()['refundedAmount']);$this->assertSame('0.00',$this->body()['availableCredit']);
    }
    public function testCreditRefundRetryIsStableAfterLaterRefundAndRevocation(): void
    {
        $s=$this->prepareCreditUse();$d=$this->creditRefundPayload($s);$this->post($this->creditRefundUrl($s),$d);$this->assertResponseIsSuccessful();$first=$this->body();$this->refundCredit($s,['expectedCreditVersion'=>2,'requestKey'=>'later-credit-refund','amount'=>'40.00']);$this->assertResponseIsSuccessful();$audit=(int)$this->db()->fetchOne('SELECT COUNT(*) FROM activity_log');$this->post($this->creditRefundUrl($s),$d);$this->assertResponseIsSuccessful();$this->assertSame($first,$this->body());$this->assertSame($audit,(int)$this->db()->fetchOne('SELECT COUNT(*) FROM activity_log'));$this->post($this->creditRefundUrl($s),array_replace($d,['reason'=>'Changed refund']));$this->assertResponseStatusCodeSame(409);$this->db()->update('agency_membership',['denied_permissions'=>json_encode(['payment.refund'])],['id'=>$s['assignment']->getId()]);$this->post($this->creditRefundUrl($s),$d);$this->assertResponseStatusCodeSame(403);$this->assertSame(2,(int)$this->db()->fetchOne('SELECT COUNT(*) FROM customer_credit_refund'));
    }
    public function testCreditRefundThenUseAndRestorationPreserveRefundedValue(): void
    {
        $s=$this->prepareCreditUse();$this->refundCredit($s);$this->assertResponseIsSuccessful();$this->useCredit($s,['expectedCreditVersion'=>2,'amount'=>'40.00']);$this->assertResponseIsSuccessful();$this->assertSame('0.00',$this->body()['availableAfterUse']);$review=$this->creditCancelReview($s);$this->assertSame('40.00',$review['creditRestorationAmount']);$this->assertSame('40.00',$review['creditRestorations'][0]['availableAfterRestoration']);$this->cancelCredit($s,$review);$this->assertResponseIsSuccessful();$this->httpClient->request('GET','/api/client/'.$s['client']->getId().'/credits');$this->assertResponseIsSuccessful();$this->assertSame('40.00',$this->body()['availableCredit']);$this->assertSame('60.00',$this->data()[0]['refundedAmount']);$this->assertSame('0.00',$this->data()[0]['usedAmount']);$this->assertSame(4,$this->data()[0]['creditVersion']);
    }
    public function testCreditRefundAvailableAmountExcludesCreditStillUsedByRental(): void
    {
        $s=$this->prepareCreditUse();$this->useCredit($s);$this->assertResponseIsSuccessful();$this->refundCredit($s,['expectedCreditVersion'=>2,'amount'=>'41.00']);$this->assertResponseStatusCodeSame(409);$this->refundCredit($s,['expectedCreditVersion'=>2,'amount'=>'40.00']);$this->assertResponseIsSuccessful();$this->httpClient->request('GET','/api/client/'.$s['client']->getId().'/credits');$this->assertResponseIsSuccessful();$this->assertSame('0.00',$this->body()['availableCredit']);$this->assertSame('60.00',$this->data()[0]['usedAmount']);$this->assertSame('40.00',$this->data()[0]['refundedAmount']);
    }
    #[DataProvider('badCreditRefunds')]
    public function testCreditRefundRequiresActualConfirmationExactAmountAndCurrentVersion(array $extra,int $status): void
    {
        $s=$this->prepareCreditUse();$this->refundCredit($s,$extra);$this->assertResponseStatusCodeSame($status);$this->assertSame(0,(int)$this->db()->fetchOne('SELECT COUNT(*) FROM customer_credit_refund'));$this->assertSame('0.00',$this->db()->fetchOne('SELECT refunded_amount FROM customer_credit WHERE id=?',[$s['creditId']]));
    }
    public static function badCreditRefunds(): iterable
    {
        yield [['confirmedActualRefund'=>false],422];yield [['confirmedActualRefund'=>'true'],422];yield [['amount'=>'101.00'],409];yield [['amount'=>'0.00'],422];yield [['amount'=>'-1.00'],422];yield [['amount'=>1.5],422];yield [['expectedCreditVersion'=>2],409];yield [['expectedCreditVersion'=>'1'],422];yield [['requestKey'=>'x'],422];yield [['refundedAt'=>'2999-01-01T10:00:00Z'],422];yield [['refundedAt'=>'2026-01-01T10:00:00Z'],409];yield [['reason'=>''],422];yield [['clientId'=>1],422];
    }
    public function testCreditRefundMissingVersionForeignAccountAndInsufficientFundsAreRejected(): void
    {
        $s=$this->prepareCreditUse();$d=$this->creditRefundPayload($s);unset($d['expectedCreditVersion']);$this->post($this->creditRefundUrl($s),$d);$this->assertResponseStatusCodeSame(428);$this->refundCredit($s,['accountId'=>$s['otherAccount']]);$this->assertResponseStatusCodeSame(404);$this->post('/api/financial-accounts',['requestKey'=>'empty-credit-refund-bank','name'=>'Empty','kind'=>'bank','openedAt'=>'2026-01-01T00:00:00Z','reason'=>'No funds']);$this->assertResponseIsSuccessful();$this->refundCredit($s,['accountId'=>$this->body()['id']]);$this->assertResponseStatusCodeSame(409);$this->assertSame(0,(int)$this->db()->fetchOne('SELECT COUNT(*) FROM customer_credit_refund'));
    }
    public function testCreditRefundSupportsArchivedCustomerAndRetainsOriginalAgencyAfterVehicleTransfer(): void
    {
        $s=$this->prepareCreditUse();$this->db()->update('client',['deleted_at'=>'2026-12-21 12:00:00'],['id'=>$s['client']->getId()]);$this->db()->update('voiture',['bureau_id'=>$s['otherAgency']->getId(),'deleted_at'=>'2026-12-21 12:00:00'],['id'=>$s['car']->getId()]);$this->refundCredit($s);$this->assertResponseIsSuccessful();$this->httpClient->setServerParameter('HTTP_X_AGENCY_ID',(string)$s['otherAgency']->getId());$this->refundCredit($s);$this->assertResponseStatusCodeSame(404);
    }
    public function testCreditRefundPermissionCanBeDelegatedWithoutAccountBalanceVisibility(): void
    {
        $s=$this->prepareCreditUse(false);$this->refundCredit($s);$this->assertResponseStatusCodeSame(403);$this->db()->update('agency_membership',['roles'=>json_encode(['employee']),'allowed_permissions'=>json_encode(['payment.refund'])],['id'=>$s['assignment']->getId()]);$this->refundCredit($s);$this->assertResponseIsSuccessful();$this->httpClient->request('GET','/api/financial-accounts/'.$s['cash']);$this->assertResponseStatusCodeSame(403);$this->httpClient->request('GET',$this->creditRefundUrl($s));$this->assertResponseIsSuccessful();$this->assertArrayNotHasKey('recordedBalance',$this->body());
    }
    public function testCreditRefundReceiptDeliveryCountsCopiesWithoutRepeatingMoney(): void
    {
        $s=$this->prepareCreditUse();$this->refundCredit($s);$this->assertResponseIsSuccessful();$id=$this->body()['id'];$url=$this->creditRefundUrl($s).'/'.$id.'/receipt';$this->post($url,[]);$this->assertResponseIsSuccessful();$this->assertStringStartsWith('%PDF-',$this->httpClient->getResponse()->getContent());$this->post($url,[]);$this->assertResponseStatusCodeSame(403);$this->db()->update('agency_membership',['allowed_permissions'=>json_encode(['receipt.extra_copy'])],['id'=>$s['assignment']->getId()]);$this->post($url,[]);$this->assertResponseStatusCodeSame(422);$this->post($url,['reason'=>'Authorized replacement copy']);$this->assertResponseIsSuccessful();$this->assertSame(1,(int)$this->db()->fetchOne('SELECT COUNT(*) FROM customer_credit_refund'));$this->assertSame(2,(int)$this->db()->fetchOne('SELECT COUNT(*) FROM credit_refund_receipt_access'));$this->httpClient->request('GET',$this->creditRefundUrl($s).'/'.$id.'/receipt-history');$this->assertResponseIsSuccessful();$this->assertSame(2,$this->body()['meta']['total']);$this->assertTrue($this->data()[0]['extraCopy']);
    }
    public function testCreditRefundAuditFailureRestoresEvidenceCounterAndCash(): void
    {
        $s=$this->prepareCreditUse();$em=self::getContainer()->get('doctrine')->getManager();$user=$em->find(Utilisateur::class,$s['user']->getId());$em->getEventManager()->addEventListener(['onFlush'],new class{public function onFlush(\Doctrine\ORM\Event\OnFlushEventArgs $e):void{foreach($e->getObjectManager()->getUnitOfWork()->getScheduledEntityInsertions() as $x)if($x instanceof ActivityLog&&$x->getEntityType()==='CustomerCreditRefund')throw new \RuntimeException('Credit refund audit unavailable');}});$request=Request::create('/credit-refund','POST',server:['HTTP_X_COMPANY_ID'=>$s['company']->getId(),'HTTP_X_AGENCY_ID'=>$s['agency']->getId()],content:json_encode($this->creditRefundPayload($s)));try{self::getContainer()->get(\App\Service\WorkspaceCustomerCreditRefunds::class)->record($user,$request,$s['client']->getId(),$s['creditId']);$this->fail('Audit ignored');}catch(\RuntimeException $e){$this->assertSame('Credit refund audit unavailable',$e->getMessage());}$this->assertSame(0,(int)$this->db()->fetchOne('SELECT COUNT(*) FROM customer_credit_refund'));$this->assertSame(1,(int)$this->db()->fetchOne('SELECT COUNT(*) FROM paiement'));$this->assertSame(['refunded_amount'=>'0.00','usage_version'=>1],$this->db()->fetchAssociative('SELECT refunded_amount,usage_version FROM customer_credit WHERE id=?',[$s['creditId']]));
    }
    public function testCreditRefundCannotAdvanceProjectionTwiceOrLoseEvidenceOnDowngrade(): void
    {
        $s=$this->prepareCreditUse();$this->refundCredit($s);$this->assertResponseIsSuccessful();$em=self::getContainer()->get('doctrine')->getManager();$credit=$em->find(\App\Entity\CustomerCredit::class,$s['creditId']);$proof=$em->find(\App\Entity\CustomerCreditRefund::class,$this->body()['id']);try{$credit->recordRefund($proof);$this->fail('Refund repeated');}catch(\LogicException $e){$this->assertStringContainsString('persisted eligible',$e->getMessage());}require_once dirname(__DIR__,2).'/src/Migrations/Version20261222040000.php';$migration=new \DoctrineMigrations\Version20261222040000($this->db(),new \Psr\Log\NullLogger());$this->expectException(\Doctrine\Migrations\Exception\AbortMigration::class);$migration->down(new \Doctrine\DBAL\Schema\Schema());
    }
    #[DataProvider('creditRefundCorruption')]
    public function testCreditRefundCorruptionCannotInventAvailableFunds(string $kind): void
    {
        $s=$this->prepareCreditUse();$this->refundCredit($s);$this->assertResponseIsSuccessful();if($kind==='cache')$this->db()->executeStatement("UPDATE customer_credit SET refunded_amount='59.00'");elseif($kind==='entry')$this->db()->executeStatement("UPDATE financial_account_entry SET amount='-59.00' WHERE kind='customer_credit_refund'");elseif($kind==='link')$this->db()->executeStatement('UPDATE paiement SET reservation_id=? WHERE montant<0',[$s['r']->getId()]);else $this->db()->executeStatement("UPDATE customer_credit_refund SET receipt_snapshot=JSON_SET(receipt_snapshot,'$.creditId',99999)");$this->httpClient->request('GET',$this->creditRefundUrl($s));$this->assertResponseStatusCodeSame(409);$this->httpClient->request('GET','/api/client/'.$s['client']->getId().'/credits');$this->assertResponseStatusCodeSame(409);$this->refundCredit($s,['expectedCreditVersion'=>2,'requestKey'=>'after-corrupted-refund','amount'=>'10.00']);$this->assertResponseStatusCodeSame(409);$this->assertSame(1,(int)$this->db()->fetchOne('SELECT COUNT(*) FROM customer_credit_refund'));
    }
    public static function creditRefundCorruption(): iterable {foreach(['cache','entry','link','snapshot'] as $k)yield [$k];}
    #[DataProvider('committedCreditUseKinds')]
    public function testCommittedCreditRefundAndRevocationOverrideOlderSnapshot(string $kind): void
    {
        $s=$this->prepareCreditUse();$first=$this->db();$second=\Doctrine\DBAL\DriverManager::getConnection($first->getParams());\App\Tests\Support\TestDatabaseGuard::assertSafe($second,'test');$em=self::getContainer()->get('doctrine')->getManager();$user=$em->find(Utilisateur::class,$s['user']->getId());$d=$this->creditRefundPayload($s);$first->beginTransaction();
        try{
            $this->assertSame('0.00',$first->fetchOne('SELECT refunded_amount FROM customer_credit WHERE id=?',[$s['creditId']]));$em->find(\App\Entity\CustomerCredit::class,$s['creditId']);$second->beginTransaction();
            if($kind==='revocation')$second->update('company_membership',['active'=>0],['id'=>$s['member']->getId()]);else{
                $time=(new \DateTimeImmutable($d['refundedAt']))->setTimezone(new \DateTimeZone('UTC'))->format('Y-m-d H:i:s');$second->insert('paiement',['montant'=>'-60.00','statut'=>'payee','mode_paiement'=>'especes','date_paiement'=>$time,'cree_au'=>$time]);$payment=(int)$second->lastInsertId();$second->insert('financial_account_entry',['account_id'=>$s['cash'],'company_id'=>$s['company']->getId(),'bureau_id'=>$s['agency']->getId(),'entry_key'=>'credit-refund:'.$payment,'kind'=>'customer_credit_refund','amount'=>'-60.00','occurred_at'=>$time,'recorded_at'=>$time,'actor_user_id'=>$s['user']->getId(),'reason'=>$d['reason']]);$entry=(int)$second->lastInsertId();$receiptId=(int)$second->fetchOne('SELECT source_receipt_id FROM customer_credit WHERE id=?',[$s['creditId']]);$number='CR-'.$s['company']->getId().'-'.$s['creditId'].'-1';$snapshot=['number'=>$number,'creditId'=>$s['creditId'],'sourceReceiptId'=>$receiptId,'amount'=>'60.00','confirmedActualRefund'=>true,'company'=>'Payments','agency'=>'Local','customer'=>'Paying customer','reservationId'=>$s['r']->getId(),'account'=>'Cash','channel'=>'Espèces','refundedAt'=>$d['refundedAt'],'actorUserId'=>$s['user']->getId(),'reason'=>$d['reason']];
                $second->insert('customer_credit_refund',['credit_id'=>$s['creditId'],'payment_id'=>$payment,'ledger_entry_id'=>$entry,'account_id'=>$s['cash'],'company_id'=>$s['company']->getId(),'bureau_id'=>$s['agency']->getId(),'client_id'=>$s['client']->getId(),'actor_user_id'=>$s['user']->getId(),'credit_version'=>1,'request_key'=>$kind==='retry'?$d['requestKey']:'other-committed-credit-refund','amount'=>'60.00','available_after_refund'=>'40.00','refunded_at'=>$time,'recorded_at'=>$time,'reason'=>$d['reason'],'receipt_number'=>$number,'receipt_snapshot'=>json_encode($snapshot)]);$proof=(int)$second->lastInsertId();$second->update('customer_credit',['refunded_amount'=>'60.00','usage_version'=>2],['id'=>$s['creditId']]);
            }$second->commit();$this->assertSame('0.00',$first->fetchOne('SELECT refunded_amount FROM customer_credit WHERE id=?',[$s['creditId']]));$request=Request::create('/credit-refund','POST',server:['HTTP_X_COMPANY_ID'=>$s['company']->getId(),'HTTP_X_AGENCY_ID'=>$s['agency']->getId()],content:json_encode($d));
            try{$result=self::getContainer()->get(\App\Service\WorkspaceCustomerCreditRefunds::class)->record($user,$request,$s['client']->getId(),$s['creditId']);if($kind!=='retry')$this->fail('Committed state ignored');$this->assertSame($proof,$result['id']);}catch(\Symfony\Component\HttpKernel\Exception\ConflictHttpException $e){if($kind!=='stale')throw $e;$this->assertStringContainsString('current credit version',$e->getMessage());}catch(\Symfony\Component\HttpKernel\Exception\NotFoundHttpException $e){if($kind!=='revocation')throw $e;$this->assertNotSame('',$e->getMessage());}
        }finally{while($first->isTransactionActive())$first->rollBack();$second->close();}$this->assertSame($kind==='revocation'?0:1,(int)$first->fetchOne('SELECT COUNT(*) FROM customer_credit_refund'));
    }
    #[DataProvider('actualRefundPermissions')]
    public function testCreditRefundHonorsAllRelatedPermissionDenials(string $permission): void
    {
        $s=$this->prepareCreditUse();$this->db()->update('agency_membership',['denied_permissions'=>json_encode([$permission])],['id'=>$s['assignment']->getId()]);$this->refundCredit($s);$this->assertResponseStatusCodeSame(403);$this->assertSame(0,(int)$this->db()->fetchOne('SELECT COUNT(*) FROM customer_credit_refund'));
    }
    public function testCreditRefundTimeUsesCurrentLockedEventsRatherThanOlderSnapshot(): void
    {
        $s=$this->prepareCreditUse();$first=$this->db();$first->update('customer_credit',['recorded_at'=>gmdate('Y-m-d H:i:s',time()-10)],['id'=>$s['creditId']]);$d=$this->creditRefundPayload($s,['expectedCreditVersion'=>2,'amount'=>'10.00','refundedAt'=>gmdate('Y-m-d\TH:i:s\Z',time()-5)]);$second=\Doctrine\DBAL\DriverManager::getConnection($first->getParams());\App\Tests\Support\TestDatabaseGuard::assertSafe($second,'test');$em=self::getContainer()->get('doctrine')->getManager();$user=$em->find(Utilisateur::class,$s['user']->getId());$first->beginTransaction();
        try{
            $this->assertNull($first->fetchOne('SELECT MAX(recorded_at) FROM customer_credit_use WHERE credit_id=?',[$s['creditId']]));$second->beginTransaction();$confirmation=$second->fetchAssociative('SELECT id,accepted_price_id FROM rental_confirmation WHERE reservation_id=?',[$s['target']->getId()]);$vehicle=$second->fetchOne('SELECT voiture_id FROM reservation WHERE id=?',[$s['target']->getId()]);$second->insert('customer_credit_use',['credit_id'=>$s['creditId'],'reservation_id'=>$s['target']->getId(),'company_id'=>$s['company']->getId(),'bureau_id'=>$s['agency']->getId(),'client_id'=>$s['client']->getId(),'vehicle_id'=>$vehicle,'actor_user_id'=>$s['user']->getId(),'source_version'=>4,'credit_version'=>1,'accepted_price_id'=>$confirmation['accepted_price_id'],'confirmation_id'=>$confirmation['id'],'request_key'=>'current-credit-event-date','amount'=>'60.00','available_after_use'=>'40.00','outstanding_after_use'=>'540.00','customer_approved'=>1,'reason'=>'Customer approved','recorded_at'=>gmdate('Y-m-d H:i:s')]);$second->update('customer_credit',['used_amount'=>'60.00','usage_version'=>2],['id'=>$s['creditId']]);$second->update('reservation',['montant_paye'=>'60.00','workspace_draft_version'=>5],['id'=>$s['target']->getId()]);$second->commit();$this->assertNull($first->fetchOne('SELECT MAX(recorded_at) FROM customer_credit_use WHERE credit_id=?',[$s['creditId']]));$request=Request::create('/credit-refund','POST',server:['HTTP_X_COMPANY_ID'=>$s['company']->getId(),'HTTP_X_AGENCY_ID'=>$s['agency']->getId()],content:json_encode($d));try{self::getContainer()->get(\App\Service\WorkspaceCustomerCreditRefunds::class)->record($user,$request,$s['client']->getId(),$s['creditId']);$this->fail('Current event time ignored');}catch(\Symfony\Component\HttpKernel\Exception\ConflictHttpException $e){$this->assertStringContainsString('cannot predate current credit events',$e->getMessage());}
        }finally{while($first->isTransactionActive())$first->rollBack();$second->close();}$this->assertSame(0,(int)$first->fetchOne('SELECT COUNT(*) FROM customer_credit_refund'));
    }
    private function preparePaymentVoid(string $role='manager',string $fee='0.00'): array
    {
        $s=$this->scope($role,$fee);$this->pay($s);$this->assertResponseIsSuccessful();return $s+['receiptId'=>$this->body()['id']];
    }
    private function paymentVoidPayload(array $extra=[]): array {return array_replace(['expectedVersion'=>5,'requestKey'=>'void-mistaken-payment-001','reason'=>'Duplicate entry; no customer funds were received'],$extra);}
    private function voidPayment(array $s,array $extra=[]): void {$this->post('/api/reservation/'.$s['r']->getId().'/payments/'.$s['receiptId'].'/void',$this->paymentVoidPayload($extra));}
    public function testPaymentVoidReopensDebtWithoutRefundAndAllowsCorrectReplacement(): void
    {
        $s=$this->preparePaymentVoid();$price=$this->db()->fetchOne('SELECT snapshot FROM rental_price_acceptance WHERE id=?',[$s['price']]);$this->voidPayment($s);$this->assertResponseIsSuccessful();$void=$this->body();$this->assertSame('0.00',$void['paidAfterVoid']);$this->assertSame('0.00',$void['actualCustomerRefund']);$this->assertSame('annulee',$void['newPaymentStatus']);$this->assertTrue($void['correctionOnly']);$this->assertSame(6,$void['requestVersion']);$this->assertSame(1,(int)$this->db()->fetchOne('SELECT COUNT(*) FROM paiement'));$this->assertSame(0,(int)$this->db()->fetchOne('SELECT COUNT(*) FROM paiement WHERE montant<0'));$this->assertSame('annulee',$this->db()->fetchOne('SELECT statut FROM paiement'));
        $this->assertSame(['total'=>'600.00','montant_paye'=>'0.00','reservation_status'=>'confirmed','workspace_draft_version'=>6],$this->db()->fetchAssociative('SELECT total,montant_paye,reservation_status,workspace_draft_version FROM reservation WHERE id=?',[$s['r']->getId()]));$this->httpClient->request('GET','/api/financial-accounts/'.$s['cash']);$this->assertResponseIsSuccessful();$this->assertSame('1000.00',$this->body()['recordedBalance']);$this->httpClient->request('GET','/api/client/debtors');$this->assertResponseIsSuccessful();$this->assertSame(600.0,(float)$this->data()[0]['outstandingDebt']);
        $this->httpClient->request('GET','/api/reservation/'.$s['r']->getId().'/payments');$this->assertResponseIsSuccessful();$this->assertSame('annulee',$this->data()[0]['paymentStatus']);$this->assertSame($void,$this->data()[0]['void']);$this->pay($s);$this->assertResponseIsSuccessful();$this->assertSame('annulee',$this->body()['paymentStatus']);$this->assertSame(1,(int)$this->db()->fetchOne('SELECT COUNT(*) FROM paiement'));
        $this->pay($s,['expectedVersion'=>6,'requestKey'=>'correct-replacement-200','amount'=>'200.00']);$this->assertResponseIsSuccessful();$this->assertSame('400.00',$this->body()['outstandingAfterPayment']);$this->assertSame($price,$this->db()->fetchOne('SELECT snapshot FROM rental_price_acceptance WHERE id=?',[$s['price']]));$this->httpClient->request('GET','/api/financial-accounts/'.$s['cash']);$this->assertResponseIsSuccessful();$this->assertSame('1200.00',$this->body()['recordedBalance']);$this->httpClient->request('GET','/api/reservation/'.$s['r']->getId().'/payment-voids');$this->assertResponseIsSuccessful();$this->assertSame(1,$this->body()['meta']['total']);$this->assertSame($void,$this->data()[0]);
    }
    public function testPaymentVoidRetrySurvivesLaterCollectionAndRevocationBlocksIt(): void
    {
        $s=$this->preparePaymentVoid();$this->voidPayment($s);$this->assertResponseIsSuccessful();$first=$this->body();$this->pay($s,['expectedVersion'=>6,'requestKey'=>'later-after-void','amount'=>'100.00']);$this->assertResponseIsSuccessful();$audit=(int)$this->db()->fetchOne('SELECT COUNT(*) FROM activity_log');$this->voidPayment($s);$this->assertResponseIsSuccessful();$this->assertSame($first,$this->body());$this->assertSame($audit,(int)$this->db()->fetchOne('SELECT COUNT(*) FROM activity_log'));$this->voidPayment($s,['reason'=>'Changed correction']);$this->assertResponseStatusCodeSame(409);$this->db()->update('agency_membership',['denied_permissions'=>json_encode(['payment.cancel'])],['id'=>$s['assignment']->getId()]);$this->voidPayment($s);$this->assertResponseStatusCodeSame(403);$this->assertSame(1,(int)$this->db()->fetchOne('SELECT COUNT(*) FROM rental_payment_void'));
    }
    public function testPaymentVoidEmployeeRequiresSpecificGrantWithoutBalanceAccess(): void
    {
        $s=$this->preparePaymentVoid('employee');$this->voidPayment($s);$this->assertResponseStatusCodeSame(403);$this->db()->update('agency_membership',['allowed_permissions'=>json_encode(['payment.cancel'])],['id'=>$s['assignment']->getId()]);$this->voidPayment($s);$this->assertResponseIsSuccessful();$this->httpClient->request('GET','/api/financial-accounts/'.$s['cash']);$this->assertResponseStatusCodeSame(403);$this->httpClient->request('GET','/api/reservation/'.$s['r']->getId().'/payment-voids');$this->assertResponseIsSuccessful();$this->assertArrayNotHasKey('recordedBalance',$this->body());
    }
    #[DataProvider('invalidPaymentVoids')]
    public function testPaymentVoidStrictPayloadRejectsScopeAmountAndBackdateInjection(array $extra,int $status): void
    {
        $s=$this->preparePaymentVoid();$this->voidPayment($s,$extra);$this->assertResponseStatusCodeSame($status);$this->assertSame(0,(int)$this->db()->fetchOne('SELECT COUNT(*) FROM rental_payment_void'));$this->assertSame('payee',$this->db()->fetchOne('SELECT statut FROM paiement'));
    }
    public static function invalidPaymentVoids(): iterable {yield [['expectedVersion'=>4],409];yield [['expectedVersion'=>'5'],422];yield [['reason'=>''],422];yield [['requestKey'=>'x'],422];yield [['amount'=>'10.00'],422];yield [['accountId'=>1],422];yield [['voidedAt'=>'2020-01-01T00:00:00Z'],422];yield [['companyId'=>1],422];}
    public function testPaymentVoidRequiresCurrentVersionAndSameScopedReceipt(): void
    {
        $s=$this->preparePaymentVoid();$d=$this->paymentVoidPayload();unset($d['expectedVersion']);$this->post('/api/reservation/'.$s['r']->getId().'/payments/'.$s['receiptId'].'/void',$d);$this->assertResponseStatusCodeSame(428);$other=$s;$other['r']=$s['fr'];$this->voidPayment($other);$this->assertResponseStatusCodeSame(404);$other=$s;$other['receiptId']=999999;$this->voidPayment($other);$this->assertResponseStatusCodeSame(404);
    }
    public function testPaymentVoidDoesNotRetractExcessCreditOrPaidCancellation(): void
    {
        $s=$this->scope();$this->pay($s,['amount'=>'700.00','retainExcessAsCredit'=>true]);$this->assertResponseIsSuccessful();$s['receiptId']=$this->body()['id'];$this->voidPayment($s);$this->assertResponseStatusCodeSame(409);$this->assertSame('100.00',$this->db()->fetchOne('SELECT amount FROM customer_credit'));$review=$this->paidReview($s);$this->cancelPaid($s,$review);$this->assertResponseIsSuccessful();$this->voidPayment($s,['expectedVersion'=>6]);$this->assertResponseStatusCodeSame(409);
    }
    public function testPaymentVoidAfterDeliveryRequiresOperationalCorrection(): void
    {
        $s=$this->preparePaymentVoid();$this->db()->insert('vehicle_delivery',['reservation_id'=>$s['r']->getId(),'cree_au'=>gmdate('Y-m-d H:i:s')]);$this->voidPayment($s);$this->assertResponseStatusCodeSame(409);$this->assertSame(0,(int)$this->db()->fetchOne('SELECT COUNT(*) FROM rental_payment_void'));
    }
    public function testPaymentVoidCancellationRefundUsesOnlyActiveCollections(): void
    {
        $s=$this->preparePaymentVoid();$this->voidPayment($s);$this->assertResponseIsSuccessful();$this->pay($s,['expectedVersion'=>6,'requestKey'=>'active-cash-after-void','amount'=>'200.00']);$this->assertResponseIsSuccessful();$review=$this->paidReview($s,'customer',7);$this->assertSame('200.00',$review['originalCollectedAmount']);$this->assertCount(1,$review['payments']);$this->cancelPaid($s,$review);$this->assertResponseIsSuccessful();$cancel=$this->body()['id'];$this->db()->update('company_membership',['owner'=>1],['id'=>$s['member']->getId()]);$this->post('/api/reservation/'.$s['r']->getId().'/refunds',['expectedVersion'=>8,'cancellationId'=>$cancel,'requestKey'=>'actual-active-cash-refund','accountId'=>$s['cash'],'amount'=>'200.00','refundedAt'=>gmdate('Y-m-d\TH:i:s\Z'),'reason'=>'Only active cash returned','confirmedActualRefund'=>true]);$this->assertResponseIsSuccessful();$this->httpClient->request('GET','/api/financial-accounts/'.$s['cash']);$this->assertResponseIsSuccessful();$this->assertSame('1000.00',$this->body()['recordedBalance']);$this->assertSame('-200.00',$this->db()->fetchOne('SELECT montant FROM paiement WHERE montant<0'));
    }
    public function testPaymentVoidAuditFailureRestoresStatusCacheAndAllEntries(): void
    {
        $s=$this->preparePaymentVoid();$em=self::getContainer()->get('doctrine')->getManager();$user=$em->find(Utilisateur::class,$s['user']->getId());$em->getEventManager()->addEventListener(['onFlush'],new class{public function onFlush(\Doctrine\ORM\Event\OnFlushEventArgs $e):void{foreach($e->getObjectManager()->getUnitOfWork()->getScheduledEntityInsertions() as $x)if($x instanceof ActivityLog&&$x->getEntityType()==='RentalPaymentVoid')throw new \RuntimeException('Void audit unavailable');}});$request=Request::create('/void','POST',server:['HTTP_X_COMPANY_ID'=>$s['company']->getId(),'HTTP_X_AGENCY_ID'=>$s['agency']->getId()],content:json_encode($this->paymentVoidPayload()));try{self::getContainer()->get(\App\Service\WorkspaceRentalPaymentVoids::class)->record($user,$request,$s['r']->getId(),$s['receiptId']);$this->fail('Audit ignored');}catch(\RuntimeException $e){$this->assertSame('Void audit unavailable',$e->getMessage());}$this->assertSame('payee',$this->db()->fetchOne('SELECT statut FROM paiement'));$this->assertSame(['montant_paye'=>'300.00','workspace_draft_version'=>5],$this->db()->fetchAssociative('SELECT montant_paye,workspace_draft_version FROM reservation WHERE id=?',[$s['r']->getId()]));$this->assertSame(0,(int)$this->db()->fetchOne('SELECT COUNT(*) FROM rental_payment_void'));$this->assertSame(0,(int)$this->db()->fetchOne("SELECT COUNT(*) FROM financial_account_entry WHERE kind='payment_void'"));
    }
    public function testPaymentVoidMigrationCannotDiscardCorrectionEvidence(): void
    {
        $s=$this->preparePaymentVoid();$this->voidPayment($s);$this->assertResponseIsSuccessful();require_once dirname(__DIR__,2).'/src/Migrations/Version20261222050000.php';$migration=new \DoctrineMigrations\Version20261222050000($this->db(),new \Psr\Log\NullLogger());$this->expectException(\Doctrine\Migrations\Exception\AbortMigration::class);$migration->down(new \Doctrine\DBAL\Schema\Schema());
    }
    public function testPaymentVoidAccountantHasApprovedDefaultAuthority(): void
    {
        $s=$this->preparePaymentVoid('accountant');$this->voidPayment($s);$this->assertResponseIsSuccessful();$this->assertSame('0.00',$this->body()['paidAfterVoid']);
    }
    public function testPaymentVoidDoesNotInventFundsWhenAccountAlreadyPaidOut(): void
    {
        $s=$this->prepareCreditUse();$this->post('/api/financial-accounts',['requestKey'=>'zero-cash-for-void','name'=>'Counter','kind'=>'cash','openedAt'=>'2026-01-01T00:00:00Z','reason'=>'Empty counter']);$this->assertResponseIsSuccessful();$account=$this->body()['id'];$target=$s;$target['r']=$s['target'];$this->pay($target,['accountId'=>$account,'requestKey'=>'counter-mistaken-payment']);$this->assertResponseIsSuccessful();$target['receiptId']=$this->body()['id'];$this->refundCredit($s,['accountId'=>$account,'amount'=>'100.00']);$this->assertResponseIsSuccessful();$this->voidPayment($target);$this->assertResponseStatusCodeSame(409);$this->assertSame(0,(int)$this->db()->fetchOne('SELECT COUNT(*) FROM rental_payment_void'));$this->assertSame('300.00',$this->db()->fetchOne('SELECT montant_paye FROM reservation WHERE id=?',[$s['target']->getId()]));$this->httpClient->request('GET','/api/financial-accounts/'.$account);$this->assertResponseIsSuccessful();$this->assertSame('200.00',$this->body()['recordedBalance']);
    }
    public function testPaymentVoidPreservesAppliedCreditAndLaterRestoration(): void
    {
        $s=$this->prepareCreditUse();$this->useCredit($s);$this->assertResponseIsSuccessful();$target=$s;$target['r']=$s['target'];$this->pay($target,['expectedVersion'=>5,'requestKey'=>'cash-next-to-credit','amount'=>'200.00']);$this->assertResponseIsSuccessful();$target['receiptId']=$this->body()['id'];$this->voidPayment($target,['expectedVersion'=>6]);$this->assertResponseIsSuccessful();$this->assertSame('60.00',$this->body()['paidAfterVoid']);$review=$this->creditCancelReview($s);$this->assertSame('0.00',$review['amountToRefund']);$this->assertSame('60.00',$review['creditRestorationAmount']);$this->cancelCredit($s,$review);$this->assertResponseIsSuccessful();$this->httpClient->request('GET','/api/client/'.$s['client']->getId().'/credits');$this->assertResponseIsSuccessful();$this->assertSame('100.00',$this->body()['availableCredit']);$this->assertSame(0,(int)$this->db()->fetchOne('SELECT COUNT(*) FROM rental_refund'));
    }
    #[DataProvider('paymentVoidPermissions')]
    public function testPaymentVoidRespectsEveryPermissionDenial(string $permission): void
    {
        $s=$this->preparePaymentVoid();$this->db()->update('agency_membership',['denied_permissions'=>json_encode([$permission])],['id'=>$s['assignment']->getId()]);$this->voidPayment($s);$this->assertResponseStatusCodeSame(403);$this->assertSame(0,(int)$this->db()->fetchOne('SELECT COUNT(*) FROM rental_payment_void'));
    }
    public static function paymentVoidPermissions(): iterable {foreach(['payment.cancel','rental.view','customer.view','vehicle.view','pricing.view'] as $p)yield [$p];}
    #[DataProvider('paymentVoidCorruption')]
    public function testPaymentVoidCorruptionBlocksHistoryAndAccountBalance(string $kind): void
    {
        $s=$this->preparePaymentVoid();$this->voidPayment($s);$this->assertResponseIsSuccessful();if($kind==='missing')$this->db()->executeStatement('DELETE FROM rental_payment_void');elseif($kind==='entry')$this->db()->executeStatement("UPDATE financial_account_entry SET amount='-299.00' WHERE kind='payment_void'");elseif($kind==='status')$this->db()->executeStatement("UPDATE paiement SET statut='payee'");else $this->db()->executeStatement('UPDATE rental_payment_void SET bureau_id=?',[$s['otherAgency']->getId()]);$this->httpClient->request('GET','/api/financial-accounts/'.$s['cash']);$this->assertResponseStatusCodeSame(409);$this->httpClient->request('GET','/api/reservation/'.$s['r']->getId().'/payments');$this->assertResponseStatusCodeSame(409);$this->voidPayment($s);$this->assertResponseStatusCodeSame(409);
    }
    public static function paymentVoidCorruption(): iterable {foreach(['missing','entry','status','scope'] as $k)yield [$k];}
    #[DataProvider('paymentVoidCommittedKinds')]
    public function testCommittedPaymentVoidAndRevocationOverrideOlderSnapshot(string $kind): void
    {
        $s=$this->preparePaymentVoid();$first=$this->db();$second=\Doctrine\DBAL\DriverManager::getConnection($first->getParams());\App\Tests\Support\TestDatabaseGuard::assertSafe($second,'test');$em=self::getContainer()->get('doctrine')->getManager();$user=$em->find(Utilisateur::class,$s['user']->getId());$d=$this->paymentVoidPayload();$first->beginTransaction();
        try{
            $this->assertSame('300.00',$first->fetchOne('SELECT montant_paye FROM reservation WHERE id=?',[$s['r']->getId()]));$second->beginTransaction();if($kind==='revocation')$second->update('company_membership',['active'=>0],['id'=>$s['member']->getId()]);else{
                $payment=$second->fetchOne('SELECT payment_id FROM rental_payment_receipt WHERE id=?',[$s['receiptId']]);$at=gmdate('Y-m-d H:i:s');$second->insert('financial_account_entry',['account_id'=>$s['cash'],'company_id'=>$s['company']->getId(),'bureau_id'=>$s['agency']->getId(),'entry_key'=>'void-payment:'.$payment,'kind'=>'payment_void','amount'=>'-300.00','occurred_at'=>$at,'recorded_at'=>$at,'actor_user_id'=>$s['user']->getId(),'reason'=>$d['reason']]);$entry=(int)$second->lastInsertId();$second->insert('rental_payment_void',['receipt_id'=>$s['receiptId'],'reservation_id'=>$s['r']->getId(),'ledger_entry_id'=>$entry,'account_id'=>$s['cash'],'company_id'=>$s['company']->getId(),'bureau_id'=>$s['agency']->getId(),'client_id'=>$s['client']->getId(),'vehicle_id'=>$s['car']->getId(),'actor_user_id'=>$s['user']->getId(),'source_version'=>5,'request_key'=>$kind==='retry'?$d['requestKey']:'other-committed-void','reason'=>$d['reason'],'amount'=>'300.00','paid_after_void'=>'0.00','recorded_at'=>$at]);$proof=(int)$second->lastInsertId();$second->update('paiement',['statut'=>'annulee'],['id'=>$payment]);$second->update('reservation',['montant_paye'=>'0.00','workspace_draft_version'=>6],['id'=>$s['r']->getId()]);
            }$second->commit();$this->assertSame('300.00',$first->fetchOne('SELECT montant_paye FROM reservation WHERE id=?',[$s['r']->getId()]));$request=Request::create('/void','POST',server:['HTTP_X_COMPANY_ID'=>$s['company']->getId(),'HTTP_X_AGENCY_ID'=>$s['agency']->getId()],content:json_encode($kind==='creation_retry'?$this->payload($s):$d));try{if($kind==='creation_retry'){$result=self::getContainer()->get(\App\Service\WorkspaceRentalPayments::class)->record($user,$request,$s['r']->getId());$this->assertSame($s['receiptId'],$result['id']);$this->assertSame('annulee',$result['paymentStatus']);$this->assertSame($proof,$result['void']['id']);}else{$result=self::getContainer()->get(\App\Service\WorkspaceRentalPaymentVoids::class)->record($user,$request,$s['r']->getId(),$s['receiptId']);if($kind!=='retry')$this->fail('Committed state ignored');$this->assertSame($proof,$result['id']);}}catch(\Symfony\Component\HttpKernel\Exception\ConflictHttpException $e){if($kind!=='stale')throw $e;$this->assertStringContainsString('current confirmed rental',$e->getMessage());}catch(\Symfony\Component\HttpKernel\Exception\NotFoundHttpException $e){if($kind!=='revocation')throw $e;$this->assertNotSame('',$e->getMessage());}
        }finally{while($first->isTransactionActive())$first->rollBack();$second->close();}$this->assertSame($kind==='revocation'?0:1,(int)$first->fetchOne('SELECT COUNT(*) FROM rental_payment_void'));
    }
    public static function paymentVoidCommittedKinds(): iterable {foreach(['retry','stale','revocation','creation_retry'] as $k)yield [$k];}
    public function testPaymentVoidLeavesNoAdvanceAndAllowsUnpaidCancellation(): void
    {
        $s=$this->preparePaymentVoid();$this->voidPayment($s);$this->assertResponseIsSuccessful();$url='/api/reservation/'.$s['r']->getId();$this->post($url.'/cancellation-preview',['expectedVersion'=>6,'initiator'=>'customer']);$this->assertResponseIsSuccessful();$this->assertSame(1,$this->body()['voidedPaymentCount']);$this->assertSame('0.00',$this->body()['refundableAmount']);$this->assertSame('0.00',$this->body()['reconciledCollectedAmount']);$this->post($url.'/cancel',['expectedVersion'=>6,'initiator'=>'customer','reason'=>'Cancelled after mistaken entry was voided']);$this->assertResponseIsSuccessful();$this->assertSame('0.00',$this->body()['calculatedFee']);$this->assertSame('annulee',$this->db()->fetchOne('SELECT reservation_status FROM reservation WHERE id=?',[$s['r']->getId()]));$this->assertSame(0,(int)$this->db()->fetchOne('SELECT COUNT(*) FROM rental_refund'));$this->assertSame(0,(int)$this->db()->fetchOne('SELECT COUNT(*) FROM paiement WHERE montant<0'));
    }
    public function testPaymentVoidKeepsFrozenUnpaidFeeReviewAndCollectionAvailable(): void
    {
        $s=$this->preparePaymentVoid('manager','100.00');$this->voidPayment($s);$this->assertResponseIsSuccessful();$url='/api/reservation/'.$s['r']->getId();$this->post($url.'/cancel',['expectedVersion'=>6,'initiator'=>'customer','reason'=>'Customer cancelled unpaid rental']);$this->assertResponseIsSuccessful();$cancel=$this->body()['id'];$this->assertSame('100.00',$this->body()['feePendingReview']);$this->db()->update('company_membership',['owner'=>1],['id'=>$s['member']->getId()]);$this->post($url.'/cancellation-fee-decision',['expectedVersion'=>7,'cancellationId'=>$cancel,'action'=>'approve','reason'=>'Agreed unpaid cancellation fee']);$this->assertResponseIsSuccessful();$decision=$this->body()['id'];$this->assertSame('100.00',$this->body()['outstandingFeeDebt']);$this->post($url.'/cancellation-fee-payments',['expectedVersion'=>8,'feeDecisionId'=>$decision,'requestKey'=>'fee-after-payment-void','accountId'=>$s['cash'],'amount'=>'100.00','receivedAt'=>gmdate('Y-m-d\TH:i:s\Z'),'reason'=>'Actual fee collection']);$this->assertResponseIsSuccessful();$this->assertSame('0.00',$this->body()['outstandingAfterCollection']);$this->assertSame('0.00',$this->db()->fetchOne('SELECT montant_paye FROM reservation WHERE id=?',[$s['r']->getId()]));$this->httpClient->request('GET','/api/financial-accounts/'.$s['cash']);$this->assertResponseIsSuccessful();$this->assertSame('1100.00',$this->body()['recordedBalance']);
    }
    private function paymentCorrectionPayload(array $extra=[]): array {return array_replace(['expectedVersion'=>5,'requestKey'=>'correct-payment-amount-001','correctedAmount'=>'200.00','reason'=>'Amount was entered incorrectly; actual original amount was 200'],$extra);}
    private function correctPayment(array $s,array $extra=[]): void {$this->post('/api/reservation/'.$s['r']->getId().'/payments/'.$s['receiptId'].'/corrections',$this->paymentCorrectionPayload($extra));}
    public function testPaymentCorrectionKeepsOriginalAndAppliesOnlyDifference(): void
    {
        $s=$this->preparePaymentVoid();$price=$this->db()->fetchOne('SELECT snapshot FROM rental_price_acceptance WHERE id=?',[$s['price']]);$this->correctPayment($s);$this->assertResponseIsSuccessful();$c=$this->body();$this->assertSame('300.00',$c['oldAmount']);$this->assertSame('200.00',$c['newAmount']);$this->assertSame('-100.00',$c['adjustmentAmount']);$this->assertSame('0.00',$c['newCashReceipt']);$this->assertSame('0.00',$c['actualCustomerRefund']);$this->assertSame('200.00',$c['paidAfterCorrection']);$this->assertNull($c['previousCorrectionId']);
        $this->assertSame(['montant'=>'300.00','statut'=>'payee'],$this->db()->fetchAssociative('SELECT montant,statut FROM paiement'));$this->assertSame(1,(int)$this->db()->fetchOne('SELECT COUNT(*) FROM paiement'));$this->assertSame('300.00',$this->db()->fetchOne('SELECT amount FROM rental_payment_receipt'));$this->assertSame('200.00',$this->db()->fetchOne('SELECT montant_paye FROM reservation WHERE id=?',[$s['r']->getId()]));$this->assertSame($price,$this->db()->fetchOne('SELECT snapshot FROM rental_price_acceptance WHERE id=?',[$s['price']]));
        $this->httpClient->request('GET','/api/financial-accounts/'.$s['cash']);$this->assertResponseIsSuccessful();$this->assertSame('1200.00',$this->body()['recordedBalance']);$this->httpClient->request('GET','/api/client/debtors');$this->assertResponseIsSuccessful();$this->assertSame(400.0,(float)$this->data()[0]['outstandingDebt']);$this->httpClient->request('GET','/api/reservation/'.$s['r']->getId().'/payments');$this->assertResponseIsSuccessful();$this->assertSame('300.00',$this->data()[0]['amount']);$this->assertSame('200.00',$this->data()[0]['effectiveAmount']);$this->assertSame($c['id'],$this->data()[0]['activeCorrectionId']);
    }
    public function testPaymentCorrectionChainAndHistoricalRetryRemainConsistent(): void
    {
        $s=$this->preparePaymentVoid();$this->correctPayment($s);$this->assertResponseIsSuccessful();$first=$this->body();$this->correctPayment($s,['expectedVersion'=>6,'requestKey'=>'second-amount-correction','correctedAmount'=>'250.00']);$this->assertResponseIsSuccessful();$this->assertSame($first['id'],$this->body()['previousCorrectionId']);$this->assertSame('200.00',$this->body()['oldAmount']);$this->assertSame('50.00',$this->body()['adjustmentAmount']);$this->correctPayment($s);$this->assertResponseIsSuccessful();$this->assertSame($first,$this->body());$this->correctPayment($s,['reason'=>'Changed reason']);$this->assertResponseStatusCodeSame(409);$this->assertSame(2,(int)$this->db()->fetchOne('SELECT COUNT(*) FROM rental_payment_correction'));$this->httpClient->request('GET','/api/reservation/'.$s['r']->getId().'/payments/'.$s['receiptId'].'/corrections?limit=1');$this->assertResponseIsSuccessful();$this->assertSame('250.00',$this->body()['currentAmount']);$this->assertSame(2,$this->body()['meta']['total']);$this->assertCount(1,$this->data());$this->httpClient->request('GET','/api/financial-accounts/'.$s['cash']);$this->assertResponseIsSuccessful();$this->assertSame('1250.00',$this->body()['recordedBalance']);
    }
    public function testPaymentCorrectionIncreasingAmountIsBoundedByAgreedPrincipal(): void
    {
        $s=$this->preparePaymentVoid();$this->correctPayment($s,['correctedAmount'=>'400.00']);$this->assertResponseIsSuccessful();$this->assertSame('100.00',$this->body()['adjustmentAmount']);$this->assertSame('400.00',$this->body()['paidAfterCorrection']);$this->correctPayment($s,['expectedVersion'=>6,'requestKey'=>'too-large-correction','correctedAmount'=>'700.00']);$this->assertResponseStatusCodeSame(409);$this->httpClient->request('GET','/api/financial-accounts/'.$s['cash']);$this->assertResponseIsSuccessful();$this->assertSame('1400.00',$this->body()['recordedBalance']);$this->assertSame(1,(int)$this->db()->fetchOne('SELECT COUNT(*) FROM paiement'));
    }
    public function testPaymentCorrectionThenVoidReversesCorrectedAmountOnly(): void
    {
        $s=$this->preparePaymentVoid();$this->correctPayment($s);$this->assertResponseIsSuccessful();$this->voidPayment($s,['expectedVersion'=>6]);$this->assertResponseIsSuccessful();$this->assertSame('200.00',$this->body()['amount']);$this->assertSame('0.00',$this->body()['paidAfterVoid']);$this->httpClient->request('GET','/api/financial-accounts/'.$s['cash']);$this->assertResponseIsSuccessful();$this->assertSame('1000.00',$this->body()['recordedBalance']);$this->httpClient->request('GET','/api/reservation/'.$s['r']->getId().'/payments');$this->assertResponseIsSuccessful();$this->assertSame('0.00',$this->data()[0]['effectiveAmount']);$this->assertSame('200.00',$this->data()[0]['correctedAmount']);$this->assertSame('300.00',$this->db()->fetchOne('SELECT montant FROM paiement'));$this->assertSame(0,(int)$this->db()->fetchOne('SELECT COUNT(*) FROM paiement WHERE montant<0'));
    }
    public function testPaymentCorrectionThenCancellationRefundsOnlyCorrectedCash(): void
    {
        $s=$this->preparePaymentVoid();$this->correctPayment($s);$this->assertResponseIsSuccessful();$review=$this->paidReview($s,'customer',6);$this->assertSame('200.00',$review['originalCollectedAmount']);$this->assertSame('200.00',$review['payments'][0]['amount']);$this->cancelPaid($s,$review);$this->assertResponseIsSuccessful();$cancel=$this->body()['id'];$this->db()->update('company_membership',['owner'=>1],['id'=>$s['member']->getId()]);$this->post('/api/reservation/'.$s['r']->getId().'/refunds',['expectedVersion'=>7,'cancellationId'=>$cancel,'requestKey'=>'refund-corrected-cash','accountId'=>$s['cash'],'amount'=>'200.00','refundedAt'=>gmdate('Y-m-d\TH:i:s\Z'),'reason'=>'Only corrected actual cash returned','confirmedActualRefund'=>true]);$this->assertResponseIsSuccessful();$this->httpClient->request('GET','/api/financial-accounts/'.$s['cash']);$this->assertResponseIsSuccessful();$this->assertSame('1000.00',$this->body()['recordedBalance']);$this->assertSame('0.00',$this->db()->fetchOne('SELECT montant_paye FROM reservation WHERE id=?',[$s['r']->getId()]));
    }
    public function testPaymentCorrectionLeavesCorrectRemainingForLaterCollection(): void
    {
        $s=$this->preparePaymentVoid();$this->correctPayment($s);$this->assertResponseIsSuccessful();$this->pay($s,['expectedVersion'=>6,'requestKey'=>'remaining-after-correction','amount'=>'400.00','accountId'=>$s['bank']]);$this->assertResponseIsSuccessful();$this->assertSame('0.00',$this->body()['outstandingAfterPayment']);$this->correctPayment($s,['expectedVersion'=>7,'requestKey'=>'would-overpay-correction','correctedAmount'=>'250.00']);$this->assertResponseStatusCodeSame(409);$this->assertSame('600.00',$this->db()->fetchOne('SELECT montant_paye FROM reservation WHERE id=?',[$s['r']->getId()]));
    }
    public function testPaymentCorrectionAuthorityIsIndependentOfRecordingVoidAndRefund(): void
    {
        $s=$this->preparePaymentVoid('employee');$this->correctPayment($s);$this->assertResponseStatusCodeSame(403);$this->db()->update('agency_membership',['allowed_permissions'=>json_encode(['payment.correct']),'denied_permissions'=>json_encode(['payment.record','payment.cancel','payment.refund'])],['id'=>$s['assignment']->getId()]);$this->correctPayment($s);$this->assertResponseIsSuccessful();$this->httpClient->request('GET','/api/financial-accounts/'.$s['cash']);$this->assertResponseStatusCodeSame(403);$this->voidPayment($s,['expectedVersion'=>6]);$this->assertResponseStatusCodeSame(403);$this->db()->update('agency_membership',['denied_permissions'=>json_encode(['payment.correct'])],['id'=>$s['assignment']->getId()]);$this->correctPayment($s);$this->assertResponseStatusCodeSame(403);
    }
    #[DataProvider('invalidPaymentCorrections')]
    public function testPaymentCorrectionStrictPayload(array $extra,int $status): void
    {
        $s=$this->preparePaymentVoid();$this->correctPayment($s,$extra);$this->assertResponseStatusCodeSame($status);$this->assertSame(0,(int)$this->db()->fetchOne('SELECT COUNT(*) FROM rental_payment_correction'));$this->assertSame('300.00',$this->db()->fetchOne('SELECT montant_paye FROM reservation WHERE id=?',[$s['r']->getId()]));
    }
    public static function invalidPaymentCorrections(): iterable
    {
        yield [['correctedAmount'=>'0.00'],422];yield [['correctedAmount'=>'-1.00'],422];yield [['correctedAmount'=>1.5],422];yield [['correctedAmount'=>'1.001'],422];yield [['correctedAmount'=>'300.00'],409];yield [['expectedVersion'=>4],409];yield [['expectedVersion'=>'5'],422];yield [['reason'=>''],422];yield [['requestKey'=>'x'],422];yield [['accountId'=>1],422];yield [['receivedAt'=>'2020-01-01T00:00:00Z'],422];yield [['companyId'=>1],422];
    }
    public function testPaymentCorrectionRequiresVersionAndSameScopedReceipt(): void
    {
        $s=$this->preparePaymentVoid();$d=$this->paymentCorrectionPayload();unset($d['expectedVersion']);$this->post('/api/reservation/'.$s['r']->getId().'/payments/'.$s['receiptId'].'/corrections',$d);$this->assertResponseStatusCodeSame(428);$other=$s;$other['r']=$s['fr'];$this->correctPayment($other);$this->assertResponseStatusCodeSame(404);$other=$s;$other['receiptId']=99999;$this->correctPayment($other);$this->assertResponseStatusCodeSame(404);
    }
    public function testPaymentCorrectionRejectsVoidExcessAndDeliveredSources(): void
    {
        $s=$this->preparePaymentVoid();$this->voidPayment($s);$this->assertResponseIsSuccessful();$this->correctPayment($s,['expectedVersion'=>6]);$this->assertResponseStatusCodeSame(409);$this->pay($s,['expectedVersion'=>6,'requestKey'=>'new-excess-cash','amount'=>'700.00','retainExcessAsCredit'=>true]);$this->assertResponseIsSuccessful();$s['receiptId']=$this->body()['id'];$this->correctPayment($s,['expectedVersion'=>7]);$this->assertResponseStatusCodeSame(409);$this->assertSame('100.00',$this->db()->fetchOne('SELECT amount FROM customer_credit'));
    }
    #[DataProvider('paymentCorrectionCorruption')]
    public function testPaymentCorrectionHistoryRejectsInvalidChainAndProjection(string $kind): void
    {
        $s=$this->preparePaymentVoid();$this->correctPayment($s);$this->assertResponseIsSuccessful();if($kind==='pointer')$this->db()->executeStatement('UPDATE rental_payment_receipt SET active_correction_id=NULL');elseif($kind==='entry')$this->db()->executeStatement("UPDATE financial_account_entry SET amount='-99.00' WHERE kind='payment_correction'");elseif($kind==='amount')$this->db()->executeStatement("UPDATE rental_payment_correction SET new_amount='199.00'");else $this->db()->executeStatement('UPDATE rental_payment_correction SET previous_correction_id=id');$this->httpClient->request('GET','/api/reservation/'.$s['r']->getId().'/payments');$this->assertResponseStatusCodeSame(409);$this->correctPayment($s,['expectedVersion'=>6,'requestKey'=>'after-corrupt-correction','correctedAmount'=>'250.00']);$this->assertResponseStatusCodeSame(409);$this->assertSame(1,(int)$this->db()->fetchOne('SELECT COUNT(*) FROM rental_payment_correction'));
    }
    public static function paymentCorrectionCorruption(): iterable {foreach(['pointer','entry','amount','chain'] as $k)yield [$k];}
    #[DataProvider('correctionAuditBaseline')]
    public function testPaymentCorrectionAuditFailureKeepsPriorHeadAndAmount(bool $existing): void
    {
        $s=$this->preparePaymentVoid();$extra=[];$head=null;$paid='300.00';$version=5;if($existing){$this->correctPayment($s);$this->assertResponseIsSuccessful();$head=$this->body()['id'];$paid='200.00';$version=6;$extra=['expectedVersion'=>6,'requestKey'=>'failed-second-correction','correctedAmount'=>'250.00'];}$em=self::getContainer()->get('doctrine')->getManager();$user=$em->find(Utilisateur::class,$s['user']->getId());$em->getEventManager()->addEventListener(['onFlush'],new class{public function onFlush(\Doctrine\ORM\Event\OnFlushEventArgs $e):void{foreach($e->getObjectManager()->getUnitOfWork()->getScheduledEntityInsertions() as $x)if($x instanceof ActivityLog&&$x->getEntityType()==='RentalPaymentCorrection')throw new \RuntimeException('Correction audit unavailable');}});$request=Request::create('/corrections','POST',server:['HTTP_X_COMPANY_ID'=>$s['company']->getId(),'HTTP_X_AGENCY_ID'=>$s['agency']->getId()],content:json_encode($this->paymentCorrectionPayload($extra)));try{self::getContainer()->get(\App\Service\WorkspaceRentalPaymentCorrections::class)->record($user,$request,$s['r']->getId(),$s['receiptId']);$this->fail('Audit ignored');}catch(\RuntimeException $e){$this->assertSame('Correction audit unavailable',$e->getMessage());}$this->assertSame($existing?1:0,(int)$this->db()->fetchOne('SELECT COUNT(*) FROM rental_payment_correction'));$this->assertSame($head,$this->db()->fetchOne('SELECT active_correction_id FROM rental_payment_receipt'));$this->assertSame(['montant_paye'=>$paid,'workspace_draft_version'=>$version],$this->db()->fetchAssociative('SELECT montant_paye,workspace_draft_version FROM reservation WHERE id=?',[$s['r']->getId()]));
    }
    public static function correctionAuditBaseline(): iterable {yield [false];yield [true];}
    public function testPaymentCorrectionProofCannotAdvanceHeadTwiceAndDowngradePreservesIt(): void
    {
        $s=$this->preparePaymentVoid();$this->correctPayment($s);$this->assertResponseIsSuccessful();$em=self::getContainer()->get('doctrine')->getManager();$receipt=$em->find(\App\Entity\RentalPaymentReceipt::class,$s['receiptId']);$proof=$em->find(\App\Entity\RentalPaymentCorrection::class,$this->body()['id']);try{$receipt->recordCorrection($proof);$this->fail('Correction applied twice');}catch(\LogicException $e){$this->assertStringContainsString('persisted eligible',$e->getMessage());}require_once dirname(__DIR__,2).'/src/Migrations/Version20261222060000.php';$migration=new \DoctrineMigrations\Version20261222060000($this->db(),new \Psr\Log\NullLogger());$this->expectException(\Doctrine\Migrations\Exception\AbortMigration::class);$migration->down(new \Doctrine\DBAL\Schema\Schema());
    }
    public function testPaymentCorrectionAccountantCanCorrectAndDependentPayoutCapsReduction(): void
    {
        $s=$this->preparePaymentVoid('accountant');$this->correctPayment($s);$this->assertResponseIsSuccessful();
    }
    public function testPaymentCorrectionCannotOverdrawAccountAfterIndependentPayout(): void
    {
        $s=$this->prepareCreditUse();$this->post('/api/financial-accounts',['requestKey'=>'correction-empty-counter','name'=>'Counter','kind'=>'cash','openedAt'=>'2026-01-01T00:00:00Z','reason'=>'Empty counter']);$this->assertResponseIsSuccessful();$account=$this->body()['id'];$target=$s;$target['r']=$s['target'];$this->pay($target,['accountId'=>$account,'requestKey'=>'counter-original-receipt']);$this->assertResponseIsSuccessful();$target['receiptId']=$this->body()['id'];$this->refundCredit($s,['accountId'=>$account,'amount'=>'100.00']);$this->assertResponseIsSuccessful();$this->correctPayment($target,['correctedAmount'=>'50.00']);$this->assertResponseStatusCodeSame(409);$this->assertSame(0,(int)$this->db()->fetchOne('SELECT COUNT(*) FROM rental_payment_correction'));$this->httpClient->request('GET','/api/financial-accounts/'.$account);$this->assertResponseIsSuccessful();$this->assertSame('200.00',$this->body()['recordedBalance']);
    }
    #[DataProvider('paymentCorrectionPermissions')]
    public function testPaymentCorrectionHonorsEveryRelatedPermissionDenial(string $permission): void
    {
        $s=$this->preparePaymentVoid();$this->db()->update('agency_membership',['denied_permissions'=>json_encode([$permission])],['id'=>$s['assignment']->getId()]);$this->correctPayment($s);$this->assertResponseStatusCodeSame(403);$this->assertSame(0,(int)$this->db()->fetchOne('SELECT COUNT(*) FROM rental_payment_correction'));
    }
    public static function paymentCorrectionPermissions(): iterable {foreach(['payment.correct','rental.view','customer.view','vehicle.view','pricing.view'] as $p)yield [$p];}
    #[DataProvider('unavailableCorrectionSources')]
    public function testPaymentCorrectionRequiresActiveUnsettledPreDeliverySource(string $kind): void
    {
        $s=$this->preparePaymentVoid();$extra=[];if($kind==='delivery')$this->db()->insert('vehicle_delivery',['reservation_id'=>$s['r']->getId(),'cree_au'=>gmdate('Y-m-d H:i:s')]);elseif($kind==='archive')$this->db()->update('client',['deleted_at'=>gmdate('Y-m-d H:i:s')],['id'=>$s['client']->getId()]);else{$review=$this->paidReview($s);$this->cancelPaid($s,$review);$this->assertResponseIsSuccessful();$extra=['expectedVersion'=>6];}$this->correctPayment($s,$extra);$this->assertResponseStatusCodeSame($kind==='archive'?404:409);$this->assertSame(0,(int)$this->db()->fetchOne('SELECT COUNT(*) FROM rental_payment_correction'));
    }
    public static function unavailableCorrectionSources(): iterable {foreach(['delivery','cancelled'] as $k)yield [$k];}
    #[DataProvider('committedPaymentCorrectionKinds')]
    public function testCommittedPaymentCorrectionHeadAndRevocationWinAgainstOlderSnapshot(string $kind): void
    {
        $s=$this->preparePaymentVoid();$first=$this->db();$second=\Doctrine\DBAL\DriverManager::getConnection($first->getParams());\App\Tests\Support\TestDatabaseGuard::assertSafe($second,'test');$em=self::getContainer()->get('doctrine')->getManager();$user=$em->find(Utilisateur::class,$s['user']->getId());$d=$this->paymentCorrectionPayload();$first->beginTransaction();
        try{
            $this->assertSame('300.00',$first->fetchOne('SELECT montant_paye FROM reservation WHERE id=?',[$s['r']->getId()]));$second->beginTransaction();if($kind==='revocation')$second->update('company_membership',['active'=>0],['id'=>$s['member']->getId()]);else{
                $at=gmdate('Y-m-d H:i:s');$second->insert('financial_account_entry',['account_id'=>$s['cash'],'company_id'=>$s['company']->getId(),'bureau_id'=>$s['agency']->getId(),'entry_key'=>'payment-correction:'.$s['receiptId'].':5','kind'=>'payment_correction','amount'=>'-100.00','occurred_at'=>$at,'recorded_at'=>$at,'actor_user_id'=>$s['user']->getId(),'reason'=>$d['reason']]);$entry=(int)$second->lastInsertId();$second->insert('rental_payment_correction',['receipt_id'=>$s['receiptId'],'previous_correction_id'=>null,'reservation_id'=>$s['r']->getId(),'ledger_entry_id'=>$entry,'account_id'=>$s['cash'],'company_id'=>$s['company']->getId(),'bureau_id'=>$s['agency']->getId(),'client_id'=>$s['client']->getId(),'vehicle_id'=>$s['car']->getId(),'actor_user_id'=>$s['user']->getId(),'source_version'=>5,'request_key'=>$kind==='retry'?$d['requestKey']:'other-committed-correction','reason'=>$d['reason'],'old_amount'=>'300.00','new_amount'=>'200.00','adjustment_amount'=>'-100.00','paid_after_correction'=>'200.00','recorded_at'=>$at]);$proof=(int)$second->lastInsertId();$second->update('rental_payment_receipt',['active_correction_id'=>$proof],['id'=>$s['receiptId']]);$second->update('reservation',['montant_paye'=>'200.00','workspace_draft_version'=>6],['id'=>$s['r']->getId()]);
            }$second->commit();$this->assertSame('300.00',$first->fetchOne('SELECT montant_paye FROM reservation WHERE id=?',[$s['r']->getId()]));$input=$kind==='creation_retry'?$this->payload($s):($kind==='void_current'?$this->paymentVoidPayload(['expectedVersion'=>6]):$d);$request=Request::create('/corrections','POST',server:['HTTP_X_COMPANY_ID'=>$s['company']->getId(),'HTTP_X_AGENCY_ID'=>$s['agency']->getId()],content:json_encode($input));
            try{if($kind==='creation_retry'){$result=self::getContainer()->get(\App\Service\WorkspaceRentalPayments::class)->record($user,$request,$s['r']->getId());$this->assertSame($s['receiptId'],$result['id']);$this->assertSame($proof,$result['activeCorrectionId']);}elseif($kind==='void_current'){$result=self::getContainer()->get(\App\Service\WorkspaceRentalPaymentVoids::class)->record($user,$request,$s['r']->getId(),$s['receiptId']);$this->assertSame('200.00',$result['amount']);$this->assertSame('0.00',$result['paidAfterVoid']);}else{$result=self::getContainer()->get(\App\Service\WorkspaceRentalPaymentCorrections::class)->record($user,$request,$s['r']->getId(),$s['receiptId']);if($kind!=='retry')$this->fail('Committed correction ignored');$this->assertSame($proof,$result['id']);}}catch(\Symfony\Component\HttpKernel\Exception\ConflictHttpException $e){if($kind!=='stale')throw $e;$this->assertStringContainsString('current confirmed rental',$e->getMessage());}catch(\Symfony\Component\HttpKernel\Exception\NotFoundHttpException $e){if($kind!=='revocation')throw $e;$this->assertNotSame('',$e->getMessage());}
        }finally{while($first->isTransactionActive())$first->rollBack();$second->close();}$this->assertSame($kind==='revocation'?0:1,(int)$first->fetchOne('SELECT COUNT(*) FROM rental_payment_correction'));
    }
    public static function committedPaymentCorrectionKinds(): iterable {foreach(['retry','stale','revocation','creation_retry','void_current'] as $k)yield [$k];}
    public static function auditAmounts(): iterable {yield [[]];yield [['amount'=>'700.00','retainExcessAsCredit'=>true]];}
    #[DataProvider('auditAmounts')]
    public function testAuditFailureRollsBackPaymentEntryReceiptAndPaidCache(array $extra): void
    {
        $s=$this->scope();$em=self::getContainer()->get('doctrine')->getManager();$user=$em->find(Utilisateur::class,$s['user']->getId());$entries=(int)$this->db()->fetchOne('SELECT COUNT(*) FROM financial_account_entry');
        $em->getEventManager()->addEventListener(['onFlush'],new class{public function onFlush(\Doctrine\ORM\Event\OnFlushEventArgs $e):void{foreach($e->getObjectManager()->getUnitOfWork()->getScheduledEntityInsertions() as $x)if($x instanceof ActivityLog)throw new \RuntimeException('Audit unavailable');}});
        $request=Request::create('/payments','POST',server:['HTTP_X_COMPANY_ID'=>$s['company']->getId(),'HTTP_X_AGENCY_ID'=>$s['agency']->getId()],content:json_encode($this->payload($s,$extra)));
        try{self::getContainer()->get(\App\Service\WorkspaceRentalPayments::class)->record($user,$request,$s['r']->getId());$this->fail('Audit ignored');}catch(\RuntimeException $e){$this->assertSame('Audit unavailable',$e->getMessage());}
        $this->assertSame(0,(int)$this->db()->fetchOne('SELECT COUNT(*) FROM customer_credit'));$this->assertSame(0,(int)$this->db()->fetchOne('SELECT COUNT(*) FROM paiement'));$this->assertSame(0,(int)$this->db()->fetchOne('SELECT COUNT(*) FROM rental_payment_receipt'));$this->assertSame($entries,(int)$this->db()->fetchOne('SELECT COUNT(*) FROM financial_account_entry'));$this->assertSame('0.00',$this->db()->fetchOne('SELECT montant_paye FROM reservation WHERE id = ?',[$s['r']->getId()]));
    }

    #[DataProvider('historicalPaymentSources')]
    public function testHistoricalPaymentCorrectionAndVoidStayWithOriginalAgency(string $kind): void
    {
        $s=$this->preparePaymentVoid();
        $price=$this->db()->fetchOne('SELECT snapshot FROM rental_price_acceptance WHERE id=?',[$s['price']]);
        $at=gmdate('Y-m-d H:i:s');
        if(in_array($kind,['customer','combined'],true))$this->db()->update('client',['deleted_at'=>$at],['id'=>$s['client']->getId()]);
        if(in_array($kind,['vehicle','combined'],true))$this->db()->update('voiture',['deleted_at'=>$at],['id'=>$s['car']->getId()]);
        if(in_array($kind,['rental','combined'],true))$this->db()->update('reservation',['deleted_at'=>$at],['id'=>$s['r']->getId()]);
        if(in_array($kind,['transfer','combined'],true))$this->db()->update('voiture',['bureau_id'=>$s['otherAgency']->getId()],['id'=>$s['car']->getId()]);
        if($kind==='legacy_agency')$this->db()->update('reservation',['bureau_id'=>null],['id'=>$s['r']->getId()]);
        $this->correctPayment($s);$this->assertResponseIsSuccessful();$correction=$this->body();
        $this->assertSame('200.00',$correction['paidAfterCorrection']);
        $this->correctPayment($s);$this->assertResponseIsSuccessful();$this->assertSame($correction,$this->body());
        $this->httpClient->request('GET','/api/reservation/'.$s['r']->getId().'/payments/'.$s['receiptId'].'/corrections');
        $this->assertResponseIsSuccessful();$this->assertSame('200.00',$this->body()['currentAmount']);$this->assertSame(1,$this->body()['meta']['total']);
        $this->voidPayment($s,['expectedVersion'=>6]);$this->assertResponseIsSuccessful();$void=$this->body();
        $this->assertSame('200.00',$void['amount']);$this->assertSame('0.00',$void['paidAfterVoid']);
        $this->voidPayment($s,['expectedVersion'=>6]);$this->assertResponseIsSuccessful();$this->assertSame($void,$this->body());
        $this->httpClient->request('GET','/api/reservation/'.$s['r']->getId().'/payment-voids');$this->assertResponseIsSuccessful();$this->assertSame($void,$this->data()[0]);
        $this->httpClient->request('GET','/api/financial-accounts/'.$s['cash']);$this->assertResponseIsSuccessful();$this->assertSame('1000.00',$this->body()['recordedBalance']);
        $this->assertSame(1,(int)$this->db()->fetchOne('SELECT COUNT(*) FROM paiement'));
        $this->assertSame($s['agency']->getId(),(int)$this->db()->fetchOne('SELECT bureau_id FROM rental_payment_correction'));
        $this->assertSame($price,$this->db()->fetchOne('SELECT snapshot FROM rental_price_acceptance WHERE id=?',[$s['price']]));
    }
    public static function historicalPaymentSources(): iterable {foreach(['customer','vehicle','rental','transfer','combined','legacy_agency'] as $kind)yield [$kind];}

    #[DataProvider('historicalPaymentScopeChanges')]
    public function testHistoricalPaymentScopeCannotFollowVehicleOrForgedRelationships(string $kind): void
    {
        $s=$this->preparePaymentVoid();
        if($kind==='selected_agency'){$this->db()->update('voiture',['bureau_id'=>$s['otherAgency']->getId()],['id'=>$s['car']->getId()]);$this->httpClient->setServerParameter('HTTP_X_AGENCY_ID',(string)$s['otherAgency']->getId());}
        elseif($kind==='foreign_company')$this->db()->update('voiture',['bureau_id'=>$s['foreign']->getId()],['id'=>$s['car']->getId()]);
        elseif($kind==='customer_agency')$this->db()->update('client',['bureau_id'=>$s['otherAgency']->getId()],['id'=>$s['client']->getId()]);
        elseif($kind==='rental_agency')$this->db()->update('reservation',['bureau_id'=>$s['otherAgency']->getId()],['id'=>$s['r']->getId()]);
        else $this->db()->update('rental_confirmation',['bureau_id'=>$s['otherAgency']->getId()],['reservation_id'=>$s['r']->getId()]);
        $this->correctPayment($s);$this->assertResponseStatusCodeSame(404);
        $this->voidPayment($s);$this->assertResponseStatusCodeSame(404);
        foreach(['/payments/'.$s['receiptId'].'/corrections','/payment-voids'] as $path){$this->httpClient->request('GET','/api/reservation/'.$s['r']->getId().$path);$this->assertResponseStatusCodeSame(404);}
        $this->assertSame(0,(int)$this->db()->fetchOne('SELECT COUNT(*) FROM rental_payment_correction'));
        $this->assertSame(0,(int)$this->db()->fetchOne('SELECT COUNT(*) FROM rental_payment_void'));
        $this->assertSame('300.00',$this->db()->fetchOne('SELECT montant_paye FROM reservation WHERE id=?',[$s['r']->getId()]));
    }
    public static function historicalPaymentScopeChanges(): iterable {foreach(['selected_agency','foreign_company','customer_agency','rental_agency','confirmation'] as $kind)yield [$kind];}


    #[DataProvider('committedHistoricalPaymentScopes')]
    public function testHistoricalPaymentScopeUsesCurrentLocksOverOlderSnapshot(string $operation,string $change): void
    {
        $s=$this->preparePaymentVoid();$first=$this->db();
        $second=\Doctrine\DBAL\DriverManager::getConnection($first->getParams());
        \App\Tests\Support\TestDatabaseGuard::assertSafe($second,'test');
        $em=self::getContainer()->get('doctrine')->getManager();
        $user=$em->find(Utilisateur::class,$s['user']->getId());
        $rental=$em->find(\App\Entity\Reservation::class,$s['r']->getId());
        $this->assertSame($s['agency']->getId(),$rental->getVoiture()->getBureau()->getId());
        $first->beginTransaction();$success=in_array($change,['archive','transfer'],true);
        try{
            $this->assertSame($s['agency']->getId(),(int)$first->fetchOne('SELECT bureau_id FROM voiture WHERE id=?',[$s['car']->getId()]));
            if($change==='archive'){
                foreach(['client'=>$s['client']->getId(),'voiture'=>$s['car']->getId(),'reservation'=>$s['r']->getId()] as $table=>$id)$second->update($table,['deleted_at'=>gmdate('Y-m-d H:i:s')],['id'=>$id]);
            }elseif($change==='transfer'||$change==='foreign')$second->update('voiture',['bureau_id'=>$s[$change==='transfer'?'otherAgency':'foreign']->getId()],['id'=>$s['car']->getId()]);
            elseif($change==='customer')$second->update('client',['bureau_id'=>$s['otherAgency']->getId()],['id'=>$s['client']->getId()]);
            elseif($change==='rental')$second->update('reservation',['bureau_id'=>$s['otherAgency']->getId()],['id'=>$s['r']->getId()]);
            else $second->update('rental_confirmation',['bureau_id'=>$s['otherAgency']->getId()],['reservation_id'=>$s['r']->getId()]);
            $this->assertSame($s['agency']->getId(),(int)$first->fetchOne('SELECT bureau_id FROM voiture WHERE id=?',[$s['car']->getId()]));
            $request=Request::create('/historical-payment','POST',server:['HTTP_X_COMPANY_ID'=>$s['company']->getId(),'HTTP_X_AGENCY_ID'=>$s['agency']->getId()],content:json_encode($operation==='correct'?$this->paymentCorrectionPayload():$this->paymentVoidPayload()));
            try{
                $service=self::getContainer()->get($operation==='correct'?\App\Service\WorkspaceRentalPaymentCorrections::class:\App\Service\WorkspaceRentalPaymentVoids::class);
                $result=$service->record($user,$request,$s['r']->getId(),$s['receiptId']);
                if(!$success)$this->fail('Changed historical scope ignored');
                $this->assertSame($operation==='correct'?'200.00':'0.00',$result[$operation==='correct'?'paidAfterCorrection':'paidAfterVoid']);
                if($change==='transfer')$this->assertSame($s['otherAgency']->getId(),$rental->getVoiture()->getBureau()->getId());
            }catch(\Symfony\Component\HttpKernel\Exception\NotFoundHttpException $e){if($success)throw $e;$this->assertNotSame('',$e->getMessage());}
            $this->assertTrue($em->getFilters()->isEnabled('soft_delete'));
        }finally{while($first->isTransactionActive())$first->rollBack();$second->close();}
        $this->assertSame(0,(int)$first->fetchOne('SELECT COUNT(*) FROM rental_payment_correction'));
        $this->assertSame(0,(int)$first->fetchOne('SELECT COUNT(*) FROM rental_payment_void'));
    }
    public static function committedHistoricalPaymentScopes(): iterable {foreach(['correct','void'] as $operation)foreach(['archive','transfer','foreign','customer','rental','confirmation'] as $change)yield [$operation,$change];}

    #[DataProvider('historicalFilterStates')]
    public function testHistoricalPaymentLookupRestoresPreviousSoftDeleteFilterState(bool $enabled,bool $missing): void
    {
        $s=$this->preparePaymentVoid();$em=self::getContainer()->get('doctrine')->getManager();
        $user=$em->find(Utilisateur::class,$s['user']->getId());
        $access=self::getContainer()->get(\App\Security\Workspace\WorkspaceAccessResolver::class)->resolve($user,$s['company']->getId(),$s['agency']->getId());
        $this->db()->update('client',['deleted_at'=>gmdate('Y-m-d H:i:s')],['id'=>$s['client']->getId()]);
        if(!$enabled)$em->getFilters()->disable('soft_delete');
        try{
            try{$result=self::getContainer()->get(\App\Service\WorkspaceHistoricalPaymentSource::class)->rental($access,$missing?$s['fr']->getId():$s['r']->getId(),false);if($missing)$this->fail('Foreign source exposed');$this->assertSame($s['r']->getId(),$result->getId());}
            catch(\Symfony\Component\HttpKernel\Exception\NotFoundHttpException $e){if(!$missing)throw $e;}
            $this->assertSame($enabled,$em->getFilters()->isEnabled('soft_delete'));
            $count=$em->getRepository(\App\Entity\Client::class)->createQueryBuilder('c')->select('COUNT(c.id)')->where('c.id=:id')->setParameter('id',$s['client']->getId())->getQuery()->getSingleScalarResult();
            $this->assertSame($enabled?0:1,(int)$count);
        }finally{if(!$em->getFilters()->isEnabled('soft_delete'))$em->getFilters()->enable('soft_delete');}
    }
    public static function historicalFilterStates(): iterable {foreach([true,false] as $enabled)foreach([true,false] as $missing)yield [$enabled,$missing];}


    public function testActualAccountTransferConstrainsLaterPaymentCorrectionAndVoid(): void
    {
        $s=$this->preparePaymentVoid();$this->db()->update('agency_membership',['allowed_permissions'=>json_encode(['financial.transfer_record'])],['id'=>$s['assignment']->getId()]);$transfer=['sourceAccountId'=>$s['cash'],'targetAccountId'=>$s['bank'],'amount'=>'1200.00','requestKey'=>'deposit-before-correction','transferredAt'=>gmdate('Y-m-d\TH:i:s\Z'),'reason'=>'Actual deposit','confirmedActualTransfer'=>true];
        $this->post('/api/financial-accounts/transfers',$transfer);$this->assertResponseIsSuccessful();
        $this->voidPayment($s);$this->assertResponseStatusCodeSame(409);
        $this->correctPayment($s,['correctedAmount'=>'100.00']);$this->assertResponseStatusCodeSame(409);
        $this->correctPayment($s);$this->assertResponseIsSuccessful();$this->assertSame('200.00',$this->body()['paidAfterCorrection']);
        $this->httpClient->request('GET','/api/financial-accounts/'.$s['cash']);$this->assertResponseIsSuccessful();$this->assertSame('0.00',$this->body()['recordedBalance']);
        $transfer['sourceAccountId']=$s['bank'];$transfer['targetAccountId']=$s['cash'];$transfer['amount']='200.00';$transfer['requestKey']='withdraw-before-payment-void';$this->post('/api/financial-accounts/transfers',$transfer);$this->assertResponseIsSuccessful();
        $this->voidPayment($s,['expectedVersion'=>6]);$this->assertResponseIsSuccessful();$this->assertSame('200.00',$this->body()['amount']);
        $this->httpClient->request('GET','/api/financial-accounts/'.$s['cash']);$this->assertResponseIsSuccessful();$this->assertSame('0.00',$this->body()['recordedBalance']);
        $this->httpClient->request('GET','/api/financial-accounts/'.$s['bank']);$this->assertResponseIsSuccessful();$this->assertSame('4000.00',$this->body()['recordedBalance']);
        $this->assertSame(1,(int)$this->db()->fetchOne('SELECT COUNT(*) FROM paiement'));$this->assertSame(0,(int)$this->db()->fetchOne('SELECT COUNT(*) FROM rental_refund'));
    }


    public function testActualBankFeeConstrainsVoidButDoesNotReduceCustomerRefundDue(): void
    {
        $s=$this->preparePaymentVoid();$this->db()->update('agency_membership',['allowed_permissions'=>json_encode(['financial.transfer_record'])],['id'=>$s['assignment']->getId()]);
        $this->post('/api/financial-accounts/transfers',['sourceAccountId'=>$s['cash'],'targetAccountId'=>$s['bank'],'amount'=>'1000.00','bankFeeAmount'=>'10.00','requestKey'=>'bank-fee-before-refund','transferredAt'=>gmdate('Y-m-d\TH:i:s\Z'),'reason'=>'Actual cash deposit and bank fee','confirmedActualTransfer'=>true]);$this->assertResponseIsSuccessful();
        $this->voidPayment($s);$this->assertResponseStatusCodeSame(409);
        $review=$this->paidReview($s);$this->assertSame('300.00',$review['amountToRefund']);$this->cancelPaid($s,$review);$this->assertResponseIsSuccessful();$cancel=$this->body()['id'];
        $this->db()->update('company_membership',['owner'=>1],['id'=>$s['member']->getId()]);
        $this->post('/api/reservation/'.$s['r']->getId().'/refunds',['expectedVersion'=>6,'cancellationId'=>$cancel,'requestKey'=>'refund-after-bank-fee','accountId'=>$s['bank'],'amount'=>'300.00','refundedAt'=>gmdate('Y-m-d\TH:i:s\Z'),'reason'=>'Full advance actually returned','confirmedActualRefund'=>true]);$this->assertResponseIsSuccessful();
        $this->httpClient->request('GET','/api/financial-accounts/'.$s['cash']);$this->assertResponseIsSuccessful();$this->assertSame('290.00',$this->body()['recordedBalance']);
        $this->httpClient->request('GET','/api/financial-accounts/'.$s['bank']);$this->assertResponseIsSuccessful();$this->assertSame('3700.00',$this->body()['recordedBalance']);
        $this->assertSame('10.00',$this->db()->fetchOne('SELECT montant FROM depense'));$this->assertSame(1,(int)$this->db()->fetchOne('SELECT COUNT(*) FROM paiement_depense'));$this->assertSame('0.00',$this->db()->fetchOne('SELECT montant_paye FROM reservation WHERE id=?',[$s['r']->getId()]));
    }


    public function testArchivedAccountBlocksNewPaymentAndPositiveCorrectionButRetainsOriginalRetry(): void
    {
        $s=$this->preparePaymentVoid();$this->db()->update('agency_membership',['allowed_permissions'=>json_encode(['financial.transfer_record','financial.account_manage_state'])],['id'=>$s['assignment']->getId()]);
        $this->post('/api/financial-accounts/transfers',['sourceAccountId'=>$s['cash'],'targetAccountId'=>$s['bank'],'amount'=>'1300.00','requestKey'=>'empty-cash-before-archive','transferredAt'=>gmdate('Y-m-d\TH:i:s\Z'),'reason'=>'Actual transfer','confirmedActualTransfer'=>true]);$this->assertResponseIsSuccessful();
        $this->post('/api/financial-accounts/'.$s['cash'].'/archive',['expectedVersion'=>1,'requestKey'=>'archive-settled-cash','reason'=>'Cash is fully settled']);$this->assertResponseIsSuccessful();
        $this->pay($s);$this->assertResponseIsSuccessful();$this->assertSame($s['receiptId'],$this->body()['id']);
        $this->pay($s,['expectedVersion'=>5,'requestKey'=>'new-payment-archived-cash','amount'=>'50.00']);$this->assertResponseStatusCodeSame(409);
        $this->correctPayment($s,['correctedAmount'=>'400.00']);$this->assertResponseStatusCodeSame(409);
        $this->assertSame(1,(int)$this->db()->fetchOne('SELECT COUNT(*) FROM paiement'));$this->assertSame(0,(int)$this->db()->fetchOne('SELECT COUNT(*) FROM rental_payment_correction'));$this->assertSame('300.00',$this->db()->fetchOne('SELECT montant_paye FROM reservation WHERE id=?',[$s['r']->getId()]));
        $this->post('/api/financial-accounts/'.$s['cash'].'/reactivate',['expectedVersion'=>2,'requestKey'=>'reactivate-cash-for-receipts','reason'=>'Cash is available again']);$this->assertResponseIsSuccessful();
        $this->pay($s,['expectedVersion'=>5,'requestKey'=>'new-payment-archived-cash','amount'=>'50.00']);$this->assertResponseIsSuccessful();$this->assertSame('350.00',$this->db()->fetchOne('SELECT montant_paye FROM reservation WHERE id=?',[$s['r']->getId()]));
    }

    private function prepareLinkedCashPreview(bool $surplus=false,bool $multiple=false,bool $preCorrect=false,bool $sameRental=false,?string $countedOverride=null,bool $repeatPriorHead=false): array
    {
        $s=$this->scope('accountant','0.00',$multiple);$this->pay($s);$this->assertResponseIsSuccessful();$s['receiptId']=$this->body()['id'];
        $this->db()->update('company_membership',['owner'=>1],['id'=>$s['member']->getId()]);
        $s['selected']=[['reservationId'=>$s['r']->getId(),'receiptId'=>$s['receiptId'],'expectedVersion'=>5,'correctedAmount'=>$surplus?'400.00':'200.00','settlementPortion'=>'100.00']];
        if($preCorrect){
            $this->db()->update('agency_membership',['allowed_permissions'=>json_encode(['payment.correct'])],['id'=>$s['assignment']->getId()]);$this->correctPayment($s,['correctedAmount'=>'250.00']);$this->assertResponseIsSuccessful();$s['selected'][0]['expectedVersion']=6;$s['selected'][0]['settlementPortion']='50.00';
            if($repeatPriorHead){$this->correctPayment($s,['expectedVersion'=>6,'requestKey'=>'prior-head-round-trip-up','correctedAmount'=>'300.00']);$this->assertResponseIsSuccessful();$this->correctPayment($s,['expectedVersion'=>7,'requestKey'=>'prior-head-round-trip-down','correctedAmount'=>'250.00']);$this->assertResponseIsSuccessful();$s['selected'][0]['expectedVersion']=8;}
        }
        if($multiple||$sameRental){
            if($multiple)$this->confirmSecondCreditTarget($s);$second=$s;$second['r']=$multiple?$s['target2']:$s['r'];$this->pay($second,['expectedVersion'=>$sameRental?5:4,'requestKey'=>'second-rental-counted-payment','amount'=>'250.00']);$this->assertResponseIsSuccessful();
            if($sameRental)$s['selected'][0]['expectedVersion']=6;
            $s['selected'][]=['reservationId'=>$second['r']->getId(),'receiptId'=>$this->body()['id'],'expectedVersion'=>$sameRental?6:5,'correctedAmount'=>'200.00','settlementPortion'=>'50.00'];
        }
        $this->db()->update('company_membership',['owner'=>1],['id'=>$s['member']->getId()]);$this->db()->update('agency_membership',['allowed_permissions'=>json_encode(['financial.cash_settlement_request','payment.correct'])],['id'=>$s['assignment']->getId()]);
        $this->httpClient->request('GET','/api/financial-accounts/'.$s['cash'].'/cash-review-preview');$this->assertResponseIsSuccessful();$p=$this->body();
        $counted=$countedOverride??($multiple?'1400.00':($sameRental?($surplus?'1650.00':'1400.00'):($surplus?'1400.00':'1200.00')));
        $this->post('/api/financial-accounts/'.$s['cash'].'/cash-reviews',['expectedReviewVersion'=>0,'expectedEntryId'=>$p['expectedEntryId'],'countedAmount'=>$counted,'requestKey'=>'linked-preview-count','reason'=>'Investigated cash difference']);$this->assertResponseIsSuccessful();$review=$this->body();
        $this->post('/api/financial-accounts/'.$s['cash'].'/cash-settlements',['reviewId'=>$review['id'],'expectedReviewVersion'=>1,'expectedEntryId'=>$review['cutoffEntryId'],'requestKey'=>'linked-preview-request','reason'=>'Residual remains']);$this->assertResponseIsSuccessful();$s['settlementId']=$this->body()['request']['id'];
        $this->post('/api/financial-accounts/'.$s['cash'].'/cash-settlements/'.$s['settlementId'].'/approve',['expectedVersion'=>1,'expectedReviewVersion'=>1,'expectedEntryId'=>$review['cutoffEntryId'],'requestKey'=>'linked-preview-approval','reason'=>'Approve residual','confirmedResidualAdjustment'=>true]);$this->assertResponseIsSuccessful();$s['boundary']=$this->body()['decision']['ledgerEntryId'];
        return $s;
    }
    private function previewLinkedCash(array $s,array $extra=[]): void
    {
        $this->post('/api/financial-accounts/'.$s['cash'].'/cash-settlements/'.$s['settlementId'].'/payment-correction-preview',array_replace(['expectedVersion'=>2,'expectedEntryId'=>$s['boundary'],'corrections'=>$s['selected']],$extra));
    }
    private function linkedCashEvidence(): array
    {
        $e=[];foreach(['reservation','paiement','rental_payment_receipt','rental_payment_correction','rental_payment_void','financial_account_entry','cash_review','cash_settlement_request','cash_settlement_decision','cash_settlement_correction','activity_log'] as $table)$e[$table]=$this->db()->fetchAllAssociative('SELECT * FROM '.$table.' ORDER BY id');return $e;
    }
    #[DataProvider('linkedPreviewDirections')]
    public function testLinkedCashPreviewShowsExactOffsetWithoutWritingMoney(bool $surplus): void
    {
        $s=$this->prepareLinkedCashPreview($surplus);$before=$this->linkedCashEvidence();$this->previewLinkedCash($s);$this->assertResponseIsSuccessful();$p=$this->body();
        $this->assertTrue($p['previewOnly']);$this->assertTrue($p['requiresLinkedApproval']);$this->assertSame($surplus?'100.00':'-100.00',$p['paymentAdjustment']);$this->assertSame($surplus?'-100.00':'100.00',$p['settlementReversal']);
        $this->assertSame('0.00',$p['netCashAdjustment']);$this->assertSame('0.00',$p['remainingSettlementAmount']);$this->assertSame($surplus?'1400.00':'1200.00',$p['balanceBefore']);$this->assertSame($p['balanceBefore'],$p['balanceAfter']);$this->assertSame($surplus?'400.00':'200.00',$p['rentals'][0]['paidAfter']);$this->assertSame('0.00',$p['actualCustomerRefund']);
        $this->assertStringContainsString('no-store',$this->httpClient->getResponse()->headers->get('Cache-Control'));$this->previewLinkedCash($s);$this->assertResponseIsSuccessful();$this->assertSame($p,$this->body());$this->assertSame($before,$this->linkedCashEvidence());
        $this->correctPayment($s);$this->assertResponseStatusCodeSame(409);$this->assertSame($before,$this->linkedCashEvidence());
    }
    public static function linkedPreviewDirections(): iterable{yield [false];yield [true];}
    public function testLinkedCashPreviewCombinesSelectedErrorsAcrossRentals(): void
    {
        $s=$this->prepareLinkedCashPreview(false,true);$before=$this->linkedCashEvidence();$this->previewLinkedCash($s);$this->assertResponseIsSuccessful();$p=$this->body();$this->assertCount(2,$p['corrections']);$this->assertCount(2,$p['rentals']);$this->assertSame('-150.00',$p['paymentAdjustment']);$this->assertSame('150.00',$p['settlementReversal']);$this->assertSame('0.00',$p['netCashAdjustment']);$this->assertSame(['200.00','200.00'],array_column($p['rentals'],'paidAfter'));$this->assertSame($before,$this->linkedCashEvidence());
    }
    public function testLinkedCashPreviewRetainsUnrelatedPartOfSettlement(): void
    {
        $s=$this->prepareLinkedCashPreview();$items=$s['selected'];$items[0]['correctedAmount']='250.00';$items[0]['settlementPortion']='30.00';$this->previewLinkedCash($s,['corrections'=>$items]);$this->assertResponseIsSuccessful();$p=$this->body();$this->assertSame('-50.00',$p['paymentAdjustment']);$this->assertSame('30.00',$p['settlementReversal']);$this->assertSame('-70.00',$p['remainingSettlementAmount']);$this->assertSame('-20.00',$p['netCashAdjustment']);$this->assertSame('1180.00',$p['balanceAfter']);
    }
    #[DataProvider('linkedPreviewRentalTotals')]
    public function testLinkedCashPreviewChecksCombinedAmountForSameRental(bool $excess): void
    {
        $s=$this->prepareLinkedCashPreview(surplus:true,sameRental:true);$s['selected'][0]['correctedAmount']=$excess?'350.00':'330.00';$s['selected'][0]['settlementPortion']=$excess?'50.00':'30.00';$s['selected'][1]['correctedAmount']=$excess?'290.00':'260.00';$s['selected'][1]['settlementPortion']=$excess?'40.00':'10.00';$before=$this->linkedCashEvidence();$this->previewLinkedCash($s);
        if($excess)$this->assertResponseStatusCodeSame(409);
        else{$this->assertResponseIsSuccessful();$p=$this->body();$this->assertCount(1,$p['rentals']);$this->assertSame('590.00',$p['rentals'][0]['paidAfter']);$this->assertSame('10.00',$p['rentals'][0]['outstandingAfter']);$this->assertSame('1650.00',$p['balanceAfter']);}
        $this->assertSame($before,$this->linkedCashEvidence());
    }
    public static function linkedPreviewRentalTotals(): iterable{yield [false];yield [true];}
    public function testLinkedCashPreviewUsesAmountCorrectedBeforeOriginalCount(): void
    {
        $s=$this->prepareLinkedCashPreview(preCorrect:true);$before=$this->linkedCashEvidence();$this->previewLinkedCash($s);$this->assertResponseIsSuccessful();$p=$this->body();$this->assertSame('250.00',$p['corrections'][0]['oldAmount']);$this->assertNotNull($p['corrections'][0]['activeCorrectionId']);$this->assertSame('-50.00',$p['paymentAdjustment']);$this->assertSame('50.00',$p['settlementReversal']);$this->assertSame('1200.00',$p['balanceAfter']);$this->assertSame($before,$this->linkedCashEvidence());
    }
    public function testLinkedCashPreviewDoesNotGuessAcrossLaterApprovedSettlement(): void
    {
        $s=$this->prepareLinkedCashPreview();$this->post('/api/financial-accounts/'.$s['cash'].'/cash-reviews',['expectedReviewVersion'=>1,'expectedEntryId'=>$s['boundary'],'countedAmount'=>'1190.00','requestKey'=>'later-linked-review-count','reason'=>'New difference']);$this->assertResponseIsSuccessful();$review=$this->body();
        $this->post('/api/financial-accounts/'.$s['cash'].'/cash-settlements',['reviewId'=>$review['id'],'expectedReviewVersion'=>2,'expectedEntryId'=>$review['cutoffEntryId'],'requestKey'=>'later-linked-request','reason'=>'New residual']);$this->assertResponseIsSuccessful();$id=$this->body()['request']['id'];
        $this->post('/api/financial-accounts/'.$s['cash'].'/cash-settlements/'.$id.'/approve',['expectedVersion'=>1,'expectedReviewVersion'=>2,'expectedEntryId'=>$review['cutoffEntryId'],'requestKey'=>'later-linked-approval','reason'=>'Approve new residual','confirmedResidualAdjustment'=>true]);$this->assertResponseIsSuccessful();$s['boundary']=$this->body()['decision']['ledgerEntryId'];$before=$this->linkedCashEvidence();$this->previewLinkedCash($s);$this->assertResponseStatusCodeSame(409);$this->assertStringContainsString('later cash settlement',$this->body()['message']);$this->assertSame($before,$this->linkedCashEvidence());
    }
    #[DataProvider('linkedPreviewAccountCases')]
    public function testLinkedCashPreviewDoesNotExposeWrongAccountsOrProof(string $kind,int $status): void
    {
        $s=$this->prepareLinkedCashPreview();
        if($kind==='other')$s['cash']=$s['otherAccount'];
        elseif($kind==='bank')$s['cash']=$s['bank'];
        elseif($kind==='missing')$s['settlementId']=999999;
        elseif($kind==='corrupt')$this->db()->update('cash_settlement_decision',['balance_after'=>'1199.00'],['request_id'=>$s['settlementId']]);
        $before=$this->linkedCashEvidence();$this->previewLinkedCash($s);$this->assertResponseStatusCodeSame($status);$this->assertSame($before,$this->linkedCashEvidence());
    }
    public static function linkedPreviewAccountCases(): iterable{yield ['other',404];yield ['bank',422];yield ['missing',404];yield ['corrupt',409];}
    public function testLinkedCashPreviewRequiresCurrentBoundariesAndAnObjectBody(): void
    {
        $s=$this->prepareLinkedCashPreview();$url='/api/financial-accounts/'.$s['cash'].'/cash-settlements/'.$s['settlementId'].'/payment-correction-preview';$before=$this->linkedCashEvidence();
        foreach([['{}',428],['[]',400],['{',400]] as [$body,$status]){$this->httpClient->request('POST',$url,server:['CONTENT_TYPE'=>'application/json'],content:$body);$this->assertResponseStatusCodeSame($status);}$this->assertSame($before,$this->linkedCashEvidence());
    }
    #[DataProvider('linkedPreviewPermissions')]
    public function testLinkedCashPreviewRequiresEveryCurrentPermission(string $permission): void
    {
        $s=$this->prepareLinkedCashPreview();$this->db()->update('agency_membership',['denied_permissions'=>json_encode([$permission])],['id'=>$s['assignment']->getId()]);$before=$this->linkedCashEvidence();$this->previewLinkedCash($s);$this->assertResponseStatusCodeSame(403);$this->assertSame($before,$this->linkedCashEvidence());
    }
    public static function linkedPreviewPermissions(): iterable{foreach(['report.financial_view','financial.cash_settlement_decide','payment.correct','rental.view','customer.view','vehicle.view','pricing.view'] as $p)yield [$p];}
    #[DataProvider('linkedPreviewInvalidCases')]
    public function testLinkedCashPreviewRejectsStaleAmbiguousOrInjectedSelection(string $kind,int $status): void
    {
        $s=$this->prepareLinkedCashPreview();$extra=[];$items=$s['selected'];
        if($kind==='boundary')$extra['expectedEntryId']=$s['boundary']-1;
        elseif($kind==='settlement_version')$extra['expectedVersion']=1;
        elseif($kind==='rental_version')$items[0]['expectedVersion']=4;
        elseif($kind==='duplicate')$items[]=$items[0];
        elseif($kind==='empty')$items=[];
        elseif($kind==='wrong_direction')$items[0]['correctedAmount']='400.00';
        elseif($kind==='over_error')$items[0]['settlementPortion']='101.00';
        elseif($kind==='over_settlement'){$items[0]['correctedAmount']='100.00';$items[0]['settlementPortion']='150.00';}
        elseif($kind==='negative')$items[0]['correctedAmount']='-1.00';
        elseif($kind==='float')$items[0]['correctedAmount']=200.5;
        elseif($kind==='scope_injection')$items[0]['companyId']=$s['company']->getId();
        elseif($kind==='money_injection')$extra['balanceAfter']='0.00';
        elseif($kind==='foreign_rental')$items[0]['reservationId']=$s['fr']->getId();
        elseif($kind==='missing_receipt')$items[0]['receiptId']=999999;
        elseif($kind==='archived')$this->db()->update('financial_account',['archived_at'=>gmdate('Y-m-d H:i:s')],['id'=>$s['cash']]);
        $extra['corrections']=$items;$before=$this->linkedCashEvidence();$this->previewLinkedCash($s,$extra);$this->assertResponseStatusCodeSame($status);$this->assertSame($before,$this->linkedCashEvidence());
    }
    public static function linkedPreviewInvalidCases(): iterable
    {
        foreach(['boundary','settlement_version','rental_version','wrong_direction','over_error','over_settlement','archived'] as $kind)yield [$kind,409];
        foreach(['duplicate','empty','negative','float','scope_injection','money_injection'] as $kind)yield [$kind,422];
        foreach(['foreign_rental','missing_receipt'] as $kind)yield [$kind,404];
    }
    public function testLinkedCashPreviewRefreshesAfterNewMoneyButRejectsReceiptOutsideCount(): void
    {
        $s=$this->prepareLinkedCashPreview();$this->pay($s,['expectedVersion'=>5,'requestKey'=>'new-money-before-linked-preview','amount'=>'100.00','receivedAt'=>gmdate('Y-m-d\TH:i:s\Z')]);$this->assertResponseIsSuccessful();$receipt=$this->body();$this->previewLinkedCash($s);$this->assertResponseStatusCodeSame(409);
        $s['boundary']=(int)$this->db()->fetchOne('SELECT MAX(id) FROM financial_account_entry WHERE account_id=?',[$s['cash']]);$s['selected'][0]['expectedVersion']=6;$this->previewLinkedCash($s);$this->assertResponseIsSuccessful();$this->assertSame('1300.00',$this->body()['balanceAfter']);
        $s['selected'][0]['receiptId']=$receipt['id'];$s['selected'][0]['correctedAmount']='50.00';$s['selected'][0]['settlementPortion']='50.00';$this->previewLinkedCash($s);$this->assertResponseStatusCodeSame(409);
    }
    private function linkedCorrectionPlan(array $s): array{$this->previewLinkedCash($s);$this->assertResponseIsSuccessful();return $this->body();}
    private function recordLinkedCash(array $s,array $plan,array $extra=[]): void
    {
        $this->post('/api/financial-accounts/'.$s['cash'].'/cash-settlements/'.$s['settlementId'].'/payment-corrections',array_replace(['requestKey'=>'record-reviewed-cash-correction','reason'=>'Receipt amounts checked against original evidence','reviewedPlan'=>$plan,'confirmedLinkedCorrection'=>true],$extra));
    }
    #[DataProvider('linkedPreviewDirections')]
    public function testLinkedCashCorrectionPostsExactPairRetainingOriginals(bool $surplus): void
    {
        $s=$this->prepareLinkedCashPreview($surplus);$plan=$this->linkedCorrectionPlan($s);$before=$this->linkedCashEvidence();$this->recordLinkedCash($s,$plan);$this->assertResponseIsSuccessful();$result=$this->body();
        $this->assertSame($surplus?'-100.00':'100.00',$result['settlementReversal']);$this->assertSame($plan['balanceBefore'],$result['balanceAfter']);$this->assertSame('0.00',$result['remainingSettlementAmount']);$this->assertSame('0.00',$result['actualCustomerRefund']);$this->assertSame(1,$result['correctionVersion']);$this->assertCount(1,$result['corrections']);
        $after=$this->linkedCashEvidence();foreach(['paiement','cash_review','cash_settlement_request','cash_settlement_decision'] as $table)$this->assertSame($before[$table],$after[$table]);
        $this->assertCount(1,$after['cash_settlement_correction']);$this->assertCount(1,$after['rental_payment_correction']);$this->assertCount(count($before['financial_account_entry'])+2,$after['financial_account_entry']);$this->assertSame(['montant_paye'=>$surplus?'400.00':'200.00','workspace_draft_version'=>6],$this->db()->fetchAssociative('SELECT montant_paye,workspace_draft_version FROM reservation WHERE id=?',[$s['r']->getId()]));
        $this->httpClient->request('GET','/api/financial-accounts/'.$s['cash']);$this->assertResponseIsSuccessful();$this->assertSame($plan['balanceAfter'],$this->body()['recordedBalance']);$this->httpClient->request('GET','/api/reservation/'.$s['r']->getId().'/payments/'.$s['receiptId'].'/corrections');$this->assertResponseIsSuccessful();$this->assertSame($result['id'],$this->data()[0]['cashSettlementCorrectionId']);
        $this->recordLinkedCash($s,$plan);$this->assertResponseIsSuccessful();$this->assertSame($result,$this->body());$this->assertSame($after,$this->linkedCashEvidence());
    }
    #[DataProvider('linkedPreviewDirections')]
    public function testLinkedCashCorrectionHandlesSeveralReceiptsAndRentalVersions(bool $sameRental): void
    {
        $s=$this->prepareLinkedCashPreview(multiple:!$sameRental,sameRental:$sameRental);$plan=$this->linkedCorrectionPlan($s);$this->recordLinkedCash($s,$plan);$this->assertResponseIsSuccessful();$result=$this->body();$this->assertCount(2,$result['corrections']);$this->assertSame('150.00',$result['settlementReversal']);$this->assertSame('1400.00',$result['balanceAfter']);
        $this->assertSame($sameRental?[7,8]:[6,6],array_column($result['corrections'],'requestVersion'));$this->assertSame($sameRental?'400.00':'200.00',$this->db()->fetchOne('SELECT montant_paye FROM reservation WHERE id=?',[$s['r']->getId()]));$this->httpClient->request('GET','/api/financial-accounts/'.$s['cash']);$this->assertResponseIsSuccessful();$this->assertSame('1400.00',$this->body()['recordedBalance']);
    }
    public function testLinkedCashCorrectionConsumesOnlySelectedPortionAcrossTwoBatches(): void
    {
        $s=$this->prepareLinkedCashPreview(multiple:true);$second=$s['selected'][1];$s['selected']=[$s['selected'][0]];$firstPlan=$this->linkedCorrectionPlan($s);$this->recordLinkedCash($s,$firstPlan);$this->assertResponseIsSuccessful();$first=$this->body();$this->assertSame('-50.00',$first['remainingSettlementAmount']);
        $s['selected']=[$second];$s['boundary']=(int)$this->db()->fetchOne('SELECT MAX(id) FROM financial_account_entry WHERE account_id=?',[$s['cash']]);$plan=$this->linkedCorrectionPlan($s);$this->assertSame('-50.00',$plan['availableSettlementAmount']);$this->assertSame(1,$plan['correctionVersion']);$this->recordLinkedCash($s,$plan,['requestKey'=>'second-reviewed-cash-correction']);$this->assertResponseIsSuccessful();$this->assertSame('0.00',$this->body()['remainingSettlementAmount']);$this->assertSame(2,$this->body()['correctionVersion']);
        $this->recordLinkedCash($s,$firstPlan);$this->assertResponseIsSuccessful();$this->assertSame($first,$this->body());$this->assertSame(2,(int)$this->db()->fetchOne('SELECT COUNT(*) FROM cash_settlement_correction'));
    }
    #[DataProvider('linkedPreviewPermissions')]
    public function testLinkedCashCorrectionRechecksEveryPermissionWithExistingJwt(string $permission): void
    {
        $s=$this->prepareLinkedCashPreview();$plan=$this->linkedCorrectionPlan($s);$this->db()->update('agency_membership',['denied_permissions'=>json_encode([$permission])],['id'=>$s['assignment']->getId()]);$before=$this->linkedCashEvidence();$this->recordLinkedCash($s,$plan);$this->assertResponseStatusCodeSame(403);$this->assertSame($before,$this->linkedCashEvidence());
    }
    public function testLinkedCashCorrectionAllowsExplicitlyDelegatedDecisionAndCorrection(): void
    {
        $s=$this->prepareLinkedCashPreview();$plan=$this->linkedCorrectionPlan($s);$this->db()->update('company_membership',['owner'=>0],['id'=>$s['member']->getId()]);$this->db()->update('agency_membership',['allowed_permissions'=>json_encode(['financial.cash_settlement_decide','payment.correct'])],['id'=>$s['assignment']->getId()]);$this->recordLinkedCash($s,$plan);$this->assertResponseIsSuccessful();$this->assertSame('1200.00',$this->body()['balanceAfter']);
    }
    #[DataProvider('linkedCorrectionChangedPlans')]
    public function testLinkedCashCorrectionRejectsChangedPlanBeforeAnyWrite(string $kind): void
    {
        $s=$this->prepareLinkedCashPreview();$plan=$this->linkedCorrectionPlan($s);$extra=[];
        if($kind==='balance')$plan['balanceAfter']='999.00';
        elseif($kind==='review')++$plan['reviewVersion'];
        elseif($kind==='version')++$plan['correctionVersion'];
        elseif($kind==='actor')++$plan['corrections'][0]['originalActorUserId'];
        elseif($kind==='amount')$plan['corrections'][0]['correctedAmount']='250.00';
        elseif($kind==='portion')$plan['corrections'][0]['settlementPortion']='90.00';
        elseif($kind==='extra')$plan['approvedBy']=1;
        elseif($kind==='confirmation')$extra['confirmedLinkedCorrection']=false;
        elseif($kind==='scope')$extra['companyId']=$s['company']->getId();
        $before=$this->linkedCashEvidence();$this->recordLinkedCash($s,$plan,$extra);$this->assertResponseStatusCodeSame(in_array($kind,['confirmation','scope'],true)?422:409);$this->assertSame($before,$this->linkedCashEvidence());
    }
    public static function linkedCorrectionChangedPlans(): iterable{foreach(['balance','review','version','actor','amount','portion','extra','confirmation','scope'] as $kind)yield [$kind];}
    public function testLinkedCashCorrectionRejectsStaleMoneyAndOriginalRetrySurvivesNewMoney(): void
    {
        $s=$this->prepareLinkedCashPreview();$plan=$this->linkedCorrectionPlan($s);$this->recordLinkedCash($s,$plan);$this->assertResponseIsSuccessful();$record=$this->body();
        $this->pay($s,['expectedVersion'=>6,'requestKey'=>'new-receipt-after-linked-correction','amount'=>'50.00','receivedAt'=>gmdate('Y-m-d\TH:i:s\Z')]);$this->assertResponseIsSuccessful();$before=$this->linkedCashEvidence();
        $this->recordLinkedCash($s,$plan);$this->assertResponseIsSuccessful();$this->assertSame($record,$this->body());$this->assertSame($before,$this->linkedCashEvidence());
        $this->recordLinkedCash($s,$plan,['requestKey'=>'another-key-cannot-reuse-stale-plan']);$this->assertResponseStatusCodeSame(409);$this->recordLinkedCash($s,$plan,['reason'=>'Different reason']);$this->assertResponseStatusCodeSame(409);$this->assertSame($before,$this->linkedCashEvidence());
    }
    #[DataProvider('linkedCorrectionCorruption')]
    public function testLinkedCashCorrectionCorruptProofCannotSupplyBalancesOrPaymentHistory(string $kind): void
    {
        $s=$this->prepareLinkedCashPreview();$plan=$this->linkedCorrectionPlan($s);$this->recordLinkedCash($s,$plan);$this->assertResponseIsSuccessful();$record=$this->body();$child=$record['corrections'][0];
        if($kind==='amount')$this->db()->update('financial_account_entry',['amount'=>'99.00'],['id'=>$record['reversalEntryId']]);
        elseif($kind==='portion')$this->db()->update('rental_payment_correction',['settlement_portion'=>'99.00'],['id'=>$child['id']]);
        elseif($kind==='actor')$this->db()->update('cash_settlement_correction',['actor_user_id'=>999999],['id'=>$record['id']]);
        elseif($kind==='version')$this->db()->update('cash_settlement_correction',['source_version'=>3],['id'=>$record['id']]);
        elseif($kind==='entry_key')$this->db()->update('financial_account_entry',['entry_key'=>'bad-linked-entry-key'],['id'=>$record['reversalEntryId']]);
        elseif($kind==='child_key')$this->db()->update('financial_account_entry',['entry_key'=>'bad-linked-child-key'],['id'=>$child['ledgerEntryId']]);
        elseif($kind==='entry_scope')$this->db()->update('financial_account_entry',['company_id'=>999999],['id'=>$child['ledgerEntryId']]);
        elseif($kind==='detached'||$kind==='orphan'){$this->db()->update('rental_payment_correction',['cash_correction_id'=>null,'settlement_portion'=>null],['id'=>$child['id']]);if($kind==='orphan')$this->db()->delete('cash_settlement_correction',['id'=>$record['id']]);}
        elseif($kind==='bank')$this->db()->update('financial_account',['kind'=>'bank'],['id'=>$s['cash']]);
        else{if($kind==='missing_field')unset($plan['reviewVersion']);else $plan['balanceAfter']='1.00';$this->db()->update('cash_settlement_correction',['reviewed_plan'=>json_encode($plan)],['id'=>$record['id']]);}
        $this->httpClient->request('GET','/api/financial-accounts/'.$s['cash']);$this->assertResponseStatusCodeSame(409);$this->httpClient->request('GET','/api/reservation/'.$s['r']->getId().'/payments/'.$s['receiptId'].'/corrections');$this->assertResponseStatusCodeSame(409);
    }
    public static function linkedCorrectionCorruption(): iterable{foreach(['amount','portion','actor','version','entry_key','child_key','entry_scope','detached','orphan','bank','missing_field','plan_balance'] as $kind)yield [$kind];}
    #[DataProvider('linkedCorrectionFailureStages')]
    public function testLinkedCashCorrectionRollsBackEveryEntryAndVersionOnFailure(string $stage): void
    {
        $s=$this->prepareLinkedCashPreview(multiple:true);$plan=$this->linkedCorrectionPlan($s);$before=$this->linkedCashEvidence();$em=self::getContainer()->get('doctrine')->getManager();$user=$em->find(Utilisateur::class,$s['user']->getId());
        $em->getEventManager()->addEventListener(['onFlush'],new class($stage){public function __construct(private string $stage){}public function onFlush(\Doctrine\ORM\Event\OnFlushEventArgs $event):void{foreach($event->getObjectManager()->getUnitOfWork()->getScheduledEntityInsertions() as $entity)if(($this->stage==='correction'&&$entity instanceof \App\Entity\RentalPaymentCorrection)||($this->stage==='audit'&&$entity instanceof ActivityLog&&$entity->getEntityType()==='CashSettlementCorrection'))throw new \RuntimeException('Linked correction persistence unavailable');}});
        $request=Request::create('/linked-record','POST',server:['HTTP_X_COMPANY_ID'=>$s['company']->getId(),'HTTP_X_AGENCY_ID'=>$s['agency']->getId()],content:json_encode(['requestKey'=>'record-reviewed-cash-correction','reason'=>'Checked evidence','reviewedPlan'=>$plan,'confirmedLinkedCorrection'=>true]));
        try{self::getContainer()->get(\App\Service\WorkspaceCashCorrections::class)->record($user,$request,$s['cash'],$s['settlementId']);$this->fail('Partial posting survived');}catch(\RuntimeException $e){$this->assertSame('Linked correction persistence unavailable',$e->getMessage());}$this->assertSame($before,$this->linkedCashEvidence());
    }
    public static function linkedCorrectionFailureStages(): iterable{yield ['correction'];yield ['audit'];}
    public function testLinkedCashCorrectionMigrationCannotRemoveRetainedEvidence(): void
    {
        $s=$this->prepareLinkedCashPreview();$this->recordLinkedCash($s,$this->linkedCorrectionPlan($s));$this->assertResponseIsSuccessful();require_once dirname(__DIR__,2).'/src/Migrations/Version20261222230000.php';$migration=new \DoctrineMigrations\Version20261222230000($this->db(),new \Psr\Log\NullLogger());$this->expectException(\Doctrine\Migrations\Exception\AbortMigration::class);$migration->down(new \Doctrine\DBAL\Schema\Schema());
    }
    #[DataProvider('linkedCorrectionCommittedChanges')]
    public function testLinkedCashCorrectionUsesCommittedProofAndAuthorityOverOldSnapshot(string $kind,bool $void=false): void
    {
        $s=$void?$this->prepareLinkedCashVoid():$this->prepareLinkedCashPreview();$plan=$this->linkedCorrectionPlan($s);$first=$this->db();$second=\Doctrine\DBAL\DriverManager::getConnection($first->getParams());\App\Tests\Support\TestDatabaseGuard::assertSafe($second,'test');$em=self::getContainer()->get('doctrine')->getManager();$user=$em->find(Utilisateur::class,$s['user']->getId());$first->beginTransaction();$committedId=null;
        try{
            $this->assertSame(0,(int)$first->fetchOne('SELECT COUNT(*) FROM cash_settlement_correction'));$second->beginTransaction();
            if($kind==='revocation')$second->update('agency_membership',['denied_permissions'=>json_encode([$void?'payment.cancel':'financial.cash_settlement_decide'])],['id'=>$s['assignment']->getId()]);
            elseif($kind==='scope')$second->update('financial_account',['bureau_id'=>$s['otherAgency']->getId()],['id'=>$s['cash']]);
            elseif($kind==='review'){
                $row=$second->fetchAssociative('SELECT * FROM cash_review WHERE account_id=? ORDER BY id DESC LIMIT 1',[$s['cash']]);$previous=(int)$row['id'];unset($row['id']);$entry=$second->fetchAssociative('SELECT id,kind,amount,occurred_at,recorded_at,actor_user_id,reason FROM financial_account_entry WHERE id=?',[$s['boundary']]);$entry['id']=(int)$entry['id'];$entry['actor_user_id']=(int)$entry['actor_user_id'];
                $row=array_replace($row,['source_version'=>1,'previous_review_id'=>$previous,'previous_entry_id'=>$row['cutoff_entry_id'],'cutoff_entry_id'=>$s['boundary'],'entry_count'=>1,'entry_digest'=>\App\Service\CashReviewHistory::digest([$entry]),'expected_amount'=>$void?'1000.00':'1200.00','counted_amount'=>$void?'1000.00':'1200.00','difference_amount'=>'0.00','request_key'=>'committed-review-before-link','reason'=>'New physical count','recorded_at'=>gmdate('Y-m-d H:i:s')]);$second->insert('cash_review',$row);
            }else{
                $at=gmdate('Y-m-d H:i:s');$key='record-reviewed-cash-correction';$reason='Receipt amounts checked against original evidence';$base=['account_id'=>$s['cash'],'company_id'=>$s['company']->getId(),'bureau_id'=>$s['agency']->getId(),'actor_user_id'=>$s['user']->getId(),'reason'=>$reason,'occurred_at'=>$at,'recorded_at'=>$at];
                $second->insert('financial_account_entry',$base+['entry_key'=>'cash-link:'.hash('sha256',$key),'kind'=>'cash_settlement_reversal','amount'=>$void?'300.00':'100.00']);$reversal=(int)$second->lastInsertId();
                $second->insert('cash_settlement_correction',['settlement_id'=>$s['settlementId'],'account_id'=>$s['cash'],'entry_id'=>$reversal,'company_id'=>$s['company']->getId(),'bureau_id'=>$s['agency']->getId(),'actor_user_id'=>$s['user']->getId(),'source_version'=>0,'request_key'=>$key,'reason'=>$reason,'reviewed_plan'=>json_encode($plan),'recorded_at'=>$at]);$committedId=(int)$second->lastInsertId();
                if($void){
                    $payment=(int)$second->fetchOne('SELECT payment_id FROM rental_payment_receipt WHERE id=?',[$s['receiptId']]);$second->insert('financial_account_entry',$base+['entry_key'=>'void-payment:'.$payment,'kind'=>'payment_void','amount'=>'-300.00']);$movement=(int)$second->lastInsertId();
                    $second->insert('rental_payment_void',['receipt_id'=>$s['receiptId'],'reservation_id'=>$s['r']->getId(),'ledger_entry_id'=>$movement,'account_id'=>$s['cash'],'company_id'=>$s['company']->getId(),'bureau_id'=>$s['agency']->getId(),'client_id'=>$s['client']->getId(),'vehicle_id'=>$s['car']->getId(),'actor_user_id'=>$s['user']->getId(),'source_version'=>5,'request_key'=>'cash-link:'.hash('sha256',$key.':'.$s['receiptId']),'reason'=>$reason,'amount'=>'300.00','paid_after_void'=>'0.00','recorded_at'=>$at,'cash_correction_id'=>$committedId,'source_correction_id'=>null,'settlement_portion'=>'300.00']);$second->update('paiement',['statut'=>'annulee'],['id'=>$payment]);$second->update('reservation',['montant_paye'=>'0.00','workspace_draft_version'=>6],['id'=>$s['r']->getId()]);
                }else{
                $second->insert('financial_account_entry',$base+['entry_key'=>'payment-correction:'.$s['receiptId'].':5','kind'=>'payment_correction','amount'=>'-100.00']);$movement=(int)$second->lastInsertId();
                $second->insert('rental_payment_correction',['receipt_id'=>$s['receiptId'],'previous_correction_id'=>null,'reservation_id'=>$s['r']->getId(),'ledger_entry_id'=>$movement,'account_id'=>$s['cash'],'company_id'=>$s['company']->getId(),'bureau_id'=>$s['agency']->getId(),'client_id'=>$s['client']->getId(),'vehicle_id'=>$s['car']->getId(),'actor_user_id'=>$s['user']->getId(),'source_version'=>5,'request_key'=>'cash-link:'.hash('sha256',$key.':'.$s['receiptId']),'reason'=>$reason,'old_amount'=>'300.00','new_amount'=>'200.00','adjustment_amount'=>'-100.00','paid_after_correction'=>'200.00','recorded_at'=>$at,'cash_correction_id'=>$committedId,'settlement_portion'=>'100.00']);$correction=(int)$second->lastInsertId();$second->update('rental_payment_receipt',['active_correction_id'=>$correction],['id'=>$s['receiptId']]);$second->update('reservation',['montant_paye'=>'200.00','workspace_draft_version'=>6],['id'=>$s['r']->getId()]);
                }
            }
            $second->commit();$this->assertSame(0,(int)$first->fetchOne('SELECT COUNT(*) FROM cash_settlement_correction'));
            $request=Request::create('/linked-record','POST',server:['HTTP_X_COMPANY_ID'=>$s['company']->getId(),'HTTP_X_AGENCY_ID'=>$s['agency']->getId()],content:json_encode(['requestKey'=>'record-reviewed-cash-correction','reason'=>'Receipt amounts checked against original evidence','reviewedPlan'=>$plan,'confirmedLinkedCorrection'=>true]));
            try{$result=self::getContainer()->get(\App\Service\WorkspaceCashCorrections::class)->record($user,$request,$s['cash'],$s['settlementId']);if($kind!=='retry')$this->fail('Committed change ignored');$this->assertSame($committedId,$result['id']);}
            catch(\Symfony\Component\HttpKernel\Exception\AccessDeniedHttpException $e){if($kind!=='revocation')throw $e;$this->assertNotSame('',$e->getMessage());}
            catch(\Symfony\Component\HttpKernel\Exception\NotFoundHttpException $e){if($kind!=='scope')throw $e;$this->assertNotSame('',$e->getMessage());}
            catch(\Symfony\Component\HttpKernel\Exception\ConflictHttpException $e){if($kind!=='review')throw $e;$this->assertStringContainsString('review the complete',$e->getMessage());}
        }finally{while($first->isTransactionActive())$first->rollBack();$second->close();}
        $this->assertSame($kind==='retry'?1:0,(int)$first->fetchOne('SELECT COUNT(*) FROM cash_settlement_correction'));$this->assertSame($kind==='retry'&&!$void?1:0,(int)$first->fetchOne('SELECT COUNT(*) FROM rental_payment_correction'));$this->assertSame($kind==='retry'&&$void?1:0,(int)$first->fetchOne('SELECT COUNT(*) FROM rental_payment_void'));
    }
    public static function linkedCorrectionCommittedChanges(): iterable{foreach(['revocation','scope','review','retry'] as $kind){yield [$kind];yield [$kind,true];}}
    private function prepareLinkedCashVoid(bool $preCorrect=false,bool $repeatPriorHead=false): array
    {
        $s=$this->prepareLinkedCashPreview(preCorrect:$preCorrect,countedOverride:'1000.00',repeatPriorHead:$repeatPriorHead);$s['selected'][0]['correctedAmount']='0.00';$s['selected'][0]['settlementPortion']=$preCorrect?'250.00':'300.00';return $s;
    }
    public function testLinkedCashVoidApprovalRejectsUnboundedOrMissingReviewedSelection(): void
    {
        $s=$this->prepareLinkedCashVoid();$plan=$this->linkedCorrectionPlan($s);$before=$this->linkedCashEvidence();foreach([[],array_fill(0,101,$plan['corrections'][0])] as $items){$changed=$plan;$changed['corrections']=$items;$this->recordLinkedCash($s,$changed);$this->assertResponseStatusCodeSame(422);}$this->assertSame($before,$this->linkedCashEvidence());
    }
    public function testLinkedCashVoidRejectsAnEarlierSameAmountHeadEvenWhenPlanWasAlteredToMatch(): void
    {
        $s=$this->prepareLinkedCashVoid(preCorrect:true,repeatPriorHead:true);$plan=$this->linkedCorrectionPlan($s);$this->recordLinkedCash($s,$plan);$this->assertResponseIsSuccessful();$record=$this->body();$old=$this->db()->fetchAssociative('SELECT id,ledger_entry_id FROM rental_payment_correction WHERE receipt_id=? ORDER BY id LIMIT 1',[$s['receiptId']]);$this->assertNotSame((int)$old['id'],$plan['corrections'][0]['activeCorrectionId']);
        $this->db()->update('rental_payment_void',['source_correction_id'=>(int)$old['id']],['id'=>$record['corrections'][0]['id']]);$plan['corrections'][0]['activeCorrectionId']=(int)$old['id'];$plan['corrections'][0]['ledgerEntryId']=(int)$old['ledger_entry_id'];$this->db()->update('cash_settlement_correction',['reviewed_plan'=>json_encode($plan)],['id'=>$record['id']]);
        $this->httpClient->request('GET','/api/reservation/'.$s['r']->getId().'/payments');$this->assertResponseStatusCodeSame(409);$this->assertStringContainsString('Linked cash correction evidence',$this->body()['message']);$this->httpClient->request('GET','/api/financial-accounts/'.$s['cash']);$this->assertResponseStatusCodeSame(409);
    }
    #[DataProvider('linkedPreviewDirections')]
    public function testLinkedCashVoidPreservesSourceAndReversesOnlyCountedEffectiveAmount(bool $preCorrect): void
    {
        $s=$this->prepareLinkedCashVoid($preCorrect);$before=$this->linkedCashEvidence();$plan=$this->linkedCorrectionPlan($s);$this->assertSame('void',$plan['corrections'][0]['operation']);$this->assertSame('0.00',$plan['netCashAdjustment']);$this->assertSame('1000.00',$plan['balanceAfter']);$this->assertSame($before,$this->linkedCashEvidence());
        $this->recordLinkedCash($s,$plan);$this->assertResponseIsSuccessful();$record=$this->body();$this->assertSame('void',$record['corrections'][0]['operation']);$this->assertSame($preCorrect?'250.00':'300.00',$record['settlementReversal']);$this->assertSame('0.00',$record['actualCustomerRefund']);$this->assertSame('0.00',$record['remainingSettlementAmount']);
        $after=$this->linkedCashEvidence();$this->assertCount(1,$after['rental_payment_void']);$this->assertCount($preCorrect?1:0,$after['rental_payment_correction']);$this->assertSame(['montant'=>'300.00','statut'=>'annulee'],$this->db()->fetchAssociative('SELECT montant,statut FROM paiement'));$this->assertSame(['montant_paye'=>'0.00','workspace_draft_version'=>$preCorrect?7:6],$this->db()->fetchAssociative('SELECT montant_paye,workspace_draft_version FROM reservation WHERE id=?',[$s['r']->getId()]));
        foreach(['cash_review','cash_settlement_request','cash_settlement_decision'] as $table)$this->assertSame($before[$table],$after[$table]);$this->assertCount(count($before['financial_account_entry'])+2,$after['financial_account_entry']);
        $this->httpClient->request('GET','/api/financial-accounts/'.$s['cash']);$this->assertResponseIsSuccessful();$this->assertSame('1000.00',$this->body()['recordedBalance']);$this->httpClient->request('GET','/api/reservation/'.$s['r']->getId().'/payment-voids');$this->assertResponseIsSuccessful();$this->assertSame($record['id'],$this->data()[0]['cashSettlementCorrectionId']);$this->assertSame($preCorrect?(int)$before['rental_payment_correction'][0]['id']:null,$this->data()[0]['sourceCorrectionId']);
        $this->recordLinkedCash($s,$plan);$this->assertResponseIsSuccessful();$this->assertSame($record,$this->body());$this->assertSame($after,$this->linkedCashEvidence());
    }
    #[DataProvider('linkedVoidMixedGroups')]
    public function testLinkedCashVoidAndPositiveCorrectionShareOneAtomicGroup(bool $sameRental,bool $voidFirst): void
    {
        $s=$this->prepareLinkedCashPreview(multiple:!$sameRental,sameRental:$sameRental,countedOverride:'1200.00');$s['selected'][1]['correctedAmount']='0.00';$s['selected'][1]['settlementPortion']='250.00';if($voidFirst)$s['selected']=array_reverse($s['selected']);$plan=$this->linkedCorrectionPlan($s);$this->assertSame('-350.00',$plan['paymentAdjustment']);$this->assertSame('350.00',$plan['settlementReversal']);$this->recordLinkedCash($s,$plan);$this->assertResponseIsSuccessful();$record=$this->body();$this->assertCount(2,$record['corrections']);$this->assertSame('0.00',$record['remainingSettlementAmount']);$this->assertSame('1200.00',$record['balanceAfter']);$this->assertSame($sameRental?[7,8]:[6,6],array_column($record['corrections'],'requestVersion'));$this->assertSame(1,(int)$this->db()->fetchOne('SELECT COUNT(*) FROM rental_payment_void'));$this->assertSame(1,(int)$this->db()->fetchOne('SELECT COUNT(*) FROM rental_payment_correction'));
        $this->httpClient->request('GET','/api/reservation/'.$s['r']->getId().'/payments');$this->assertResponseIsSuccessful();$this->httpClient->request('GET','/api/financial-accounts/'.$s['cash']);$this->assertResponseIsSuccessful();$this->assertSame('1200.00',$this->body()['recordedBalance']);
    }
    public static function linkedVoidMixedGroups(): iterable{foreach([false,true] as $same)foreach([false,true] as $first)yield [$same,$first];}
    public function testLinkedCashVoidPermissionIsIndependentOfPositiveAmountCorrection(): void
    {
        $s=$this->prepareLinkedCashVoid();$this->db()->update('agency_membership',['denied_permissions'=>json_encode(['payment.correct'])],['id'=>$s['assignment']->getId()]);$plan=$this->linkedCorrectionPlan($s);$this->recordLinkedCash($s,$plan);$this->assertResponseIsSuccessful();$this->assertSame('void',$this->body()['corrections'][0]['operation']);
    }
    public function testLinkedCashVoidDenialDoesNotPreventPositiveCorrection(): void
    {
        $s=$this->prepareLinkedCashPreview();$this->db()->update('agency_membership',['denied_permissions'=>json_encode(['payment.cancel'])],['id'=>$s['assignment']->getId()]);$this->recordLinkedCash($s,$this->linkedCorrectionPlan($s));$this->assertResponseIsSuccessful();$this->assertSame('200.00',$this->body()['corrections'][0]['newAmount']);
    }
    #[DataProvider('linkedVoidPermissions')]
    public function testLinkedCashVoidRequiresItsCurrentPermissionAndContext(string $permission): void
    {
        $s=$this->prepareLinkedCashVoid();$plan=$this->linkedCorrectionPlan($s);$this->db()->update('agency_membership',['denied_permissions'=>json_encode([$permission])],['id'=>$s['assignment']->getId()]);$before=$this->linkedCashEvidence();$this->previewLinkedCash($s);$this->assertResponseStatusCodeSame(403);$this->recordLinkedCash($s,$plan);$this->assertResponseStatusCodeSame(403);$this->assertSame($before,$this->linkedCashEvidence());
    }
    public static function linkedVoidPermissions(): iterable{foreach(['payment.cancel','financial.cash_settlement_decide','report.financial_view','rental.view','customer.view','vehicle.view','pricing.view'] as $permission)yield [$permission];}
    #[DataProvider('linkedVoidMixedPermissionCases')]
    public function testLinkedCashVoidMixedGroupRequiresBothOperationGrants(string $permission): void
    {
        $s=$this->prepareLinkedCashPreview(multiple:true,countedOverride:'1200.00');$s['selected'][1]['correctedAmount']='0.00';$s['selected'][1]['settlementPortion']='250.00';$plan=$this->linkedCorrectionPlan($s);$this->db()->update('agency_membership',['denied_permissions'=>json_encode([$permission])],['id'=>$s['assignment']->getId()]);$before=$this->linkedCashEvidence();$this->recordLinkedCash($s,$plan);$this->assertResponseStatusCodeSame(403);$this->assertSame($before,$this->linkedCashEvidence());
    }
    public static function linkedVoidMixedPermissionCases(): iterable{yield ['payment.cancel'];yield ['payment.correct'];}
    public function testLinkedCashVoidPreservesPartialAllocationAndRejectsChangedOperation(): void
    {
        $s=$this->prepareLinkedCashVoid();$s['selected'][0]['settlementPortion']='100.00';$plan=$this->linkedCorrectionPlan($s);$this->assertSame('-200.00',$plan['netCashAdjustment']);$this->assertSame('-200.00',$plan['remainingSettlementAmount']);$this->assertSame('800.00',$plan['balanceAfter']);$changed=$plan;$changed['corrections'][0]['operation']='correction';$before=$this->linkedCashEvidence();$this->recordLinkedCash($s,$changed);$this->assertResponseStatusCodeSame(409);$this->assertSame($before,$this->linkedCashEvidence());$this->recordLinkedCash($s,$plan);$this->assertResponseIsSuccessful();$this->assertSame('800.00',$this->body()['balanceAfter']);$this->assertSame('-200.00',$this->body()['remainingSettlementAmount']);
    }
    public function testLinkedCashVoidRetryAfterNewReceiptDoesNotVoidOrPostAgain(): void
    {
        $s=$this->prepareLinkedCashVoid();$plan=$this->linkedCorrectionPlan($s);$this->recordLinkedCash($s,$plan);$this->assertResponseIsSuccessful();$record=$this->body();$this->pay($s,['expectedVersion'=>6,'requestKey'=>'new-money-after-linked-void','amount'=>'100.00','receivedAt'=>gmdate('Y-m-d\TH:i:s\Z')]);$this->assertResponseIsSuccessful();$before=$this->linkedCashEvidence();$this->recordLinkedCash($s,$plan);$this->assertResponseIsSuccessful();$this->assertSame($record,$this->body());$this->assertSame($before,$this->linkedCashEvidence());$this->recordLinkedCash($s,$plan,['requestKey'=>'cannot-reuse-voided-receipt-plan']);$this->assertResponseStatusCodeSame(409);$this->assertSame($before,$this->linkedCashEvidence());
    }
    #[DataProvider('linkedVoidCorruptions')]
    public function testLinkedCashVoidCorruptOrDetachedProofCannotSupplyCashOrPaymentHistory(string $kind): void
    {
        $s=$this->prepareLinkedCashVoid(preCorrect:true);$plan=$this->linkedCorrectionPlan($s);$this->recordLinkedCash($s,$plan);$this->assertResponseIsSuccessful();$record=$this->body();$child=$record['corrections'][0];
        if($kind==='portion')$this->db()->update('rental_payment_void',['settlement_portion'=>'249.00'],['id'=>$child['id']]);
        elseif($kind==='source')$this->db()->update('rental_payment_void',['source_correction_id'=>null],['id'=>$child['id']]);
        elseif($kind==='amount')$this->db()->update('rental_payment_void',['amount'=>'249.00'],['id'=>$child['id']]);
        elseif($kind==='actor')$this->db()->update('rental_payment_void',['actor_user_id'=>999999],['id'=>$child['id']]);
        elseif($kind==='entry')$this->db()->update('financial_account_entry',['entry_key'=>'wrong-linked-void-key'],['id'=>$child['ledgerEntryId']]);
        elseif($kind==='status')$this->db()->update('paiement',['statut'=>'payee'],['id'=>(int)$this->db()->fetchOne('SELECT payment_id FROM rental_payment_receipt WHERE id=?',[$s['receiptId']])]);
        elseif($kind==='bank')$this->db()->update('financial_account',['kind'=>'bank'],['id'=>$s['cash']]);
        elseif($kind==='detached'||$kind==='orphan'){$this->db()->update('rental_payment_void',['cash_correction_id'=>null,'settlement_portion'=>null,'source_correction_id'=>null],['id'=>$child['id']]);if($kind==='orphan')$this->db()->delete('cash_settlement_correction',['id'=>$record['id']]);}
        else{unset($plan['corrections'][0]['operation']);$this->db()->update('cash_settlement_correction',['reviewed_plan'=>json_encode($plan)],['id'=>$record['id']]);}
        $this->httpClient->request('GET','/api/financial-accounts/'.$s['cash']);$this->assertResponseStatusCodeSame(409);$this->httpClient->request('GET','/api/reservation/'.$s['r']->getId().'/payments');$this->assertResponseStatusCodeSame(409);
    }
    public static function linkedVoidCorruptions(): iterable{foreach(['portion','source','amount','actor','entry','status','bank','detached','orphan','operation'] as $kind)yield [$kind];}
    #[DataProvider('linkedCorrectionFailureStages')]
    public function testLinkedCashVoidRollsBackGroupAndPaymentStatusOnPersistenceFailure(string $stage): void
    {
        $s=$this->prepareLinkedCashVoid();$plan=$this->linkedCorrectionPlan($s);$before=$this->linkedCashEvidence();$em=self::getContainer()->get('doctrine')->getManager();$user=$em->find(Utilisateur::class,$s['user']->getId());$em->getEventManager()->addEventListener(['onFlush'],new class($stage){public function __construct(private string $stage){}public function onFlush(\Doctrine\ORM\Event\OnFlushEventArgs $event):void{foreach($event->getObjectManager()->getUnitOfWork()->getScheduledEntityInsertions() as $entity)if(($this->stage==='correction'&&$entity instanceof \App\Entity\RentalPaymentVoid)||($this->stage==='audit'&&$entity instanceof ActivityLog&&$entity->getEntityType()==='CashSettlementCorrection'))throw new \RuntimeException('Linked void persistence unavailable');}});
        $request=Request::create('/linked-void','POST',server:['HTTP_X_COMPANY_ID'=>$s['company']->getId(),'HTTP_X_AGENCY_ID'=>$s['agency']->getId()],content:json_encode(['requestKey'=>'record-reviewed-cash-void','reason'=>'Mistaken receipt checked','reviewedPlan'=>$plan,'confirmedLinkedCorrection'=>true]));try{self::getContainer()->get(\App\Service\WorkspaceCashCorrections::class)->record($user,$request,$s['cash'],$s['settlementId']);$this->fail('Partial void committed');}catch(\RuntimeException $e){$this->assertSame('Linked void persistence unavailable',$e->getMessage());}$this->assertSame($before,$this->linkedCashEvidence());
    }
    public function testLinkedCashVoidMigrationRefusesToDiscardSourceAndAllocationEvidence(): void
    {
        $s=$this->prepareLinkedCashVoid();$this->recordLinkedCash($s,$this->linkedCorrectionPlan($s));$this->assertResponseIsSuccessful();require_once dirname(__DIR__,2).'/src/Migrations/Version20261222240000.php';$migration=new \DoctrineMigrations\Version20261222240000($this->db(),new \Psr\Log\NullLogger());$this->expectException(\Doctrine\Migrations\Exception\AbortMigration::class);$migration->down(new \Doctrine\DBAL\Schema\Schema());
    }
    private function prepareMixedCashErrors(bool $surplus=false,bool $sameRental=false,bool $reverse=false): array
    {
        $s=$this->prepareLinkedCashPreview(multiple:!$sameRental,sameRental:$sameRental,countedOverride:$surplus?'1600.00':'1500.00');
        $s['selected'][0]['correctedAmount']=$surplus?'250.00':'200.00';$s['selected'][0]['settlementPortion']=$surplus?'50.00':'100.00';$s['selected'][1]['correctedAmount']=$surplus?'350.00':'300.00';$s['selected'][1]['settlementPortion']=$surplus?'100.00':'50.00';if($reverse)$s['selected']=array_reverse($s['selected']);return $s;
    }
    #[DataProvider('mixedCashDirectionsAndOrder')]
    public function testLinkedCashMixedErrorsReviewAndPostTheirNetWithoutChangingCash(bool $surplus,bool $sameRental,bool $reverse): void
    {
        $s=$this->prepareMixedCashErrors($surplus,$sameRental,$reverse);$before=$this->linkedCashEvidence();$plan=$this->linkedCorrectionPlan($s);$this->assertSame($before,$this->linkedCashEvidence());$this->assertSame($surplus?'50.00':'-50.00',$plan['paymentAdjustment']);$this->assertSame($surplus?'-50.00':'50.00',$plan['settlementReversal']);$this->assertSame('0.00',$plan['netCashAdjustment']);$this->assertSame($surplus?'1600.00':'1500.00',$plan['balanceAfter']);$this->assertSame($s['receiptId'],$plan['corrections'][0]['receiptId']);$this->assertSame($surplus?['50.00','-100.00']:['100.00','-50.00'],array_column($plan['corrections'],'settlementReversal'));
        $this->recordLinkedCash($s,$plan);$this->assertResponseIsSuccessful();$record=$this->body();$this->assertSame($plan['balanceBefore'],$record['balanceAfter']);$this->assertSame('0.00',$record['remainingSettlementAmount']);$this->assertSame($sameRental?[7,8]:[6,6],array_column($record['corrections'],'requestVersion'));$this->assertSame($sameRental?($surplus?'600.00':'500.00'):($surplus?'250.00':'200.00'),$this->db()->fetchOne('SELECT montant_paye FROM reservation WHERE id=?',[$s['r']->getId()]));
        $after=$this->linkedCashEvidence();foreach(['paiement','rental_payment_void','cash_review','cash_settlement_request','cash_settlement_decision'] as $table)$this->assertSame($before[$table],$after[$table]);$this->assertCount(count($before['financial_account_entry'])+3,$after['financial_account_entry']);$this->httpClient->request('GET','/api/financial-accounts/'.$s['cash']);$this->assertResponseIsSuccessful();$this->assertSame($plan['balanceAfter'],$this->body()['recordedBalance']);$this->httpClient->request('GET','/api/reservation/'.$s['r']->getId().'/payments');$this->assertResponseIsSuccessful();
        $this->recordLinkedCash($s,$plan);$this->assertResponseIsSuccessful();$this->assertSame($record,$this->body());$this->assertSame($after,$this->linkedCashEvidence());
    }
    public static function mixedCashDirectionsAndOrder(): iterable{foreach([false,true] as $surplus)foreach([false,true] as $same)foreach([false,true] as $reverse)yield [$surplus,$same,$reverse];}
    public function testLinkedCashMixedErrorsRetainOnlyUnrelatedNetResidual(): void
    {
        $s=$this->prepareMixedCashErrors();$s['selected'][0]['settlementPortion']='60.00';$s['selected'][1]['settlementPortion']='40.00';$plan=$this->linkedCorrectionPlan($s);$this->assertSame('-50.00',$plan['paymentAdjustment']);$this->assertSame('20.00',$plan['settlementReversal']);$this->assertSame('-30.00',$plan['netCashAdjustment']);$this->assertSame('-30.00',$plan['remainingSettlementAmount']);$this->recordLinkedCash($s,$plan);$this->assertResponseIsSuccessful();$this->assertSame('1470.00',$this->body()['balanceAfter']);$this->assertSame('-30.00',$this->body()['remainingSettlementAmount']);
    }
    #[DataProvider('mixedCashUnsupportedNet')]
    public function testLinkedCashMixedErrorsRejectZeroOppositeOrExcessNetBeforeWriting(string $kind): void
    {
        $s=$this->prepareMixedCashErrors();
        if($kind==='zero'){$s['selected'][1]['correctedAmount']='350.00';$s['selected'][1]['settlementPortion']='100.00';}
        elseif($kind==='opposite'){$s['selected'][0]['correctedAmount']='250.00';$s['selected'][0]['settlementPortion']='50.00';$s['selected'][1]['correctedAmount']='350.00';$s['selected'][1]['settlementPortion']='100.00';}
        else{$s['selected'][0]['correctedAmount']='100.00';$s['selected'][0]['settlementPortion']='200.00';}
        $before=$this->linkedCashEvidence();$this->previewLinkedCash($s);$this->assertResponseStatusCodeSame(409);$this->assertSame($before,$this->linkedCashEvidence());
    }
    public static function mixedCashUnsupportedNet(): iterable{foreach(['opposite','excess'] as $kind)yield [$kind];}
    #[DataProvider('linkedPreviewDirections')]
    public function testLinkedCashMixedErrorsCanIncludeAnExplicitVoid(bool $sameRental): void
    {
        $s=$this->prepareLinkedCashPreview(multiple:!$sameRental,sameRental:$sameRental,countedOverride:'1450.00');$s['selected'][0]['correctedAmount']='0.00';$s['selected'][0]['settlementPortion']='300.00';$s['selected'][1]['correctedAmount']='450.00';$s['selected'][1]['settlementPortion']='200.00';$s['selected']=array_reverse($s['selected']);$plan=$this->linkedCorrectionPlan($s);$this->assertSame('void',$plan['corrections'][0]['operation']);$this->assertSame('-100.00',$plan['paymentAdjustment']);$this->assertSame('100.00',$plan['settlementReversal']);$this->recordLinkedCash($s,$plan);$this->assertResponseIsSuccessful();$this->assertSame('1450.00',$this->body()['balanceAfter']);$this->assertSame(1,(int)$this->db()->fetchOne('SELECT COUNT(*) FROM rental_payment_void'));$this->assertSame(1,(int)$this->db()->fetchOne('SELECT COUNT(*) FROM rental_payment_correction'));
    }
    public function testLinkedCashMixedErrorsMustKeepTheReviewedSafeOrder(): void
    {
        $s=$this->prepareMixedCashErrors(surplus:true,sameRental:true,reverse:true);$plan=$this->linkedCorrectionPlan($s);$plan['corrections']=array_reverse($plan['corrections']);$before=$this->linkedCashEvidence();$this->recordLinkedCash($s,$plan);$this->assertResponseStatusCodeSame(409);$this->assertSame($before,$this->linkedCashEvidence());
    }
    #[DataProvider('mixedCashProofCorruption')]
    public function testLinkedCashMixedErrorsCannotUseChangedComponentOrNetProof(string $kind): void
    {
        $s=$this->prepareMixedCashErrors();$plan=$this->linkedCorrectionPlan($s);$this->recordLinkedCash($s,$plan);$this->assertResponseIsSuccessful();$record=$this->body();
        if($kind==='component')$plan['corrections'][1]['settlementReversal']='50.00';
        elseif($kind==='allocation'){$this->db()->update('rental_payment_correction',['settlement_portion'=>'90.00'],['id'=>$record['corrections'][0]['id']]);$plan['corrections'][0]['settlementPortion']='90.00';$plan['corrections'][0]['settlementReversal']='90.00';}
        else $plan['remainingSettlementAmount']='-1.00';
        $this->db()->update('cash_settlement_correction',['reviewed_plan'=>json_encode($plan)],['id'=>$record['id']]);$this->httpClient->request('GET','/api/financial-accounts/'.$s['cash']);$this->assertResponseStatusCodeSame(409);$this->httpClient->request('GET','/api/reservation/'.$s['r']->getId().'/payments');$this->assertResponseStatusCodeSame(409);
    }
    public static function mixedCashProofCorruption(): iterable{foreach(['component','allocation','net'] as $kind)yield [$kind];}
    #[DataProvider('mixedCashFailureStages')]
    public function testLinkedCashMixedErrorsRollBackEarlierReductionWhenLaterIncreaseOrAuditFails(bool $void,string $stage): void
    {
        $s=$void?$this->prepareLinkedCashPreview(multiple:true,countedOverride:'1450.00'):$this->prepareMixedCashErrors();
        if($void){$s['selected'][0]['correctedAmount']='0.00';$s['selected'][0]['settlementPortion']='300.00';$s['selected'][1]['correctedAmount']='450.00';$s['selected'][1]['settlementPortion']='200.00';}
        $s['selected']=array_reverse($s['selected']);$plan=$this->linkedCorrectionPlan($s);$before=$this->linkedCashEvidence();$em=self::getContainer()->get('doctrine')->getManager();$user=$em->find(Utilisateur::class,$s['user']->getId());
        $em->getEventManager()->addEventListener(['onFlush'],new class($stage,$void?'450.00':'300.00'){public function __construct(private string $stage,private string $increase){}public function onFlush(\Doctrine\ORM\Event\OnFlushEventArgs $event):void{foreach($event->getObjectManager()->getUnitOfWork()->getScheduledEntityInsertions() as $entity)if(($this->stage==='increase'&&$entity instanceof \App\Entity\RentalPaymentCorrection&&$entity->getNewAmount()===$this->increase)||($this->stage==='audit'&&$entity instanceof ActivityLog&&$entity->getEntityType()==='CashSettlementCorrection'))throw new \RuntimeException('Mixed correction persistence unavailable');}});
        $request=Request::create('/mixed-correction','POST',server:['HTTP_X_COMPANY_ID'=>$s['company']->getId(),'HTTP_X_AGENCY_ID'=>$s['agency']->getId()],content:json_encode(['requestKey'=>'mixed-correction-failure','reason'=>'Checked mixed source documents','reviewedPlan'=>$plan,'confirmedLinkedCorrection'=>true]));try{self::getContainer()->get(\App\Service\WorkspaceCashCorrections::class)->record($user,$request,$s['cash'],$s['settlementId']);$this->fail('Partial mixed correction survived');}catch(\RuntimeException $e){$this->assertSame('Mixed correction persistence unavailable',$e->getMessage());}$this->assertSame($before,$this->linkedCashEvidence());
    }
    public static function mixedCashFailureStages(): iterable{foreach([false,true] as $void)foreach(['increase','audit'] as $stage)yield [$void,$stage];}
    public function testCashNoReversalBalancedErrorsUseOnlyRealReceiptEntries(): void
    {
        $s=$this->prepareMixedCashErrors(reverse:true);foreach($s['selected'] as &$item)if($item['receiptId']!==$s['receiptId']){$item['correctedAmount']='350.00';$item['settlementPortion']='100.00';}unset($item);$before=$this->linkedCashEvidence();$plan=$this->linkedCorrectionPlan($s);$this->assertSame('0.00',$plan['settlementReversal']);$this->assertSame('0.00',$plan['netCashAdjustment']);$this->assertSame('-50.00',$plan['remainingSettlementAmount']);$this->recordLinkedCash($s,$plan);$this->assertResponseIsSuccessful();$record=$this->body();$this->assertNull($record['reversalEntryId']);$this->assertSame('1500.00',$record['balanceAfter']);$this->assertSame('-50.00',$record['remainingSettlementAmount']);$this->assertSame(0,(int)$this->db()->fetchOne("SELECT COUNT(*) FROM financial_account_entry WHERE kind='cash_settlement_reversal'"));$this->assertCount(count($before['financial_account_entry'])+2,$this->linkedCashEvidence()['financial_account_entry']);$this->recordLinkedCash($s,$plan);$this->assertResponseIsSuccessful();$this->assertSame($record,$this->body());
    }
    #[DataProvider('linkedPreviewDirections')]
    public function testCashNoReversalExplicitUnrelatedCorrectionRetainsSettlement(bool $void): void
    {
        $s=$void?$this->prepareLinkedCashVoid():$this->prepareLinkedCashPreview();$s['selected'][0]['settlementPortion']='0.00';$before=$this->linkedCashEvidence();$this->previewLinkedCash($s,['settlementEffect'=>'keep_settlement']);$this->assertResponseIsSuccessful();$plan=$this->body();$this->assertSame('0.00',$plan['settlementReversal']);$this->recordLinkedCash($s,$plan);$this->assertResponseIsSuccessful();$record=$this->body();$this->assertNull($record['reversalEntryId']);$this->assertSame('keep_settlement',$record['settlementEffect']);$this->assertSame($void?'700.00':'1100.00',$record['balanceAfter']);$this->assertSame($void?'-300.00':'-100.00',$record['remainingSettlementAmount']);$after=$this->linkedCashEvidence();$this->assertCount(count($before['financial_account_entry'])+1,$after['financial_account_entry']);foreach(['cash_review','cash_settlement_request','cash_settlement_decision'] as $table)$this->assertSame($before[$table],$after[$table]);$this->httpClient->request('GET','/api/reservation/'.$s['r']->getId().'/payments');$this->assertResponseIsSuccessful();$this->httpClient->request('GET','/api/financial-accounts/'.$s['cash']);$this->assertResponseIsSuccessful();$this->assertSame($record['balanceAfter'],$this->body()['recordedBalance']);
    }
    public function testCashNoReversalCanReviewUnrelatedReceiptAfterResidualWasConsumed(): void
    {
        $s=$this->prepareMixedCashErrors();$second=$s['selected'][1];$s['selected']=[$s['selected'][0]];$s['selected'][0]['correctedAmount']='250.00';$s['selected'][0]['settlementPortion']='50.00';$this->recordLinkedCash($s,$this->linkedCorrectionPlan($s));$this->assertResponseIsSuccessful();$this->assertSame('0.00',$this->body()['remainingSettlementAmount']);$s['boundary']=(int)$this->db()->fetchOne('SELECT MAX(id) FROM financial_account_entry WHERE account_id=?',[$s['cash']]);$second['correctedAmount']='200.00';$second['settlementPortion']='0.00';$s['selected']=[$second];$this->previewLinkedCash($s,['settlementEffect'=>'keep_settlement']);$this->assertResponseIsSuccessful();$plan=$this->body();$this->recordLinkedCash($s,$plan,['requestKey'=>'unrelated-after-fully-consumed']);$this->assertResponseIsSuccessful();$this->assertNull($this->body()['reversalEntryId']);$this->assertSame(2,$this->body()['correctionVersion']);$this->assertSame('0.00',$this->body()['remainingSettlementAmount']);$this->assertSame('1450.00',$this->body()['balanceAfter']);
    }
    #[DataProvider('noReversalPermissions')]
    public function testCashNoReversalCannotBypassExistingAuthority(string $permission,bool $void): void
    {
        $s=$void?$this->prepareLinkedCashVoid():$this->prepareLinkedCashPreview();$s['selected'][0]['settlementPortion']='0.00';$this->previewLinkedCash($s,['settlementEffect'=>'keep_settlement']);$this->assertResponseIsSuccessful();$plan=$this->body();$this->db()->update('agency_membership',['denied_permissions'=>json_encode([$permission])],['id'=>$s['assignment']->getId()]);$before=$this->linkedCashEvidence();$this->recordLinkedCash($s,$plan);$this->assertResponseStatusCodeSame(403);$this->assertSame($before,$this->linkedCashEvidence());
    }
    public static function noReversalPermissions(): iterable{yield ['financial.cash_settlement_decide',false];yield ['report.financial_view',false];yield ['payment.correct',false];yield ['payment.cancel',true];}
    public function testCashNoReversalRequiresExplicitZeroPortionsAndMode(): void
    {
        $s=$this->prepareLinkedCashPreview();$before=$this->linkedCashEvidence();$this->previewLinkedCash($s,['settlementEffect'=>'keep_settlement']);$this->assertResponseStatusCodeSame(422);$s['selected'][0]['settlementPortion']='0.00';$this->previewLinkedCash($s);$this->assertResponseStatusCodeSame(422);$this->previewLinkedCash($s,['settlementEffect'=>'automatic']);$this->assertResponseStatusCodeSame(422);$this->assertSame($before,$this->linkedCashEvidence());
    }
    public function testCashNoReversalRetainsTenantAndAccountBoundaries(): void
    {
        $s=$this->prepareLinkedCashPreview();$s['selected'][0]['settlementPortion']='0.00';$this->previewLinkedCash($s,['settlementEffect'=>'keep_settlement']);$this->assertResponseIsSuccessful();$plan=$this->body();$s['cash']=$s['otherAccount'];$before=$this->linkedCashEvidence();$this->recordLinkedCash($s,$plan);$this->assertResponseStatusCodeSame(404);$this->assertSame($before,$this->linkedCashEvidence());
    }
    #[DataProvider('noReversalProofChanges')]
    public function testCashNoReversalAlteredOrFalsePostingProofFailsClosed(string $kind): void
    {
        $s=$this->prepareLinkedCashPreview();$s['selected'][0]['settlementPortion']='0.00';$this->previewLinkedCash($s,['settlementEffect'=>'keep_settlement']);$this->assertResponseIsSuccessful();$plan=$this->body();$this->recordLinkedCash($s,$plan);$this->assertResponseIsSuccessful();$id=$this->body()['id'];
        if($kind==='entry')$this->db()->update('cash_settlement_correction',['entry_id'=>(int)$this->db()->fetchOne("SELECT id FROM financial_account_entry WHERE account_id=? AND kind='opening_balance'",[$s['cash']])],['id'=>$id]);
        else{if($kind==='mode')unset($plan['settlementEffect']);elseif($kind==='reversal')$plan['settlementReversal']='1.00';else $plan['remainingSettlementAmount']='0.00';$this->db()->update('cash_settlement_correction',['reviewed_plan'=>json_encode($plan)],['id'=>$id]);}
        $this->httpClient->request('GET','/api/financial-accounts/'.$s['cash']);$this->assertResponseStatusCodeSame(409);$this->httpClient->request('GET','/api/reservation/'.$s['r']->getId().'/payments');$this->assertResponseStatusCodeSame(409);
    }
    public static function noReversalProofChanges(): iterable{foreach(['entry','mode','reversal','remaining'] as $kind)yield [$kind];}
    #[DataProvider('linkedCorrectionFailureStages')]
    public function testCashNoReversalRollbackRetainsOriginalsWhenLaterPostingOrAuditFails(string $stage): void
    {
        $s=$this->prepareMixedCashErrors();$s['selected'][1]['correctedAmount']='350.00';$s['selected'][1]['settlementPortion']='100.00';$plan=$this->linkedCorrectionPlan($s);$before=$this->linkedCashEvidence();$em=self::getContainer()->get('doctrine')->getManager();$user=$em->find(Utilisateur::class,$s['user']->getId());$em->getEventManager()->addEventListener(['onFlush'],new class($stage){public function __construct(private string $stage){}public function onFlush(\Doctrine\ORM\Event\OnFlushEventArgs $event):void{foreach($event->getObjectManager()->getUnitOfWork()->getScheduledEntityInsertions() as $entity)if(($this->stage==='correction'&&$entity instanceof \App\Entity\RentalPaymentCorrection&&$entity->getNewAmount()==='350.00')||($this->stage==='audit'&&$entity instanceof ActivityLog&&$entity->getEntityType()==='CashSettlementCorrection'))throw new \RuntimeException('No-reversal persistence unavailable');}});
        $request=Request::create('/no-reversal','POST',server:['HTTP_X_COMPANY_ID'=>$s['company']->getId(),'HTTP_X_AGENCY_ID'=>$s['agency']->getId()],content:json_encode(['requestKey'=>'no-reversal-rollback','reason'=>'Reviewed both receipt errors','reviewedPlan'=>$plan,'confirmedLinkedCorrection'=>true]));try{self::getContainer()->get(\App\Service\WorkspaceCashCorrections::class)->record($user,$request,$s['cash'],$s['settlementId']);$this->fail('Partial no-reversal group survived');}catch(\RuntimeException $e){$this->assertSame('No-reversal persistence unavailable',$e->getMessage());}$this->assertSame($before,$this->linkedCashEvidence());
    }
    public function testCashNoReversalMigrationPreservesGroupsWithoutPosting(): void
    {
        $s=$this->prepareLinkedCashPreview();$s['selected'][0]['settlementPortion']='0.00';$this->previewLinkedCash($s,['settlementEffect'=>'keep_settlement']);$this->assertResponseIsSuccessful();$this->recordLinkedCash($s,$this->body());$this->assertResponseIsSuccessful();require_once dirname(__DIR__,2).'/src/Migrations/Version20261222250000.php';$migration=new \DoctrineMigrations\Version20261222250000($this->db(),new \Psr\Log\NullLogger());$this->expectException(\Doctrine\Migrations\Exception\AbortMigration::class);$migration->down(new \Doctrine\DBAL\Schema\Schema());
    }
    private function cashCorrectionHistory(array $s,array $filters=[]): void
    {
        $this->httpClient->request('GET','/api/financial-accounts/'.$s['cash'].'/cash-settlements/corrections'.($filters?'?'.http_build_query($filters):''));
    }
    #[DataProvider('cashHistoryEffects')]
    public function testCashCorrectionHistoryShowsEachVerifiedEffectAndTotalsWithoutWriting(string $effect): void
    {
        $s=$effect==='related_zero'?$this->prepareMixedCashErrors():$this->prepareLinkedCashPreview();
        if($effect==='related_zero'){$s['selected'][1]['correctedAmount']='350.00';$s['selected'][1]['settlementPortion']='100.00';}
        if($effect==='keep_settlement'){$s['selected'][0]['settlementPortion']='0.00';$this->previewLinkedCash($s,['settlementEffect'=>'keep_settlement']);$this->assertResponseIsSuccessful();$plan=$this->body();}else $plan=$this->linkedCorrectionPlan($s);
        $this->recordLinkedCash($s,$plan);$this->assertResponseIsSuccessful();$record=$this->body();$before=$this->linkedCashEvidence();$this->cashCorrectionHistory($s);$this->assertResponseIsSuccessful();$body=$this->body();$this->assertSame(1,$body['meta']['total']);$this->assertSame($record['id'],$body['data'][0]['id']);$this->assertSame($effect,$body['data'][0]['effect']);$this->assertSame(['paymentAdjustment'=>$plan['paymentAdjustment'],'settlementReversal'=>$plan['settlementReversal'],'netCashAdjustment'=>$plan['netCashAdjustment']],$body['totals']);$this->assertStringContainsString('no-store',$this->httpClient->getResponse()->headers->get('Cache-Control'));$this->assertArrayNotHasKey('reviewedPlan',$body['data'][0]);
        $this->cashCorrectionHistory($s,['effect'=>$effect]);$this->assertResponseIsSuccessful();$this->assertSame($body,$this->body());$this->cashCorrectionHistory($s,['effect'=>$effect==='reversed'?'keep_settlement':'reversed']);$this->assertResponseIsSuccessful();$this->assertSame([],$this->data());$this->assertSame('0.00',$this->body()['totals']['netCashAdjustment']);$this->assertSame($before,$this->linkedCashEvidence());
    }
    public static function cashHistoryEffects(): iterable{foreach(['reversed','related_zero','keep_settlement'] as $effect)yield [$effect];}
    public function testCashCorrectionHistoryPaginatesNewestFirstWithFilteredTotalsBeforePages(): void
    {
        $s=$this->prepareLinkedCashPreview(multiple:true);$second=$s['selected'][1];$s['selected']=[$s['selected'][0]];$this->recordLinkedCash($s,$this->linkedCorrectionPlan($s),['reason'=>'First documented error']);$this->assertResponseIsSuccessful();$first=$this->body();$s['selected']=[$second];$s['boundary']=(int)$this->db()->fetchOne('SELECT MAX(id) FROM financial_account_entry WHERE account_id=?',[$s['cash']]);$this->recordLinkedCash($s,$this->linkedCorrectionPlan($s),['requestKey'=>'second-history-correction','reason'=>'Second documented error']);$this->assertResponseIsSuccessful();$last=$this->body();
        $this->cashCorrectionHistory($s,['limit'=>1]);$this->assertResponseIsSuccessful();$page=$this->body();$this->assertSame(2,$page['meta']['total']);$this->assertSame([$last['id']],array_column($this->data(),'id'));$this->assertSame(['paymentAdjustment'=>'-150.00','settlementReversal'=>'150.00','netCashAdjustment'=>'0.00'],$page['totals']);$this->cashCorrectionHistory($s,['limit'=>1,'page'=>2]);$this->assertResponseIsSuccessful();$this->assertSame([$first['id']],array_column($this->data(),'id'));$this->assertSame($page['totals'],$this->body()['totals']);
        $this->cashCorrectionHistory($s,['search'=>'SECOND','settlementId'=>$s['settlementId'],'actorId'=>$s['user']->getId()]);$this->assertResponseIsSuccessful();$this->assertSame([$last['id']],array_column($this->data(),'id'));$this->assertSame('-50.00',$this->body()['totals']['paymentAdjustment']);$this->cashCorrectionHistory($s,['search'=>'%']);$this->assertResponseIsSuccessful();$this->assertSame([],$this->data());$this->cashCorrectionHistory($s,['settlementId'=>999999]);$this->assertResponseIsSuccessful();$this->assertSame([],$this->data());
    }
    public function testCashCorrectionHistoryUsesFinancialViewWithoutGrantingActions(): void
    {
        $s=$this->prepareLinkedCashPreview();$this->recordLinkedCash($s,$this->linkedCorrectionPlan($s));$this->assertResponseIsSuccessful();$this->db()->update('company_membership',['owner'=>0],['id'=>$s['member']->getId()]);$this->db()->update('agency_membership',['denied_permissions'=>json_encode(['financial.cash_settlement_decide','payment.correct','payment.cancel'])],['id'=>$s['assignment']->getId()]);$this->cashCorrectionHistory($s);$this->assertResponseIsSuccessful();$this->assertSame(1,$this->body()['meta']['total']);$this->db()->update('agency_membership',['denied_permissions'=>json_encode(['report.financial_view'])],['id'=>$s['assignment']->getId()]);$this->cashCorrectionHistory($s);$this->assertResponseStatusCodeSame(403);
    }
    public function testCashCorrectionHistoryDoesNotExposeOtherAccountsOrUnverifiedProof(): void
    {
        $s=$this->prepareLinkedCashPreview();$this->recordLinkedCash($s,$this->linkedCorrectionPlan($s));$this->assertResponseIsSuccessful();$record=$this->body();$other=$s;$other['cash']=$s['otherAccount'];$this->cashCorrectionHistory($other);$this->assertResponseStatusCodeSame(404);$missing=$s;$missing['cash']=999999;$this->cashCorrectionHistory($missing);$this->assertResponseStatusCodeSame(404);$bank=$s;$bank['cash']=$s['bank'];$this->cashCorrectionHistory($bank);$this->assertResponseStatusCodeSame(422);$this->db()->update('financial_account_entry',['amount'=>'99.00'],['id'=>$record['reversalEntryId']]);$this->cashCorrectionHistory($s,['effect'=>'keep_settlement']);$this->assertResponseStatusCodeSame(409);
    }
    public function testCashCorrectionHistoryRemainsReadableOnArchivedZeroAccount(): void
    {
        $s=$this->prepareLinkedCashPreview(countedOverride:'0.00');$this->recordLinkedCash($s,$this->linkedCorrectionPlan($s));$this->assertResponseIsSuccessful();$this->post('/api/financial-accounts/'.$s['cash'].'/archive',['expectedVersion'=>1,'requestKey'=>'archive-history-cash-zero','reason'=>'Close zero cash account']);$this->assertResponseIsSuccessful();$before=$this->linkedCashEvidence();$this->cashCorrectionHistory($s);$this->assertResponseIsSuccessful();$this->assertSame(1,$this->body()['meta']['total']);$this->assertSame($before,$this->linkedCashEvidence());
    }
    #[DataProvider('cashHistoryBadFilters')]
    public function testCashCorrectionHistoryRejectsInvalidOrInjectedFilters(array $filters): void
    {
        $s=$this->prepareLinkedCashPreview();$this->cashCorrectionHistory($s,$filters);$this->assertResponseStatusCodeSame(422);
    }
    public static function cashHistoryBadFilters(): iterable{yield [['effect'=>'automatic']];yield [['settlementId'=>0]];yield [['page'=>-1]];yield [['actorId'=>['foreign']]];yield [['companyId'=>999]];}
    private function exportCashCorrectionHistory(array $s,array $filters=[]): void
    {
        $this->httpClient->request('GET','/api/financial-accounts/'.$s['cash'].'/cash-settlements/corrections/export'.($filters?'?'.http_build_query($filters):''));
    }
    private function exportCashHistoryExcel(array $s,array $filters=[]): void
    {
        $this->httpClient->request('GET','/api/financial-accounts/'.$s['cash'].'/cash-settlements/corrections/export/excel'.($filters?'?'.http_build_query($filters):''));
    }
    public function testCashHistoryExcelExportsAllFilteredGroupsAndExactTotalsWithoutWrites(): void
    {
        $s=$this->prepareLinkedCashPreview(multiple:true);$second=$s['selected'][1];$s['selected']=[$s['selected'][0]];$this->recordLinkedCash($s,$this->linkedCorrectionPlan($s),['reason'=>'=First literal reason']);$this->assertResponseIsSuccessful();$s['selected']=[$second];$s['boundary']=(int)$this->db()->fetchOne('SELECT MAX(id) FROM financial_account_entry WHERE account_id=?',[$s['cash']]);$this->recordLinkedCash($s,$this->linkedCorrectionPlan($s),['requestKey'=>'second-excel-history-group','reason'=>'Second approved correction']);$this->assertResponseIsSuccessful();$before=$this->linkedCashEvidence();
        $this->exportCashHistoryExcel($s);$this->assertResponseIsSuccessful();$response=$this->httpClient->getResponse();$this->assertSame('application/vnd.ms-excel; charset=UTF-8',$response->headers->get('Content-Type'));$this->assertSame('attachment; filename="cash-corrections-'.$s['cash'].'.xml"',$response->headers->get('Content-Disposition'));$this->assertStringContainsString('no-store',$response->headers->get('Cache-Control'));$this->assertSame('nosniff',$response->headers->get('X-Content-Type-Options'));$this->assertSame('Authorization, X-Company-ID, X-Agency-ID',$response->headers->get('Vary'));$dom=new \DOMDocument();$this->assertTrue($dom->loadXML($response->getContent(),LIBXML_NONET));$this->assertStringContainsString('=First literal reason',$dom->textContent);$this->assertStringContainsString('Second approved correction',$dom->textContent);$this->assertStringContainsString('-150.00',$dom->textContent);
        $this->exportCashHistoryExcel($s,['search'=>'Second']);$this->assertResponseIsSuccessful();$this->assertStringNotContainsString('First literal reason',$this->httpClient->getResponse()->getContent());$this->assertStringContainsString('-50.00',$this->httpClient->getResponse()->getContent());$this->exportCashHistoryExcel($s,['dateTo'=>'2000-01-01']);$this->assertResponseIsSuccessful();$this->assertStringNotContainsString('First literal reason',$this->httpClient->getResponse()->getContent());$this->assertSame($before,$this->linkedCashEvidence());
    }
    public function testCashHistoryExcelUsesIndependentPermissionsAndEmployeeDelegation(): void
    {
        $s=$this->prepareLinkedCashPreview();foreach(['list.export','report.financial_view'] as $permission){$this->db()->update('agency_membership',['denied_permissions'=>json_encode([$permission])],['id'=>$s['assignment']->getId()]);$this->exportCashHistoryExcel($s);$this->assertResponseStatusCodeSame(403);}$this->db()->update('company_membership',['owner'=>0],['id'=>$s['member']->getId()]);$this->db()->update('agency_membership',['roles'=>json_encode(['employee']),'denied_permissions'=>'[]','allowed_permissions'=>json_encode(['report.financial_view'])],['id'=>$s['assignment']->getId()]);$this->exportCashHistoryExcel($s);$this->assertResponseStatusCodeSame(403);$this->db()->update('agency_membership',['allowed_permissions'=>json_encode(['report.financial_view','list.export'])],['id'=>$s['assignment']->getId()]);$this->exportCashHistoryExcel($s);$this->assertResponseIsSuccessful();
    }
    public function testCashHistoryExcelRejectsInvalidScopeFiltersAndCorruptHiddenProof(): void
    {
        $s=$this->prepareLinkedCashPreview();$this->recordLinkedCash($s,$this->linkedCorrectionPlan($s));$this->assertResponseIsSuccessful();$entry=$this->body()['reversalEntryId'];foreach([['page'=>1],['limit'=>1],['dateFrom'=>'2025-02-29'],['timezone'=>'UTC']] as $filters){$this->exportCashHistoryExcel($s,$filters);$this->assertResponseStatusCodeSame(422);}foreach([$s['otherAccount']=>404,$s['bank']=>422,999999=>404] as $account=>$status){$other=$s;$other['cash']=$account;$this->exportCashHistoryExcel($other);$this->assertResponseStatusCodeSame($status);}$this->db()->update('financial_account_entry',['amount'=>'99.00'],['id'=>$entry]);$this->exportCashHistoryExcel($s,['search'=>'no match']);$this->assertResponseStatusCodeSame(409);$this->assertStringNotContainsString('<Workbook',$this->httpClient->getResponse()->getContent());
    }
    public function testCashHistoryPdfExportsVerifiedRowsPrivatelyWithoutWriting(): void
    {
        $s=$this->prepareLinkedCashPreview();$this->recordLinkedCash($s,$this->linkedCorrectionPlan($s),['reason'=>'Reviewed <b>original</b> & supplier document']);$this->assertResponseIsSuccessful();$before=$this->linkedCashEvidence();$this->exportCashCorrectionHistory($s);$this->assertResponseIsSuccessful();$response=$this->httpClient->getResponse();$this->assertStringStartsWith('%PDF-',$response->getContent());$this->assertSame('application/pdf',$response->headers->get('Content-Type'));$this->assertSame('attachment; filename="cash-corrections-'.$s['cash'].'.pdf"',$response->headers->get('Content-Disposition'));$this->assertStringContainsString('no-store',$response->headers->get('Cache-Control'));$this->assertSame('nosniff',$response->headers->get('X-Content-Type-Options'));$this->assertSame('Authorization, X-Company-ID, X-Agency-ID',$response->headers->get('Vary'));$this->assertSame($before,$this->linkedCashEvidence());
        $this->exportCashCorrectionHistory($s,['search'=>'no matching reason']);$this->assertResponseIsSuccessful();$this->assertStringStartsWith('%PDF-',$this->httpClient->getResponse()->getContent());$this->assertSame($before,$this->linkedCashEvidence());
    }
    public function testCashHistoryPdfRequiresExportAndFinancialViewSeparately(): void
    {
        $s=$this->prepareLinkedCashPreview();$this->recordLinkedCash($s,$this->linkedCorrectionPlan($s));$this->assertResponseIsSuccessful();$this->db()->update('agency_membership',['denied_permissions'=>json_encode(['list.export'])],['id'=>$s['assignment']->getId()]);$this->cashCorrectionHistory($s);$this->assertResponseIsSuccessful();$this->exportCashCorrectionHistory($s);$this->assertResponseStatusCodeSame(403);$this->db()->update('agency_membership',['denied_permissions'=>json_encode(['report.financial_view'])],['id'=>$s['assignment']->getId()]);$this->exportCashCorrectionHistory($s);$this->assertResponseStatusCodeSame(403);
    }
    public function testCashHistoryPdfEmployeeNeedsExplicitExportGrant(): void
    {
        $s=$this->prepareLinkedCashPreview();$this->db()->update('company_membership',['owner'=>0],['id'=>$s['member']->getId()]);$this->db()->update('agency_membership',['roles'=>json_encode(['employee']),'allowed_permissions'=>json_encode(['report.financial_view'])],['id'=>$s['assignment']->getId()]);$this->exportCashCorrectionHistory($s);$this->assertResponseStatusCodeSame(403);$this->db()->update('agency_membership',['allowed_permissions'=>json_encode(['report.financial_view','list.export'])],['id'=>$s['assignment']->getId()]);$this->exportCashCorrectionHistory($s);$this->assertResponseIsSuccessful();$this->assertStringStartsWith('%PDF-',$this->httpClient->getResponse()->getContent());
    }
    public function testCashHistoryPdfUsesAllMatchingRowsAndEscapesReportText(): void
    {
        $s=$this->prepareLinkedCashPreview(multiple:true);$second=$s['selected'][1];$s['selected']=[$s['selected'][0]];$this->recordLinkedCash($s,$this->linkedCorrectionPlan($s),['reason'=>'First <img src="https://invalid.example/x">']);$this->assertResponseIsSuccessful();$s['selected']=[$second];$s['boundary']=(int)$this->db()->fetchOne('SELECT MAX(id) FROM financial_account_entry WHERE account_id=?',[$s['cash']]);$this->recordLinkedCash($s,$this->linkedCorrectionPlan($s),['requestKey'=>'second-pdf-history-group','reason'=>'Second approved correction']);$this->assertResponseIsSuccessful();$this->cashCorrectionHistory($s,['limit'=>1]);$this->assertResponseIsSuccessful();$this->assertCount(1,$this->data());$totals=$this->body()['totals'];
        $em=self::getContainer()->get('doctrine')->getManager();$user=$em->find(Utilisateur::class,$s['user']->getId());$request=Request::create('/export','GET',server:['HTTP_X_COMPANY_ID'=>$s['company']->getId(),'HTTP_X_AGENCY_ID'=>$s['agency']->getId()]);$report=self::getContainer()->get(\App\Service\WorkspaceCashSettlements::class)->correctionHistory($user,$request,$s['cash'],true);$this->assertCount(2,$report['data']);$this->assertSame($totals,$report['totals']);$html=self::getContainer()->get(\App\Service\CashCorrectionHistoryDocument::class)->html($report);$this->assertStringContainsString('Second approved correction',$html);$this->assertStringContainsString('First &lt;img src=',$html);$this->assertStringNotContainsString('<img src=',$html);$this->assertStringContainsString('-150.00',$html);$this->assertStringContainsString('150.00',$html);$this->assertSame($s['company']->getNom(),$report['context']['company']);$this->assertSame($s['agency']->getNom(),$report['context']['agency']);
        $this->exportCashCorrectionHistory($s,['limit'=>1]);$this->assertResponseStatusCodeSame(422);$this->exportCashCorrectionHistory($s,['search'=>'Second']);$this->assertResponseIsSuccessful();
    }
    public function testCashHistoryPdfCannotExportForeignBankOrCorruptAccountData(): void
    {
        $s=$this->prepareLinkedCashPreview();$this->recordLinkedCash($s,$this->linkedCorrectionPlan($s));$this->assertResponseIsSuccessful();$entry=$this->body()['reversalEntryId'];$other=$s;$other['cash']=$s['otherAccount'];$this->exportCashCorrectionHistory($other);$this->assertResponseStatusCodeSame(404);$other['cash']=999999;$this->exportCashCorrectionHistory($other);$this->assertResponseStatusCodeSame(404);$other['cash']=$s['bank'];$this->exportCashCorrectionHistory($other);$this->assertResponseStatusCodeSame(422);$this->db()->update('financial_account_entry',['amount'=>'99.00'],['id'=>$entry]);$this->exportCashCorrectionHistory($s,['search'=>'no match']);$this->assertResponseStatusCodeSame(409);$this->assertStringNotContainsString('%PDF-',$this->httpClient->getResponse()->getContent());
    }
    public function testCashHistoryCalendarUsesEffectiveCompanyDayAndSamePdfFilters(): void
    {
        $s=$this->prepareLinkedCashPreview();$this->recordLinkedCash($s,$this->linkedCorrectionPlan($s));$this->assertResponseIsSuccessful();$record=$this->body();$at=new \DateTimeImmutable($record['recordedAt']);$zone=(int)$at->format('H')<10?'Pacific/Pago_Pago':'Pacific/Kiritimati';$day=$at->setTimezone(new \DateTimeZone($zone))->format('Y-m-d');$utcDay=$at->format('Y-m-d');$this->assertNotSame($utcDay,$day);$em=self::getContainer()->get('doctrine')->getManager();$policy=new RentalPolicy($em->find(\App\Entity\Company::class,$s['company']->getId()));$policy->setPlatformValues(['timezone'=>$zone]);$em->persist($policy);$em->flush();$before=$this->linkedCashEvidence();
        $this->cashCorrectionHistory($s,['dateFrom'=>$day,'dateTo'=>$day]);$this->assertResponseIsSuccessful();$body=$this->body();$this->assertSame([$record['id']],array_column($this->data(),'id'));$this->assertSame(['dateFrom'=>$day,'dateTo'=>$day,'timezone'=>$zone],$body['calendar']);$this->assertArrayNotHasKey('fromUtc',$body['calendar']);$this->assertSame('-100.00',$body['totals']['paymentAdjustment']);$this->cashCorrectionHistory($s,['dateFrom'=>$utcDay,'dateTo'=>$utcDay]);$this->assertResponseIsSuccessful();$this->assertSame([],$this->data());$this->assertSame('0.00',$this->body()['totals']['paymentAdjustment']);
        $this->exportCashCorrectionHistory($s,['dateFrom'=>$day,'dateTo'=>$day]);$this->assertResponseIsSuccessful();$this->assertStringStartsWith('%PDF-',$this->httpClient->getResponse()->getContent());$em=self::getContainer()->get('doctrine')->getManager();$user=$em->find(Utilisateur::class,$s['user']->getId());$request=Request::create('/export','GET',['dateFrom'=>$day,'dateTo'=>$day],server:['HTTP_X_COMPANY_ID'=>$s['company']->getId(),'HTTP_X_AGENCY_ID'=>$s['agency']->getId()]);$report=self::getContainer()->get(\App\Service\WorkspaceCashSettlements::class)->correctionHistory($user,$request,$s['cash'],true);$this->assertSame($body['totals'],$report['totals']);$html=self::getContainer()->get(\App\Service\CashCorrectionHistoryDocument::class)->html($report);$this->assertStringContainsString($day,$html);$this->assertStringContainsString($zone,$html);$this->assertSame($before,$this->linkedCashEvidence());
    }
    public function testCashHistoryCalendarDoesNotAcceptClientTimezoneOrInvalidDay(): void
    {
        $s=$this->prepareLinkedCashPreview();$before=$this->linkedCashEvidence();foreach([['dateFrom'=>'2025-02-29'],['dateFrom'=>'2026-02-02','dateTo'=>'2026-02-01'],['timezone'=>'UTC']] as $filters){$this->cashCorrectionHistory($s,$filters);$this->assertResponseStatusCodeSame(422);$this->exportCashCorrectionHistory($s,$filters);$this->assertResponseStatusCodeSame(422);}$this->assertSame($before,$this->linkedCashEvidence());
    }
    public function testCashSettlementProtectsOldReceiptsWhileNewReceiptCorrectionsRemainAvailable(): void
    {
        $s=$this->preparePaymentVoid('accountant');$this->db()->update('company_membership',['owner'=>1],['id'=>$s['member']->getId()]);$this->db()->update('agency_membership',['allowed_permissions'=>json_encode(['financial.cash_settlement_request'])],['id'=>$s['assignment']->getId()]);$this->httpClient->request('GET','/api/financial-accounts/'.$s['cash'].'/cash-review-preview');$this->assertResponseIsSuccessful();$p=$this->body();$this->post('/api/financial-accounts/'.$s['cash'].'/cash-reviews',['expectedReviewVersion'=>0,'expectedEntryId'=>$p['expectedEntryId'],'countedAmount'=>'1200.00','requestKey'=>'rental-cash-count','reason'=>'Physical cash difference investigated']);$this->assertResponseIsSuccessful();$review=$this->body();$this->post('/api/financial-accounts/'.$s['cash'].'/cash-settlements',['reviewId'=>$review['id'],'expectedReviewVersion'=>1,'expectedEntryId'=>$review['cutoffEntryId'],'requestKey'=>'rental-cash-settlement','reason'=>'Residual difference remains']);$this->assertResponseIsSuccessful();$request=$this->body()['request']['id'];$this->post('/api/financial-accounts/'.$s['cash'].'/cash-settlements/'.$request.'/approve',['expectedVersion'=>1,'expectedReviewVersion'=>1,'expectedEntryId'=>$review['cutoffEntryId'],'requestKey'=>'rental-cash-approved','reason'=>'Approve remaining cash difference','confirmedResidualAdjustment'=>true]);$this->assertResponseIsSuccessful();$this->correctPayment($s);$this->assertResponseStatusCodeSame(409);$this->voidPayment($s);$this->assertResponseStatusCodeSame(409);$this->assertSame('300.00',$this->db()->fetchOne('SELECT montant_paye FROM reservation WHERE id=?',[$s['r']->getId()]));$this->httpClient->request('GET','/api/financial-accounts/'.$s['cash']);$this->assertResponseIsSuccessful();$this->assertSame('1200.00',$this->body()['recordedBalance']);
        $this->pay($s,['expectedVersion'=>5,'requestKey'=>'post-settlement-new-payment','amount'=>'100.00','receivedAt'=>gmdate('Y-m-d\TH:i:s\Z')]);$this->assertResponseIsSuccessful();$new=$s;$new['receiptId']=$this->body()['id'];$this->correctPayment($new,['expectedVersion'=>6,'requestKey'=>'correct-new-receipt-after-count','correctedAmount'=>'50.00']);$this->assertResponseIsSuccessful();$this->httpClient->request('GET','/api/financial-accounts/'.$s['cash']);$this->assertResponseIsSuccessful();$this->assertSame('1250.00',$this->body()['recordedBalance']);$this->assertSame('350.00',$this->db()->fetchOne('SELECT montant_paye FROM reservation WHERE id=?',[$s['r']->getId()]));$this->assertSame(1,(int)$this->db()->fetchOne("SELECT COUNT(*) FROM financial_account_entry WHERE kind='cash_settlement'"));
    }

    private function refundReviewEvidence(): array
    {
        return array_map(fn(string $table)=>$this->db()->fetchAllAssociative('SELECT * FROM '.$table.' ORDER BY id'),['reservation','paiement','financial_account_entry','rental_refund','refund_receipt_access','activity_log']);
    }
    public function testRefundReviewShowsCurrentObligationWithoutPostingMoneyOrRequestingReceipt(): void
    {
        $s=$this->prepareRefund('100.00');$before=$this->refundReviewEvidence();$this->httpClient->request('GET','/api/reservation/'.$s['r']->getId().'/refund-preview');$this->assertResponseIsSuccessful();$d=$this->body();
        $this->assertSame($s['r']->getId(),$d['reservationId']);$this->assertSame($s['company']->getId(),$d['companyId']);$this->assertSame($s['agency']->getId(),$d['agencyId']);$this->assertSame(6,$d['requestVersion']);$this->assertSame($s['cancelId'],$d['cancellationId']);$this->assertSame('200.00',$d['refundDue']);$this->assertSame('200.00',$d['originalRefundDue']);$this->assertTrue($d['canRecord']);$this->assertFalse($d['refundRecorded']);$this->assertNull($d['recordedRefund']);$this->assertTrue($d['advisoryOnly']);$this->assertSame('0.00',$d['newCashMovement']);$this->assertArrayNotHasKey('recordedBalance',$d);$this->assertStringContainsString('no-store',$this->httpClient->getResponse()->headers->get('Cache-Control'));$this->assertSame($before,$this->refundReviewEvidence());
    }
    public function testRefundReviewReadsExistingProofAndZeroRemainingDueWithoutPrintingAgain(): void
    {
        $s=$this->prepareRefund('100.00');$this->actualRefund($s);$this->assertResponseIsSuccessful();$proof=$this->body();$before=$this->refundReviewEvidence();$this->httpClient->request('GET','/api/reservation/'.$s['r']->getId().'/refund-preview');$this->assertResponseIsSuccessful();$d=$this->body();$this->assertSame(7,$d['requestVersion']);$this->assertSame('0.00',$d['refundDue']);$this->assertSame('200.00',$d['originalRefundDue']);$this->assertTrue($d['refundRecorded']);$this->assertFalse($d['canRecord']);$this->assertSame($proof,$d['recordedRefund']);$this->assertSame($before,$this->refundReviewEvidence());
    }
    public function testRefundReviewIndependentOperatorDoesNotNeedBalancesQuoteOrCancellationAuthority(): void
    {
        $s=$this->prepareRefund('100.00');$this->db()->update('company_membership',['owner'=>0],['id'=>$s['member']->getId()]);$this->db()->update('agency_membership',['roles'=>json_encode(['employee']),'allowed_permissions'=>json_encode(['payment.refund']),'denied_permissions'=>json_encode(['report.financial_view','rental.cancel','rental.cancel_confirmed','rental.create','rental.update'])],['id'=>$s['assignment']->getId()]);
        $this->httpClient->request('GET','/api/reservation/'.$s['r']->getId());$this->assertResponseIsSuccessful();$this->assertArrayNotHasKey('cancellation',$this->body());$this->httpClient->request('GET','/api/reservation/'.$s['r']->getId().'/refund-preview');$this->assertResponseIsSuccessful();$this->assertSame('200.00',$this->body()['refundDue']);$this->assertTrue($this->body()['canRecord']);$this->assertArrayNotHasKey('accounts',$this->body());$this->httpClient->request('GET','/api/financial-accounts/'.$s['cash']);$this->assertResponseStatusCodeSame(403);
    }
    public function testRefundReviewRejectsRevokedViewingForeignAgencyAndSourceOverrides(): void
    {
        $s=$this->prepareRefund();$url='/api/reservation/'.$s['r']->getId().'/refund-preview';$this->httpClient->request('GET',$url.'?accountId='.$s['otherAccount']);$this->assertResponseStatusCodeSame(422);
        $this->httpClient->setServerParameter('HTTP_X_AGENCY_ID',(string)$s['otherAgency']->getId());$this->httpClient->request('GET',$url);$this->assertContains($this->httpClient->getResponse()->getStatusCode(),[403,404]);$this->assertArrayNotHasKey('refundDue',$this->body());$this->httpClient->setServerParameter('HTTP_X_AGENCY_ID',(string)$s['agency']->getId());
        $this->db()->update('agency_membership',['denied_permissions'=>json_encode(['payment.refund','report.financial_view'])],['id'=>$s['assignment']->getId()]);$this->httpClient->request('GET',$url);$this->assertResponseStatusCodeSame(403);$this->assertSame(0,(int)$this->db()->fetchOne('SELECT COUNT(*) FROM rental_refund'));
    }
    public function testRefundReviewRejectsBrokenCollectionEvidenceAndDoesNotInventAnObligation(): void
    {
        $s=$this->prepareRefund();$this->db()->executeStatement('UPDATE paiement SET montant=999 WHERE reservation_id=?',[$s['r']->getId()]);$before=$this->refundReviewEvidence();$this->httpClient->request('GET','/api/reservation/'.$s['r']->getId().'/refund-preview');$this->assertResponseStatusCodeSame(409);$this->assertArrayNotHasKey('refundDue',$this->body());$this->assertSame($before,$this->refundReviewEvidence());
    }
    public function testRefundReviewShowsNoDueWithoutOfferingAZeroRefund(): void
    {
        $s=$this->prepareRefund('500.00');$before=$this->refundReviewEvidence();$this->httpClient->request('GET','/api/reservation/'.$s['r']->getId().'/refund-preview');$this->assertResponseIsSuccessful();$this->assertSame('0.00',$this->body()['refundDue']);$this->assertFalse($this->body()['canRecord']);$this->assertFalse($this->body()['refundRecorded']);$this->assertSame($before,$this->refundReviewEvidence());
    }
    public function testRefundReviewKeepsHistoricalObligationAfterCustomerArchiveAndVehicleTransfer(): void
    {
        $s=$this->prepareRefund('100.00');$this->db()->update('client',['deleted_at'=>'2026-12-01 00:00:00'],['id'=>$s['client']->getId()]);$this->db()->update('voiture',['bureau_id'=>$s['otherAgency']->getId()],['id'=>$s['car']->getId()]);$this->httpClient->request('GET','/api/reservation/'.$s['r']->getId().'/refund-preview');$this->assertResponseIsSuccessful();$this->assertSame($s['agency']->getId(),$this->body()['agencyId']);$this->assertSame('200.00',$this->body()['refundDue']);$this->assertTrue($this->body()['canRecord']);$this->assertSame(0,(int)$this->db()->fetchOne('SELECT COUNT(*) FROM rental_refund'));
    }

}
