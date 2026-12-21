<?php

declare(strict_types=1);
namespace App\Controller\Api;

use App\Service\WorkspaceFinancialAccounts;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\Routing\Attribute\Route;

#[Route('/api/financial-accounts')]
final class FinancialAccountController extends AbstractController
{
    private function response(array $data): JsonResponse
    {
        $r = $this->json($data); $r->headers->set('Cache-Control', 'private, no-store'); return $r;
    }
    #[Route('', methods: ['POST'])]
    public function open(Request $request, WorkspaceFinancialAccounts $service): JsonResponse { return $this->response($service->open($this->getUser(), $request)); }
    #[Route('', methods: ['GET'])]
    public function listing(Request $request, WorkspaceFinancialAccounts $service): JsonResponse { return $this->response($service->listing($this->getUser(), $request)); }
    #[Route('/refund-options', methods: ['GET'])]
    public function refundOptions(Request $request, WorkspaceFinancialAccounts $service): JsonResponse { return $this->response($service->refundOptions($this->getUser(), $request)); }
    #[Route('/receiving-options', methods: ['GET'])]
    public function receivingOptions(Request $request, WorkspaceFinancialAccounts $service): JsonResponse { return $this->response($service->receivingOptions($this->getUser(), $request)); }
    #[Route('/{id}', requirements: ['id'=>'[1-9][0-9]{0,9}'], methods: ['GET'])]
    public function show(int $id, Request $request, WorkspaceFinancialAccounts $service): JsonResponse { return $this->response($service->show($this->getUser(), $request, $id)); }
    #[Route('/{id}/entries', requirements: ['id'=>'[1-9][0-9]{0,9}'], methods: ['GET'])]
    public function entries(int $id, Request $request, WorkspaceFinancialAccounts $service): JsonResponse { return $this->response($service->entries($this->getUser(), $request, $id)); }
}
