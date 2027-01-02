<?php
declare(strict_types=1);
namespace App\Controller\Api;
use App\Service\WorkspaceVehicleFinancingSchedule;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\{JsonResponse,Request};
use Symfony\Component\Routing\Attribute\Route;

final class VehicleFinancingScheduleController extends AbstractController
{
    #[Route('/api/workspaces/vehicle-financing/payment-sources',methods:['GET'])]
    public function paymentSources(Request $request,\App\Service\WorkspaceVehicleBankPayments $service): JsonResponse
    {
        $response=$this->json($service->sources($this->getUser(),$request));$response->headers->set('Cache-Control','private, no-store');return $response;
    }
    #[Route('/api/workspaces/vehicle-financing/{id}/payment-options',requirements:['id'=>'[1-9][0-9]{0,9}'],methods:['GET'])]
    public function paymentOptions(int $id,Request $request,\App\Service\WorkspaceVehicleBankPayments $service): JsonResponse
    {
        $response=$this->json($service->accountOptions($this->getUser(),$request,$id));$response->headers->set('Cache-Control','private, no-store');return $response;
    }
    #[Route('/api/workspaces/vehicle-financing/{id}/installment-payment-preview',requirements:['id'=>'[1-9][0-9]{0,9}'],methods:['POST'])]
    public function installmentPreview(int $id,Request $request,\App\Service\WorkspaceVehicleBankPayments $service): JsonResponse
    {
        $response=$this->json($service->preview($this->getUser(),$request,$id,true));$response->headers->set('Cache-Control','private, no-store');return $response;
    }
    #[Route('/api/workspaces/vehicle-financing/{id}/installment-payments',requirements:['id'=>'[1-9][0-9]{0,9}'],methods:['POST'])]
    public function installmentPayment(int $id,Request $request,\App\Service\WorkspaceVehicleBankPayments $service): JsonResponse
    {
        $response=$this->json($service->record($this->getUser(),$request,$id,true));$response->headers->set('Cache-Control','private, no-store');return $response;
    }
    #[Route('/api/workspaces/vehicle-financing/{id}/installments',requirements:['id'=>'[1-9][0-9]{0,9}'],methods:['GET'])]
    public function installments(int $id,Request $request,\App\Service\WorkspaceVehicleBankPayments $service): JsonResponse
    {
        $response=$this->json($service->installments($this->getUser(),$request,$id));$response->headers->set('Cache-Control','private, no-store');return $response;
    }

    #[Route('/api/workspaces/vehicle-financing/{id}/closure-preview',requirements:['id'=>'[1-9][0-9]{0,9}'],methods:['POST'])]
    public function previewClosure(int $id,Request $request,\App\Service\WorkspaceVehicleBankFinancing $service): JsonResponse
    {
        $response=$this->json($service->previewClosure($this->getUser(),$request,$id));$response->headers->set('Cache-Control','private, no-store');return $response;
    }
    #[Route('/api/workspaces/vehicle-financing/{id}/closure',requirements:['id'=>'[1-9][0-9]{0,9}'],methods:['POST'])]
    public function closeBankFinancing(int $id,Request $request,\App\Service\WorkspaceVehicleBankFinancing $service): JsonResponse
    {
        $response=$this->json($service->closeBankFinancing($this->getUser(),$request,$id));$response->headers->set('Cache-Control','private, no-store');return $response;
    }

    #[Route('/api/workspaces/vehicle-financing/{id}/payments',requirements:['id'=>'[1-9][0-9]{0,9}'],methods:['GET'])]
    public function payments(int $id,Request $request,\App\Service\WorkspaceVehicleBankPayments $service): JsonResponse
    {
        $response=$this->json($service->history($this->getUser(),$request,$id));$response->headers->set('Cache-Control','private, no-store');return $response;
    }
    #[Route('/api/workspaces/vehicle-financing/{id}/payments/{paymentId}',requirements:['id'=>'[1-9][0-9]{0,9}','paymentId'=>'[1-9][0-9]{0,9}'],methods:['GET'])]
    public function payment(int $id,int $paymentId,Request $request,\App\Service\WorkspaceVehicleBankPayments $service): JsonResponse
    {
        $response=$this->json($service->detail($this->getUser(),$request,$id,$paymentId));$response->headers->set('Cache-Control','private, no-store');return $response;
    }

