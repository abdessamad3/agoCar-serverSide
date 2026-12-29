<?php

declare(strict_types=1);
namespace App\Controller\Api;
use App\Service\WorkspaceCancellationFeeReport;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\{JsonResponse,Request,Response};
use Symfony\Component\Routing\Attribute\Route;

final class CancellationFeeReportController extends AbstractController
{
    #[Route('/api/workspaces/cancellation-fees',methods:['GET'])]
    public function listing(Request $request,WorkspaceCancellationFeeReport $report): JsonResponse
    {
        $r=$this->json($report->listing($this->getUser(),$request));$r->headers->set('Cache-Control','private, no-store');return $r;
    }
    #[Route('/api/workspaces/cancellation-fees/export',methods:['GET'])]
    public function export(Request $request,WorkspaceCancellationFeeReport $report,\App\Service\CancellationFeeReportDocument $document): Response
    {
        return new Response($document->render($report->listing($this->getUser(),$request,true)),200,['Content-Type'=>'application/pdf','Content-Disposition'=>'attachment; filename="cancellation-fees.pdf"','Cache-Control'=>'private, no-store','Vary'=>'Authorization, X-Company-ID, X-Agency-ID','X-Content-Type-Options'=>'nosniff']);
    }
    #[Route('/api/workspaces/cancellation-fees/export/excel',methods:['GET'])]
    public function exportExcel(Request $request,WorkspaceCancellationFeeReport $report,\App\Service\CancellationFeeReportSpreadsheet $document): Response
    {
        return new Response($document->render($report->listing($this->getUser(),$request,true)),200,['Content-Type'=>'application/vnd.ms-excel; charset=UTF-8','Content-Disposition'=>'attachment; filename="cancellation-fees.xml"','Cache-Control'=>'private, no-store','Vary'=>'Authorization, X-Company-ID, X-Agency-ID','X-Content-Type-Options'=>'nosniff']);
    }

}
