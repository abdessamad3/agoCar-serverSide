<?php

declare(strict_types=1);
namespace App\Controller\Api;
use App\Service\WorkspaceRentalPaymentVoids;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\{JsonResponse,Request};
use Symfony\Component\Routing\Attribute\Route;

final class RentalPaymentVoidController extends AbstractController
{
    private function response(array $data): JsonResponse {$r=$this->json($data);$r->headers->set('Cache-Control','private, no-store');return $r;}
    #[Route('/api/reservation/{id}/payments/{receiptId}/void',requirements:['id'=>'[1-9][0-9]{0,9}','receiptId'=>'[1-9][0-9]{0,9}'],methods:['POST'])]
    public function record(int $id,int $receiptId,Request $request,WorkspaceRentalPaymentVoids $service): JsonResponse {return $this->response($service->record($this->getUser(),$request,$id,$receiptId));}
    #[Route('/api/reservation/{id}/payment-voids',requirements:['id'=>'[1-9][0-9]{0,9}'],methods:['GET'])]
    public function listing(int $id,Request $request,WorkspaceRentalPaymentVoids $service): JsonResponse {return $this->response($service->listing($this->getUser(),$request,$id));}
}
