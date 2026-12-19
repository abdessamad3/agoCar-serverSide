<?php

declare(strict_types=1);

namespace App\Security\Workspace;

use Doctrine\DBAL\Connection;
use Doctrine\DBAL\Exception\TableNotFoundException;
use Symfony\Component\HttpFoundation\RequestStack;
use Symfony\Component\HttpKernel\Exception\ServiceUnavailableHttpException;

/** A scoped account or grant permanently retires legacy API authority platform-wide. */
final class WorkspaceMode
{
    public function __construct(private Connection $db, private RequestStack $requests) {}

    public function isEnabled(): bool
    {
        $request = $this->requests->getCurrentRequest();
        $cached = $request?->attributes->get('_workspace_mode_latched');
        if (is_bool($cached)) return $cached;
        try {
            $state = $this->db->fetchAssociative('SELECT enabled, CASE WHEN enabled = 1 THEN 1 ELSE (
                EXISTS (SELECT 1 FROM utilisateur WHERE scoped_access_enabled = 1)
                OR EXISTS (SELECT 1 FROM company_membership)
                OR EXISTS (SELECT 1 FROM workspace_access_change)
                ) END AS should_enable FROM workspace_mode_state WHERE id = 1');
        } catch (TableNotFoundException) {
            throw new ServiceUnavailableHttpException(null, 'Workspace service is temporarily unavailable.');
        }
        if (!$state) throw new ServiceUnavailableHttpException(null, 'Workspace service is temporarily unavailable.');
        $enabled = (bool) $state['enabled'] || (bool) $state['should_enable'];
        if ($enabled && !(bool) $state['enabled']) {
            $this->db->executeStatement('UPDATE workspace_mode_state SET enabled = 1, activated_at = COALESCE(activated_at, CURRENT_TIMESTAMP()) WHERE id = 1 AND enabled = 0');
        }
        $request?->attributes->set('_workspace_mode_latched', $enabled);
        return $enabled;
    }
}
