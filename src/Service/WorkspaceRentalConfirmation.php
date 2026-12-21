<?php

declare(strict_types=1);
namespace App\Service;

use App\Entity\AgencyMembership;
use App\Entity\RentalConfirmation;
use App\Entity\RentalPriceAcceptance;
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

final class WorkspaceRentalConfirmation
{
    public function __construct(private EntityManagerInterface $em, private WorkspaceRequestContext $context,
        private WorkspaceAccessResolver $resolver, private WorkspaceRentalPolicies $policies, private WorkspaceRentalFollowUps $calls,
        private WorkspaceVehicleAvailability $availability, private RentalAvailabilityWindow $window, private ReservationLifecycleManager $lifecycle) {}

    private function authorize(WorkspaceAccess $access): void
    {
        foreach (['rental.confirm', 'rental.view', 'customer.view', 'vehicle.view', 'pricing.view', 'policy.view', 'rental.follow_up_view'] as $permission) {
            if (!$access->allows($permission)) throw new AccessDeniedHttpException('Rental confirmation permission is required.');
        }
    }
    private function payload(Request $request): array
    {
        try { $data = json_decode($request->getContent(), true, 512, JSON_THROW_ON_ERROR); }
        catch (\JsonException) { throw new BadRequestHttpException('Invalid JSON.'); }
        if (!is_array($data) || !str_starts_with(ltrim($request->getContent()), '{')) throw new BadRequestHttpException('A JSON object is required.');
        if (array_diff(array_keys($data), ['expectedVersion', 'acceptedPriceId', 'customerDecisionId', 'reason'])) throw new UnprocessableEntityHttpException('Unsupported confirmation fields.');
        if (!array_key_exists('expectedVersion', $data)) throw new HttpException(428, 'The current request version is required.');
        foreach (['expectedVersion', 'acceptedPriceId', 'customerDecisionId'] as $field) if (!is_int($data[$field] ?? null) || $data[$field] < 1) throw new UnprocessableEntityHttpException('Positive integer versions and evidence IDs are required.');
        if (!is_string($data['reason'] ?? null) || trim($data['reason']) === '' || mb_strlen($data['reason']) > 1000) throw new UnprocessableEntityHttpException('A confirmation reason of 1 to 1000 characters is required.');
        $data['reason'] = trim($data['reason']); return $data;
    }
    public function confirm(Utilisateur $user, Request $request, int $id): array
    {
        $access = $this->context->selectedAgency($user, $request); $this->authorize($access); $data = $this->payload($request);
        return $this->em->wrapInTransaction(function () use ($user, $access, $id, $data): array {
            $this->em->refresh($user, LockMode::PESSIMISTIC_WRITE); $this->em->refresh($access->bureau, LockMode::PESSIMISTIC_WRITE);
            $this->em->refresh($access->membership, LockMode::PESSIMISTIC_WRITE);
            $assignment = $this->em->getRepository(AgencyMembership::class)->findOneBy(['membership' => $access->membership, 'bureau' => $access->bureau]);
            if ($assignment) $this->em->refresh($assignment, LockMode::PESSIMISTIC_WRITE);
            $current = $this->resolver->resolve($user, $access->membership->getCompany()->getId(), $access->bureau->getId()); $this->authorize($current);
            $policy = $this->policies->lockedPricingSnapshot($current);
            $r = $this->em->getRepository(Reservation::class)->createQueryBuilder('r')->select('r', 'v', 'c')
                ->innerJoin('r.voiture', 'v')->innerJoin('r.client', 'c')->where('r.id = :id AND r.deletedAt IS NULL')
                ->andWhere('v.bureau = :agency AND v.deletedAt IS NULL AND c.bureau = :agency AND c.deletedAt IS NULL')
                ->andWhere('(r.bureau IS NULL OR r.bureau = :agency)')->setParameter('id', $id)->setParameter('agency', $current->bureau)
                ->getQuery()->setLockMode(LockMode::PESSIMISTIC_WRITE)->getOneOrNullResult();
            if (!$r) throw new NotFoundHttpException('Réservation introuvable');
            $this->em->refresh($r, LockMode::PESSIMISTIC_WRITE);
            $existing = $this->em->getRepository(RentalConfirmation::class)->createQueryBuilder('f')->where('f.reservation = :r')->setParameter('r', $r)
                ->getQuery()->setLockMode(LockMode::PESSIMISTIC_WRITE)->getOneOrNullResult();
            if ($existing) {
                $this->em->refresh($existing, LockMode::PESSIMISTIC_WRITE);
                if ($existing->matchesScope($current->membership->getCompany()->getId(), $current->bureau->getId()) && $existing->matches($data)
                    && $r->getReservationStatus() === 'confirmed' && $r->getWorkspaceDraftVersion() === $existing->getSourceVersion() + 1
                    && $r->getTotal() === $existing->data()['agreedTotal']) return $existing->data();
                throw new ConflictHttpException('This request already has confirmation evidence; reload its current workflow.');
            }
            if ($r->getWorkspaceDraftVersion() === null || $r->getReservationStatus() !== 'pending' || $r->getTotal() !== '0.00'
                || WorkspacePricingMoney::cents($r->getMontantPaye() ?? '0.00', false) !== 0
                || $this->em->getConnection()->fetchOne('SELECT id FROM paiement WHERE reservation_id = ? LIMIT 1 FOR UPDATE', [$id])) throw new ConflictHttpException('This record cannot enter pending confirmation.');
            if ($r->getWorkspaceDraftVersion() !== $data['expectedVersion']) throw new ConflictHttpException('The request changed; reload before confirming.');
            $price = $this->em->getRepository(RentalPriceAcceptance::class)->createQueryBuilder('p')->where('p.reservation = :r')->setParameter('r', $r)
                ->getQuery()->setLockMode(LockMode::PESSIMISTIC_WRITE)->getOneOrNullResult();
            if ($price) $this->em->refresh($price, LockMode::PESSIMISTIC_WRITE);
            if (!$price || $price->getId() !== $data['acceptedPriceId'] || !$price->matchesScope($current->membership->getCompany()->getId(), $current->bureau->getId())) throw new ConflictHttpException('The current accepted price is required.');
            $decision = $this->calls->latestDecision($current, $r, true); $decisionData = $decision?->data();
            if (!$decision || $decision->getId() !== $data['customerDecisionId'] || $decisionData['outcome'] !== 'customer_approved'
                || $decisionData['acceptedPriceId'] !== $price->getId() || $decisionData['requestVersion'] > $r->getWorkspaceDraftVersion()) throw new ConflictHttpException('The latest explicit customer decision must approve these accepted terms.');
            $vehicle = $r->getVoiture(); $this->em->refresh($vehicle, LockMode::PESSIMISTIC_WRITE);
            if (in_array($vehicle->getVoitureStatus(), ['vendu', 'archive', 'decommissioned'], true)) throw new ConflictHttpException('This vehicle is retired from rental operations.');
            $snapshot = $price->getSnapshot(); $acceptedPolicy = $snapshot['policySnapshot']['effective']; $effective = $policy['effective'];
            if ($effective['timezone'] !== $acceptedPolicy['timezone']) throw new ConflictHttpException('The company timezone changed; review the agreement explicitly.');
            [$start, $end] = $this->window->requested($r->getDateDebut(), $r->getDateFin(), new \DateTimeZone($effective['timezone']));
            $source = $snapshot['request'];
            if ($source['clientId'] !== $r->getClient()->getId() || $source['vehicleId'] !== $vehicle->getId()
                || (new \DateTimeImmutable($source['dateDebut']))->getTimestamp() !== $start || (new \DateTimeImmutable($source['dateFin']))->getTimestamp() !== $end
                || $source['lieuLivraison'] !== $r->getLieuLivraison() || $source['lieuRetour'] !== $r->getLieuRetour()
                || WorkspacePricingMoney::cents($snapshot['quote']['baseDailyPrice'], false) !== WorkspacePricingMoney::cents($r->getPrixParJour(), false)) throw new ConflictHttpException('The request no longer matches its accepted agreement.');
            if ($snapshot['quote']['fullDays'] < $effective['minimumRentalDays'] || $start < time() + $effective['minimumAdvanceHours'] * 3600) throw new ConflictHttpException('Current rental duration/advance rules do not permit confirmation.');
            if ($this->availability->blocked($current, $r->getDateDebut(), $r->getDateFin(), $effective, true, $vehicle->getId())) throw new ConflictHttpException('This vehicle is booked or requires preparation; choose an alternative.');
            $total = WorkspacePricingMoney::format(WorkspacePricingMoney::cents($snapshot['quote']['estimatedTotal'], false));
            $proof = new RentalConfirmation($r, $price, $decision, $user->getId(), $current->membership->getCompany()->getId(), $current->bureau->getId(), $r->getWorkspaceDraftVersion(), $data['reason'], $total, $policy);
            $this->em->persist($proof); $r->recordWorkspaceConfirmation($proof); $r->setBureau($current->bureau)->setTotal($total); $this->em->flush();
            $this->lifecycle->confirmWorkspace($r, $proof);
            return $proof->data();
        });
    }
}
