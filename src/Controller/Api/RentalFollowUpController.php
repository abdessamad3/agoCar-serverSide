<?php

declare(strict_types=1);
namespace App\Controller\Api;

use App\Service\WorkspaceRentalFollowUps;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\Routing\Attribute\Route;

final class RentalFollowUpController extends AbstractController
{
    #[Route('/api/reservation/{id}/follow-ups', requirements: ['id' => '[1-9][0-9]{0,9}'], methods: ['GET'])]
    public function listing(int $id, Request $request, WorkspaceRentalFollowUps $service): JsonResponse
    {
        $response = $this->json($service->listing($this->getUser(), $request, $id)); $response->headers->set('Cache-Control', 'private, no-store'); return $response;
    }
    #[Route('/api/reservation/{id}/follow-ups', requirements: ['id' => '[1-9][0-9]{0,9}'], methods: ['POST'])]
    public function record(int $id, Request $request, WorkspaceRentalFollowUps $service): JsonResponse
    {
        $response = $this->json($service->record($this->getUser(), $request, $id), 201); $response->headers->set('Cache-Control', 'private, no-store'); return $response;
    }
}
