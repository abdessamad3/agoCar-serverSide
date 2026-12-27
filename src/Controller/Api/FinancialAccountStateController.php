<?php
declare(strict_types=1);
namespace App\Controller\Api;
use App\Service\WorkspaceFinancialAccountState;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\{JsonResponse,Request};
use Symfony\Component\Routing\Attribute\Route;
#[Route('/api/financial-accounts/{id}',requirements:['id'=>'[1-9][0-9]{0,9}'])]
final class FinancialAccountStateController extends AbstractController
{
    private function response(array $data): JsonResponse{$r=$this->json($data);$r->headers->set('Cache-Control','private, no-store');return $r;}
    #[Route('/archive',methods:['POST'])]
    public function archive(int $id,Request $r,WorkspaceFinancialAccountState $s): JsonResponse{return $this->response($s->record($this->getUser(),$r,$id,'archive'));}
    #[Route('/reactivate',methods:['POST'])]
    public function reactivate(int $id,Request $r,WorkspaceFinancialAccountState $s): JsonResponse{return $this->response($s->record($this->getUser(),$r,$id,'reactivate'));}
    #[Route('/state-history',methods:['GET'])]
    public function history(int $id,Request $r,WorkspaceFinancialAccountState $s): JsonResponse{return $this->response($s->history($this->getUser(),$r,$id));}
}
