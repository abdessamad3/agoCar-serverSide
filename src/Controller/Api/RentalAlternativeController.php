<?php

declare(strict_types=1);
namespace App\Controller\Api;

use App\Service\WorkspaceRentalAlternatives;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\Routing\Attribute\Route;

final class RentalAlternativeController extends AbstractController
{
    #[Route('/api/reservation/{id}/alternatives', requirements: ['id' => '[1-9][0-9]{0,9}'], methods: ['GET'])]
    public function listing(int $id, Request $request, WorkspaceRentalAlternatives $service): JsonResponse
    {
        $response = $this->json($service->listing($this->getUser(), $request, $id)); $response->headers->set('Cache-Control', 'private, no-store'); return $response;
    }
}
