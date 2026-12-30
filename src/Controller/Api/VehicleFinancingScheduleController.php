<?php
declare(strict_types=1);
namespace App\Controller\Api;
use App\Service\WorkspaceVehicleFinancingSchedule;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\{JsonResponse,Request};
use Symfony\Component\Routing\Attribute\Route;

final class VehicleFinancingScheduleController extends AbstractController
{
    #[Route('/api/workspaces/vehicle-financing',methods:['POST'])]
    public function record(Request $request,\App\Service\WorkspaceVehicleBankFinancing $service): JsonResponse
    {
        $response=$this->json($service->record($this->getUser(),$request));$response->headers->set('Cache-Control','private, no-store');return $response;
    }
    #[Route('/api/workspaces/vehicle-financing/{id}',requirements:['id'=>'[1-9][0-9]{0,9}'],methods:['GET'])]
    public function show(int $id,Request $request,\App\Service\WorkspaceVehicleBankFinancing $service): JsonResponse
    {
        $response=$this->json($service->show($this->getUser(),$request,$id));$response->headers->set('Cache-Control','private, no-store');return $response;
    }
    #[Route('/api/workspaces/vehicle-financing/schedule-preview',methods:['POST'])]
    public function preview(Request $request,WorkspaceVehicleFinancingSchedule $service): JsonResponse
    {
        $response=$this->json($service->preview($this->getUser(),$request));$response->headers->set('Cache-Control','private, no-store');return $response;
    }
}
