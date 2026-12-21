<?php

declare(strict_types=1);
namespace App\Service;

use App\Entity\Reservation;
use App\Entity\TarifSaisonnier;
use App\Entity\Utilisateur;
use App\Entity\Voiture;
use App\Security\Workspace\WorkspaceAccess;
use App\Security\Workspace\WorkspaceRequestContext;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpKernel\Exception\AccessDeniedHttpException;
use Symfony\Component\HttpKernel\Exception\ConflictHttpException;
use Symfony\Component\HttpKernel\Exception\NotFoundHttpException;
use Symfony\Component\HttpKernel\Exception\UnprocessableEntityHttpException;

/** Advisory comparison only; selection requires a separate history-preserving revision. */
final class WorkspaceRentalAlternatives
{
    public function __construct(private EntityManagerInterface $em, private WorkspaceRequestContext $context,
        private WorkspaceRentalPolicies $policies, private WorkspaceVehicleAvailability $availability,
        private RentalAvailabilityWindow $window, private RentalBookingQuote $calculator, private WorkspaceAcceptedPrices $prices) {}

    private function authorize(WorkspaceAccess $access): void
    {
        foreach (['rental.alternatives_view', 'rental.view', 'customer.view', 'vehicle.view', 'pricing.view', 'policy.view'] as $permission) {
            if (!$access->allows($permission)) throw new AccessDeniedHttpException('Rental alternative comparison permission is required.');
        }
        if (!$access->allows('rental.update') && !$access->allows('report.financial_view')) throw new AccessDeniedHttpException('Pending quote viewing permission is required.');
    }

