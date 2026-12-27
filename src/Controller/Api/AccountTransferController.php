<?php

declare(strict_types=1);
namespace App\Controller\Api;
use App\Service\WorkspaceAccountTransfers;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\{JsonResponse,Request};
use Symfony\Component\Routing\Attribute\Route;

#[Route('/api/financial-accounts/transfers')]
final class AccountTransferController extends AbstractController
{
    private function response(array $data): JsonResponse {$r=$this->json($data);$r->headers->set('Cache-Control','private, no-store');return $r;}
    #[Route('',methods:['POST'])]
    public function record(Request $request,WorkspaceAccountTransfers $service): JsonResponse {return $this->response($service->record($this->getUser(),$request));}
    #[Route('',methods:['GET'])]
    public function listing(Request $request,WorkspaceAccountTransfers $service): JsonResponse {return $this->response($service->listing($this->getUser(),$request));}
    #[Route('/options',methods:['GET'])]
    public function options(Request $request,WorkspaceAccountTransfers $service): JsonResponse {return $this->response($service->options($this->getUser(),$request));}
}
