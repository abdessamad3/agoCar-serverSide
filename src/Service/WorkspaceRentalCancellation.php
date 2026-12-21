<?php

declare(strict_types=1);
namespace App\Service;

use App\Entity\AgencyMembership;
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
        private WorkspaceAcceptedPrices $prices, private RentalCancellationFees $fees, private ReservationLifecycleManager $lifecycle) {}
    private function authorize(WorkspaceAccess $a, string $initiator): void
    {
        foreach (['rental.cancel', 'rental.view', 'customer.view', 'vehicle.view', 'pricing.view', 'policy.view', ...($initiator === 'company' ? ['rental.cancel_company'] : [])] as $permission) {
            if (!$a->allows($permission)) throw new AccessDeniedHttpException('Cancellation permission is required.');
        }
        if (!$a->allows('rental.update') && !$a->allows('report.financial_view')) throw new AccessDeniedHttpException('Agreement quote viewing permission is required.');
    }
    private function payload(Request $request): array
    {
        try { $d = json_decode($request->getContent(), true, 512, JSON_THROW_ON_ERROR); } catch (\JsonException) { throw new BadRequestHttpException('Invalid JSON.'); }
        if (!is_array($d) || !str_starts_with(ltrim($request->getContent()), '{')) throw new BadRequestHttpException('A JSON object is required.');
        if (array_diff(array_keys($d), ['expectedVersion', 'initiator', 'reason'])) throw new UnprocessableEntityHttpException('Unsupported cancellation fields.');
        if (!array_key_exists('expectedVersion', $d)) throw new HttpException(428, 'The current request version is required.');
        if (!is_int($d['expectedVersion']) || $d['expectedVersion'] < 1 || !in_array($d['initiator'] ?? null, ['customer', 'company'], true)) throw new UnprocessableEntityHttpException('A positive version and explicit cancellation initiator are required.');
        if (!is_string($d['reason'] ?? null) || trim($d['reason']) === '' || mb_strlen($d['reason']) > 1000) throw new UnprocessableEntityHttpException('A cancellation reason of 1 to 1000 characters is required.');
        return ['expectedVersion' => $d['expectedVersion'], 'initiator' => $d['initiator'], 'reason' => trim($d['reason'])];
    }
    public function cancel(Utilisateur $user, Request $request, int $id): array
    {
        $a = $this->context->selectedAgency($user, $request); $this->authorize($a, 'customer'); $d = $this->payload($request); $this->authorize($a, $d['initiator']);
        return $this->em->wrapInTransaction(function () use ($a, $user, $d, $id): array {
            $this->em->refresh($user, LockMode::PESSIMISTIC_WRITE); $this->em->refresh($a->bureau, LockMode::PESSIMISTIC_WRITE); $this->em->refresh($a->membership, LockMode::PESSIMISTIC_WRITE);
            $assignment = $this->em->getRepository(AgencyMembership::class)->findOneBy(['membership' => $a->membership, 'bureau' => $a->bureau]); if ($assignment) $this->em->refresh($assignment, LockMode::PESSIMISTIC_WRITE);
            $current = $this->resolver->resolve($user, $a->membership->getCompany()->getId(), $a->bureau->getId()); $this->authorize($current, $d['initiator']);
            $r = $this->em->getRepository(Reservation::class)->createQueryBuilder('r')->select('r', 'v', 'c')->innerJoin('r.voiture', 'v')->innerJoin('r.client', 'c')
                ->where('r.id = :id AND r.deletedAt IS NULL AND v.bureau = :agency AND v.deletedAt IS NULL AND c.bureau = :agency AND c.deletedAt IS NULL')
                ->andWhere('(r.bureau IS NULL OR r.bureau = :agency)')->setParameter('id', $id)->setParameter('agency', $current->bureau)->getQuery()->setLockMode(LockMode::PESSIMISTIC_WRITE)->getOneOrNullResult();
            if (!$r) throw new NotFoundHttpException('Réservation introuvable'); $this->em->refresh($r, LockMode::PESSIMISTIC_WRITE);
            $existing = $this->em->getRepository(RentalCancellation::class)->createQueryBuilder('x')->where('x.reservation = :r')->setParameter('r', $r)->getQuery()->setLockMode(LockMode::PESSIMISTIC_WRITE)->getOneOrNullResult();
            if ($existing) {
                $this->em->refresh($existing, LockMode::PESSIMISTIC_WRITE);
                if ($existing->matchesScope($current->membership->getCompany()->getId(), $current->bureau->getId()) && $existing->matches($d) && $r->getReservationStatus() === 'annulee'
                    && $r->getWorkspaceDraftVersion() === $existing->getSourceVersion() + 1 && $r->getTotal() === '0.00') return $existing->data();
                throw new ConflictHttpException('Cancellation already exists; reload its current workflow.');
            }
            $db = $this->em->getConnection();
            if ($r->getWorkspaceDraftVersion() === null || $r->getWorkspaceDraftVersion() !== $d['expectedVersion'] || !in_array($r->getReservationStatus(), ['pending', 'confirmed'], true)) throw new ConflictHttpException('Use the current pre-delivery workspace cancellation workflow.');
            if (WorkspacePricingMoney::cents($r->getMontantPaye() ?? '0.00', false) !== 0 || $db->fetchOne('SELECT id FROM paiement WHERE reservation_id = ? LIMIT 1 FOR UPDATE', [$id])) throw new ConflictHttpException('Payment history requires financial cancellation/refund review.');
            foreach (['vehicle_delivery', 'vehicle_return_inspection'] as $table) if ($db->fetchOne('SELECT id FROM '.$table.' WHERE reservation_id = ? LIMIT 1 FOR UPDATE', [$id])) throw new ConflictHttpException('Delivery/return evidence requires the operational termination workflow.');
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
            $proof = new RentalCancellation($r, $price, $confirmation, $user->getId(), $current->membership->getCompany()->getId(), $current->bureau->getId(), $d, $assessment);
            $this->em->persist($proof); $r->recordWorkspaceCancellation($proof); $r->setTotal('0.00'); $this->em->flush(); $this->lifecycle->cancelWorkspace($r, $proof);
            return $proof->data();
        });
    }
}
