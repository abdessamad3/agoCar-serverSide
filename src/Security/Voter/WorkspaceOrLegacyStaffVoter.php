<?php

declare(strict_types=1);

namespace App\Security\Voter;

use App\Entity\Utilisateur;
use App\Security\Workspace\WorkspaceMode;
use Symfony\Component\Security\Core\Authentication\Token\TokenInterface;
use Symfony\Component\Security\Core\Authorization\Voter\Voter;

/** Compatibility only for individually converted directory endpoints. */
final class WorkspaceOrLegacyStaffVoter extends Voter
{
    public function __construct(private WorkspaceMode $mode) {}

    protected function supports(string $attribute, mixed $subject): bool
    {
        return in_array($attribute, ['WORKSPACE_OR_LEGACY_STAFF', 'WORKSPACE_OR_LEGACY_SELF'], true);
    }

    protected function voteOnAttribute(string $attribute, mixed $subject, TokenInterface $token): bool
    {
        $user = $token->getUser();
        if (!$user instanceof Utilisateur || !$user->isActif()) return false;
        if ($this->mode->isEnabled() || $user->isScopedAccessEnabled()) return true;
        if ($attribute === 'WORKSPACE_OR_LEGACY_SELF') return in_array('ROLE_USER', $user->getRoles(), true);
        return array_intersect($user->getRoles(), ['ROLE_ADMIN', 'ROLE_MANAGER', 'ROLE_STAFF', 'ROLE_ACCOUNTANT', 'ROLE_MECHANIC']) !== [];
    }
}
