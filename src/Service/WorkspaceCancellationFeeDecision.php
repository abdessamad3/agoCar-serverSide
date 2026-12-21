<?php

declare(strict_types=1);

namespace App\Service;

use App\Entity\AgencyMembership;
use App\Entity\FinancialAccount;
use App\Entity\RentalCancellation;
use App\Entity\RentalCancellationFeeDecision;
use App\Entity\RentalConfirmation;
use App\Entity\Reservation;
use App\Entity\Utilisateur;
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

/** Explicit decision on the outstanding fee difference of a confirmed cancellation. */
final class WorkspaceCancellationFeeDecision
{
    public function __construct(private EntityManagerInterface $em, private WorkspaceRequestContext $context,
        private WorkspaceAccessResolver $resolver, private WorkspaceAcceptedPrices $prices,
        private RentalCancellationFees $fees, private ActivityLogService $activity, private WorkspaceRentalPaymentHistory $history, private FinancialAccountLedger $ledger) {}

    private function authorize(WorkspaceAccess $access): void
    {
        foreach (['rental.cancellation_fee_decide', 'rental.view', 'customer.view', 'vehicle.view', 'pricing.view', 'policy.view', 'report.financial_view'] as $permission) {
            if (!$access->allows($permission)) throw new AccessDeniedHttpException('Cancellation fee decision permission is required.');
        }
    }
    private function payload(Request $request): array
    {
        try { $data = json_decode($request->getContent(), true, 512, JSON_THROW_ON_ERROR); }
        catch (\JsonException) { throw new BadRequestHttpException('Invalid JSON.'); }
        if (!is_array($data) || !str_starts_with(ltrim($request->getContent()), '{')) throw new BadRequestHttpException('A JSON object is required.');
        if (array_diff(array_keys($data), ['expectedVersion', 'cancellationId', 'action', 'reason'])) throw new UnprocessableEntityHttpException('Unsupported fee decision fields.');
        if (!array_key_exists('expectedVersion', $data)) throw new HttpException(428, 'The current request version is required.');
        if (!is_int($data['expectedVersion']) || $data['expectedVersion'] < 1 || !is_int($data['cancellationId'] ?? null) || $data['cancellationId'] < 1
            || !in_array($data['action'] ?? null, ['approve', 'waive'], true)) throw new UnprocessableEntityHttpException('A positive version, cancellation ID and explicit approve/waive action are required.');
        if (!is_string($data['reason'] ?? null) || trim($data['reason']) === '' || mb_strlen($data['reason']) > 1000) throw new UnprocessableEntityHttpException('A reason of 1 to 1000 characters is required.');
        $data['reason'] = trim($data['reason']); return $data;
    }
    public function decide(Utilisateur $user, Request $request, int $id): array
    {
        $access = $this->context->selectedAgency($user, $request); $this->authorize($access); $data = $this->payload($request);
        return $this->em->wrapInTransaction(function () use ($user, $access, $data, $id): array {
            $this->em->refresh($user, LockMode::PESSIMISTIC_WRITE); $this->em->refresh($access->bureau, LockMode::PESSIMISTIC_WRITE);
            $this->em->refresh($access->membership, LockMode::PESSIMISTIC_WRITE);
            $assignment = $this->em->getRepository(AgencyMembership::class)->findOneBy(['membership' => $access->membership, 'bureau' => $access->bureau]);
            if ($assignment) $this->em->refresh($assignment, LockMode::PESSIMISTIC_WRITE);
            $current = $this->resolver->resolve($user, $access->membership->getCompany()->getId(), $access->bureau->getId()); $this->authorize($current);
            $r = $this->em->getRepository(Reservation::class)->createQueryBuilder('r')->select('r', 'v', 'c')
                ->innerJoin('r.voiture', 'v')->innerJoin('v.bureau', 'vehicleAgency')->innerJoin('r.client', 'c')->where('r.id = :id AND r.deletedAt IS NULL')
                ->andWhere('vehicleAgency.company = :company AND v.deletedAt IS NULL AND c.bureau = :agency AND c.deletedAt IS NULL')
                ->andWhere('(r.bureau IS NULL OR r.bureau = :agency)')->setParameter('id', $id)->setParameter('agency', $current->bureau)->setParameter('company', $current->membership->getCompany())
                ->getQuery()->setLockMode(LockMode::PESSIMISTIC_WRITE)->getOneOrNullResult();
            if (!$r) throw new NotFoundHttpException('Réservation introuvable'); $this->em->refresh($r, LockMode::PESSIMISTIC_WRITE);
            $proof = $this->em->getRepository(RentalCancellation::class)->createQueryBuilder('x')->where('x.reservation = :r')->setParameter('r', $r)
                ->getQuery()->setLockMode(LockMode::PESSIMISTIC_WRITE)->getOneOrNullResult();
            if ($proof) $this->em->refresh($proof, LockMode::PESSIMISTIC_WRITE);
            if (!$proof || $proof->getId() !== $data['cancellationId'] || !$proof->matchesScope($current->membership->getCompany()->getId(), $current->bureau->getId())) throw new ConflictHttpException('Review the current scoped cancellation.');
            $existing = $this->em->getRepository(RentalCancellationFeeDecision::class)->createQueryBuilder('d')->where('d.cancellation = :proof')->setParameter('proof', $proof)
                ->getQuery()->setLockMode(LockMode::PESSIMISTIC_WRITE)->getOneOrNullResult();
            if ($existing) {
                $this->em->refresh($existing, LockMode::PESSIMISTIC_WRITE);
                if ($existing->matchesScope($current->membership->getCompany()->getId(), $current->bureau->getId()) && $existing->matchesSource($r) && $existing->matches($data)
                    && $r->getReservationStatus() === 'annulee' && $r->getWorkspaceDraftVersion() === $existing->getSourceVersion() + 1 && $r->getTotal() === '0.00') return $existing->data();
                throw new ConflictHttpException('A fee decision already exists; use its retained history.');
            }
            $db = $this->em->getConnection(); $evidence = $proof->data();
            $pendingAmount = $proof->isPaidSettlement() ? $proof->reviewedSettlement()['feeDifferencePendingReview'] : $evidence['calculatedFee'];
            if ($r->getReservationStatus() !== 'annulee' || $r->getWorkspaceDraftVersion() !== $data['expectedVersion'] || $data['expectedVersion'] !== $proof->getSourceVersion() + 1
                || $r->getTotal() !== '0.00' || $proof->getOriginalStatus() !== 'confirmed' || $evidence['initiator'] !== 'customer'
                || WorkspacePricingMoney::cents($pendingAmount, false) <= 0) throw new ConflictHttpException('Only an unresolved positive confirmed cancellation fee can be decided here.');
            if ($proof->isPaidSettlement()) {
                $snapshot = $proof->reviewedSettlement(); $history = $this->history->review($r, $current);
                $fee = WorkspacePricingMoney::cents($evidence['calculatedFee'], false); $collected = $history['grossCollectedCents'];
                if ($history['refundedCents'] !== 0 || $snapshot['amountToRefund'] !== '0.00' || $snapshot['originalCollectedAmount'] !== WorkspacePricingMoney::format($collected)
                    || $snapshot['retainedFromAdvance'] !== WorkspacePricingMoney::format(min($fee, $collected)) || $pendingAmount !== WorkspacePricingMoney::format(max(0, $fee - $collected))
                    || $this->canonical($snapshot['payments']) !== $this->canonical($history['payments'])) throw new ConflictHttpException('Review the original collected funds and pending fee difference.');
                $ids = array_values(array_unique(array_column($history['payments'], 'accountId'))); sort($ids);
                if (!$ids) throw new ConflictHttpException('Paid cancellation requires retained collection evidence.');
                $accounts = $this->em->getRepository(FinancialAccount::class)->createQueryBuilder('a')->where('a.id IN (:ids) AND a.companyId = :company AND a.bureau = :agency')
                    ->setParameter('ids', $ids)->setParameter('company', $current->membership->getCompany()->getId())->setParameter('agency', $current->bureau)->orderBy('a.id', 'ASC')->getQuery()->setLockMode(LockMode::PESSIMISTIC_WRITE)->getResult();
                if (count($accounts) !== count($ids)) throw new ConflictHttpException('Review the scoped receiving accounts.');
                foreach ($accounts as $account) $this->em->refresh($account, LockMode::PESSIMISTIC_WRITE);
                $this->ledger->balances($accounts, $current, true);
            } elseif (WorkspacePricingMoney::cents($r->getMontantPaye() ?? '0.00', false) !== 0 || $db->fetchOne('SELECT id FROM paiement WHERE reservation_id = ? LIMIT 1 FOR UPDATE', [$id])) throw new ConflictHttpException('Payment history requires the paid cancellation settlement workflow.');
            foreach (['vehicle_delivery', 'vehicle_return_inspection'] as $table) if ($db->fetchOne('SELECT id FROM '.$table.' WHERE reservation_id = ? LIMIT 1 FOR UPDATE', [$id])) throw new ConflictHttpException('Delivery/return evidence requires operational review.');
            $price = $this->prices->current($r, $current, true);
            $confirmation = $this->em->getRepository(RentalConfirmation::class)->createQueryBuilder('f')->where('f.reservation = :r')->setParameter('r', $r)
                ->getQuery()->setLockMode(LockMode::PESSIMISTIC_WRITE)->getOneOrNullResult();
            if ($confirmation) $this->em->refresh($confirmation, LockMode::PESSIMISTIC_WRITE);
            if (!$price || !$confirmation || !$confirmation->matchesScope($current->membership->getCompany()->getId(), $current->bureau->getId())
                || $evidence['acceptedPriceId'] !== $price->getId() || $evidence['confirmationId'] !== $confirmation->getId()
                || $confirmation->data()['acceptedPriceId'] !== $price->getId() || $confirmation->data()['agreedTotal'] !== $evidence['originalPostedTotal']
                || $this->fees->assess($price->getSnapshot(), 'customer')['calculatedFee'] !== $evidence['calculatedFee']) throw new ConflictHttpException('Review the retained accepted agreement and cancellation assessment.');
            $source = $price->getSnapshot()['request'];
            if ($source['clientId'] !== $r->getClient()->getId() || $source['vehicleId'] !== $r->getVoiture()->getId()
                || (new \DateTimeImmutable($source['dateDebut']))->format('Y-m-d\\TH:i:s') !== $r->getDateDebut()->format('Y-m-d\\TH:i:s')
                || (new \DateTimeImmutable($source['dateFin']))->format('Y-m-d\\TH:i:s') !== $r->getDateFin()->format('Y-m-d\\TH:i:s')
                || $source['lieuLivraison'] !== $r->getLieuLivraison() || $source['lieuRetour'] !== $r->getLieuRetour()
                || WorkspacePricingMoney::cents($price->getSnapshot()['quote']['baseDailyPrice'], false) !== WorkspacePricingMoney::cents($r->getPrixParJour(), false)) throw new ConflictHttpException('The source no longer matches its accepted agreement.');
            $decision = new RentalCancellationFeeDecision($proof, $r, $user->getId(), $current->membership->getCompany()->getId(), $current->bureau->getId(), $data, $pendingAmount);
            $this->em->persist($decision); $proof->recordFeeDecision($decision); $r->setWorkspaceDraftVersion($data['expectedVersion'] + 1);
            $this->em->flush();
            $this->activity->logCreate('RentalCancellationFeeDecision', $decision->getId(), $decision->data(), $current->bureau);
            return $decision->data();
        });
    }
    private function canonical(array $v): array
    {
        foreach ($v as &$x) if (is_array($x)) $x=$this->canonical($x);
        unset($x); if (!array_is_list($v)) ksort($v); return $v;
    }
}
