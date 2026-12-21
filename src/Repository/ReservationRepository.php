<?php

namespace App\Repository;

use App\Entity\Paiement;
use App\Entity\Reservation;
use App\Entity\RentalCancellationFeeDecision;
use Doctrine\ORM\QueryBuilder;
use Doctrine\Bundle\DoctrineBundle\Repository\ServiceEntityRepository;
use Doctrine\Persistence\ManagerRegistry;

/**
 * @extends ServiceEntityRepository<Reservation>
 */
class ReservationRepository extends ServiceEntityRepository
{
    public function __construct(ManagerRegistry $registry)
    {
        parent::__construct($registry, Reservation::class);
    }

    /**
     * Returns true if the vehicle already has a non-cancelled reservation that
     * overlaps [start, end]. Pass $excludeId to ignore the current reservation
     * when checking on an update.
     */
    public function hasOverlap(
        int $voitureId,
        \DateTimeInterface $start,
        \DateTimeInterface $end,
        ?int $excludeId = null
    ): bool {
        // Reservation status is stored under multiple spellings across this codebase
        // (confirmed elsewhere: DashboardController, ProfitabilityService) — checking
        // only 'annule' here let a reservation cancelled as 'annulee' or 'cancelled'
        // keep blocking new bookings for its dates.
        $qb = $this->createQueryBuilder('r')
            ->select('COUNT(r.id)')
            ->where('r.voiture = :voitureId')
            ->andWhere('r.dateDebut < :end')
            ->andWhere('r.dateFin > :start')
            ->andWhere('r.reservationStatus NOT IN (:cancelled)')
            ->setParameter('voitureId', $voitureId)
            ->setParameter('start', $start)
            ->setParameter('end', $end)
            ->setParameter('cancelled', ['annule', 'annulee', 'cancelled']);

        if ($excludeId !== null) {
            $qb->andWhere('r.id != :excludeId')->setParameter('excludeId', $excludeId);
        }

        return (int) $qb->getQuery()->getSingleScalarResult() > 0;
    }

    /** DQL for "total refunded so far on reservation $alias" (sum of negative, non-deleted
     *  Paiement rows) -- the same correlated subquery ClientController::applyHasDebtFilter()
     *  already uses to decide inclusion. Reused here so the amount DISPLAYED matches the
     *  amount used to decide WHO is included, and both match Reservation::getBalance(),
     *  the authoritative formula ($montantPaye + refunded - $total; montantPaye is already
     *  net of refunds -- see Reservation::getMontantRembourse()'s docblock -- so the refund
     *  must be added back or a refund on an already-settled/overpaid reservation reads as
     *  brand-new debt that was never real). */
    private function refundSubDql(string $alias): string
    {
        return $this->getEntityManager()->createQueryBuilder()
            ->select('COALESCE(SUM(ABS(pd.montant)), 0)')
            ->from(Paiement::class, 'pd')
            ->where("pd.reservation = $alias")
            ->andWhere('pd.deletedAt IS NULL')
            ->andWhere('pd.montant < 0')
            ->getDQL();
    }

    /** Sum of money still owed across all non-cancelled reservations for one client. */
    public function getClientOutstandingDebt(int $clientId): float
    {
        $rows = $this->createQueryBuilder('r')
            ->select('r.total', 'r.montantPaye', '(' . $this->refundSubDql('r') . ') AS refunded')
            ->where('r.client = :clientId')
            ->andWhere('r.deletedAt IS NULL')
            ->andWhere('r.reservationStatus NOT IN (:cancelled)')
            ->setParameter('clientId', $clientId)
            ->setParameter('cancelled', ['annule', 'annulee', 'cancelled'])
            ->getQuery()->getArrayResult();

        return self::sumOwed($rows);
    }

