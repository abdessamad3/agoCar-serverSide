<?php

declare(strict_types=1);

namespace App\Service;

use App\Entity\Reservation;
use App\Security\Workspace\WorkspaceAccess;
use Doctrine\DBAL\LockMode;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Component\HttpKernel\Exception\NotFoundHttpException;

/** Financial evidence follows the confirmed agency, not the vehicle's current agency. */
final class WorkspaceHistoricalPaymentSource
{
    public function __construct(private EntityManagerInterface $em) {}

    public function rental(WorkspaceAccess $access, int $id, bool $lock): Reservation
    {
        if ($lock && !$this->em->getConnection()->isTransactionActive()) {
            throw new \LogicException('Historical payment locking requires a transaction.');
        }
        $filters = $this->em->getFilters();
        $filtered = $filters->isEnabled('soft_delete');
        if ($filtered) $filters->disable('soft_delete');
        try {
            $company = $access->membership->getCompany()->getId();
            $agency = $access->bureau->getId();
            $query = $this->em->getRepository(Reservation::class)->createQueryBuilder('r')
                ->select('r', 'c', 'v', 'f', 'b')
                ->innerJoin('r.workspaceConfirmation', 'f')->innerJoin('r.client', 'c')
                ->innerJoin('r.voiture', 'v')->innerJoin('v.bureau', 'b')
                ->where('r.id=:id AND f.companyId=:company AND f.bureauId=:agency')
                ->andWhere('(r.bureau IS NULL OR r.bureau=:agency) AND c.bureau=:agency AND b.company=:company')
                ->setParameter('id', $id)->setParameter('company', $company)->setParameter('agency', $agency)
                ->getQuery();
            if ($lock) $query->setLockMode(LockMode::PESSIMISTIC_WRITE);
            $rental = $query->getOneOrNullResult();
            if (!$rental) throw new NotFoundHttpException('Payment source not found.');
            if ($lock) {
                // Recheck refreshed relationships; an older repeatable-read snapshot is not authority.
                $this->em->refresh($rental, LockMode::PESSIMISTIC_WRITE);
                $this->em->refresh($rental->getClient(), LockMode::PESSIMISTIC_WRITE);
                $this->em->refresh($rental->getVoiture(), LockMode::PESSIMISTIC_WRITE);
                if ($rental->getVoiture()->getBureau()) {
                    $this->em->refresh($rental->getVoiture()->getBureau(), LockMode::PESSIMISTIC_WRITE);
                }
                if ($rental->getWorkspaceConfirmation()) {
                    $this->em->refresh($rental->getWorkspaceConfirmation(), LockMode::PESSIMISTIC_WRITE);
                }
            }
            $confirmation = $rental->getWorkspaceConfirmation();
            if (!$confirmation || !$confirmation->matchesScope($company, $agency)
                || $confirmation->getReservationId() !== $id
                || ($rental->getBureau() !== null && $rental->getBureau()->getId() !== $agency)
                || $rental->getClient()->getBureau()?->getId() !== $agency
                || $rental->getVoiture()->getBureau()?->getCompany()?->getId() !== $company) {
                throw new NotFoundHttpException('Payment source not found.');
            }
            return $rental;
        } finally {
            if ($filtered) $filters->enable('soft_delete');
        }
    }
}
