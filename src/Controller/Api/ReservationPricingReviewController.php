<?php

declare(strict_types=1);

namespace App\Controller\Api;

use App\Service\WorkspaceRentalQuotePreview;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\Routing\Attribute\Route;

final class ReservationPricingReviewController extends AbstractController
{
    #[Route('/api/reservation/{id}/accept-price', requirements: ['id' => '[1-9][0-9]{0,9}'], methods: ['POST'])]
    public function accept(int $id, Request $request, WorkspaceRentalQuotePreview $preview): JsonResponse
    {
        $response = $this->json($preview->preview($this->getUser(), $request, $id, true));
        $response->headers->set('Cache-Control', 'private, no-store');
        return $response;
    }

    #[Route('/api/reservation/{id}/pricing-preview', requirements: ['id' => '[1-9][0-9]{0,9}'], methods: ['POST'])]
    public function preview(int $id, Request $request, WorkspaceRentalQuotePreview $preview): JsonResponse
    {
        $response = $this->json($preview->preview($this->getUser(), $request, $id));
        $response->headers->set('Cache-Control', 'private, no-store');
        return $response;
    }
}
