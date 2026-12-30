<?php
declare(strict_types=1);
namespace App\Controller\Api;
use App\Service\PlatformStorageUsage;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\{JsonResponse,Request};
use Symfony\Component\HttpKernel\Exception\UnprocessableEntityHttpException;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Security\Http\Attribute\IsGranted;
final class PlatformStorageController extends AbstractController
{
    #[Route('/api/platform/storage-usage',methods:['GET'])]
    #[IsGranted('ROLE_PLATFORM_ADMIN')]
    public function usage(Request $r,PlatformStorageUsage $service): JsonResponse
    {
        if($r->query->all()!==[])throw new UnprocessableEntityHttpException('Storage locations are configured on the backend.');$response=$this->json($service->report($this->getUser()));$response->headers->set('Cache-Control','private, no-store');return $response;
    }
}
