<?php

declare(strict_types=1);
namespace App\Controller\Api;
use App\Service\WorkspaceCancellationFeePayments;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\{JsonResponse,Request};
use Symfony\Component\Routing\Attribute\Route;

#[Route('/api/reservation/{id}/cancellation-fee-payments',requirements:['id'=>'[1-9][0-9]{0,9}'])]
final class CancellationFeePaymentController extends AbstractController
{
    private function response(array $d): JsonResponse{$r=$this->json($d);$r->headers->set('Cache-Control','private, no-store');return $r;}
    #[Route('',methods:['POST'])]
    public function record(int $id,Request $request,WorkspaceCancellationFeePayments $service): JsonResponse{return $this->response($service->record($this->getUser(),$request,$id));}
    #[Route('',methods:['GET'])]
    public function listing(int $id,Request $request,WorkspaceCancellationFeePayments $service): JsonResponse{return $this->response($service->listing($this->getUser(),$request,$id));}
}
