<?php

declare(strict_types=1);

namespace App\Service;

use App\Entity\AgencyMembership;
use App\Entity\Reservation;
use App\Entity\RentalPriceAcceptance;
use App\Entity\TarifSaisonnier;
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

/** Recompute under locks; explicit staff acceptance retains the reviewed evidence atomically. */
final class WorkspaceRentalQuotePreview
{
    public function __construct(private EntityManagerInterface $em, private WorkspaceRequestContext $context,
        private WorkspaceAccessResolver $resolver, private WorkspaceRentalPolicies $policies, private RentalBookingQuote $calculator, private ActivityLogService $activity) {}

    private function authorize(WorkspaceAccess $access): void
    {
        foreach (['rental.view', 'rental.update', 'customer.view', 'vehicle.view', 'pricing.view', 'policy.view'] as $permission) {
            if (!$access->allows($permission)) throw new AccessDeniedHttpException('Rental pricing review permission is required.');
        }
    }

    public function preview(Utilisateur $user, Request $request, int $id, bool $accept = false): array
    {
        $access = $this->context->selectedAgency($user, $request); $this->authorize($access);
        if ($accept && !$access->allows('rental.price_accept')) throw new AccessDeniedHttpException('Price acceptance permission is required.');
        try { $data = json_decode($request->getContent(), true, 512, JSON_THROW_ON_ERROR); }
        catch (\JsonException) { throw new BadRequestHttpException('Invalid JSON.'); }
        if (!is_array($data) || !str_starts_with(ltrim($request->getContent()), '{')) throw new BadRequestHttpException('A JSON object is required.');
        if (array_diff(array_keys($data), $accept ? ['expectedVersion', 'reviewedQuote', 'reason'] : ['expectedVersion'])) throw new UnprocessableEntityHttpException('Unsupported quote fields.');
        if (!array_key_exists('expectedVersion', $data)) throw new HttpException(428, 'The current draft version is required.');
        if (!is_int($data['expectedVersion']) || $data['expectedVersion'] < 1) throw new UnprocessableEntityHttpException('Invalid draft version.');
        if ($accept && (!is_array($data['reviewedQuote'] ?? null) || !is_string($data['reason'] ?? null)
            || trim($data['reason']) === '' || mb_strlen($data['reason']) > 1000)) throw new UnprocessableEntityHttpException('The reviewed quote and a reason of 1 to 1000 characters are required.');
        return $this->em->wrapInTransaction(function () use ($user, $access, $id, $data, $accept): array {
            $this->em->refresh($user, LockMode::PESSIMISTIC_WRITE); $this->em->refresh($access->bureau, LockMode::PESSIMISTIC_WRITE);
            $this->em->refresh($access->membership, LockMode::PESSIMISTIC_WRITE);
            $assignment = $this->em->getRepository(AgencyMembership::class)->findOneBy(['membership' => $access->membership, 'bureau' => $access->bureau]);
            if ($assignment) $this->em->refresh($assignment, LockMode::PESSIMISTIC_WRITE);
            $current = $this->resolver->resolve($user, $access->membership->getCompany()->getId(), $access->bureau->getId()); $this->authorize($current);
            if ($accept && !$current->allows('rental.price_accept')) throw new AccessDeniedHttpException('Price acceptance permission is required.');
            $policy = $this->policies->lockedPricingSnapshot($current);
            $r = $this->em->getRepository(Reservation::class)->createQueryBuilder('r')->select('r', 'v', 'c')
                ->innerJoin('r.voiture', 'v')->innerJoin('r.client', 'c')->where('r.id = :id AND r.deletedAt IS NULL')
                ->andWhere('v.bureau = :agency AND v.deletedAt IS NULL AND c.bureau = :agency AND c.deletedAt IS NULL')
                ->andWhere('(r.bureau IS NULL OR r.bureau = :agency)')->setParameter('id', $id)->setParameter('agency', $current->bureau)
                ->getQuery()->setLockMode(LockMode::PESSIMISTIC_WRITE)->getOneOrNullResult();
            if (!$r) throw new NotFoundHttpException('Réservation introuvable');
            $this->em->refresh($r, LockMode::PESSIMISTIC_WRITE);
            $existing = $this->em->getRepository(RentalPriceAcceptance::class)->createQueryBuilder('p')->where('p.reservation = :r')
                ->setParameter('r', $r)->getQuery()->setLockMode(LockMode::PESSIMISTIC_WRITE)->getOneOrNullResult();
            if ($existing) {
                $this->em->refresh($existing, LockMode::PESSIMISTIC_WRITE);
                if (!$existing->matchesScope($current->membership->getCompany()->getId(), $current->bureau->getId())) throw new ConflictHttpException('The accepted evidence requires scope review.');
                if ($accept && $data['expectedVersion'] === $existing->getSnapshot()['draftVersion']
                    && trim($data['reason']) === $existing->getReason()
                    && $this->canonical($data['reviewedQuote']) === $this->canonical($existing->getSnapshot())) return $existing->data();
                throw new ConflictHttpException('This request already has an accepted price; use the agreement workflow.');
            }
            if ($r->getWorkspaceDraftVersion() === null || $r->getReservationStatus() !== 'pending' || $r->getTotal() !== '0.00'
                || WorkspacePricingMoney::cents($r->getMontantPaye() ?? '0.00', false) !== 0
                || $this->em->getConnection()->fetchOne('SELECT id FROM paiement WHERE reservation_id = ? LIMIT 1 FOR UPDATE', [$id])) {
                throw new ConflictHttpException('Only unpriced pending requests can be reviewed here.');
            }
            if ($r->getWorkspaceDraftVersion() !== $data['expectedVersion']) throw new ConflictHttpException('The request changed; reload before reviewing.');
            $vehicle = $r->getVoiture(); $this->em->refresh($vehicle, LockMode::PESSIMISTIC_WRITE);
            if (in_array($vehicle->getVoitureStatus(), ['vendu', 'archive', 'decommissioned'], true)) throw new ConflictHttpException('This vehicle is retired from rental operations.');
            $zone = new \DateTimeZone($policy['effective']['timezone']);
            $start = $this->local($r->getDateDebut(), $zone); $end = $this->local($r->getDateFin(), $zone);
            $rules = $this->em->getRepository(TarifSaisonnier::class)->createQueryBuilder('t')
                ->where('t.bureau = :agency AND t.deletedAt IS NULL AND t.actif = true')->andWhere('(t.voiture IS NULL OR t.voiture = :vehicle)')
                ->andWhere('t.dateDebut <= :end AND t.dateFin >= :start')->setParameter('agency', $current->bureau)->setParameter('vehicle', $vehicle)
                ->setParameter('start', $start->format('Y-m-d'))->setParameter('end', $end->format('Y-m-d'))
                ->getQuery()->setLockMode(LockMode::PESSIMISTIC_WRITE)->getResult();
            $snapshots = [];
            foreach ($rules as $rule) {
                $this->em->refresh($rule, LockMode::PESSIMISTIC_WRITE);
                $snapshots[] = ['id' => $rule->getId(), 'version' => $rule->getWorkspaceVersion(), 'start' => $rule->getDateDebut()->format('Y-m-d'),
                    'end' => $rule->getDateFin()->format('Y-m-d'), 'vehicleSpecific' => $rule->getVoiture() !== null,
                    'type' => $rule->getTypeAjustement(), 'value' => $rule->getValeur()];
            }
            $quote = $this->calculator->calculate($r->getPrixParJour() ?? '0.00', $start, $end, $policy['effective'], $snapshots, new \DateTimeImmutable());
            $candidate = ['reservationId' => $id, 'draftVersion' => $r->getWorkspaceDraftVersion(), 'quote' => $quote, 'policySnapshot' => $policy,
                'request' => ['clientId' => $r->getClient()->getId(), 'vehicleId' => $vehicle->getId(),
                    'dateDebut' => $start->format(DATE_ATOM), 'dateFin' => $end->format(DATE_ATOM),
                    'lieuLivraison' => $r->getLieuLivraison(), 'lieuRetour' => $r->getLieuRetour()]];
            if (!$accept) return $candidate;
            if ($this->canonical($data['reviewedQuote']) !== $this->canonical($candidate)) throw new ConflictHttpException('The reviewed price or policy changed; preview again before accepting.');
            if (!$quote['policyChecksPassed']) throw new ConflictHttpException('Rental policy checks must pass before price acceptance.');
            $accepted = new RentalPriceAcceptance($r, $user->getId(), $current->membership->getCompany()->getId(), $current->bureau->getId(), trim($data['reason']), $candidate);
            $this->em->persist($accepted); $r->recordPriceAcceptance($accepted);
            $r->setWorkspaceDraftVersion($r->getWorkspaceDraftVersion() + 1)->setEditAu(new \DateTimeImmutable());
            $this->em->flush();
            $this->activity->logCreate('RentalPriceAcceptance', $accepted->getId(), $accepted->summary() + ['actorUserId' => $user->getId(),
                'reason' => $accepted->getReason(), 'draftVersionBefore' => $candidate['draftVersion'], 'draftVersionAfter' => $r->getWorkspaceDraftVersion()], $current->bureau);
            return $accepted->data();
        });
    }

    /** JSON field order is irrelevant; scalar types and list order remain strict. */
    private function canonical(array $value): array
    {
        foreach ($value as &$item) if (is_array($item)) $item = $this->canonical($item);
        unset($item);
        if (!array_is_list($value)) ksort($value);
        return $value;
    }

    private function local(?\DateTimeImmutable $date, \DateTimeZone $zone): \DateTimeImmutable
    {
        if (!$date) throw new UnprocessableEntityHttpException('Request dates are missing.');
        $text = $date->format('Y-m-d H:i:s'); $local = \DateTimeImmutable::createFromFormat('!Y-m-d H:i:s', $text, $zone);
        if (!$local || $local->format('Y-m-d H:i:s') !== $text) throw new UnprocessableEntityHttpException('The local rental time does not exist in the company timezone.');
        return $local;
    }
}
