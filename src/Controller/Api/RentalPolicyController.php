<?php

declare(strict_types=1);
namespace App\Controller\Api;
use App\Service\WorkspaceRentalPolicies;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Security\Http\Attribute\IsGranted;

class RentalPolicyController extends AbstractController
{
    #[Route('/api/workspaces/rental-policy', methods: ['GET'])]
    public function show(Request $request, WorkspaceRentalPolicies $policies): JsonResponse { return $this->json($policies->read($this->getUser(), $request)); }
    #[Route('/api/workspaces/rental-policy', methods: ['PUT'])]
    public function update(Request $request, WorkspaceRentalPolicies $policies): JsonResponse { return $this->json($policies->update($this->getUser(), $request)); }
    #[Route('/api/platform/companies/{companyId}/rental-policy', requirements: ['companyId' => '[1-9][0-9]{0,9}'], methods: ['GET'])]
    #[IsGranted('ROLE_PLATFORM_ADMIN')]
    public function platformShow(int $companyId, WorkspaceRentalPolicies $policies): JsonResponse { return $this->json($policies->platformRead($this->getUser(), $companyId)); }
    #[Route('/api/platform/companies/{companyId}/rental-policy', requirements: ['companyId' => '[1-9][0-9]{0,9}'], methods: ['PUT'])]
    #[IsGranted('ROLE_PLATFORM_ADMIN')]
    public function platformUpdate(int $companyId, Request $request, WorkspaceRentalPolicies $policies): JsonResponse { return $this->json($policies->platformUpdate($this->getUser(), $companyId, $request)); }
}
