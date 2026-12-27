<?php
declare(strict_types=1);
namespace App\Controller\Api;
use App\Service\WorkspaceExpenseVat;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\{JsonResponse,Request};
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Security\Http\Attribute\IsGranted;

final class ExpenseVatController extends AbstractController
{
    private function response(array $data): JsonResponse{$r=$this->json($data);$r->headers->set('Cache-Control','private, no-store');return $r;}
    #[Route('/api/expenses/vat-settings',methods:['GET'])]
    public function settings(Request $r,WorkspaceExpenseVat $s): JsonResponse{return $this->response($s->settings($this->getUser(),$r));}
    #[Route('/api/expenses/{id}/vat',requirements:['id'=>'[1-9][0-9]{0,9}'],methods:['GET'])]
    public function read(int $id,Request $r,WorkspaceExpenseVat $s): JsonResponse{return $this->response($s->read($this->getUser(),$r,$id));}
    #[Route('/api/expenses/{id}/vat',requirements:['id'=>'[1-9][0-9]{0,9}'],methods:['POST'])]
    public function record(int $id,Request $r,WorkspaceExpenseVat $s): JsonResponse{return $this->response($s->record($this->getUser(),$r,$id));}
    #[Route('/api/platform/companies/{companyId}/vat-policy',requirements:['companyId'=>'[1-9][0-9]{0,9}'],methods:['GET'])]
    #[IsGranted('ROLE_PLATFORM_ADMIN')]
    public function platformRead(int $companyId,WorkspaceExpenseVat $s): JsonResponse{return $this->response($s->platformRead($this->getUser(),$companyId));}
    #[Route('/api/platform/companies/{companyId}/vat-policy',requirements:['companyId'=>'[1-9][0-9]{0,9}'],methods:['PUT'])]
    #[IsGranted('ROLE_PLATFORM_ADMIN')]
    public function platformUpdate(int $companyId,Request $r,WorkspaceExpenseVat $s): JsonResponse{return $this->response($s->platformUpdate($this->getUser(),$companyId,$r));}
}
