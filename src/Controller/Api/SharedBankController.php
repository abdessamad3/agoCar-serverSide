<?php
declare(strict_types=1);
namespace App\Controller\Api;
use App\Service\WorkspaceSharedBanks;
use App\Service\WorkspaceSharedBankState;
use App\Service\WorkspaceSharedBankOpeningCorrections;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\{JsonResponse,Request};
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Security\Http\Attribute\IsGranted;

final class SharedBankController extends AbstractController
{
    private function response(array $data): JsonResponse { $r=$this->json($data);$r->headers->set('Cache-Control','private, no-store');return $r; }
    #[Route('/api/shared-bank-accounts',methods:['POST'])]
    public function create(Request $r,WorkspaceSharedBanks $s): JsonResponse { return $this->response($s->create($this->getUser(),$r)); }
    #[Route('/api/shared-bank-accounts',methods:['GET'])]
    public function listing(Request $r,WorkspaceSharedBanks $s): JsonResponse { return $this->response($s->listing($this->getUser(),$r)); }
    #[Route('/api/shared-bank-accounts/{id}',requirements:['id'=>'[1-9][0-9]{0,9}'],methods:['GET'])]
    public function show(int $id,Request $r,WorkspaceSharedBanks $s): JsonResponse { return $this->response($s->show($this->getUser(),$r,$id)); }
    #[Route('/api/shared-bank-accounts/{id}/entries',requirements:['id'=>'[1-9][0-9]{0,9}'],methods:['GET'])]
    public function entries(int $id,Request $r,WorkspaceSharedBanks $s): JsonResponse { return $this->response($s->entries($this->getUser(),$r,$id)); }
    #[Route('/api/shared-bank-accounts/{id}/archive',requirements:['id'=>'[1-9][0-9]{0,9}'],methods:['POST'])]
    public function archive(int $id,Request $r,WorkspaceSharedBankState $s): JsonResponse { return $this->response($s->record($this->getUser(),$r,$id,'archive')); }
    #[Route('/api/shared-bank-accounts/{id}/reactivate',requirements:['id'=>'[1-9][0-9]{0,9}'],methods:['POST'])]
    public function reactivate(int $id,Request $r,WorkspaceSharedBankState $s): JsonResponse { return $this->response($s->record($this->getUser(),$r,$id,'reactivate')); }
    #[Route('/api/shared-bank-accounts/{id}/state-history',requirements:['id'=>'[1-9][0-9]{0,9}'],methods:['GET'])]
    public function stateHistory(int $id,Request $r,WorkspaceSharedBankState $s): JsonResponse { return $this->response($s->history($this->getUser(),$r,$id)); }
    #[Route('/api/shared-bank-accounts/{id}/opening-corrections',requirements:['id'=>'[1-9][0-9]{0,9}'],methods:['POST'])]
    public function correctOpening(int $id,Request $r,WorkspaceSharedBankOpeningCorrections $s): JsonResponse { return $this->response($s->record($this->getUser(),$r,$id)); }
    #[Route('/api/shared-bank-accounts/{id}/opening-corrections',requirements:['id'=>'[1-9][0-9]{0,9}'],methods:['GET'])]
    public function openingHistory(int $id,Request $r,WorkspaceSharedBankOpeningCorrections $s): JsonResponse { return $this->response($s->history($this->getUser(),$r,$id)); }
    #[IsGranted('ROLE_PLATFORM_ADMIN')]
    #[Route('/api/platform/companies/{companyId}/shared-bank-accounts/{bankId}/members/{memberId}',requirements:['companyId'=>'[1-9][0-9]{0,9}','bankId'=>'[1-9][0-9]{0,9}','memberId'=>'[1-9][0-9]{0,9}'],methods:['PUT'])]
    public function provision(int $companyId,int $bankId,int $memberId,Request $r,WorkspaceSharedBanks $s): JsonResponse { return $this->response($s->provision($this->getUser(),$r,$companyId,$bankId,$memberId)); }
    #[IsGranted('ROLE_PLATFORM_ADMIN')]
    #[Route('/api/platform/companies/{companyId}/shared-bank-accounts/{bankId}/members/{memberId}',requirements:['companyId'=>'[1-9][0-9]{0,9}','bankId'=>'[1-9][0-9]{0,9}','memberId'=>'[1-9][0-9]{0,9}'],methods:['GET'])]
    public function access(int $companyId,int $bankId,int $memberId,WorkspaceSharedBanks $s): JsonResponse { return $this->response($s->accessConfiguration($this->getUser(),$companyId,$bankId,$memberId)); }
}
