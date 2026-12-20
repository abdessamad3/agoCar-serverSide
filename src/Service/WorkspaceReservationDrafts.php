<?php

declare(strict_types=1);

namespace App\Service;

use App\Entity\AgencyMembership;
use App\Entity\Client;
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

/** Pending requests only: no accepted charge, payment, status sync or conflict cancellation. */
final class WorkspaceReservationDrafts
{
    public function __construct(private EntityManagerInterface $em, private WorkspaceRequestContext $context,
        private WorkspaceAccessResolver $resolver, private ActivityLogService $activity) {}

    public function save(Utilisateur $user, Request $request, ?int $id = null): array
    {
        $access = $this->context->selectedAgency($user, $request);
        $permission = $id === null ? 'rental.create' : 'rental.update';
        $this->authorize($access, $permission);
        $data = $this->validate($request, $id === null);
        return $this->em->wrapInTransaction(function () use ($access, $permission, $user, $data, $id): array {
            // Match membership provisioning's account-before-agency lock order.
            $this->em->refresh($user, LockMode::PESSIMISTIC_WRITE);
            $this->em->refresh($access->bureau, LockMode::PESSIMISTIC_WRITE);
            $this->em->refresh($access->membership, LockMode::PESSIMISTIC_WRITE);
            $assignment = $this->em->getRepository(AgencyMembership::class)->findOneBy(['membership' => $access->membership, 'bureau' => $access->bureau]);
            if ($assignment) $this->em->refresh($assignment, LockMode::PESSIMISTIC_WRITE);
            $current = $this->resolver->resolve($user, $access->membership->getCompany()->getId(), $access->bureau->getId());
            $this->authorize($current, $permission);
            $reservation = $id === null ? new Reservation() : $this->em->getRepository(Reservation::class)->createQueryBuilder('r')
                ->select('r', 'sourceVehicle', 'sourceClient')->innerJoin('r.voiture', 'sourceVehicle')->innerJoin('r.client', 'sourceClient')
                ->where('r.id = :id')->andWhere('r.deletedAt IS NULL')->andWhere('sourceVehicle.bureau = :agency AND sourceVehicle.deletedAt IS NULL')
                ->andWhere('sourceClient.bureau = :agency AND sourceClient.deletedAt IS NULL')->andWhere('(r.bureau IS NULL OR r.bureau = :agency)')
                ->setParameter('id', $id)->setParameter('agency', $current->bureau)->getQuery()->setLockMode(LockMode::PESSIMISTIC_WRITE)->getOneOrNullResult();
            if (!$reservation) throw new NotFoundHttpException('Réservation introuvable');
            if ($id !== null) {
                $this->em->refresh($reservation, LockMode::PESSIMISTIC_WRITE);
                if ($reservation->getDeletedAt() !== null || $reservation->getVoiture()?->getDeletedAt() !== null || $reservation->getClient()?->getDeletedAt() !== null
                    || $reservation->getVoiture()?->getBureau()?->getId() !== $current->bureau->getId()
                    || ($reservation->getBureau() !== null && $reservation->getBureau()->getId() !== $current->bureau->getId())
                    || $reservation->getClient()?->getBureau()?->getId() !== $current->bureau->getId()) throw new NotFoundHttpException('Réservation introuvable');
                if ($this->em->getConnection()->fetchOne('SELECT id FROM rental_price_acceptance WHERE reservation_id = ? LIMIT 1 FOR UPDATE', [$id])
                    || $reservation->getWorkspaceDraftVersion() === null || $reservation->getReservationStatus() !== 'pending'
                    || $reservation->getTotal() !== '0.00' || (float) $reservation->getMontantPaye() !== 0.0
                    || (bool) $this->em->getConnection()->fetchOne('SELECT EXISTS (SELECT 1 FROM paiement WHERE reservation_id = ?)', [$id])) {
                    throw new ConflictHttpException('This record requires its dedicated operational workflow.');
                }
                if ($data['expectedVersion'] !== $reservation->getWorkspaceDraftVersion()) throw new ConflictHttpException('The request changed; reload before editing.');
            }
            $clientId = $data['clientId'] ?? $reservation->getClient()?->getId();
            $vehicleId = $data['voitureId'] ?? $reservation->getVoiture()?->getId();
            $client = $this->em->getRepository(Client::class)->findOneBy(['id' => $clientId, 'bureau' => $current->bureau]);
            $vehicle = $this->em->getRepository(Voiture::class)->findOneBy(['id' => $vehicleId, 'bureau' => $current->bureau]);
            if (!$client || !$vehicle) throw new NotFoundHttpException('Client ou voiture introuvable');
            $this->em->refresh($client, LockMode::PESSIMISTIC_WRITE);
            $this->em->refresh($vehicle, LockMode::PESSIMISTIC_WRITE);
            if ($client->getDeletedAt() !== null || $vehicle->getDeletedAt() !== null
                || $client->getBureau()?->getId() !== $current->bureau->getId() || $vehicle->getBureau()?->getId() !== $current->bureau->getId()) throw new NotFoundHttpException('Client ou voiture introuvable');
            if (in_array($vehicle->getVoitureStatus(), ['vendu', 'archive', 'decommissioned'], true)) throw new ConflictHttpException('This vehicle is retired from rental operations.');
            $start = $data['dateDebut'] ?? $reservation->getDateDebut(); $end = $data['dateFin'] ?? $reservation->getDateFin();
            if (!$start || !$end || $end <= $start) throw new UnprocessableEntityHttpException('The end must be after the start.');
            $before = $this->snapshot($reservation);
            $rate = $id === null || $vehicleId !== $reservation->getVoiture()?->getId() ? $vehicle->getPrixJour() : $reservation->getPrixParJour();
            $quote = self::quote($rate, $start, $end);
            $occupied = $this->em->getRepository(Reservation::class)->createQueryBuilder('r')->select('COUNT(r.id)')
                ->where('r.voiture = :vehicle')->andWhere('r.deletedAt IS NULL')->andWhere('r.id <> :id')
                ->andWhere('r.dateDebut < :end AND r.dateFin > :start')->andWhere('r.reservationStatus IN (:blocking)')
                ->setParameter('vehicle', $vehicle)->setParameter('id', $id ?? 0)->setParameter('start', $start)->setParameter('end', $end)
                ->setParameter('blocking', ['confirmed', 'confirmee', 'in_progress', 'en_cours'])->getQuery()->getSingleScalarResult();
            if ((int) $occupied > 0) throw new ConflictHttpException('This vehicle has a confirmed booking in that interval.');
            $reservation->setClient($client)->setVoiture($vehicle)->setDateDebut($start)->setDateFin($end)->setPrixParJour($quote['prixParJour']);
            foreach (['lieuLivraison', 'lieuRetour'] as $field) if (array_key_exists($field, $data)) $reservation->{'set'.ucfirst($field)}($data[$field]);
            if ($id === null) {
                $reservation->setBureau($current->bureau)->setUtilisateur($user)->setReservationStatus('pending')
                    ->setTotal('0.00')->setMontantPaye('0.00')->setCreeAu(new \DateTimeImmutable())->setWorkspaceDraftVersion(1);
                $this->em->persist($reservation);
            } elseif ($before !== $this->snapshot($reservation)) {
                $reservation->setWorkspaceDraftVersion($reservation->getWorkspaceDraftVersion() + 1)->setEditAu(new \DateTimeImmutable());
            } else return $this->result($reservation, $quote);
            $this->em->flush();
            if ($id === null) $this->activity->logCreate('Reservation', $reservation->getId(), $this->snapshot($reservation), $current->bureau);
            else $this->activity->logUpdate('Reservation', $reservation->getId(), $before, $this->snapshot($reservation), $current->bureau);
            return $this->result($reservation, $quote);
        });
    }