    /** Batched legacy balances, or strictly agency-scoped balances for workspace reads.
     * Client visibility alone cannot scope related reservations from other agencies. */
    public function getOutstandingDebtForClients(array $clientIds, ?int $bureauId = null): array
    {
        if (!$clientIds) {
            return [];
        }

        $qb = $this->createQueryBuilder('r')
            ->select('IDENTITY(r.client) AS clientId', 'r.total', 'r.montantPaye', '(' . $this->refundSubDql('r') . ') AS refunded')
            ->where('r.deletedAt IS NULL')
            ->andWhere('r.reservationStatus NOT IN (:cancelled)')
            ->andWhere('r.client IN (:clientIds)')
            ->setParameter('cancelled', ['annule', 'annulee', 'cancelled'])
            ->setParameter('clientIds', $clientIds);
        if ($bureauId !== null) {
            $qb->innerJoin('r.voiture', 'debtVehicle')
                ->andWhere('debtVehicle.bureau = :debtBureau')->setParameter('debtBureau', $bureauId);
        }

        $byClient = [];
        foreach ($qb->getQuery()->getArrayResult() as $row) {
            $byClient[$row['clientId']][] = $row;
        }

        $debts = [];
        foreach ($byClient as $clientId => $rows) {
            $debt = self::sumOwed($rows);
            if ($debt > 0) {
                $debts[$clientId] = $debt;
            }
        }
        if ($bureauId !== null) {
            foreach ($this->getCancellationFeeDebtsForClients($clientIds, $bureauId) as $clientId => $amount) {
                $debts[$clientId] = ($debts[$clientId] ?? 0.0) + $amount;
            }
        }
        return $debts;
    }

    /** Shared inclusion and amount predicate: approved fees are independent of rental revenue. */
    public function cancellationFeeDebtQuery(int $bureauId): QueryBuilder
    {
        return $this->getEntityManager()->createQueryBuilder()->from(RentalCancellationFeeDecision::class, 'feeDecision')
            ->innerJoin('feeDecision.cancellation', 'feeCancellation')->innerJoin('feeCancellation.reservation', 'feeReservation')
            ->innerJoin('feeReservation.voiture', 'feeVehicle')->innerJoin('feeReservation.client', 'feeClient')->innerJoin('feeVehicle.bureau', 'feeAgency')
            ->where("feeDecision.action = 'approve' AND feeDecision.approvedAmount > feeDecision.collectedAmount")
            ->andWhere("feeReservation.reservationStatus = 'annulee' AND feeReservation.total = 0 AND feeReservation.deletedAt IS NULL")
            ->andWhere('feeVehicle.deletedAt IS NULL AND feeClient.deletedAt IS NULL')
            ->andWhere('feeDecision.clientId = feeClient.id AND feeDecision.vehicleId = feeVehicle.id')
            ->andWhere('(feeReservation.bureau IS NULL OR feeReservation.bureau = :feeBureau)')
            ->andWhere('feeClient.bureau = :feeBureau')
            ->andWhere('feeDecision.bureauId = :feeBureau AND feeCancellation.bureauId = :feeBureau')
            ->andWhere('feeDecision.companyId = IDENTITY(feeAgency.company) AND feeCancellation.companyId = feeDecision.companyId')
            ->setParameter('feeBureau', $bureauId);
    }

    /** Batched read-model balance. Collection/adjustments require their own scoped ledger. */
    public function getCancellationFeeDebtsForClients(array $clientIds, int $bureauId): array
    {
        if (!$clientIds) return [];
        $rows = $this->cancellationFeeDebtQuery($bureauId)
            ->select('IDENTITY(feeReservation.client) AS clientId', 'SUM(feeDecision.approvedAmount - feeDecision.collectedAmount) AS amount')
            ->andWhere('feeReservation.client IN (:feeClientIds)')->setParameter('feeClientIds', $clientIds)
            ->groupBy('feeReservation.client')->getQuery()->getArrayResult();
        $result = [];
        foreach ($rows as $row) $result[$row['clientId']] = (float) $row['amount'];
        return $result;
    }

