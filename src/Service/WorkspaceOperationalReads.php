<?php

declare(strict_types=1);

namespace App\Service;

use App\Entity\Reservation;
use App\Entity\Utilisateur;
use App\Entity\Voiture;
use App\Security\Workspace\WorkspaceAccess;
use Doctrine\ORM\EntityManagerInterface;
use Doctrine\ORM\QueryBuilder;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpKernel\Exception\AccessDeniedHttpException;
use Symfony\Component\HttpKernel\Exception\BadRequestHttpException;
use Symfony\Component\HttpKernel\Exception\NotFoundHttpException;

/** Read-only company/agency scopes with separate per-agency authority. No lifecycle synchronization or implicit global pricing. */
final class WorkspaceOperationalReads
{
    public function __construct(private EntityManagerInterface $em, private WorkspaceReadScopes $scopes, private WorkspaceRentalPolicies $policies, private WorkspaceVehicleAvailability $availability) {}

    public function vehicles(Utilisateur $user, Request $request): array
    {
        $accesses = $this->scopes->allowed($user, $request, 'vehicle.view');
        $soldView = $request->query->getString('voitureStatus') === 'vendu';
        $qb = $this->em->getRepository(Voiture::class)->createQueryBuilder('v')
            ->where('IDENTITY(v.bureau) IN (:agencies)')->setParameter('agencies', array_keys($accesses))->andWhere('v.deletedAt IS NULL');
        if (!$soldView) $qb->andWhere('v.voitureStatus NOT IN (:retiredStates)')->setParameter('retiredStates', ['vendu', 'archive']);
        $search = trim($request->query->getString('search'));
        if ($search !== '') $qb->andWhere('(v.marque LIKE :search OR v.modele LIKE :search OR v.immatriculation LIKE :search)')->setParameter('search', '%'.$search.'%');
        foreach (['voitureStatus' => 'voitureStatus', 'typeCarburant' => 'typeCarburant'] as $key => $field) {
            $value = $request->query->getString($key);
            if ($value !== '') $qb->andWhere('v.'.$field.' = :'.$key)->setParameter($key, $value);
        }
        $period = $this->period($request);
        $availability = $request->query->getString('availability', 'all');
        if (!in_array($availability, ['all', 'disponible', 'reservee'], true) || ($availability !== 'all' && !$period)) throw new BadRequestHttpException('Availability requires a valid date range.');
        if ($soldView && $availability !== 'all') $qb->andWhere('1 = 0');
        $booked = [];
        if ($period) {
            [$start, $end] = $period;
            $blocked = [];
            foreach ($accesses as $access) $blocked = array_merge($blocked, $this->availability->blocked($access, $start, $end, $this->policies->availabilityValues($access)));
            $booked = array_values(array_unique($blocked));
            if ($availability !== 'all') {
                if ($booked) $qb->andWhere($availability === 'reservee' ? 'v.id IN (:busy)' : 'v.id NOT IN (:busy)')->setParameter('busy', $booked);
                elseif ($availability === 'reservee') $qb->andWhere('1 = 0');
            }
        }
        $sort = $request->query->getString('sort', 'id');
        if (!in_array($sort, ['id', 'marque', 'modele', 'annee', 'prixJour', 'creeAu'], true)) $sort = 'id';
        $direction = strtoupper($request->query->getString('direction', 'ASC')) === 'DESC' ? 'DESC' : 'ASC';
        $qb->orderBy('v.'.$sort, $direction);
        if ($sort !== 'id') $qb->addOrderBy('v.id', 'ASC');
        return $this->page($qb, 'v', $request, fn(Voiture $v) => $this->vehicleData($v, $period && !$soldView ? (in_array($v->getId(), $booked, true) ? 'reservee' : 'disponible') : null));
    }

