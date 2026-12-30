<?php
declare(strict_types=1);
namespace App\Controller\Api;
use App\Service\{PlatformStorageUsage,PlatformStorageAlerts};
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\{JsonResponse,Request};
use Symfony\Component\HttpKernel\Exception\{BadRequestHttpException,UnprocessableEntityHttpException};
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

    private function noInput(Request $r): void
    {
        if($r->query->all()!==[]||$r->request->all()!==[]||$r->files->all()!==[])throw new UnprocessableEntityHttpException('No notification recipients or paths may be supplied.');$text=trim($r->getContent());if($text==='')return;
        try{$d=json_decode($text,true,512,JSON_THROW_ON_ERROR);}catch(\JsonException){throw new BadRequestHttpException('Invalid JSON.');}if($d!==[]||!str_starts_with($text,'{'))throw new UnprocessableEntityHttpException('Use an empty request object.');
    }
    #[Route('/api/platform/storage-alerts',methods:['GET'])]
    #[IsGranted('ROLE_PLATFORM_ADMIN')]
    public function alerts(Request $r,PlatformStorageAlerts $service): JsonResponse{$response=$this->json($service->inbox($this->getUser(),$r->query->all()));$response->headers->set('Cache-Control','private, no-store');return $response;}
    #[Route('/api/platform/storage-alerts/check',methods:['POST'])]
    #[IsGranted('ROLE_PLATFORM_ADMIN')]
    public function check(Request $r,PlatformStorageAlerts $service): JsonResponse{$this->noInput($r);$response=$this->json($service->check($this->getUser()));$response->headers->set('Cache-Control','private, no-store');return $response;}
    #[Route('/api/platform/storage-alerts/{id}/read',requirements:['id'=>'[1-9][0-9]{0,9}'],methods:['POST'])]
    #[IsGranted('ROLE_PLATFORM_ADMIN')]
    public function read(int $id,Request $r,PlatformStorageAlerts $service): JsonResponse{$this->noInput($r);$response=$this->json($service->read($this->getUser(),$id));$response->headers->set('Cache-Control','private, no-store');return $response;}
}
