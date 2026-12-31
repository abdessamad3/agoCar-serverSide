<?php

declare(strict_types=1);

namespace App\Security\Workspace;

use App\Entity\AgencyMembership;
use App\Entity\Bureau;
use App\Entity\CompanyMembership;
use App\Entity\Utilisateur;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Component\HttpKernel\Exception\AccessDeniedHttpException;
use Symfony\Component\HttpKernel\Exception\NotFoundHttpException;

final class WorkspaceAccessResolver
{
    public function __construct(private EntityManagerInterface $em, private PermissionCatalog $catalog) {}

    public function memberships(Utilisateur $user): array
    {
        $this->assertActiveUser($user);
        return $this->em->getRepository(CompanyMembership::class)->findBy(['utilisateur' => $user, 'active' => true], ['id' => 'ASC']);
    }

    /** Serialize company money writes even when no shared bank exists yet. */
    public function lockSharedBanks(WorkspaceAccess $access): void
    {
        $db=$this->em->getConnection();
        if(!$db->isTransactionActive()) throw new \LogicException('Shared bank locks require a transaction.');
        $db->executeStatement('INSERT INTO financial_company_lock (company_id) VALUES (?) ON DUPLICATE KEY UPDATE company_id=VALUES(company_id)', [$access->membership->getCompany()->getId()]);
        $db->fetchFirstColumn('SELECT id FROM shared_bank_account WHERE company_id=? ORDER BY id FOR UPDATE', [$access->membership->getCompany()->getId()]);
    }

    public function membership(Utilisateur $user, int $companyId): CompanyMembership
    {
        $this->assertActiveUser($user);
        $membership = $companyId > 0 ? $this->em->getRepository(CompanyMembership::class)->findOneBy([
            'utilisateur' => $user, 'company' => $companyId, 'active' => true,
        ]) : null;
        if (!$membership || !$membership->isActive() || $membership->getUtilisateur()->getId() !== $user->getId()
            || $membership->getCompany()->getId() !== $companyId) throw new NotFoundHttpException('Workspace not found.');
        return $membership;
    }

    public function agencies(Utilisateur $user, int $companyId): array
    {
        $membership = $this->membership($user, $companyId);
        $qb = $this->em->getRepository(Bureau::class)->createQueryBuilder('b')
            ->where('b.company = :company')->andWhere('b.statut = :active')
            ->setParameter('company', $membership->getCompany())->setParameter('active', 'actif')
            ->orderBy('b.nom', 'ASC');
        if (!$membership->isOwner()) {
            $qb->innerJoin(AgencyMembership::class, 'a', 'WITH', 'a.bureau = b AND a.membership = :membership AND a.active = true')
                ->setParameter('membership', $membership);
        }
        return $qb->getQuery()->getResult();
    }

    public function resolve(Utilisateur $user, int $companyId, int $bureauId): WorkspaceAccess
    {
        $membership = $this->membership($user, $companyId);
        $bureau = $bureauId > 0 ? $this->em->getRepository(Bureau::class)->findOneBy([
            'id' => $bureauId, 'company' => $membership->getCompany(), 'statut' => 'actif',
        ]) : null;
        if (!$bureau || $bureau->getStatut() !== 'actif' || $bureau->getCompany()?->getId() !== $companyId) throw new NotFoundHttpException('Agency not found.');
        $agency = $this->em->getRepository(AgencyMembership::class)->findOneBy([
            'membership' => $membership, 'bureau' => $bureau, 'active' => true,
        ]);
        // Query predicates may use an older repeatable-read snapshot while these
        // managed objects were refreshed under current locks by a writer.
        if ($agency && (!$agency->isActive() || $agency->getMembership()->getId() !== $membership->getId() || $agency->getBureau()->getId() !== $bureauId)) $agency = null;
        if (!$membership->isOwner() && !$agency) throw new NotFoundHttpException('Agency not found.');

        $roles = $agency?->getRoles() ?? [];
        if ($membership->isOwner()) $roles[] = 'owner';
        $denials = array_merge($membership->getDeniedPermissions(), $agency?->getDeniedPermissions() ?? []);
        $permissions = array_values(array_filter($this->catalog->names(), fn(string $permission): bool =>
            $this->catalog->allowed($permission, $roles, $agency?->getAllowedPermissions() ?? [], $denials)
        ));
        return new WorkspaceAccess($membership, $bureau, array_values(array_unique($roles)), $permissions);
    }

    private function assertActiveUser(Utilisateur $user): void
    {
        if (!$user->isActif() || $user->getId() === null) {
            throw new AccessDeniedHttpException('Account is not active.');
        }
        if ($user->isMustChangePassword()) throw new AccessDeniedHttpException('Change your password before continuing.');
    }
}