    public function listing(Utilisateur $user, Request $request, int $id): array
    {
        $access = $this->context->selectedAgency($user, $request); $this->authorize($access);
        $r = $this->em->getRepository(Reservation::class)->createQueryBuilder('r')->select('r', 'v', 'c', 'p')
            ->innerJoin('r.voiture', 'v')->innerJoin('r.client', 'c')->leftJoin('r.priceAcceptance', 'p')
            ->where('r.id = :id AND r.deletedAt IS NULL AND v.bureau = :agency AND v.deletedAt IS NULL')
            ->andWhere('c.bureau = :agency AND c.deletedAt IS NULL AND (r.bureau IS NULL OR r.bureau = :agency)')
            ->setParameter('id', $id)->setParameter('agency', $access->bureau)->getQuery()->getOneOrNullResult();
        if (!$r) throw new NotFoundHttpException('Réservation introuvable');
        if ($r->getWorkspaceDraftVersion() === null || $r->getReservationStatus() !== 'pending' || $r->getWorkspaceConfirmation() !== null
            || $r->getTotal() !== '0.00' || WorkspacePricingMoney::cents($r->getMontantPaye() ?? '0.00', false) !== 0
            || $this->em->getConnection()->fetchOne('SELECT id FROM paiement WHERE reservation_id = ? LIMIT 1', [$id])) throw new ConflictHttpException('Use the dedicated operational replacement workflow for this record.');
        $values = $this->policies->availabilityValues($access); $zone = new \DateTimeZone($values['timezone']);
        [$a, $b] = $this->window->requested($r->getDateDebut(), $r->getDateFin(), $zone);
        $start = (new \DateTimeImmutable('@'.$a))->setTimezone($zone); $end = (new \DateTimeImmutable('@'.$b))->setTimezone($zone);
        $accepted = $this->prices->current($r, $access);
        if ($accepted && (!$accepted->matchesScope($access->membership->getCompany()->getId(), $access->bureau->getId())
            || $accepted->getSnapshot()['policySnapshot']['effective']['timezone'] !== $values['timezone'])) throw new ConflictHttpException('Review accepted agreement scope/timezone before comparing replacements.');
        if ($accepted) {
            $source = $accepted->getSnapshot()['request'];
            if ($source['clientId'] !== $r->getClient()->getId() || $source['vehicleId'] !== $r->getVoiture()->getId()
                || (new \DateTimeImmutable($source['dateDebut']))->getTimestamp() !== $a || (new \DateTimeImmutable($source['dateFin']))->getTimestamp() !== $b
                || $source['lieuLivraison'] !== $r->getLieuLivraison() || $source['lieuRetour'] !== $r->getLieuRetour()
                || WorkspacePricingMoney::cents($accepted->getSnapshot()['quote']['baseDailyPrice'], false) !== WorkspacePricingMoney::cents($r->getPrixParJour(), false)) throw new ConflictHttpException('The request no longer matches its accepted agreement.');
        }
        $blocked = $this->availability->blocked($access, $r->getDateDebut(), $r->getDateFin(), $values);
        $current = $r->getVoiture();
        $needsAlternative = in_array($current->getId(), $blocked, true) || $this->retired($current);
        $q = $this->em->getRepository(Voiture::class)->createQueryBuilder('v')->where('v.bureau = :agency AND v.deletedAt IS NULL AND v.id <> :current')
            ->andWhere('v.voitureStatus NOT IN (:retired)')->setParameter('agency', $access->bureau)->setParameter('current', $current->getId())
            ->setParameter('retired', ['vendu', 'archive', 'decommissioned']);
        if ($blocked) $q->andWhere('v.id NOT IN (:blocked)')->setParameter('blocked', $blocked);
        $search = trim($request->query->getString('search'));
        if ($search !== '') $q->andWhere('(v.marque LIKE :search OR v.modele LIKE :search OR v.immatriculation LIKE :search)')->setParameter('search', '%'.$search.'%');
        $total = (int) (clone $q)->select('COUNT(v.id)')->getQuery()->getSingleScalarResult();
        $page = max(1, $request->query->getInt('page', 1)); $limit = min(50, max(1, $request->query->getInt('limit', 20)));
        $vehicles = $q->orderBy('v.id', 'ASC')->setFirstResult(($page - 1) * $limit)->setMaxResults($limit)->getQuery()->getResult();
        $ids = [$current->getId(), ...array_map(fn(Voiture $v) => $v->getId(), $vehicles)];
        $rules = $this->rules($access, $start, $end, $ids);
        $reference = $accepted ? ['status' => 'accepted_agreement', 'quote' => $this->summary($accepted->getSnapshot()['quote']), 'issues' => []]
            : $this->estimate($current->getId(), $r->getPrixParJour() ?? '0.00', $start, $end, $values, $rules);
        $referenceCents = $reference['quote'] ? WorkspacePricingMoney::cents($reference['quote']['estimatedTotal'], false) : null;
        $data = [];
        foreach ($vehicles as $vehicle) {
            $estimate = $this->estimate($vehicle->getId(), $vehicle->getPrixJour() ?? '0.00', $start, $end, $values, $rules);
            $difference = $referenceCents !== null && $estimate['quote'] !== null ? WorkspacePricingMoney::cents($estimate['quote']['estimatedTotal'], false) - $referenceCents : null;
            $reasons = ['available_for_entire_period', 'preparation_interval_satisfied'];
            if ($current->getCategorie() !== null && $current->getCategorie() === $vehicle->getCategorie()) $reasons[] = 'same_category';
            if ($difference !== null) $reasons[] = $difference < 0 ? 'lower_estimated_total' : ($difference > 0 ? 'higher_estimated_total' : 'same_estimated_total');
            $data[] = ['vehicle' => ['id' => $vehicle->getId(), 'marque' => $vehicle->getMarque(), 'modele' => $vehicle->getModele(),
                'immatriculation' => $vehicle->getImmatriculation(), 'categorie' => $vehicle->getCategorie(), 'voitureStatus' => $vehicle->getVoitureStatus()],
                'pricing' => $estimate, 'priceDifference' => $difference === null ? null : WorkspacePricingMoney::format($difference), 'reasons' => $reasons];
        }
        return ['reservationId' => $id, 'requestVersion' => $r->getWorkspaceDraftVersion(), 'status' => 'advisory_only',
            'needsAlternative' => $needsAlternative, 'unavailabilityReason' => $needsAlternative ? ($this->retired($current) ? 'retired_vehicle' : 'confirmed_booking_or_preparation') : null,
            'currentVehicleId' => $current->getId(), 'referencePricing' => $reference, 'policyTimezone' => $values['timezone'],
            'dateDebut' => $start->format(DATE_ATOM), 'dateFin' => $end->format(DATE_ATOM), 'selectionMode' => 'employee_review',
            'ranking' => 'vehicle_id', 'requiresNewPriceAcceptance' => true, 'requiresNewCustomerApproval' => true,
            'data' => $data, 'meta' => ['total' => $total, 'page' => $page, 'limit' => $limit]];
    }
    private function retired(Voiture $v): bool { return in_array($v->getVoitureStatus(), ['vendu', 'archive', 'decommissioned'], true); }
    private function rules(WorkspaceAccess $access, \DateTimeImmutable $start, \DateTimeImmutable $end, array $ids): array
    {
        $rows = $this->em->getRepository(TarifSaisonnier::class)->createQueryBuilder('t')->where('t.bureau = :agency AND t.deletedAt IS NULL AND t.actif = true')
            ->andWhere('t.dateDebut <= :end AND t.dateFin >= :start')->andWhere('(t.voiture IS NULL OR IDENTITY(t.voiture) IN (:ids))')
            ->setParameter('agency', $access->bureau)->setParameter('start', $start->format('Y-m-d'))->setParameter('end', $end->format('Y-m-d'))->setParameter('ids', $ids)->getQuery()->getResult();
        return array_map(fn(TarifSaisonnier $t) => ['id' => $t->getId(), 'version' => $t->getWorkspaceVersion(), 'start' => $t->getDateDebut()->format('Y-m-d'),
            'end' => $t->getDateFin()->format('Y-m-d'), 'vehicleId' => $t->getVoiture()?->getId(), 'vehicleSpecific' => $t->getVoiture() !== null,
            'type' => $t->getTypeAjustement(), 'value' => $t->getValeur()], $rows);
    }
    private function estimate(int $vehicle, string $base, \DateTimeImmutable $start, \DateTimeImmutable $end, array $values, array $rules): array
    {
        $rules = array_values(array_filter($rules, fn(array $rule) => $rule['vehicleId'] === null || $rule['vehicleId'] === $vehicle));
        try {
            $quote = $this->calculator->calculate($base, $start, $end, $values, $rules, new \DateTimeImmutable());
            return ['status' => 'review_required', 'quote' => $this->summary($quote), 'issues' => []];
        } catch (ConflictHttpException) { return ['status' => 'price_unavailable', 'quote' => null, 'issues' => ['ambiguous_seasonal_rules']]; }
        catch (UnprocessableEntityHttpException) { return ['status' => 'price_unavailable', 'quote' => null, 'issues' => ['unsupported_price_or_duration']]; }
    }
    private function summary(array $quote): array
    {
        $rules = [];
        foreach ($quote['dailyUnits'] as $unit) if ($unit['rule']) $rules[$unit['rule']['id']] = $unit['rule'];
        if ($quote['extraHours']['rule']) $rules[$quote['extraHours']['rule']['id']] = $quote['extraHours']['rule'];
        return ['currency' => $quote['currency'], 'baseDailyPrice' => $quote['baseDailyPrice'], 'fullDays' => $quote['fullDays'],
            'extraHours' => $quote['extraHours'], 'estimatedTotal' => $quote['estimatedTotal'], 'policyChecksPassed' => $quote['policyChecksPassed'],
            'policyViolations' => $quote['policyViolations'], 'appliedRules' => array_values($rules)];
    }
}
