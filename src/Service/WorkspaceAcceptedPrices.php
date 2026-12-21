<?php

declare(strict_types=1);
namespace App\Service;

use App\Entity\RentalPriceAcceptance;
use App\Entity\Reservation;
use App\Security\Workspace\WorkspaceAccess;
use Doctrine\DBAL\LockMode;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Component\HttpKernel\Exception\ConflictHttpException;

/** Internal lookup: callers scope and lock the parent request before writes. */
final class WorkspaceAcceptedPrices
{
    public function __construct(private EntityManagerInterface $em) {}
    public function current(Reservation $r, WorkspaceAccess $access, bool $lock = false): ?RentalPriceAcceptance
    {
        $id = $r->getPriceAcceptance()?->getId(); if ($id === null) return null;
        $q = $this->em->getRepository(RentalPriceAcceptance::class)->createQueryBuilder('p')->where('p.id = :id')->setParameter('id', $id)->getQuery();
        if ($lock) {
            if (!$this->em->getConnection()->isTransactionActive()) throw new \LogicException('Current price locking requires a transaction.');
            $q->setLockMode(LockMode::PESSIMISTIC_WRITE);
        }
        $price = $q->getOneOrNullResult(); if ($lock && $price) $this->em->refresh($price, LockMode::PESSIMISTIC_WRITE);
        if (!$price || $price->getReservationId() !== $r->getId() || !$price->matchesScope($access->membership->getCompany()->getId(), $access->bureau->getId())) throw new ConflictHttpException('The active accepted price requires scope review.');
        return $price;
    }
}