    public function vehicle(Utilisateur $user, Request $request, int $id): array
    {
        $accesses = $this->scopes->allowed($user, $request, 'vehicle.view');
        $vehicle = $this->em->getRepository(Voiture::class)->findOneBy(['id' => $id, 'bureau' => array_keys($accesses)]);
        if (!$vehicle) throw new NotFoundHttpException('Voiture introuvable');
        return $this->vehicleData($vehicle);
    }

    private function vehicleData(Voiture $v, ?string $availability = null): array
    {
        return ['id' => $v->getId(), 'bureau' => $v->getBureau()->getId(), 'marque' => $v->getMarque(), 'modele' => $v->getModele(),
            'version' => $v->getVersion(), 'immatriculation' => $v->getImmatriculation(), 'annee' => $v->getAnnee(),
            'typeCarburant' => $v->getTypeCarburant(), 'transmission' => $v->getTransmission(), 'couleur' => $v->getCouleur(),
            'places' => $v->getPlaces(), 'portes' => $v->getPortes(), 'puissanceCv' => $v->getPuissanceCv(), 'vin' => $v->getVin(),
            'categorie' => $v->getCategorie(), 'climatisation' => $v->isClimatisation(),
            'kilometrageActuel' => $v->getKilometrageActuel(), 'prixJour' => $v->getPrixJour(),
            'voitureStatus' => $v->getVoitureStatus(), 'image' => $v->getImagePath(), 'availabilityForPeriod' => $availability];
    }

    private function rentalQuery(array $accesses): QueryBuilder
    {
        // Inconsistent cross-agency customer/bureau links must never expose identity
        // through a vehicle-scoped reservation, including counts and search results.
        return $this->em->getRepository(Reservation::class)->createQueryBuilder('r')->select('r', 'v', 'c')
            ->innerJoin('r.voiture', 'v')->leftJoin('r.client', 'c')->leftJoin('r.priceAcceptance', 'acceptedPrice')->addSelect('acceptedPrice')->leftJoin('r.workspaceConfirmation', 'confirmation')->addSelect('confirmation')->leftJoin('r.workspaceCancellation', 'cancellation')->addSelect('cancellation')->leftJoin('cancellation.feeDecision', 'feeDecision')->addSelect('feeDecision')->leftJoin('cancellation.refund', 'refund')->addSelect('refund')
            ->where('IDENTITY(v.bureau) IN (:agencies)')->andWhere('(r.bureau IS NULL OR IDENTITY(r.bureau) = IDENTITY(v.bureau))')
            ->andWhere('(r.client IS NULL OR (IDENTITY(c.bureau) = IDENTITY(v.bureau) AND c.deletedAt IS NULL))')
            ->setParameter('agencies', array_keys($accesses));
    }

