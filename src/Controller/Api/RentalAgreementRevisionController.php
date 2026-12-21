<?php

declare(strict_types=1);
namespace App\Controller\Api;
use App\Service\WorkspaceAgreementRevisions;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\Routing\Attribute\Route;

final class RentalAgreementRevisionController extends AbstractController
{
    private function response(array $data): JsonResponse { $r = $this->json($data); $r->headers->set('Cache-Control', 'private, no-store'); return $r; }
    #[Route('/api/reservation/{id}/revise-agreement', requirements: ['id' => '[1-9][0-9]{0,9}'], methods: ['POST'])]
    public function revise(int $id, Request $request, WorkspaceAgreementRevisions $s): JsonResponse { return $this->response($s->revise($this->getUser(), $request, $id)); }
    #[Route('/api/reservation/{id}/price-history', requirements: ['id' => '[1-9][0-9]{0,9}'], methods: ['GET'])]
    public function prices(int $id, Request $request, WorkspaceAgreementRevisions $s): JsonResponse { return $this->response($s->history($this->getUser(), $request, $id)); }
    #[Route('/api/reservation/{id}/price-history/{priceId}', requirements: ['id' => '[1-9][0-9]{0,9}', 'priceId' => '[1-9][0-9]{0,9}'], methods: ['GET'])]
    public function price(int $id, int $priceId, Request $request, WorkspaceAgreementRevisions $s): JsonResponse { return $this->response($s->history($this->getUser(), $request, $id, $priceId)); }
    #[Route('/api/reservation/{id}/agreement-revisions', requirements: ['id' => '[1-9][0-9]{0,9}'], methods: ['GET'])]
    public function revisions(int $id, Request $request, WorkspaceAgreementRevisions $s): JsonResponse { return $this->response($s->history($this->getUser(), $request, $id, revisions: true)); }
}