    /** Full financial picture for one client, for the Client Detail page. totalRevenue/
     *  outstandingDebt/overpayments are scoped to CLOSED reservations only (final totals);
     *  totalRentals/totalPaid count every non-cancelled reservation (money collected is real
     *  even on a rental that's still in progress). debt/overpaid mirror
     *  Reservation::getMontantRestant()/getMontantSurpaye() (refund added back before
     *  comparing to total) instead of the raw paid-minus-total balance. */
    public function getClientFinancialSummary(int $clientId): array
    {
        $rows = $this->createQueryBuilder('r')
            ->select('r.total', 'r.montantPaye', 'r.reservationStatus', '(' . $this->refundSubDql('r') . ') AS refunded')
            ->where('r.client = :clientId')
            ->andWhere('r.deletedAt IS NULL')
            ->andWhere('r.reservationStatus NOT IN (:cancelled)')
            ->setParameter('clientId', $clientId)
            ->setParameter('cancelled', ['annule', 'annulee', 'cancelled'])
            ->getQuery()->getArrayResult();

        $totalRevenue = 0.0;
        $totalPaid    = 0.0;
        $debt         = 0.0;
        $overpaid     = 0.0;

        foreach ($rows as $row) {
            $total    = (float) $row['total'];
            $paid     = (float) $row['montantPaye'];
            $refunded = (float) $row['refunded'];
            $totalPaid += $paid;

            if (in_array($row['reservationStatus'], Reservation::CLOSED_STATUSES, true)) {
                $totalRevenue += $total;
                $balance = $paid + $refunded - $total;
                if ($balance < 0) $debt     += -$balance;
                if ($balance > 0) $overpaid += $balance;
            }
        }

        return [
            'totalRentals'    => count($rows),
            'totalRevenue'    => $totalRevenue,
            'totalPaid'       => $totalPaid,
            'outstandingDebt' => $debt,
            'overpayments'    => $overpaid,
        ];
    }

    /**
     * Returns all pending reservations for the same car that overlap [start, end],
     * excluding the reservation being confirmed ($excludeId).
     *
     * @return Reservation[]
     */
    public function findConflictingPending(
        int $voitureId,
        \DateTimeInterface $start,
        \DateTimeInterface $end,
        int $excludeId
    ): array {
        return $this->createQueryBuilder('r')
            ->where('r.voiture = :voitureId')
            ->andWhere('r.dateDebut < :end')
            ->andWhere('r.dateFin > :start')
            ->andWhere('r.reservationStatus = :pending')
            ->andWhere('r.id != :excludeId')
            ->setParameter('voitureId', $voitureId)
            ->setParameter('start', $start)
            ->setParameter('end', $end)
            ->setParameter('pending', 'pending')
            ->setParameter('excludeId', $excludeId)
            ->getQuery()
            ->getResult();
    }

    /**
     * Returns true if the car has a confirmed or in_progress reservation
     * overlapping [start, end], excluding $excludeId.
     */
    public function hasConfirmedOverlap(
        int $voitureId,
        \DateTimeInterface $start,
        \DateTimeInterface $end,
        int $excludeId
    ): bool {
        return (int) $this->createQueryBuilder('r')
            ->select('COUNT(r.id)')
            ->where('r.voiture = :voitureId')
            ->andWhere('r.dateDebut < :end')
            ->andWhere('r.dateFin > :start')
            ->andWhere('r.reservationStatus IN (:active)')
            ->andWhere('r.id != :excludeId')
            ->setParameter('voitureId', $voitureId)
            ->setParameter('start', $start)
            ->setParameter('end', $end)
            ->setParameter('active', ['confirmed', 'in_progress', 'en_cours'])
            ->setParameter('excludeId', $excludeId)
            ->getQuery()
            ->getSingleScalarResult() > 0;
    }

    /** Mirrors Reservation::getMontantRestant(): balance = montantPaye + refunded - total,
     *  never the raw montantPaye - total (which would double-count a refund as new debt --
     *  see refundSubDql()'s docblock). $row['refunded'] is 0 for any caller that didn't
     *  select it (none do anymore, but this keeps the helper safe to reuse). */
    private static function sumOwed(array $rows): float
    {
        $debt = 0.0;
        foreach ($rows as $row) {
            $refunded = (float) ($row['refunded'] ?? 0);
            $balance = (float) $row['montantPaye'] + $refunded - (float) $row['total'];
            if ($balance < 0) {
                $debt += -$balance;
            }
        }
        return $debt;
    }
}