    public function rentals(Utilisateur $user, Request $request): array
    {
        $accesses = $this->scopes->allowed($user, $request, 'rental.view');
        $filters = [];
        foreach (['clientId' => 'c.id', 'voitureId' => 'v.id'] as $key => $field) {
            if (!$request->query->has($key)) continue;
            $required = $key === 'voitureId' ? 'vehicle.view' : 'customer.view';
            $accesses = array_filter($accesses, fn(WorkspaceAccess $access) => $access->allows($required));
            if (!$accesses) throw new AccessDeniedHttpException('Record filter viewing permission is required.');
            $id = $request->query->getInt($key);if ($id <= 0) throw new BadRequestHttpException('Invalid record filter.');
            $filters[$key] = [$field, $id];
        }
        $qb = $this->rentalQuery($accesses);
        foreach ($filters as $key => [$field, $id]) $qb->andWhere($field.' = :'.$key)->setParameter($key, $id);
        $status = $request->query->getString('status');
        if ($status !== '') $qb->andWhere('r.reservationStatus = :status')->setParameter('status', $status);
        $search = trim($request->query->getString('search'));
        if ($search !== '') {
            $fields = [];
            $vehicleScopes = array_keys(array_filter($accesses, fn(WorkspaceAccess $a) => $a->allows('vehicle.view')));
            $customerScopes = array_keys(array_filter($accesses, fn(WorkspaceAccess $a) => $a->allows('customer.view')));
            if ($vehicleScopes) {
                $fields[] = '(IDENTITY(v.bureau) IN (:vehicleSearchScopes) AND (v.immatriculation LIKE :search OR v.marque LIKE :search OR v.modele LIKE :search))';
                $qb->setParameter('vehicleSearchScopes', $vehicleScopes);
            }
            if ($customerScopes) {
                $fields[] = '(IDENTITY(v.bureau) IN (:customerSearchScopes) AND (c.nom LIKE :search OR c.prenom LIKE :search OR c.telephone LIKE :search))';
                $qb->setParameter('customerSearchScopes', $customerScopes);
            }
            if ($fields) $qb->andWhere('('.implode(' OR ', $fields).')')->setParameter('search', '%'.$search.'%');
            else $qb->andWhere('1 = 0');
        }
        if ($period = $this->period($request)) $qb->andWhere('r.dateDebut < :end AND r.dateFin > :start')->setParameter('start', $period[0])->setParameter('end', $period[1]);
        $qb->orderBy('r.dateDebut', 'DESC')->addOrderBy('r.id', 'DESC');
        return $this->page($qb, 'r', $request, fn(Reservation $r) => $this->rentalData($r, $accesses[$r->getVoiture()->getBureau()->getId()]));
    }

    public function rental(Utilisateur $user, Request $request, int $id): array
    {
        $accesses = $this->scopes->allowed($user, $request, 'rental.view');
        $rental = $this->rentalQuery($accesses)->andWhere('r.id = :id')->setParameter('id', $id)->getQuery()->getOneOrNullResult();
        if (!$rental) throw new NotFoundHttpException('Réservation introuvable');
        return $this->rentalData($rental, $accesses[$rental->getVoiture()->getBureau()->getId()], true);
    }

