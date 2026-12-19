<?php

declare(strict_types=1);

namespace App\Security\Workspace;

use App\Entity\Bureau;
use App\Entity\CompanyMembership;
use Symfony\Component\DependencyInjection\Attribute\Exclude;

#[Exclude]
final readonly class WorkspaceAccess
{
    public function __construct(
        public CompanyMembership $membership,
        public Bureau $bureau,
        public array $roles,
        public array $permissions,
    ) {}

    public function allows(string $permission): bool
    {
        return in_array($permission, $this->permissions, true);
    }
}
