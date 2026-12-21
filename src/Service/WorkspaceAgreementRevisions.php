<?php

declare(strict_types=1);
namespace App\Service;

use App\Entity\AgencyMembership;
use App\Entity\RentalAgreementRevision;
use App\Entity\RentalPriceAcceptance;
use App\Entity\Reservation;
use App\Entity\Utilisateur;
use App\Entity\Voiture;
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

final class WorkspaceAgreementRevisions
{
    public function __construct(private EntityManagerInterface $em, private WorkspaceRequestContext $context, private WorkspaceAccessResolver $resolver,
        private WorkspaceAcceptedPrices $prices, private WorkspaceRentalPolicies $policies, private WorkspaceVehicleAvailability $availability, private ActivityLogService $activity) {}
    private function authorize(WorkspaceAccess $a, bool $write = false): void
    {
        foreach (['rental.agreement_history_view', 'rental.view', 'customer.view', 'vehicle.view', 'pricing.view', 'policy.view', ...($write ? ['rental.agreement_revise', 'rental.update'] : [])] as $p) {
            if (!$a->allows($p)) throw new AccessDeniedHttpException('Agreement history/revision permission is required.');
        }
        if (!$a->allows('rental.update') && !$a->allows('report.financial_view')) throw new AccessDeniedHttpException('Agreement quote viewing permission is required.');
    }
    private function source(WorkspaceAccess $a, int $id, bool $lock = false): Reservation
    {
        $q = $this->em->getRepository(Reservation::class)->createQueryBuilder('r')->select('r', 'v', 'c')
            ->innerJoin('r.voiture', 'v')->innerJoin('r.client', 'c')->where('r.id = :id AND r.deletedAt IS NULL')
            ->andWhere('v.bureau = :agency AND v.deletedAt IS NULL AND c.bureau = :agency AND c.deletedAt IS NULL')
            ->andWhere('(r.bureau IS NULL OR r.bureau = :agency)')->setParameter('id', $id)->setParameter('agency', $a->bureau)->getQuery();
        if ($lock) $q->setLockMode(LockMode::PESSIMISTIC_WRITE);
        $r = $q->getOneOrNullResult(); if (!$r) throw new NotFoundHttpException('Réservation introuvable');
        if ($lock) $this->em->refresh($r, LockMode::PESSIMISTIC_WRITE); return $r;
    }
    public function history(Utilisateur $user, Request $request, int $id, ?int $priceId = null, bool $revisions = false): array
    {
        $a = $this->context->selectedAgency($user, $request); $this->authorize($a); $r = $this->source($a, $id); $active = $this->prices->current($r, $a)?->getId();
        if ($priceId !== null) {
            $p = $this->em->getRepository(RentalPriceAcceptance::class)->findOneBy(['id' => $priceId, 'reservation' => $r, 'companyId' => $a->membership->getCompany()->getId(), 'bureauId' => $a->bureau->getId()]);
            if (!$p) throw new NotFoundHttpException('Accepted agreement not found.');
            return ['active' => $p->getId() === $active] + $p->data();
        }
        $page = max(1, $request->query->getInt('page', 1)); $limit = min(50, max(1, $request->query->getInt('limit', 20)));
        if ($revisions) {
            $q = $this->em->getRepository(RentalAgreementRevision::class)->createQueryBuilder('x')->where('x.reservation = :r AND x.companyId = :company AND x.bureauId = :agency')
                ->setParameter('r', $r)->setParameter('company', $a->membership->getCompany()->getId())->setParameter('agency', $a->bureau->getId());
            $total = (int) (clone $q)->select('COUNT(x.id)')->getQuery()->getSingleScalarResult();
            $rows = $page > max(1, (int) ceil($total / $limit)) ? [] : $q->orderBy('x.id', 'DESC')->setFirstResult(($page - 1) * $limit)->setMaxResults($limit)->getQuery()->getResult();
            $data = array_map(fn(RentalAgreementRevision $x) => $x->data(), $rows);
        } else {
            $db = $this->em->getConnection(); $params = [$id, $a->membership->getCompany()->getId(), $a->bureau->getId()];
            $where = ' FROM rental_price_acceptance p WHERE p.reservation_id = ? AND p.company_id = ? AND p.bureau_id = ?';
            $total = (int) $db->fetchOne('SELECT COUNT(*)'.$where, $params);
            // Extract compact fields in SQL: do not hydrate every full historical daily-unit table.
            $sql = "SELECT p.id, p.actor_user_id, p.reason, p.accepted_at, JSON_UNQUOTE(JSON_EXTRACT(p.snapshot, '$.quote.estimatedTotal')) AS estimated_total, JSON_UNQUOTE(JSON_EXTRACT(p.snapshot, '$.quote.currency')) AS currency";
            $rows = $page > max(1, (int) ceil($total / $limit)) ? [] : $db->fetchAllAssociative($sql.$where.' ORDER BY p.id DESC LIMIT '.$limit.' OFFSET '.(($page - 1) * $limit), $params);
            $data = array_map(fn(array $p) => ['id' => (int) $p['id'], 'active' => (int) $p['id'] === $active, 'acceptedBy' => (int) $p['actor_user_id'],
                'acceptedAt' => (new \DateTimeImmutable($p['accepted_at'], new \DateTimeZone('UTC')))->format(DATE_ATOM), 'reason' => $p['reason'], 'estimatedTotal' => $p['estimated_total'], 'currency' => $p['currency']], $rows);
        }
        return ['activeAcceptedPriceId' => $active, 'requestVersion' => $r->getWorkspaceDraftVersion(), 'data' => $data, 'meta' => ['total' => $total, 'page' => $page, 'limit' => $limit]];
    }
    private function payload(Request $request): array
    {
        try { $d = json_decode($request->getContent(), true, 512, JSON_THROW_ON_ERROR); } catch (\JsonException) { throw new BadRequestHttpException('Invalid JSON.'); }
        if (!is_array($d) || !str_starts_with(ltrim($request->getContent()), '{')) throw new BadRequestHttpException('A JSON object is required.');
        if (array_diff(array_keys($d), ['expectedVersion', 'acceptedPriceId', 'reason', 'changes'])) throw new UnprocessableEntityHttpException('Unsupported revision fields.');
        if (!array_key_exists('expectedVersion', $d)) throw new HttpException(428, 'The current request version is required.');
        foreach (['expectedVersion', 'acceptedPriceId'] as $key) if (!is_int($d[$key] ?? null) || $d[$key] < 1) throw new UnprocessableEntityHttpException('Positive integer versions and price IDs are required.');
        if (!is_string($d['reason'] ?? null) || trim($d['reason']) === '' || mb_strlen($d['reason']) > 1000) throw new UnprocessableEntityHttpException('A revision reason of 1 to 1000 characters is required.');
        $changes = $d['changes'] ?? [];
        if (!is_array($changes) || array_diff(array_keys($changes), ['voitureId', 'dateDebut', 'dateFin', 'lieuLivraison', 'lieuRetour'])) throw new UnprocessableEntityHttpException('Unsupported proposal fields.');
        if (array_key_exists('voitureId', $changes) && (!is_int($changes['voitureId']) || $changes['voitureId'] < 1)) throw new UnprocessableEntityHttpException('A positive vehicle ID is required.');
        foreach (['dateDebut', 'dateFin'] as $key) if (array_key_exists($key, $changes)) {
            $value = $changes[$key]; $parsed = null;
            if (is_string($value) && preg_match('/\A[1-9][0-9]{3}-[0-9]{2}-[0-9]{2}(?:T[0-9]{2}:[0-9]{2}(?::[0-9]{2})?)?\z/', $value)) {
                foreach (['Y-m-d', 'Y-m-d\\TH:i', 'Y-m-d\\TH:i:s'] as $format) { $date = \DateTimeImmutable::createFromFormat('!'.$format, $value); if ($date && $date->format($format) === $value) { $parsed = $date; break; } }
            }
            if (!$parsed) throw new UnprocessableEntityHttpException('Valid local proposal dates are required.');
            $changes[$key] = $parsed->format('Y-m-d\\TH:i:s');
        }
        foreach (['lieuLivraison', 'lieuRetour'] as $key) if (array_key_exists($key, $changes)) {
            if ($changes[$key] !== null && (!is_string($changes[$key]) || mb_strlen($changes[$key]) > 255)) throw new UnprocessableEntityHttpException('Invalid proposal location.');
            if (is_string($changes[$key])) $changes[$key] = trim($changes[$key]) === '' ? null : trim($changes[$key]);
        }
        ksort($changes);
        return ['expectedVersion' => $d['expectedVersion'], 'acceptedPriceId' => $d['acceptedPriceId'], 'reason' => trim($d['reason']), 'changes' => $changes];
    }
    private function geometry(Reservation $r): array
    {
        return ['clientId' => $r->getClient()->getId(), 'vehicleId' => $r->getVoiture()->getId(), 'dateDebut' => $r->getDateDebut()->format('Y-m-d\\TH:i:s'),
            'dateFin' => $r->getDateFin()->format('Y-m-d\\TH:i:s'), 'lieuLivraison' => $r->getLieuLivraison(), 'lieuRetour' => $r->getLieuRetour(), 'baseDailyPrice' => $r->getPrixParJour()];
    }
    public function revise(Utilisateur $user, Request $request, int $id): array
    {
        $a = $this->context->selectedAgency($user, $request); $this->authorize($a, true); $data = $this->payload($request);
        return $this->em->wrapInTransaction(function () use ($a, $user, $data, $id): array {
            $this->em->refresh($user, LockMode::PESSIMISTIC_WRITE); $this->em->refresh($a->bureau, LockMode::PESSIMISTIC_WRITE); $this->em->refresh($a->membership, LockMode::PESSIMISTIC_WRITE);
            $assignment = $this->em->getRepository(AgencyMembership::class)->findOneBy(['membership' => $a->membership, 'bureau' => $a->bureau]); if ($assignment) $this->em->refresh($assignment, LockMode::PESSIMISTIC_WRITE);
            $current = $this->resolver->resolve($user, $a->membership->getCompany()->getId(), $a->bureau->getId()); $this->authorize($current, true);
            $policy = $this->policies->lockedPricingSnapshot($current); $r = $this->source($current, $id, true);
            $existing = $this->em->getRepository(RentalAgreementRevision::class)->createQueryBuilder('x')->where('x.reservation = :r AND x.sourceVersion = :version')->setParameter('r', $r)->setParameter('version', $data['expectedVersion'])
                ->getQuery()->setLockMode(LockMode::PESSIMISTIC_WRITE)->getOneOrNullResult();
            if ($existing) {
                $this->em->refresh($existing, LockMode::PESSIMISTIC_WRITE);
                if ($existing->matches($current->membership->getCompany()->getId(), $current->bureau->getId(), $data) && $r->getWorkspaceDraftVersion() === $data['expectedVersion'] + 1
                    && $r->getPriceAcceptance() === null && $r->getReservationStatus() === 'pending' && $r->getTotal() === '0.00' && $r->getMontantPaye() === '0.00') return $existing->data();
                throw new ConflictHttpException('This revision was already processed; reload the current agreement.');
            }
            if ($r->getWorkspaceDraftVersion() === null || $r->getWorkspaceDraftVersion() !== $data['expectedVersion'] || $r->getReservationStatus() !== 'pending'
                || $r->getWorkspaceConfirmation() !== null || $r->getTotal() !== '0.00' || WorkspacePricingMoney::cents($r->getMontantPaye() ?? '0.00', false) !== 0
                || $this->em->getConnection()->fetchOne('SELECT id FROM paiement WHERE reservation_id = ? LIMIT 1 FOR UPDATE', [$id])) throw new ConflictHttpException('Only an unchanged, uncharged pending agreement can enter review.');
            $price = $this->prices->current($r, $current, true);
            if (!$price || $price->getId() !== $data['acceptedPriceId']) throw new ConflictHttpException('The active accepted agreement is required.');
            $before = $this->geometry($r); $agreed = $price->getSnapshot(); $old = $agreed['request'];
            if ($old['clientId'] !== $before['clientId'] || $old['vehicleId'] !== $before['vehicleId'] || (new \DateTimeImmutable($old['dateDebut']))->format('Y-m-d\\TH:i:s') !== $before['dateDebut']
                || (new \DateTimeImmutable($old['dateFin']))->format('Y-m-d\\TH:i:s') !== $before['dateFin'] || $old['lieuLivraison'] !== $before['lieuLivraison'] || $old['lieuRetour'] !== $before['lieuRetour']
                || WorkspacePricingMoney::cents($agreed['quote']['baseDailyPrice'], false) !== WorkspacePricingMoney::cents($before['baseDailyPrice'], false)) throw new ConflictHttpException('The source no longer matches its accepted agreement.');
            $changes = $data['changes']; $vehicleId = $changes['voitureId'] ?? $r->getVoiture()->getId();
            $vehicle = $this->em->getRepository(Voiture::class)->findOneBy(['id' => $vehicleId, 'bureau' => $current->bureau]); if (!$vehicle) throw new NotFoundHttpException('Voiture introuvable');
            $this->em->refresh($vehicle, LockMode::PESSIMISTIC_WRITE);
            if ($vehicle->getDeletedAt() !== null || $vehicle->getBureau()?->getId() !== $current->bureau->getId()) throw new NotFoundHttpException('Voiture introuvable');
            if (in_array($vehicle->getVoitureStatus(), ['vendu', 'archive', 'decommissioned'], true)) throw new ConflictHttpException('Choose a vehicle active in rental operations.');
            $start = isset($changes['dateDebut']) ? new \DateTimeImmutable($changes['dateDebut']) : $r->getDateDebut(); $end = isset($changes['dateFin']) ? new \DateTimeImmutable($changes['dateFin']) : $r->getDateFin();
            if ($end <= $start) throw new UnprocessableEntityHttpException('The end must be after the start.');
            if ($this->availability->blocked($current, $start, $end, $policy['effective'], true, $vehicleId)) throw new ConflictHttpException('The proposal conflicts with a booking or preparation interval.');
            $rate = $vehicleId === $r->getVoiture()->getId() ? $r->getPrixParJour() : $vehicle->getPrixJour();
            $quote = WorkspaceReservationDrafts::quote($rate, $start, $end);
            $r->releaseAcceptedPriceForRevision($price); $r->setVoiture($vehicle)->setPrixParJour($quote['prixParJour'])->setDateDebut($start)->setDateFin($end);
            foreach (['lieuLivraison', 'lieuRetour'] as $key) if (array_key_exists($key, $changes)) $r->{'set'.ucfirst($key)}($changes[$key]);
            $r->setWorkspaceDraftVersion($data['expectedVersion'] + 1)->setEditAu(new \DateTimeImmutable());
            $entry = new RentalAgreementRevision($r, $price, $user->getId(), $current->membership->getCompany()->getId(), $current->bureau->getId(), $data, $before, $this->geometry($r));
            $this->em->persist($entry); $this->em->flush();
            $this->activity->logCreate('RentalAgreementRevision', $entry->getId(), ['reservationId' => $id, 'actorUserId' => $user->getId(), 'previousAcceptedPriceId' => $price->getId(), 'requestVersion' => $r->getWorkspaceDraftVersion(), 'reason' => $data['reason']], $current->bureau);
            return $entry->data();
        });
    }
}
