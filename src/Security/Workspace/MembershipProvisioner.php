<?php

declare(strict_types=1);

namespace App\Security\Workspace;

use App\Entity\AgencyMembership;
use App\Entity\Bureau;
use App\Entity\Company;
use App\Entity\CompanyMembership;
use App\Entity\Utilisateur;
use App\Entity\WorkspaceAccessChange;
use Doctrine\ORM\EntityManagerInterface;
use Doctrine\DBAL\LockMode;
use Symfony\Component\HttpKernel\Exception\AccessDeniedHttpException;
use Symfony\Component\HttpKernel\Exception\NotFoundHttpException;
use Symfony\Component\HttpKernel\Exception\UnprocessableEntityHttpException;

final class MembershipProvisioner
{
    public function __construct(private EntityManagerInterface $em, private PermissionCatalog $catalog) {}

    public function provision(Utilisateur $actor, Company $company, Utilisateur $target, array $data): array
    {
        $this->assertPlatformActor($actor);
        $this->assertTenantTarget($target);
        if (array_diff(array_keys($data), ['reason', 'owner', 'active', 'deniedPermissions', 'agencies']) !== []) {
            throw new UnprocessableEntityHttpException('Unsupported membership fields.');
        }
        $reason = is_string($data['reason'] ?? null) ? trim($data['reason']) : '';
        if ($reason === '' || mb_strlen($reason) > 1000) {
            throw new UnprocessableEntityHttpException('A reason of 1 to 1000 characters is required.');
        }
        foreach (['owner', 'active'] as $key) {
            if (array_key_exists($key, $data) && !is_bool($data[$key])) throw new UnprocessableEntityHttpException($key.' must be a boolean.');
        }
        $denials = array_key_exists('deniedPermissions', $data) ? $this->permissions($data['deniedPermissions']) : null;
        $requested = array_key_exists('agencies', $data) ? $data['agencies'] : [];
        if (!is_array($requested) || !array_is_list($requested)) throw new UnprocessableEntityHttpException('agencies must be a list.');
        $updates = []; $seen = [];
        foreach ($requested as $item) {
            if (!is_array($item) || array_diff(array_keys($item), ['id', 'roles', 'active', 'allowedPermissions', 'deniedPermissions']) !== []) {
                throw new UnprocessableEntityHttpException('Invalid agency assignment fields.');
            }
            $id = $item['id'] ?? null;
            if (!is_int($id) || $id <= 0 || isset($seen[$id])) throw new UnprocessableEntityHttpException('Agency IDs must be distinct positive integers.');
            $seen[$id] = true;
            $bureau = $this->em->getRepository(Bureau::class)->findOneBy(['id' => $id, 'company' => $company]);
            if (!$bureau) throw new NotFoundHttpException('Agency not found in this company.');
            $roles = null;
            if (array_key_exists('roles', $item)) {
                $roles = $item['roles'];
                if (!is_array($roles) || !array_is_list($roles)) throw new UnprocessableEntityHttpException('roles must be a list.');
                foreach ($roles as $role) {
                    if (!is_string($role) || !in_array($role, AgencyMembership::ROLES, true)) throw new UnprocessableEntityHttpException('Unsupported agency role.');
                }
            }
            if (array_key_exists('active', $item) && !is_bool($item['active'])) throw new UnprocessableEntityHttpException('Agency active must be a boolean.');
            $updates[] = [$bureau, $roles, $item['active'] ?? null,
                array_key_exists('allowedPermissions', $item) ? $this->permissions($item['allowedPermissions']) : null,
                array_key_exists('deniedPermissions', $item) ? $this->permissions($item['deniedPermissions']) : null];
        }

        usort($updates, static fn(array $a, array $b): int => $a[0]->getId() <=> $b[0]->getId());

        return $this->em->wrapInTransaction(function () use ($actor, $company, $target, $data, $denials, $updates, $reason): array {
            $accounts = [$actor->getId() => $actor, $target->getId() => $target];
            ksort($accounts);
            foreach ($accounts as $account) {
                $this->em->lock($account, LockMode::PESSIMISTIC_WRITE);
                $this->em->refresh($account, LockMode::PESSIMISTIC_WRITE);
            }
            $this->assertPlatformActor($actor);
            $this->assertTenantTarget($target);
            foreach ($updates as [$bureau]) {
                $this->em->lock($bureau, LockMode::PESSIMISTIC_WRITE);
                $this->em->refresh($bureau, LockMode::PESSIMISTIC_WRITE);
                if ($bureau->getCompany()?->getId() !== $company->getId()) throw new NotFoundHttpException('Agency not found in this company.');
            }
            $member = $this->em->getRepository(CompanyMembership::class)->findOneBy(['company' => $company, 'utilisateur' => $target]);
            $before = $member ? $this->snapshot($member) : [];
            if (!$member) {
                if (($data['active'] ?? true) === false) throw new NotFoundHttpException('Membership not found.');
                $member = new CompanyMembership($company, $target);
                $this->em->persist($member);
            }
            $target->enableScopedAccess();
            if (array_key_exists('owner', $data)) $member->setOwner($data['owner']);
            if (array_key_exists('active', $data)) $member->setActive($data['active']);
            if ($denials !== null) $member->setDeniedPermissions($denials);
            foreach ($updates as [$bureau, $roles, $active, $grants, $denied]) {
                $assignment = $member->getId() ? $this->em->getRepository(AgencyMembership::class)->findOneBy(['membership' => $member, 'bureau' => $bureau]) : null;
                if (!$assignment) { $assignment = new AgencyMembership($member, $bureau); $this->em->persist($assignment); }
                if ($roles !== null) $assignment->setRoles($roles);
                if ($active !== null) $assignment->setActive($active);
                if ($grants !== null) $assignment->setAllowedPermissions($grants);
                if ($denied !== null) $assignment->setDeniedPermissions($denied);
            }
            $this->em->flush();
            $after = $this->snapshot($member);
            $change = null;
            if ($before !== $after) {
                $change = new WorkspaceAccessChange($actor->getId(), $company->getId(), $target->getId(), $reason, $before, $after);
                $this->em->persist($change);
                $this->em->flush();
            }
            return ['membershipId' => $member->getId(), 'companyId' => $company->getId(), 'userId' => $target->getId(),
                'state' => $after, 'auditId' => $change?->getId(), 'unchanged' => $change === null];
        });
    }

