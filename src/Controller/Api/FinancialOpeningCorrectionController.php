<?php
declare(strict_types=1);
namespace App\Controller\Api;

use App\Service\WorkspaceOpeningCorrections;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\{JsonResponse, Request};
use Symfony\Component\Routing\Attribute\Route;

#[Route('/api/financial-accounts/{id}/opening-corrections', requirements: ['id' => '[1-9][0-9]{0,9}'])]
final class FinancialOpeningCorrectionController extends AbstractController
{
    private function response(array $data): JsonResponse
    {
        $response = $this->json($data); $response->headers->set('Cache-Control', 'private, no-store'); return $response;
    }
    #[Route('', methods: ['POST'])]
    public function record(int $id, Request $request, WorkspaceOpeningCorrections $service): JsonResponse
    {
        return $this->response($service->record($this->getUser(), $request, $id));
    }
    #[Route('', methods: ['GET'])]
    public function history(int $id, Request $request, WorkspaceOpeningCorrections $service): JsonResponse
    {
        return $this->response($service->history($this->getUser(), $request, $id));
    }
}
