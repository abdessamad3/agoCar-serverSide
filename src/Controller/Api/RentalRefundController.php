<?php

declare(strict_types=1);
namespace App\Controller\Api;
use App\Service\WorkspaceRentalRefunds;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\{JsonResponse,Request,Response};
use Symfony\Component\Routing\Attribute\Route;

#[Route('/api/reservation/{id}',requirements:['id'=>'[1-9][0-9]{0,9}'])]
final class RentalRefundController extends AbstractController
{
    private function response(array $data): JsonResponse{$r=$this->json($data);$r->headers->set('Cache-Control','private, no-store');return $r;}
    #[Route('/refunds',methods:['POST'])]
    public function record(int $id,Request $request,WorkspaceRentalRefunds $service): JsonResponse{return $this->response($service->record($this->getUser(),$request,$id));}
    #[Route('/refund-preview',methods:['GET'])]
    public function preview(int $id,Request $request,WorkspaceRentalRefunds $service): JsonResponse{return $this->response($service->preview($this->getUser(),$request,$id));}
    #[Route('/refund',methods:['GET'])]
    public function show(int $id,Request $request,WorkspaceRentalRefunds $service): JsonResponse{return $this->response($service->show($this->getUser(),$request,$id));}
    #[Route('/refund-receipt-history',methods:['GET'])]
    public function receiptHistory(int $id,Request $request,WorkspaceRentalRefunds $service): JsonResponse{return $this->response($service->receiptHistory($this->getUser(),$request,$id));}
    #[Route('/refund-receipt',methods:['POST'])]
    public function printReceipt(int $id,Request $request,WorkspaceRentalRefunds $service): Response
    {
        $file=$service->printReceipt($this->getUser(),$request,$id);return new Response($file['pdf'],200,['Content-Type'=>'application/pdf','Content-Disposition'=>'attachment; filename="'.$file['filename'].'"','Cache-Control'=>'private, no-store','X-Content-Type-Options'=>'nosniff']);
    }
}
