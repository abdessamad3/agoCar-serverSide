<?php

declare(strict_types=1);
namespace App\Controller\Api;

use App\Service\WorkspaceRentalConfirmation;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\Routing\Attribute\Route;

final class RentalConfirmationController extends AbstractController
{
    #[Route('/api/reservation/{id}/confirm', requirements: ['id' => '[1-9][0-9]{0,9}'], methods: ['POST'])]
    public function confirm(int $id, Request $request, WorkspaceRentalConfirmation $service): JsonResponse
    {
        $response = $this->json($service->confirm($this->getUser(), $request, $id)); $response->headers->set('Cache-Control', 'private, no-store'); return $response;
    }
}
