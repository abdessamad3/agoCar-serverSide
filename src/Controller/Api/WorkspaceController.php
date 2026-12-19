<?php

declare(strict_types=1);

namespace App\Controller\Api;

use App\Entity\Utilisateur;
use App\Security\Workspace\WorkspaceAccessResolver;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Security\Http\Attribute\IsGranted;

/** Self-only workspace discovery. Does not delegate authority through global JWT roles. */
#[Route('/api/workspaces', name: 'api_workspace_')]
#[IsGranted('IS_AUTHENTICATED_FULLY')]
class WorkspaceController extends AbstractController
{
    public function __construct(private WorkspaceAccessResolver $access) {}

    #[Route('', name: 'list', methods: ['GET'])]
    public function index(): JsonResponse
    {
        /** @var Utilisateur $user */
        $user = $this->getUser();
        return $this->json(['data' => array_map(static fn($membership) => [
            'id' => $membership->getCompany()->getId(), 'nom' => $membership->getCompany()->getNom(),
            'owner' => $membership->isOwner(),
        ], $this->access->memberships($user))]);
    }

    #[Route('/{companyId}/agencies', name: 'agencies', requirements: ['companyId' => '[1-9][0-9]*'], methods: ['GET'])]
    public function agencies(int $companyId): JsonResponse
    {
        return $this->json(['data' => array_map(static fn($bureau) => [
            'id' => $bureau->getId(), 'nom' => $bureau->getNom(),
        ], $this->access->agencies($this->getUser(), $companyId))]);
    }

    #[Route('/{companyId}/agencies/{bureauId}/access', name: 'access', requirements: ['companyId' => '[1-9][0-9]*', 'bureauId' => '[1-9][0-9]*'], methods: ['GET'])]
    public function access(int $companyId, int $bureauId): JsonResponse
    {
        $context = $this->access->resolve($this->getUser(), $companyId, $bureauId);
        return $this->json(['data' => [
            'companyId' => $companyId, 'bureauId' => $bureauId,
            'roles' => $context->roles, 'permissions' => $context->permissions,
        ]]);
    }
}
