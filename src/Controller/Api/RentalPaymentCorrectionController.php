<?php

declare(strict_types=1);
namespace App\Controller\Api;
use App\Service\WorkspaceRentalPaymentCorrections;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\{JsonResponse,Request};
use Symfony\Component\Routing\Attribute\Route;

#[Route('/api/reservation/{id}/payments/{receiptId}/corrections',requirements:['id'=>'[1-9][0-9]{0,9}','receiptId'=>'[1-9][0-9]{0,9}'])]
final class RentalPaymentCorrectionController extends AbstractController
{
    private function response(array $data): JsonResponse {$r=$this->json($data);$r->headers->set('Cache-Control','private, no-store');return $r;}
    #[Route('/excess/void',methods:['POST'])]
    public function voidExcess(int $id,int $receiptId,Request $request,\App\Service\WorkspaceExcessPaymentCorrections $service): JsonResponse {return $this->response($service->void($this->getUser(),$request,$id,$receiptId));}
    #[Route('/excess-void-preview',methods:['POST'])]
    public function voidExcessPreview(int $id,int $receiptId,Request $request,WorkspaceRentalPaymentCorrections $service): JsonResponse {return $this->response($service->excessPreview($this->getUser(),$request,$id,$receiptId,true));}
    #[Route('/excess',methods:['POST'])]
    public function recordExcess(int $id,int $receiptId,Request $request,\App\Service\WorkspaceExcessPaymentCorrections $service): JsonResponse {return $this->response($service->record($this->getUser(),$request,$id,$receiptId));}
    #[Route('/excess-preview',methods:['POST'])]
    public function excessPreview(int $id,int $receiptId,Request $request,WorkspaceRentalPaymentCorrections $service): JsonResponse {return $this->response($service->excessPreview($this->getUser(),$request,$id,$receiptId));}
    #[Route('',methods:['POST'])]
    public function record(int $id,int $receiptId,Request $request,WorkspaceRentalPaymentCorrections $service): JsonResponse {return $this->response($service->record($this->getUser(),$request,$id,$receiptId));}
    #[Route('/export/{format}',requirements:['format'=>'pdf|excel'],methods:['GET'])]
    public function exportHistory(int $id,int $receiptId,string $format,Request $request,WorkspaceRentalPaymentCorrections $service,\App\Service\ScopedTableDocument $document): \Symfony\Component\HttpFoundation\Response
    {
        $report=$service->exportHistory($this->getUser(),$request,$id,$receiptId);$extension=$format==='excel'?'xml':'pdf';
        return new \Symfony\Component\HttpFoundation\Response($document->render($report,$format),200,['Content-Type'=>$format==='excel'?'application/vnd.ms-excel; charset=UTF-8':'application/pdf','Content-Disposition'=>'attachment; filename="payment-'.$receiptId.'-corrections.'.$extension.'"','Cache-Control'=>'private, no-store','Vary'=>'Authorization, X-Company-ID, X-Agency-ID','X-Content-Type-Options'=>'nosniff']);
    }
    #[Route('',methods:['GET'])]
    public function listing(int $id,int $receiptId,Request $request,WorkspaceRentalPaymentCorrections $service): JsonResponse {return $this->response($service->listing($this->getUser(),$request,$id,$receiptId));}
}