    private function authorize(WorkspaceAccess $access, string $permission): void
    {
        foreach ([$permission, 'customer.view', 'vehicle.view'] as $required) {
            if (!$access->allows($required)) throw new AccessDeniedHttpException('Reservation relation/writing permission is required.');
        }
    }

    private function validate(Request $request, bool $creating): array
    {
        try { $data = json_decode($request->getContent(), true, 512, JSON_THROW_ON_ERROR); }
        catch (\JsonException) { throw new BadRequestHttpException('Invalid JSON.'); }
        if (!is_array($data) || !str_starts_with(ltrim($request->getContent()), '{')) throw new BadRequestHttpException('A JSON object is required.');
        if (array_diff(array_keys($data), ['clientId', 'voitureId', 'dateDebut', 'dateFin', 'lieuLivraison', 'lieuRetour', 'expectedVersion'])) throw new UnprocessableEntityHttpException('Unsupported reservation fields.');
        if (!$creating && !array_key_exists('expectedVersion', $data)) throw new HttpException(428, 'The current draft version is required.');
        foreach (['clientId', 'voitureId', 'expectedVersion'] as $key) {
            if (($creating && $key !== 'expectedVersion') || array_key_exists($key, $data)) {
                if (!is_int($data[$key] ?? null) || $data[$key] <= 0) throw new UnprocessableEntityHttpException('Record IDs and versions must be positive integers.');
            }
        }
        if ($creating && array_key_exists('expectedVersion', $data)) throw new UnprocessableEntityHttpException('Creation cannot choose a version.');
        foreach (['dateDebut', 'dateFin'] as $key) {
            if (!$creating && !array_key_exists($key, $data)) continue;
            $raw = $data[$key] ?? null; $parsed = null;
            if (is_string($raw)) foreach (['Y-m-d', 'Y-m-d\\TH:i', 'Y-m-d\\TH:i:s'] as $format) {
                $candidate = \DateTimeImmutable::createFromFormat('!'.$format, $raw);
                if ($candidate && $candidate->format($format) === $raw) { $parsed = $candidate; break; }
            }
            if (!$parsed) throw new UnprocessableEntityHttpException('Valid absolute start/end dates are required.');
            $data[$key] = $parsed;
        }
        foreach (['lieuLivraison', 'lieuRetour'] as $key) if (array_key_exists($key, $data)) {
            if ($data[$key] !== null && (!is_string($data[$key]) || mb_strlen($data[$key]) > 255)) throw new UnprocessableEntityHttpException('Invalid location.');
            if (is_string($data[$key])) { $text = trim($data[$key]); $data[$key] = $text === '' ? null : $text; }
        }
        return $data;
    }

