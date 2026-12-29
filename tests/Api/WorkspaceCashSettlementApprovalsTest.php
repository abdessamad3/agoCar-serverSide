<?php
declare(strict_types=1);
namespace App\Tests\Api;
use App\Entity\{ActivityLog,Utilisateur};
use App\Tests\Support\CashSettlementFixtures;
use PHPUnit\Framework\Attributes\DataProvider;
use Symfony\Component\HttpFoundation\Request;
/** Focuses the new posting path while retaining the request/rejection regression contract. */
final class WorkspaceCashSettlementApprovalsTest extends ApiTestCase
{
    use CashSettlementFixtures;
    private function pending(string $counted='900.00',bool $owner=true): array{$s=$this->scope(owner:$owner,counted:$counted);$this->record($s);$this->assertResponseIsSuccessful();$s['settlement']=$this->body();return $s;}
    private function approval(array $s,array $extra=[]): array{return array_replace(['expectedVersion'=>1,'expectedReviewVersion'=>$s['settlement']['request']['reviewVersion'],'expectedEntryId'=>$s['settlement']['request']['cutoffEntryId'],'requestKey'=>'approve-cash-residual','reason'=>'Residual accepted after investigation','confirmedResidualAdjustment'=>true],$extra);}
    private function approve(array $s,array $extra=[]): void{$this->post('/api/financial-accounts/'.$s['accounts']['cash']->getId().'/cash-settlements/'.$s['settlement']['request']['id'].'/approve',$this->approval($s,$extra));}
    #[DataProvider('postedDifferences')]
    public function testApprovalPostsOneExactAdjustmentWithoutRentalPaymentOrExpense(string $counted,string $amount): void
    {
        $s=$this->pending($counted);$this->approve($s);$this->assertResponseIsSuccessful();$approved=$this->body();$this->assertSame('approved',$approved['status']);$this->assertSame('approve',$approved['decision']['outcome']);$this->assertSame($amount,$approved['newCashMovement']);$this->assertSame('1000.00',$approved['decision']['balanceBefore']);$this->assertSame($counted,$approved['decision']['balanceAfter']);$this->assertFalse($approved['canApprove']);$this->assertFalse($approved['canReject']);$this->assertFalse($approved['requiresFreshReview']);$entry=$this->db()->fetchAssociative('SELECT account_id,kind,amount,actor_user_id,reason FROM financial_account_entry WHERE id=?',[$approved['decision']['ledgerEntryId']]);$this->assertSame('cash_settlement',$entry['kind']);$this->assertSame($amount,$entry['amount']);$this->assertSame($s['user']->getId(),(int)$entry['actor_user_id']);$this->assertSame(6,(int)$this->db()->fetchOne('SELECT COUNT(*) FROM financial_account_entry'));$this->assertSame(0,(int)$this->db()->fetchOne('SELECT COUNT(*) FROM depense'));$this->assertSame(0,(int)$this->db()->fetchOne('SELECT COUNT(*) FROM paiement'));$this->httpClient->request('GET','/api/financial-accounts/'.$s['accounts']['cash']->getId());$this->assertResponseIsSuccessful();$this->assertSame($counted,$this->body()['recordedBalance']);$this->httpClient->request('GET','/api/financial-accounts/'.$s['accounts']['cash']->getId().'/cash-settlements?status=approved');$this->assertResponseIsSuccessful();$this->assertSame([$approved],$this->data());
        $audit=(int)$this->db()->fetchOne('SELECT COUNT(*) FROM activity_log');$this->approve($s);$this->assertResponseIsSuccessful();$this->assertSame($approved,$this->body());$this->assertSame($audit,(int)$this->db()->fetchOne('SELECT COUNT(*) FROM activity_log'));$this->assertSame(6,(int)$this->db()->fetchOne('SELECT COUNT(*) FROM financial_account_entry'));$this->approve($s,['requestKey'=>'another-approval']);$this->assertResponseStatusCodeSame(409);$this->reject($s,$s['settlement']['request']['id']);$this->assertResponseStatusCodeSame(409);
    }
    public static function postedDifferences(): iterable{yield ['900.00','-100.00'];yield ['1200.00','200.00'];yield ['99999999.99','99998999.99'];}
    public function testInterveningCountOrMoneyMakesApprovalStale(): void
    {
        $s=$this->pending();$this->observeCash($s);$this->approve($s);$this->assertResponseStatusCodeSame(409);$this->assertSame(5,(int)$this->db()->fetchOne('SELECT COUNT(*) FROM financial_account_entry'));$this->assertSame(0,(int)$this->db()->fetchOne('SELECT COUNT(*) FROM cash_settlement_decision'));
    }
    public function testOrdinaryMovementAfterPendingRequestStillWorksButRequiresNewApprovalContext(): void
    {
        $s=$this->pending();$this->post('/api/financial-accounts/transfers',['sourceAccountId'=>$s['accounts']['cash']->getId(),'targetAccountId'=>$s['accounts']['bank']->getId(),'amount'=>'100.00','requestKey'=>'pending-cash-transfer','transferredAt'=>'2026-02-01T00:00:00Z','reason'=>'Actual transfer','confirmedActualTransfer'=>true]);$this->assertResponseIsSuccessful();$this->approve($s);$this->assertResponseStatusCodeSame(409);
    }
    #[DataProvider('badApprovals')]
    public function testApprovalRejectsInjectedOrUnconfirmedValues(array $extra,int $status): void{$s=$this->pending();$this->approve($s,$extra);$this->assertResponseStatusCodeSame($status);$this->assertSame(5,(int)$this->db()->fetchOne('SELECT COUNT(*) FROM financial_account_entry'));$this->assertSame(0,(int)$this->db()->fetchOne('SELECT COUNT(*) FROM cash_settlement_decision'));}
    public static function badApprovals(): iterable{foreach([['confirmedResidualAdjustment'=>false],['amount'=>'-500.00'],['actorUserId'=>999],['expectedVersion'=>'1'],['reason'=>'']] as $d)yield [$d,422];yield [['expectedEntryId'=>999999],409];yield [['expectedReviewVersion'=>2],409];}
    public function testExplicitDecisionAuthorityIsRequiredAndRevocationBlocksRetry(): void
    {
        $s=$this->pending(owner:false);$this->approve($s);$this->assertResponseStatusCodeSame(403);$this->db()->update('agency_membership',['allowed_permissions'=>json_encode(['financial.cash_settlement_request','financial.cash_settlement_decide'])],['id'=>$s['assignment']->getId()]);$this->approve($s);$this->assertResponseIsSuccessful();$this->db()->update('agency_membership',['denied_permissions'=>json_encode(['financial.cash_settlement_decide'])],['id'=>$s['assignment']->getId()]);$this->approve($s);$this->assertResponseStatusCodeSame(403);
    }
    public function testAuditFailureRollsBackBothApprovalAndItsEntry(): void
    {
        $s=$this->pending();$em=self::getContainer()->get('doctrine')->getManager();$user=$em->find(Utilisateur::class,$s['user']->getId());$em->getEventManager()->addEventListener(['onFlush'],new class{public function onFlush(\Doctrine\ORM\Event\OnFlushEventArgs $e):void{foreach($e->getObjectManager()->getUnitOfWork()->getScheduledEntityInsertions() as $x)if($x instanceof ActivityLog&&$x->getEntityType()==='CashSettlementDecision')throw new \RuntimeException('Approval audit unavailable');}});$r=Request::create('/approval','POST',server:['HTTP_X_COMPANY_ID'=>$s['company']->getId(),'HTTP_X_AGENCY_ID'=>$s['agency']->getId()],content:json_encode($this->approval($s)));try{self::getContainer()->get(\App\Service\WorkspaceCashSettlements::class)->approve($user,$r,$s['accounts']['cash']->getId(),$s['settlement']['request']['id']);$this->fail('Audit ignored');}catch(\RuntimeException $e){$this->assertSame('Approval audit unavailable',$e->getMessage());}$this->assertSame(0,(int)$this->db()->fetchOne('SELECT COUNT(*) FROM cash_settlement_decision'));$this->assertSame(5,(int)$this->db()->fetchOne('SELECT COUNT(*) FROM financial_account_entry'));
    }
    public function testApprovedZeroCashCanArchiveAndApprovalRetryDoesNotRepost(): void
    {
        $s=$this->pending('0.00');$this->approve($s);$this->assertResponseIsSuccessful();$approved=$this->body();$this->post('/api/financial-accounts/'.$s['accounts']['cash']->getId().'/archive',['expectedVersion'=>1,'requestKey'=>'archive-settled-zero','reason'=>'Close reconciled cash']);$this->assertResponseIsSuccessful();$this->approve($s);$this->assertResponseIsSuccessful();$this->assertSame($approved,$this->body());$this->assertSame(6,(int)$this->db()->fetchOne('SELECT COUNT(*) FROM financial_account_entry'));
    }
    public function testLaterCashRecountKeepsOriginalApprovalAndStartsItsNextPeriod(): void
    {
        $s=$this->pending();$this->approve($s);$this->assertResponseIsSuccessful();$approved=$this->body();$next=$this->observeCash($s);$this->assertSame('matched',$next['status']);$this->assertSame(1,$next['entryCount']);$this->approve($s);$this->assertResponseIsSuccessful();$this->assertSame($approved,$this->body());
    }
    #[DataProvider('badPostingProofs')]
    public function testInconsistentApprovedProofCannotBeSpentOrRead(string $kind): void
    {
        $s=$this->pending();$this->approve($s);$this->assertResponseIsSuccessful();$d=$this->body()['decision'];if($kind==='amount')$this->db()->update('financial_account_entry',['amount'=>'-99.00'],['id'=>$d['ledgerEntryId']]);elseif($kind==='entry')$this->db()->update('cash_settlement_decision',['entry_id'=>null],['id'=>$d['id']]);elseif($kind==='balance')$this->db()->update('cash_settlement_decision',['balance_after'=>'899.00'],['id'=>$d['id']]);else $this->db()->update('cash_review',['entry_digest'=>str_repeat('0',64)],['id'=>$s['review']['id']]);$this->httpClient->request('GET','/api/financial-accounts/'.$s['accounts']['cash']->getId());$this->assertResponseStatusCodeSame(409);$this->approve($s);$this->assertResponseStatusCodeSame(409);
    }
    public static function badPostingProofs(): iterable{foreach(['amount','entry','balance','review'] as $k)yield [$k];}
    public function testOldCashBackfillsAndOpeningRestatementsNeedLinkedReviewAfterApproval(): void
    {
        $s=$this->pending();$this->approve($s);$this->assertResponseIsSuccessful();$this->post('/api/financial-accounts/transfers',['sourceAccountId'=>$s['accounts']['cash']->getId(),'targetAccountId'=>$s['accounts']['bank']->getId(),'amount'=>'100.00','requestKey'=>'late-backfill-settled-cash','transferredAt'=>'2026-02-01T00:00:00Z','reason'=>'Old cash movement now entered','confirmedActualTransfer'=>true]);$this->assertResponseStatusCodeSame(409);$this->assertSame(6,(int)$this->db()->fetchOne('SELECT COUNT(*) FROM financial_account_entry'));$this->db()->update('agency_membership',['allowed_permissions'=>json_encode(['financial.cash_settlement_request','financial.account_correct_opening'])],['id'=>$s['assignment']->getId()]);$this->post('/api/financial-accounts/'.$s['accounts']['cash']->getId().'/opening-corrections',['expectedVersion'=>1,'requestKey'=>'old-opening-after-settlement','newAmount'=>'500.00','correctedAt'=>'2026-02-01T00:00:00Z','reason'=>'Review old opening']);$this->assertResponseStatusCodeSame(409);
        $at=gmdate('Y-m-d\TH:i:s\Z');$this->post('/api/financial-accounts/transfers',['sourceAccountId'=>$s['accounts']['cash']->getId(),'targetAccountId'=>$s['accounts']['bank']->getId(),'amount'=>'100.00','requestKey'=>'new-cash-movement-after-settlement','transferredAt'=>$at,'reason'=>'New actual transfer','confirmedActualTransfer'=>true]);$this->assertResponseIsSuccessful();
    }
    public function testPostingMigrationRefusesToDiscardApprovedEvidence(): void
    {
        $s=$this->pending();$this->approve($s);$this->assertResponseIsSuccessful();require_once dirname(__DIR__,2).'/src/Migrations/Version20261222220000.php';$m=new \DoctrineMigrations\Version20261222220000($this->db(),new \Psr\Log\NullLogger());$this->expectException(\Doctrine\Migrations\Exception\AbortMigration::class);$m->down(new \Doctrine\DBAL\Schema\Schema());
    }
    public function testUnlinkedCashAdjustmentEntryCannotBeAcceptedAsSpendableFunds(): void
    {
        $s=$this->pending();$this->db()->insert('financial_account_entry',['account_id'=>$s['accounts']['cash']->getId(),'company_id'=>$s['company']->getId(),'bureau_id'=>$s['agency']->getId(),'entry_key'=>'cash-settlement:'.$s['settlement']['request']['id'],'kind'=>'cash_settlement','amount'=>'-100.00','occurred_at'=>gmdate('Y-m-d H:i:s'),'recorded_at'=>gmdate('Y-m-d H:i:s'),'actor_user_id'=>$s['user']->getId(),'reason'=>'Unlinked adjustment']);$this->httpClient->request('GET','/api/financial-accounts/'.$s['accounts']['cash']->getId());$this->assertResponseStatusCodeSame(409);
    }
    #[DataProvider('committedApprovals')]
    public function testCommittedDecisionAndAuthorityOverrideOlderApprovalSnapshot(string $kind): void
    {
        $s=$this->pending();$first=$this->db();$second=\Doctrine\DBAL\DriverManager::getConnection($first->getParams());\App\Tests\Support\TestDatabaseGuard::assertSafe($second,'test');$em=self::getContainer()->get('doctrine')->getManager();$user=$em->find(Utilisateur::class,$s['user']->getId());$d=$this->approval($s);$accountId=$s['accounts']['cash']->getId();$requestId=$s['settlement']['request']['id'];$hasDecision=false;$hasEntry=false;$first->beginTransaction();
        try{
            $this->assertSame(0,(int)$first->fetchOne('SELECT COUNT(*) FROM cash_settlement_decision WHERE request_id=?',[$requestId]));$second->beginTransaction();
            if(in_array($kind,['retry','other-approval','rejection'],true)){
                $at=gmdate('Y-m-d H:i:s');$entry=null;if($kind!=='rejection'){$second->insert('financial_account_entry',['account_id'=>$accountId,'company_id'=>$s['company']->getId(),'bureau_id'=>$s['agency']->getId(),'entry_key'=>'cash-settlement:'.$requestId,'kind'=>'cash_settlement','amount'=>'-100.00','occurred_at'=>$at,'recorded_at'=>$at,'actor_user_id'=>$s['user']->getId(),'reason'=>$d['reason']]);$entry=(int)$second->lastInsertId();$hasEntry=true;}
                $second->insert('cash_settlement_decision',['request_id'=>$requestId,'company_id'=>$s['company']->getId(),'bureau_id'=>$s['agency']->getId(),'actor_user_id'=>$s['user']->getId(),'source_version'=>1,'outcome'=>$kind==='rejection'?'reject':'approve','request_key'=>$kind==='retry'?$d['requestKey']:'another-committed-decision','reason'=>$d['reason'],'recorded_at'=>$at,'entry_id'=>$entry,'balance_before'=>$entry===null?null:'1000.00','balance_after'=>$entry===null?null:'900.00']);$hasDecision=true;
            }elseif($kind==='revocation')$second->update('agency_membership',['denied_permissions'=>json_encode(['financial.cash_settlement_decide'])],['id'=>$s['assignment']->getId()]);
            else $second->update('financial_account',['bureau_id'=>$s['other']->getId()],['id'=>$accountId]);$second->commit();$this->assertSame(0,(int)$first->fetchOne('SELECT COUNT(*) FROM cash_settlement_decision WHERE request_id=?',[$requestId]));$r=Request::create('/approval','POST',server:['HTTP_X_COMPANY_ID'=>$s['company']->getId(),'HTTP_X_AGENCY_ID'=>$s['agency']->getId()],content:json_encode($d));
            try{$result=self::getContainer()->get(\App\Service\WorkspaceCashSettlements::class)->approve($user,$r,$accountId,$requestId);if($kind!=='retry')$this->fail('Committed settlement decision ignored');$this->assertSame('approved',$result['status']);$this->assertSame('900.00',$result['decision']['balanceAfter']);}
            catch(\Symfony\Component\HttpKernel\Exception\ConflictHttpException $e){if(!in_array($kind,['other-approval','rejection'],true))throw $e;$this->assertNotSame('',$e->getMessage());}
            catch(\Symfony\Component\HttpKernel\Exception\AccessDeniedHttpException $e){if($kind!=='revocation')throw $e;$this->assertNotSame('',$e->getMessage());}
            catch(\Symfony\Component\HttpKernel\Exception\NotFoundHttpException $e){if($kind!=='scope')throw $e;$this->assertNotSame('',$e->getMessage());}
        }finally{while($first->isTransactionActive())$first->rollBack();$second->close();}$this->assertSame($hasDecision?1:0,(int)$first->fetchOne('SELECT COUNT(*) FROM cash_settlement_decision'));$this->assertSame($hasEntry?6:5,(int)$first->fetchOne('SELECT COUNT(*) FROM financial_account_entry'));
    }
    public static function committedApprovals(): iterable{foreach(['retry','other-approval','rejection','revocation','scope'] as $kind)yield [$kind];}

    public function testCashPostingCannotBeRecastAsABankChannel(): void
    {
        $s=$this->pending();$this->approve($s);$this->assertResponseIsSuccessful();$this->db()->update('financial_account',['kind'=>'bank'],['id'=>$s['accounts']['cash']->getId()]);$this->httpClient->request('GET','/api/financial-accounts/'.$s['accounts']['cash']->getId());$this->assertResponseStatusCodeSame(409);$this->approve($s);$this->assertResponseStatusCodeSame(422);$this->assertSame(1,(int)$this->db()->fetchOne("SELECT COUNT(*) FROM financial_account_entry WHERE kind='cash_settlement'"));
    }

}
