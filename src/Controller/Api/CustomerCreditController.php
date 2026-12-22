<?php

declare(strict_types=1);

namespace App\Controller\Api;

use App\Service\WorkspaceCustomerCredits;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\{JsonResponse, Request};
use Symfony\Component\Routing\Attribute\Route;

final class CustomerCreditController extends AbstractController
{
    #[Route('/api/client/{id}/credits', requirements: ['id' => '[1-9][0-9]{0,9}'], methods: ['GET'])]
    public function listing(int $id, Request $request, WorkspaceCustomerCredits $service): JsonResponse
    {
        $response = $this->json($service->listing($this->getUser(), $request, $id));
        $response->headers->set('Cache-Control', 'private, no-store');
        return $response;
    }
}