    private function rentalData(Reservation $r, WorkspaceAccess $access, bool $detail = false): array
    {
        $client = $r->getClient(); $canCustomer = $access->allows('customer.view'); $canMoney = $access->allows('report.financial_view') && ($r->getWorkspaceDraftVersion() === null || $r->getWorkspaceConfirmation() !== null);
        $canQuote = $r->getWorkspaceDraftVersion() !== null && ($access->allows('report.financial_view')
            || ($access->allows('customer.view') && $access->allows('vehicle.view') && ($access->allows('rental.create') || $access->allows('rental.update'))));
        $accepted = $r->getPriceAcceptance(); $confirmation = $r->getWorkspaceConfirmation(); $cancellation = $r->getWorkspaceCancellation();
        $canAccepted = $accepted?->getReservationId() === $r->getId() && $accepted?->matchesScope($access->membership->getCompany()->getId(), $access->bureau->getId()) && $canQuote && $canCustomer && $access->allows('vehicle.view') && $access->allows('pricing.view') && $access->allows('policy.view');
        return ['id' => $r->getId(), 'bureau' => $access->bureau->getId(), 'draftVersion' => $r->getWorkspaceDraftVersion(),
            'pricingStatus' => $cancellation ? 'cancelled' : ($confirmation ? 'confirmed' : ($accepted ? 'accepted_pending_confirmation' : ($r->getWorkspaceDraftVersion() !== null ? 'review_required' : 'legacy_record'))),
            ...($cancellation && $canQuote && $canCustomer && $access->allows('vehicle.view') && $access->allows('pricing.view') && $access->allows('policy.view') && $cancellation->matchesScope($access->membership->getCompany()->getId(), $access->bureau->getId()) ? ['cancellation' => $cancellation->data()] : []),
            ...($cancellation && $canMoney && $canAccepted && ($decision = $cancellation->getFeeDecision()) && $decision->matchesScope($access->membership->getCompany()->getId(), $access->bureau->getId()) && $decision->matchesSource($r) ? ['cancellationFeeDecision' => $decision->data()] : []),
            ...($confirmation && $canAccepted && $confirmation->matchesScope($access->membership->getCompany()->getId(), $access->bureau->getId()) ? ['confirmation' => $confirmation->data()] : []),
            ...($accepted && $canAccepted ? ['acceptedPrice' => $detail ? $accepted->data() : $accepted->summary()] : []),
            ...($canQuote && !$accepted && !$cancellation
                ? ['provisionalPricing' => WorkspaceReservationDrafts::quote($r->getPrixParJour(), $r->getDateDebut(), $r->getDateFin())] : []), 'client' => $canCustomer && $client ? ['id' => $client->getId(), 'nom' => $client->getNom(),
                'prenom' => $client->getPrenom(), 'telephone' => $client->getTelephone()] : null,
            'voiture' => $access->allows('vehicle.view') ? ['id' => $r->getVoiture()->getId(), 'marque' => $r->getVoiture()->getMarque(),
                'modele' => $r->getVoiture()->getModele(), 'immatriculation' => $r->getVoiture()->getImmatriculation()] : null,
            'dateDebut' => $r->getDateDebut()?->format('Y-m-d\\TH:i'), 'dateFin' => $r->getDateFin()?->format('Y-m-d\\TH:i'),
            'reservationStatus' => $r->getReservationStatus(), 'amountsVisible' => $canMoney, 'customerDetailsVisible' => $canCustomer,
            ...($canCustomer ? ['lieuLivraison' => $r->getLieuLivraison(), 'lieuRetour' => $r->getLieuRetour()] : []),
            ...($canMoney ? ['total' => $r->getTotal(), 'montantPaye' => $r->getMontantPaye(),
                'prixParJour' => $r->getPrixParJour(), 'paymentStatus' => $cancellation ? ($cancellation->data()['outstandingFeeDebt'] !== '0.00' ? 'cancellation_fee_due' : ($cancellation->data()['financialReviewRequired'] ? 'cancellation_settlement_pending' : 'cancelled_settled')) : $r->getPaymentStatus()] : [])];
    }

    private function page(QueryBuilder $qb, string $alias, Request $request, callable $serialize): array
    {
        $page = max(1, $request->query->getInt('page', 1)); $limit = min(200, max(1, $request->query->getInt('limit', 20)));
        $total = (int) (clone $qb)->select('COUNT('.$alias.'.id)')->resetDQLPart('orderBy')->getQuery()->getSingleScalarResult();
        $rows = $qb->setFirstResult(($page - 1) * $limit)->setMaxResults($limit)->getQuery()->getResult();
        $pages = max(1, (int) ceil($total / $limit));
        return ['data' => array_map($serialize, $rows), 'meta' => ['total' => $total, 'page' => $page, 'limit' => $limit,
            'totalPages' => $pages, 'hasNextPage' => $page < $pages, 'hasPrevPage' => $page > 1]];
    }

    private function period(Request $request): ?array
    {
        $start = $request->query->getString('dateDebut'); $end = $request->query->getString('dateFin');
        if ($start === '' && $end === '') return null;
        $parse = static function (string $value): \DateTimeImmutable {
            foreach (['Y-m-d', 'Y-m-d\\TH:i', 'Y-m-d\\TH:i:s'] as $format) {
                $date = \DateTimeImmutable::createFromFormat('!'.$format, $value);
                if ($date && $date->format($format) === $value) return $date;
            }
            throw new BadRequestHttpException('Use valid dates in YYYY-MM-DD or local ISO datetime format.');
        };
        if ($start === '' || $end === '') throw new BadRequestHttpException('Both period dates are required.');
        $from = $parse($start); $to = $parse($end);
        if ($to <= $from) throw new BadRequestHttpException('The period end must be after its start.');
        return [$from, $to];
    }
}
