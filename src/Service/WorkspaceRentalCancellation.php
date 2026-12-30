<?php

declare(strict_types=1);
namespace App\Service;

use App\Entity\AgencyMembership;
use App\Entity\FinancialAccount;
use App\Entity\RentalCancellation;
use App\Entity\RentalConfirmation;
use App\Entity\Reservation;
use App\Entity\Utilisateur;
use App\Fleet\ReservationLifecycleManager;
use App\Security\Workspace\WorkspaceAccess;
use App\Security\Workspace\WorkspaceAccessResolver;
use App\Security\Workspace\WorkspaceRequestContext;
use Doctrine\DBAL\LockMode;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpKernel\Exception\AccessDeniedHttpException;
use Symfony\Component\HttpKernel\Exception\BadRequestHttpException;
use Symfony\Component\HttpKernel\Exception\ConflictHttpException;
use Symfony\Component\HttpKernel\Exception\HttpException;
use Symfony\Component\HttpKernel\Exception\NotFoundHttpException;
use Symfony\Component\HttpKernel\Exception\UnprocessableEntityHttpException;

/** Pre-delivery cancellation only; paid records require their financial workflow. */
final class WorkspaceRentalCancellation
{
    public function __construct(private EntityManagerInterface $em, private WorkspaceRequestContext $context, private WorkspaceAccessResolver $resolver,
        private WorkspaceAcceptedPrices $prices, private RentalCancellationFees $fees, private ReservationLifecycleManager $lifecycle, private RentalCancellationSettlement $settlement, private WorkspaceRentalPaymentHistory $history, private FinancialAccountLedger $ledger, private WorkspaceCreditCancellationRestoration $creditRestoration,private CancellationFeeAllocation $feeAllocation) {}
    private function authorize(WorkspaceAccess $a, string $initiator): void
    {
        foreach (['rental.cancel', 'rental.view', 'customer.view', 'vehicle.view', 'pricing.view', 'policy.view', ...($initiator === 'company' ? ['rental.cancel_company'] : [])] as $permission) {
            if (!$a->allows($permission)) throw new AccessDeniedHttpException('Cancellation permission is required.');
        }
        if (!$a->allows('rental.update') && !$a->allows('report.financial_view')) throw new AccessDeniedHttpException('Agreement quote viewing permission is required.');
    }
    private function payload(Request $request, bool $preview, bool $paid,bool $allocationPreview=false): array
    {
        try { $d = json_decode($request->getContent(), true, 512, JSON_THROW_ON_ERROR); } catch (\JsonException) { throw new BadRequestHttpException('Invalid JSON.'); }
        if (!is_array($d) || !str_starts_with(ltrim($request->getContent()), '{')) throw new BadRequestHttpException('A JSON object is required.');
        if (array_diff(array_keys($d), $allocationPreview ? ['expectedVersion','initiator','creditRetainedAmount','creditRetentions'] : ($preview ? ($paid ? ['expectedVersion', 'initiator', 'feeFunding'] : ['expectedVersion', 'initiator']) : ($paid ? ['expectedVersion', 'initiator', 'reason', 'reviewedSettlement', 'feeFunding'] : ['expectedVersion', 'initiator', 'reason'])))) throw new UnprocessableEntityHttpException('Unsupported cancellation fields.');
        if (!array_key_exists('expectedVersion', $d)) throw new HttpException(428, 'The current request version is required.');
        if (!is_int($d['expectedVersion']) || $d['expectedVersion'] < 1 || !in_array($d['initiator'] ?? null, ['customer', 'company'], true)) throw new UnprocessableEntityHttpException('A positive version and explicit cancellation initiator are required.');
        if (!$preview && (!is_string($d['reason'] ?? null) || trim($d['reason']) === '' || mb_strlen($d['reason']) > 1000)) throw new UnprocessableEntityHttpException('A cancellation reason of 1 to 1000 characters is required.');
        if ($paid && !$preview && (!is_array($d['reviewedSettlement'] ?? null) || array_is_list($d['reviewedSettlement']))) throw new UnprocessableEntityHttpException('The reviewed paid cancellation settlement is required.');
        if(array_key_exists('feeFunding',$d)&&!in_array($d['feeFunding'],['cash_only','restore_credit_review_fee'],true))throw new UnprocessableEntityHttpException('Choose an explicit supported credit restoration and fee review workflow.');
        if($allocationPreview&&!array_key_exists('creditRetainedAmount',$d))throw new UnprocessableEntityHttpException('Choose an explicit proposed credit-retention amount.');
        if(array_key_exists('creditRetentions',$d)&&(!is_array($d['creditRetentions'])||!array_is_list($d['creditRetentions'])))throw new UnprocessableEntityHttpException('Use an explicit list of source credit retentions.');
        return [...(array_key_exists('creditRetentions',$d)?['creditRetentions'=>$d['creditRetentions']]:[]), ...($allocationPreview?['creditRetainedAmount'=>WorkspacePricingMoney::format(WorkspacePricingMoney::cents($d['creditRetainedAmount'],false))]:[]), ...(array_key_exists('feeFunding',$d)?['feeFunding'=>$d['feeFunding']]:[]), ...($paid && !$preview ? ['reviewedSettlement' => $d['reviewedSettlement']] : []), 'expectedVersion' => $d['expectedVersion'], 'initiator' => $d['initiator'], 'reason' => $preview ? '' : trim($d['reason'])];
    }
    public function cancel(Utilisateur $user, Request $request, int $id): array
    {
        return $this->process($user, $request, $id, false);
    }
    public function preview(Utilisateur $user, Request $request, int $id): array
    {
        return $this->process($user, $request, $id, true);
    }
    public function paidPreview(Utilisateur $user, Request $request, int $id): array
    {
        return $this->process($user, $request, $id, true, true);
    }
    public function cancelPaid(Utilisateur $user, Request $request, int $id): array
    {
        return $this->process($user, $request, $id, false, true);
    }
    public function feeAllocationPreview(Utilisateur $user,Request $request,int $id): array
    {
        return $this->process($user,$request,$id,true,true,true);
    }
    private function process(Utilisateur $user, Request $request, int $id, bool $preview, bool $paid = false,bool $allocationPreview=false): array
    {
        $a = $this->context->selectedAgency($user, $request); $this->authorize($a, 'customer'); $d = $this->payload($request, $preview, $paid,$allocationPreview); $this->authorize($a, $d['initiator']);
        if($allocationPreview&&!$a->allows('rental.cancellation_fee_decide'))throw new AccessDeniedHttpException('Fee-allocation review permission is required.');
        if (($preview || $paid) && !$a->allows('report.financial_view')) throw new AccessDeniedHttpException('Financial review permission is required.');
        return $this->em->wrapInTransaction(function () use ($a, $user, $d, $id, $preview, $paid,$allocationPreview): array {
            $this->em->refresh($user, LockMode::PESSIMISTIC_WRITE); $this->resolver->lockSharedBanks($a); $this->em->refresh($a->bureau, LockMode::PESSIMISTIC_WRITE); $this->em->refresh($a->membership, LockMode::PESSIMISTIC_WRITE);
            $assignment = $this->em->getRepository(AgencyMembership::class)->findOneBy(['membership' => $a->membership, 'bureau' => $a->bureau]); if ($assignment) $this->em->refresh($assignment, LockMode::PESSIMISTIC_WRITE);
            $current = $this->resolver->resolve($user, $a->membership->getCompany()->getId(), $a->bureau->getId()); $this->authorize($current, $d['initiator']);
            if($allocationPreview&&!$current->allows('rental.cancellation_fee_decide'))throw new AccessDeniedHttpException('Fee-allocation review permission is required.');
            if (($preview || $paid) && !$current->allows('report.financial_view')) throw new AccessDeniedHttpException('Financial review permission is required.');
            $r = $this->em->getRepository(Reservation::class)->createQueryBuilder('r')->select('r', 'v', 'c')->innerJoin('r.voiture', 'v')->innerJoin('r.client', 'c')
                ->where('r.id = :id AND r.deletedAt IS NULL AND v.bureau = :agency AND v.deletedAt IS NULL AND c.bureau = :agency AND c.deletedAt IS NULL')
                ->andWhere('(r.bureau IS NULL OR r.bureau = :agency)')->setParameter('id', $id)->setParameter('agency', $current->bureau)->getQuery()->setLockMode(LockMode::PESSIMISTIC_WRITE)->getOneOrNullResult();
            if (!$r) throw new NotFoundHttpException('Réservation introuvable'); $this->em->refresh($r, LockMode::PESSIMISTIC_WRITE);
            $hasCreditUses=(bool)$this->em->getConnection()->fetchOne('SELECT id FROM customer_credit_use WHERE reservation_id=? LIMIT 1 FOR UPDATE',[$id]);
            if($hasCreditUses&&!$paid)throw new ConflictHttpException('Use the paid cancellation review for credit restoration.');
            if($hasCreditUses&&!$current->allows('payment.credit_restore'))throw new AccessDeniedHttpException('Credit restoration permission is required.');
            $existing = $this->em->getRepository(RentalCancellation::class)->createQueryBuilder('x')->where('x.reservation = :r')->setParameter('r', $r)->getQuery()->setLockMode(LockMode::PESSIMISTIC_WRITE)->getOneOrNullResult();
            if (($r->getReservationStatus() === 'confirmed' || ($existing && $existing->getOriginalStatus() === 'confirmed')) && !$current->allows('rental.cancel_confirmed')) throw new AccessDeniedHttpException('Confirmed cancellation permission is required.');
            if ($existing) {
                if ($preview) throw new ConflictHttpException('This request is already cancelled; review its retained evidence.');
                $this->em->refresh($existing, LockMode::PESSIMISTIC_WRITE);
                if ($existing->isPaidSettlement() === $paid && ($existing->reviewedSettlement()['feeFunding']??null)===($d['feeFunding']??null) && (!$paid || $this->canonical($existing->reviewedSettlement()) === $this->canonical($d['reviewedSettlement'])) && $existing->matchesScope($current->membership->getCompany()->getId(), $current->bureau->getId()) && $existing->matches($d) && $r->getReservationStatus() === 'annulee'
                    && $r->getWorkspaceDraftVersion() === $existing->getSourceVersion() + 1 && $r->getTotal() === '0.00') return $existing->data();
                throw new ConflictHttpException('Cancellation already exists; reload its current workflow.');
            }
            $db = $this->em->getConnection();
            if ($r->getWorkspaceDraftVersion() === null || $r->getWorkspaceDraftVersion() !== $d['expectedVersion'] || !in_array($r->getReservationStatus(), ['pending', 'confirmed'], true)) throw new ConflictHttpException('Use the current pre-delivery workspace cancellation workflow.');
            if (!$preview && !$paid) $this->history->assertNoCollections($r,$current);
            foreach (['vehicle_delivery', 'vehicle_return_inspection'] as $table) if ($db->fetchOne('SELECT id FROM '.$table.' WHERE reservation_id = ? LIMIT 1 FOR UPDATE', [$id])) throw new ConflictHttpException('Delivery/return evidence requires the operational termination workflow.');
            if (($preview || $paid) && $r->getReservationStatus() !== 'confirmed') throw new ConflictHttpException('Financial cancellation preview requires a confirmed agreement.');
            $price = $this->prices->current($r, $current, true); $confirmation = null;
            if ($r->getReservationStatus() === 'confirmed') {
                $confirmation = $this->em->getRepository(RentalConfirmation::class)->createQueryBuilder('x')->where('x.reservation = :r')->setParameter('r', $r)->getQuery()->setLockMode(LockMode::PESSIMISTIC_WRITE)->getOneOrNullResult();
                if ($confirmation) $this->em->refresh($confirmation, LockMode::PESSIMISTIC_WRITE);
                if (!$price || !$confirmation || !$confirmation->matchesScope($current->membership->getCompany()->getId(), $current->bureau->getId())
                    || $confirmation->data()['acceptedPriceId'] !== $price->getId() || $confirmation->data()['agreedTotal'] !== $r->getTotal()) throw new ConflictHttpException('Review the confirmed agreement before cancellation.');
            } elseif ($r->getWorkspaceConfirmation() !== null || $r->getTotal() !== '0.00') throw new ConflictHttpException('This pending record contains posted or inconsistent agreement data.');
            if ($price) {
                $source = $price->getSnapshot()['request'];
                if ($source['clientId'] !== $r->getClient()->getId() || $source['vehicleId'] !== $r->getVoiture()->getId()
                    || (new \DateTimeImmutable($source['dateDebut']))->format('Y-m-d\\TH:i:s') !== $r->getDateDebut()->format('Y-m-d\\TH:i:s')
                    || (new \DateTimeImmutable($source['dateFin']))->format('Y-m-d\\TH:i:s') !== $r->getDateFin()->format('Y-m-d\\TH:i:s')
                    || $source['lieuLivraison'] !== $r->getLieuLivraison() || $source['lieuRetour'] !== $r->getLieuRetour()
                    || WorkspacePricingMoney::cents($price->getSnapshot()['quote']['baseDailyPrice'], false) !== WorkspacePricingMoney::cents($r->getPrixParJour(), false)) throw new ConflictHttpException('The source no longer matches its accepted agreement.');
            }
            if ($r->getReservationStatus() === 'pending' && $d['initiator'] === 'customer') {
                // Do not silently waive potentially agreed fees by reopening an accepted request.
                $rows = $db->fetchAllAssociative("SELECT JSON_EXTRACT(snapshot, '$.policySnapshot.effective') AS policy, JSON_UNQUOTE(JSON_EXTRACT(snapshot, '$.quote.estimatedTotal')) AS total FROM rental_price_acceptance WHERE reservation_id = ? AND company_id = ? AND bureau_id = ?", [$id, $current->membership->getCompany()->getId(), $current->bureau->getId()]);
                foreach ($rows as $row) {
                    $old = ['policySnapshot' => ['effective' => json_decode($row['policy'] ?? '{}', true)], 'quote' => ['estimatedTotal' => $row['total'] ?? '0.00']];
                    if ($this->fees->assess($old, 'customer')['financialReviewRequired']) throw new ConflictHttpException('Pending agreed fees require their financial cancellation review.');
                }
            }
            $assessment = $this->fees->assess($confirmation ? $price->getSnapshot() : null, $d['initiator']);
            if ($paid) {
                $history = $this->history->review($r, $current);
                if ($history['collectedCents'] <= 0) throw new ConflictHttpException('A reconciled positive workspace advance is required.');
                $cash= $history['collectedCents']-$history['creditAppliedCents'];$feeCents=WorkspacePricingMoney::cents($assessment['calculatedFee'],false);
                if(isset($d['feeFunding'])&&($history['creditAppliedCents']<=0||$feeCents<=0))throw new UnprocessableEntityHttpException('Explicit credit/fee allocation requires applied credit and positive cancellation fees.');
                if(!$allocationPreview&&$history['creditAppliedCents']>0&&$feeCents>0){
                    $mode=$d['feeFunding']??null;$supported=($mode==='cash_only'&&$cash>0)||($mode==='restore_credit_review_fee'&&$cash===0&&$history['payments']===[]);
                    if(!$supported)throw new ConflictHttpException('Choose a supported explicit fee allocation for the actual retained collection evidence.');
                }
                $restorationPlan=$this->creditRestoration->plan($history['openCreditUses'],$current);
                $ids = array_values(array_unique(array_column($history['payments'], 'accountId'))); sort($ids);
                $accounts = $this->em->getRepository(FinancialAccount::class)->createQueryBuilder('a')->where('a.id IN (:ids) AND a.bureau = :agency AND a.companyId = :company')->setParameter('ids', $ids)
                    ->setParameter('agency', $current->bureau)->setParameter('company', $current->membership->getCompany()->getId())->orderBy('a.id', 'ASC')->getQuery()->setLockMode(LockMode::PESSIMISTIC_WRITE)->getResult();
                if (count($accounts) !== count($ids)) throw new ConflictHttpException('Review the scoped receiving accounts.');
                foreach ($accounts as $account) $this->em->refresh($account, LockMode::PESSIMISTIC_WRITE);
                $this->ledger->balances($accounts, $current, true);
                if($allocationPreview){
                    $allocation=$this->feeAllocation->preview(WorkspacePricingMoney::format($cash),WorkspacePricingMoney::format($history['creditAppliedCents']),$assessment['calculatedFee'],$d['creditRetainedAmount']);
                    $sourcePlan=array_key_exists('creditRetentions',$d)?$this->feeAllocation->sources($restorationPlan,$d['creditRetentions'],$d['creditRetainedAmount']):null;
                    return ['reservationId'=>$id,'requestVersion'=>$r->getWorkspaceDraftVersion(),'acceptedPriceId'=>$price->getId(),'confirmationId'=>$confirmation->getId(),'initiator'=>$d['initiator'],'calculatedFee'=>$assessment['calculatedFee'],'originalCollectedAmount'=>WorkspacePricingMoney::format($cash),'originalAppliedCredit'=>WorkspacePricingMoney::format($history['creditAppliedCents']),'proposedCreditRetainedAmount'=>$d['creditRetainedAmount'],'originalCreditRestorationPlan'=>$restorationPlan,'payments'=>$history['payments'],'advisoryOnly'=>true,'executionAvailable'=>false,'customerApprovalRequired'=>true,'cancellationRecorded'=>false,'creditRetentionRecorded'=>false,'cashRefundRecorded'=>false,'feeDebtPosted'=>false,'newCashMovement'=>'0.00','sourceAllocationComplete'=>$sourcePlan!==null]+($sourcePlan!==null?['proposedCreditAllocations'=>$sourcePlan]:[])+$allocation;
                }
                $fee = WorkspacePricingMoney::cents($assessment['calculatedFee'], false); $collected = $history['collectedCents']-$history['creditAppliedCents'];
                $reviewed = ['reservationId' => $id, 'requestVersion' => $r->getWorkspaceDraftVersion(), 'initiator' => $d['initiator'], 'currency' => 'MAD',
                    'acceptedPriceId' => $price->getId(), 'confirmationId' => $confirmation->getId(), 'originalAgreedTotal' => $r->getTotal(),
                    'originalCollectedAmount' => WorkspacePricingMoney::format($collected), 'calculatedFee' => $assessment['calculatedFee'],
                    'retainedFromAdvance' => WorkspacePricingMoney::format(min($fee, $collected)), 'amountToRefund' => WorkspacePricingMoney::format(max(0, $collected - $fee)),
                    'feeDifferencePendingReview' => WorkspacePricingMoney::format(max(0, $fee - $collected)), 'feePolicy' => $assessment['policy'], 'payments' => $history['payments'],
                    'cancellationExecutionAvailable' => true, 'refundExecutionAvailable' => false, 'cancellationRecorded' => false, 'cashRefundRecorded' => false, 'feeDebtPosted' => false];
                if(isset($d['feeFunding']))$reviewed+=['feeFunding'=>$d['feeFunding'],'retainedFromCredit'=>'0.00'];
                if($history['creditAppliedCents']>0)$reviewed+=['creditRestorationAmount'=>WorkspacePricingMoney::format($history['creditAppliedCents']),'creditRestorations'=>$restorationPlan];
                if ($preview) return $reviewed;
                if ($this->canonical($d['reviewedSettlement']) !== $this->canonical($reviewed)) throw new ConflictHttpException('The reviewed settlement changed; preview again before cancelling.');
                $assessment += ['paidSettlement' => true, 'reviewedSettlement' => $reviewed];
                $assessment['financialReviewRequired'] = $reviewed['amountToRefund'] !== '0.00' || $reviewed['feeDifferencePendingReview'] !== '0.00';
            }
            if ($preview) {
                $payments = $db->fetchAllAssociative('SELECT id, montant, statut, deleted_at FROM paiement WHERE reservation_id = ? ORDER BY id FOR UPDATE', [$id]);
                $extra=[];if($db->fetchOne('SELECT id FROM rental_payment_void WHERE reservation_id=? LIMIT 1 FOR UPDATE',[$id])){$reconciled=$this->history->review($r,$current);$payments=array_values(array_filter($payments,static fn(array $p)=>!isset($reconciled['voidedPaymentIds'][(int)$p['id']])));$extra['voidedPaymentCount']=count($reconciled['voidedPaymentIds']);}
                return ['reservationId' => $id, 'requestVersion' => $r->getWorkspaceDraftVersion(), 'initiator' => $d['initiator'],
                    'acceptedPriceId' => $price->getId(), 'confirmationId' => $confirmation->getId(), 'currency' => 'MAD',
                    'advisoryOnly' => true, 'cancellationRecorded' => false, 'feeDebtPosted' => false, 'cashRefundRecorded' => false,
                    'executionAvailable' => false, 'refundPermissionGranted' => $current->allows('payment.refund')]
                    + $extra + $this->settlement->review($r->getMontantPaye() ?? '0.00', $assessment, $payments);
            }
            $proof = new RentalCancellation($r, $price, $confirmation, $user->getId(), $current->membership->getCompany()->getId(), $current->bureau->getId(), $d, $assessment);
            $this->em->persist($proof); $r->recordWorkspaceCancellation($proof); $r->setTotal('0.00'); $this->em->flush(); $this->lifecycle->cancelWorkspace($r, $proof);
            if(!empty($restorationPlan)){$this->creditRestoration->record($proof,$restorationPlan,$user->getId());$r->setMontantPaye($reviewed['originalCollectedAmount']);$this->em->flush();}
            return $proof->data();
        });
    }
    private function canonical(array $value): array
    {
        foreach ($value as &$item) if (is_array($item)) $item = $this->canonical($item);
        unset($item); if (!array_is_list($value)) ksort($value); return $value;
    }
}