    private function assertTenantTarget(Utilisateur $target): void
    {
        $roles = json_decode($this->em->getConnection()->fetchOne('SELECT roles FROM utilisateur WHERE id = ?'.($this->em->getConnection()->isTransactionActive() ? ' FOR UPDATE' : ''), [$target->getId()]), true);
        if (is_array($roles) && in_array('ROLE_PLATFORM_ADMIN', $roles, true)) {
            throw new AccessDeniedHttpException('Platform accounts require explicit support access, not tenant-role provisioning.');
        }
    }

    private function assertPlatformActor(Utilisateur $actor): void
    {
        // Check authoritative state even if an existing ORM identity/token is stale.
        $state = $this->em->getConnection()->fetchAssociative('SELECT actif, roles FROM utilisateur WHERE id = ?'.($this->em->getConnection()->isTransactionActive() ? ' FOR UPDATE' : ''), [$actor->getId()]);
        $roles = $state ? json_decode($state['roles'], true) : [];
        if (!$state || !(bool) $state['actif'] || !is_array($roles) || !in_array('ROLE_PLATFORM_ADMIN', $roles, true)) {
            throw new AccessDeniedHttpException('Platform administration permission is required.');
        }
    }

    private function permissions(mixed $values): array
    {
        if (!is_array($values) || !array_is_list($values)) throw new UnprocessableEntityHttpException('Permissions must be a list.');
        foreach ($values as $permission) {
            if (!is_string($permission) || !in_array($permission, $this->catalog->names(), true)) throw new UnprocessableEntityHttpException('Unknown permission.');
        }
        return $this->sorted($values);
    }

    private function sorted(array $values): array
    {
        $values = array_values(array_unique($values)); sort($values); return $values;
    }

    private function snapshot(CompanyMembership $member): array
    {
        $assignments = $this->em->getRepository(AgencyMembership::class)->findBy(['membership' => $member], ['bureau' => 'ASC']);
        return ['owner' => $member->isOwner(), 'active' => $member->isActive(), 'scopedAccessEnabled' => $member->getUtilisateur()->isScopedAccessEnabled(),
            'deniedPermissions' => $this->sorted($member->getDeniedPermissions()),
            'agencies' => array_map(fn(AgencyMembership $a) => ['id' => $a->getBureau()->getId(), 'active' => $a->isActive(),
                'roles' => $this->sorted($a->getRoles()), 'allowedPermissions' => $this->sorted($a->getAllowedPermissions()),
                'deniedPermissions' => $this->sorted($a->getDeniedPermissions())], $assignments)];
    }
}
