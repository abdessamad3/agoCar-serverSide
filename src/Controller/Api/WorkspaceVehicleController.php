<?php
declare(strict_types=1);
namespace App\Controller\Api;
use App\Service\WorkspaceVehicleWriter;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\{JsonResponse,Request};
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Security\Http\Attribute\IsGranted;

#[IsGranted('IS_AUTHENTICATED_FULLY')]
final class WorkspaceVehicleController extends AbstractController
{
    #[Route('/api/workspaces/vehicles',methods:['POST'])]
    public function create(Request $request,WorkspaceVehicleWriter $writer): JsonResponse
    {
        $vehicle=$writer->save($this->getUser(),$request);$response=$this->json(['id'=>$vehicle->getId(),'companyId'=>$vehicle->getBureau()->getCompany()->getId(),'agencyId'=>$vehicle->getBureau()->getId()],201);$response->headers->set('Cache-Control','private, no-store');return $response;
    }
    #[Route('/api/workspaces/vehicles/{id}',requirements:['id'=>'[1-9][0-9]{0,9}'],methods:['PUT'])]
    public function update(int $id,Request $request,WorkspaceVehicleWriter $writer): JsonResponse
    {
        $vehicle=$writer->save($this->getUser(),$request,$id);$response=$this->json(['id'=>$vehicle->getId()]);$response->headers->set('Cache-Control','private, no-store');return $response;
    }
}
