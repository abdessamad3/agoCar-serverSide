<?php

declare(strict_types=1);

namespace App\Service;

use App\Entity\AgencyMembership;
use App\Entity\Reservation;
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

/** A consistent, read-only candidate; acceptance requires a separate revalidation. */
final class WorkspaceRentalQuotePreview
{
    public function __construct(private EntityManagerInterface $em, private WorkspaceRequestContext $context,
        private WorkspaceAccessResolver $resolver, private WorkspaceRentalPolicies $policies, private RentalBookingQuote $calculator) {}

    private function authorize(WorkspaceAccess $access): void
    {
        foreach (['rental.view', 'rental.update', 'customer.view', 'vehicle.view', 'pricing.view', 'policy.view'] as $permission) {
            if (!$access->allows($permission)) throw new AccessDeniedHttpException('Rental pricing review permission is required.');
        }
    }

    public function preview(Utilisateur $user, Request $request, int $id): array
    {
        $access = $this->context->selectedAgency($user, $request); $this->authorize($access);
        try { $data = json_decode($request->getContent(), true, 512, JSON_THROW_ON_ERROR); }
        catch (\JsonException) { throw new BadRequestHttpException('Invalid JSON.'); }
        if (!is_array($data) || !str_starts_with(ltrim($request->getContent()), '{')) throw new BadRequestHttpException('A JSON object is required.');
        if (array_diff(array_keys($data), ['expectedVersion'])) throw new UnprocessableEntityHttpException('Unsupported quote fields.');
        if (!array_key_exists('expectedVersion', $data)) throw new HttpException(428, 'The current draft version is required.');
        if (!is_int($data['expectedVersion']) || $data['expectedVersion'] < 1) throw new UnprocessableEntityHttpException('Invalid draft version.');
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
            return ['reservationId' => $id, 'draftVersion' => $r->getWorkspaceDraftVersion(), 'quote' => $quote, 'policySnapshot' => $policy];
        });
    }

    private function local(?\DateTimeImmutable $date, \DateTimeZone $zone): \DateTimeImmutable
    {
        if (!$date) throw new UnprocessableEntityHttpException('Request dates are missing.');
        $text = $date->format('Y-m-d H:i:s'); $local = \DateTimeImmutable::createFromFormat('!Y-m-d H:i:s', $text, $zone);
        if (!$local || $local->format('Y-m-d H:i:s') !== $text) throw new UnprocessableEntityHttpException('The local rental time does not exist in the company timezone.');
        return $local;
    }
}