    public static function quote(?string $daily, \DateTimeImmutable $start, \DateTimeImmutable $end): array
    {
        $daily ??= '0.00';
        if (!preg_match('/\A([0-9]{1,8})(?:\.([0-9]{1,2}))?\z/', $daily, $matches)) throw new UnprocessableEntityHttpException('Invalid base daily price.');
        $cents = (int) $matches[1] * 100 + (int) str_pad($matches[2] ?? '', 2, '0');
        $days = intdiv($end->getTimestamp() - $start->getTimestamp() + 86399, 86400);
        $total = $cents * $days;
        if ($days < 1 || $total > 9999999999) throw new UnprocessableEntityHttpException('The provisional quote exceeds supported limits.');
        $money = static fn(int $amount): string => intdiv($amount, 100).'.'.str_pad((string) ($amount % 100), 2, '0', STR_PAD_LEFT);
        return ['prixParJour' => $money($cents), 'days' => $days, 'estimatedTotal' => $money($total), 'status' => 'review_required', 'basis' => 'base_rate_only'];
    }

    private function snapshot(Reservation $r): array
    {
        return ['clientId' => $r->getClient()?->getId(), 'voitureId' => $r->getVoiture()?->getId(),
            'dateDebut' => $r->getDateDebut()?->format('Y-m-d\\TH:i:s'), 'dateFin' => $r->getDateFin()?->format('Y-m-d\\TH:i:s'),
            'lieuLivraison' => $r->getLieuLivraison(), 'lieuRetour' => $r->getLieuRetour(), 'prixParJour' => $r->getPrixParJour(),
            'draftVersion' => $r->getWorkspaceDraftVersion()];
    }

    private function result(Reservation $r, array $quote): array
    {
        return ['id' => $r->getId(), 'reservationStatus' => 'pending', 'draftVersion' => $r->getWorkspaceDraftVersion(),
            'pricingStatus' => 'review_required', 'provisionalPricing' => $quote];
    }
}
