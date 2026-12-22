<?php

declare(strict_types=1);
namespace App\Controller\Api;
use App\Service\WorkspaceCustomerCreditRefunds;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\{JsonResponse,Request,Response};
use Symfony\Component\Routing\Attribute\Route;

#[Route('/api/client/{clientId}/credits/{creditId}/refunds',requirements:['clientId'=>'[1-9][0-9]{0,9}','creditId'=>'[1-9][0-9]{0,9}','refundId'=>'[1-9][0-9]{0,9}'])]
final class CustomerCreditRefundController extends AbstractController
{
    private function response(array $data): JsonResponse {$r=$this->json($data);$r->headers->set('Cache-Control','private, no-store');return $r;}
    #[Route('',methods:['POST'])]
    public function record(int $clientId,int $creditId,Request $request,WorkspaceCustomerCreditRefunds $service): JsonResponse {return $this->response($service->record($this->getUser(),$request,$clientId,$creditId));}
    #[Route('',methods:['GET'])]
    public function listing(int $clientId,int $creditId,Request $request,WorkspaceCustomerCreditRefunds $service): JsonResponse {return $this->response($service->listing($this->getUser(),$request,$clientId,$creditId));}
    #[Route('/{refundId}/receipt',methods:['POST'])]
    public function printReceipt(int $clientId,int $creditId,int $refundId,Request $request,WorkspaceCustomerCreditRefunds $service): Response {$file=$service->printReceipt($this->getUser(),$request,$clientId,$creditId,$refundId);return new Response($file['pdf'],200,['Content-Type'=>'application/pdf','Content-Disposition'=>'attachment; filename="'.$file['filename'].'"','Cache-Control'=>'private, no-store','X-Content-Type-Options'=>'nosniff']);}
    #[Route('/{refundId}/receipt-history',methods:['GET'])]
    public function receiptHistory(int $clientId,int $creditId,int $refundId,Request $request,WorkspaceCustomerCreditRefunds $service): JsonResponse {return $this->response($service->receiptHistory($this->getUser(),$request,$clientId,$creditId,$refundId));}
}
