<?php
declare(strict_types=1);
namespace App\Controller\Api;
use App\Service\WorkspaceCashSettlements;
use App\Service\WorkspaceCashCorrectionPreview;
use App\Service\WorkspaceCashCorrections;
use App\Service\CashCorrectionHistoryDocument;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\{JsonResponse,Request,Response};
use Symfony\Component\Routing\Attribute\Route;
#[Route('/api/financial-accounts/{id}/cash-settlements',requirements:['id'=>'[1-9][0-9]{0,9}'])]
final class CashSettlementController extends AbstractController
{
    private function response(array $d): JsonResponse{$r=$this->json($d);$r->headers->set('Cache-Control','private, no-store');return $r;}
    #[Route('',methods:['POST'])]
    public function record(int $id,Request $r,WorkspaceCashSettlements $s): JsonResponse{return $this->response($s->record($this->getUser(),$r,$id));}
    #[Route('',methods:['GET'])]
    public function listing(int $id,Request $r,WorkspaceCashSettlements $s): JsonResponse{return $this->response($s->listing($this->getUser(),$r,$id));}
    #[Route('/{settlementId}',requirements:['settlementId'=>'[1-9][0-9]{0,9}'],methods:['GET'])]
    public function detail(int $id,int $settlementId,Request $r,WorkspaceCashSettlements $s): JsonResponse{return $this->response($s->listing($this->getUser(),$r,$id,$settlementId));}
    #[Route('/{settlementId}/reject',requirements:['settlementId'=>'[1-9][0-9]{0,9}'],methods:['POST'])]
    public function reject(int $id,int $settlementId,Request $r,WorkspaceCashSettlements $s): JsonResponse{return $this->response($s->reject($this->getUser(),$r,$id,$settlementId));}    #[Route('/{settlementId}/approve',requirements:['settlementId'=>'[1-9][0-9]{0,9}'],methods:['POST'])]
    public function approve(int $id,int $settlementId,Request $r,WorkspaceCashSettlements $s): JsonResponse{return $this->response($s->approve($this->getUser(),$r,$id,$settlementId));}

    #[Route('/{settlementId}/payment-correction-preview',requirements:['settlementId'=>'[1-9][0-9]{0,9}'],methods:['POST'])]
    public function correctionPreview(int $id,int $settlementId,Request $r,WorkspaceCashCorrectionPreview $s): JsonResponse{return $this->response($s->preview($this->getUser(),$r,$id,$settlementId));}
    #[Route('/{settlementId}/payment-corrections',requirements:['settlementId'=>'[1-9][0-9]{0,9}'],methods:['POST'])]
    public function correctPayments(int $id,int $settlementId,Request $r,WorkspaceCashCorrections $s): JsonResponse{return $this->response($s->record($this->getUser(),$r,$id,$settlementId));}
    #[Route('/corrections',methods:['GET'])]
    public function corrections(int $id,Request $r,WorkspaceCashSettlements $s): JsonResponse{return $this->response($s->correctionHistory($this->getUser(),$r,$id));}
    #[Route('/corrections/export',methods:['GET'])]
    public function exportCorrections(int $id,Request $r,WorkspaceCashSettlements $s,CashCorrectionHistoryDocument $document): Response
    {
        $report=$s->correctionHistory($this->getUser(),$r,$id,true);
        return new Response($document->render($report),200,['Content-Type'=>'application/pdf','Content-Disposition'=>'attachment; filename="cash-corrections-'.$id.'.pdf"','Cache-Control'=>'private, no-store','Vary'=>'Authorization, X-Company-ID, X-Agency-ID','X-Content-Type-Options'=>'nosniff']);
    }
    #[Route('/corrections/export/excel',methods:['GET'])]
    public function exportCorrectionSpreadsheet(int $id,Request $r,WorkspaceCashSettlements $s,\App\Service\CashCorrectionHistorySpreadsheet $document): Response
    {
        $report=$s->correctionHistory($this->getUser(),$r,$id,true);
        return new Response($document->render($report),200,['Content-Type'=>'application/vnd.ms-excel; charset=UTF-8','Content-Disposition'=>'attachment; filename="cash-corrections-'.$id.'.xml"','Cache-Control'=>'private, no-store','Vary'=>'Authorization, X-Company-ID, X-Agency-ID','X-Content-Type-Options'=>'nosniff']);
    }

}
