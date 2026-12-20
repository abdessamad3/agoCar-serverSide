<?php

declare(strict_types=1);

namespace App\Service;

use App\Security\Workspace\WorkspaceAccess;
use Doctrine\ORM\EntityManagerInterface;

/** One scoped booking query for the entire fleet; never returns booking/customer identities. */
final class WorkspaceVehicleAvailability
{
    public function __construct(private EntityManagerInterface $em, private RentalAvailabilityWindow $window) {}

    public function blocked(WorkspaceAccess $access, \DateTimeImmutable $start, \DateTimeImmutable $end, array $policy, bool $lock = false, ?int $vehicle = null): array
    {
        $db = $this->em->getConnection();
        if ($lock && !$db->isTransactionActive()) throw new \LogicException('Current availability checks require a transaction.');
        $zone = new \DateTimeZone($policy['timezone']); $minutes = $policy['preparationMinutes'];
        [$a, $b] = $this->window->requested($start, $end, $zone); [$lower, $upper] = $this->window->envelope($start, $end, $minutes);
        $sql = "SELECT r.voiture_id, r.date_debut, r.date_fin FROM reservation r INNER JOIN voiture v ON v.id = r.voiture_id
            WHERE v.bureau_id = ? AND v.deleted_at IS NULL AND r.deleted_at IS NULL AND (r.bureau_id IS NULL OR r.bureau_id = ?)
            AND r.reservation_status IN ('confirmed', 'confirmee', 'in_progress', 'en_cours') AND r.date_debut <= ? AND r.date_fin >= ?";
        $params = [$access->bureau->getId(), $access->bureau->getId(), $upper, $lower];
        if ($vehicle !== null) { $sql .= ' AND v.id = ?'; $params[] = $vehicle; }
        if ($lock) $sql .= ' FOR UPDATE';
        $blocked = [];
        foreach ($db->fetchAllAssociative($sql, $params) as $row) {
            if ($this->window->blocks($row['date_debut'], $row['date_fin'], $zone, $a, $b, $minutes)) $blocked[(int) $row['voiture_id']] = true;
        }
        return array_keys($blocked);
    }
}
