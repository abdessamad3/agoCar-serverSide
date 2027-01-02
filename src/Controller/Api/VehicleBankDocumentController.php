<?php
declare(strict_types=1);
namespace App\Controller\Api;
use App\Service\WorkspaceVehicleBankDocuments;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\{BinaryFileResponse,JsonResponse,Request};
use Symfony\Component\Routing\Attribute\Route;
final class VehicleBankDocumentController extends AbstractController
{
    #[Route('/api/workspaces/vehicle-financing/document-sources',methods:['GET'])]
    public function sources(Request $request,WorkspaceVehicleBankDocuments $service): JsonResponse{$r=$this->json($service->sources($this->getUser(),$request));$r->headers->set('Cache-Control','private, no-store');return $r;}
    #[Route('/api/workspaces/vehicle-financing/{id}/document-targets',requirements:['id'=>'[1-9][0-9]{0,9}'],methods:['GET'])]
    public function targets(int $id,Request $request,WorkspaceVehicleBankDocuments $service): JsonResponse{$r=$this->json($service->targets($this->getUser(),$request,$id));$r->headers->set('Cache-Control','private, no-store');return $r;}
    #[Route('/api/workspaces/vehicle-financing/{id}/documents',requirements:['id'=>'[1-9][0-9]{0,9}'],methods:['POST'])]
    public function upload(int $id,Request $request,WorkspaceVehicleBankDocuments $service): JsonResponse{$r=$this->json($service->upload($this->getUser(),$request,$id));$r->headers->set('Cache-Control','private, no-store');return $r;}
    #[Route('/api/workspaces/vehicle-financing/{id}/documents',requirements:['id'=>'[1-9][0-9]{0,9}'],methods:['GET'])]
    public function listing(int $id,Request $request,WorkspaceVehicleBankDocuments $service): JsonResponse{$r=$this->json($service->listing($this->getUser(),$request,$id));$r->headers->set('Cache-Control','private, no-store');return $r;}
    #[Route('/api/workspaces/vehicle-financing/{id}/documents/{documentId}/download',requirements:['id'=>'[1-9][0-9]{0,9}','documentId'=>'[1-9][0-9]{0,9}'],methods:['GET'])]
    public function download(int $id,int $documentId,Request $request,WorkspaceVehicleBankDocuments $service): BinaryFileResponse{return $service->download($this->getUser(),$request,$id,$documentId);}
}
