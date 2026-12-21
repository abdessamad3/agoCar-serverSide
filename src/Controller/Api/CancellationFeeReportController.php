<?php

declare(strict_types=1);
namespace App\Controller\Api;
use App\Service\WorkspaceCancellationFeeReport;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\{JsonResponse,Request};
use Symfony\Component\Routing\Attribute\Route;

final class CancellationFeeReportController extends AbstractController
{
    #[Route('/api/workspaces/cancellation-fees',methods:['GET'])]
    public function listing(Request $request,WorkspaceCancellationFeeReport $report): JsonResponse
    {
        $r=$this->json($report->listing($this->getUser(),$request));$r->headers->set('Cache-Control','private, no-store');return $r;
    }
}