    #[Route('/api/workspaces/vehicle-financing/{id}/early-payments',requirements:['id'=>'[1-9][0-9]{0,9}'],methods:['POST'])]
    public function earlyPayment(int $id,Request $request,\App\Service\WorkspaceVehicleBankPayments $service): JsonResponse
    {
        $response=$this->json($service->record($this->getUser(),$request,$id));$response->headers->set('Cache-Control','private, no-store');return $response;
    }

    #[Route('/api/workspaces/vehicle-financing/{id}/early-payment-preview',requirements:['id'=>'[1-9][0-9]{0,9}'],methods:['POST'])]
    public function earlyPaymentPreview(int $id,Request $request,\App\Service\WorkspaceVehicleBankPayments $service): JsonResponse
    {
        $response=$this->json($service->preview($this->getUser(),$request,$id));$response->headers->set('Cache-Control','private, no-store');return $response;
    }

    #[Route('/api/workspaces/vehicle-financing',methods:['GET'])]
    public function listing(Request $request,\App\Service\WorkspaceVehicleBankFinancing $service): JsonResponse
    {
        $response=$this->json($service->listing($this->getUser(),$request));$response->headers->set('Cache-Control','private, no-store');return $response;
    }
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
    #[Route('/api/workspaces/vehicle-financing/{id}/schedule-preview',requirements:['id'=>'[1-9][0-9]{0,9}'],methods:['POST'])]
    public function previewUpdate(int $id,Request $request,\App\Service\WorkspaceVehicleBankFinancing $service): JsonResponse
    {
        $response=$this->json($service->previewUpdate($this->getUser(),$request,$id));$response->headers->set('Cache-Control','private, no-store');return $response;
    }
    #[Route('/api/workspaces/vehicle-financing/{id}/schedule',requirements:['id'=>'[1-9][0-9]{0,9}'],methods:['POST'])]
    public function updateSchedule(int $id,Request $request,\App\Service\WorkspaceVehicleBankFinancing $service): JsonResponse
    {
        $response=$this->json($service->updateSchedule($this->getUser(),$request,$id));$response->headers->set('Cache-Control','private, no-store');return $response;
    }
    #[Route('/api/workspaces/vehicle-financing/{id}/schedule-history',requirements:['id'=>'[1-9][0-9]{0,9}'],methods:['GET'])]
    public function history(int $id,Request $request,\App\Service\WorkspaceVehicleBankFinancing $service): JsonResponse
    {
        $response=$this->json($service->history($this->getUser(),$request,$id));$response->headers->set('Cache-Control','private, no-store');return $response;
    }
    #[Route('/api/workspaces/vehicle-financing/{id}/schedule-history/{version}',requirements:['id'=>'[1-9][0-9]{0,9}', 'version'=>'[1-9][0-9]{0,9}'],methods:['GET'])]
    public function version(int $id,Request $request,\App\Service\WorkspaceVehicleBankFinancing $service,int $version): JsonResponse
    {
        $response=$this->json($service->version($this->getUser(),$request,$id, $version));$response->headers->set('Cache-Control','private, no-store');return $response;
    }
    #[Route('/api/workspaces/vehicle-financing/schedule-preview',methods:['POST'])]
    public function preview(Request $request,WorkspaceVehicleFinancingSchedule $service): JsonResponse
    {
        $response=$this->json($service->preview($this->getUser(),$request));$response->headers->set('Cache-Control','private, no-store');return $response;
    }
}
