<?php
declare(strict_types=1);
namespace App\Controller\Api;
use App\Service\WorkspaceVehicleImages;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\{BinaryFileResponse,JsonResponse,Request};
use Symfony\Component\Routing\Attribute\Route;
final class VehicleImageController extends AbstractController
{
    #[Route('/api/workspaces/vehicles/{id}/images',requirements:['id'=>'[1-9][0-9]{0,9}'],methods:['GET'])]
    public function listing(int $id,Request $request,WorkspaceVehicleImages $service): JsonResponse{$response=$this->json($service->listing($this->getUser(),$request,$id));$response->headers->set('Cache-Control','private, no-store');return $response;}
    #[Route('/api/workspaces/vehicles/{id}/images',requirements:['id'=>'[1-9][0-9]{0,9}'],methods:['POST'])]
    public function upload(int $id,Request $request,WorkspaceVehicleImages $service): JsonResponse{$response=$this->json($service->upload($this->getUser(),$request,$id));$response->headers->set('Cache-Control','private, no-store');return $response;}
    #[Route('/api/workspaces/vehicles/{id}/images/{imageId}/download',requirements:['id'=>'[1-9][0-9]{0,9}','imageId'=>'[1-9][0-9]{0,9}'],methods:['GET'])]
    public function download(int $id,int $imageId,Request $request,WorkspaceVehicleImages $service): BinaryFileResponse{return $service->download($this->getUser(),$request,$id,$imageId);}
}
