<?php
declare(strict_types=1);
namespace App\Controller\Api;
use App\Service\UploadLimits;
use App\Security\Workspace\WorkspaceRequestContext;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\{JsonResponse,Request};
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Security\Http\Attribute\IsGranted;
final class UploadLimitsController extends AbstractController
{
    private function response(array $d): JsonResponse{$r=$this->json($d);$r->headers->set('Cache-Control','private, no-store');return $r;}
    #[Route('/api/platform/upload-limits',methods:['GET'])]
    #[IsGranted('ROLE_PLATFORM_ADMIN')]
    public function platformRead(UploadLimits $s): JsonResponse{return $this->response($s->platformRead($this->getUser(),null));}
    #[Route('/api/platform/upload-limits',methods:['PUT'])]
    #[IsGranted('ROLE_PLATFORM_ADMIN')]
    public function platformUpdate(Request $r,UploadLimits $s): JsonResponse{return $this->response($s->platformUpdate($this->getUser(),null,$r));}
    #[Route('/api/platform/companies/{companyId}/upload-limits',requirements:['companyId'=>'[1-9][0-9]{0,9}'],methods:['GET'])]
    #[IsGranted('ROLE_PLATFORM_ADMIN')]
    public function companyRead(int $companyId,UploadLimits $s): JsonResponse{return $this->response($s->platformRead($this->getUser(),$companyId));}
    #[Route('/api/platform/companies/{companyId}/upload-limits',requirements:['companyId'=>'[1-9][0-9]{0,9}'],methods:['PUT'])]
    #[IsGranted('ROLE_PLATFORM_ADMIN')]
    public function companyUpdate(int $companyId,Request $r,UploadLimits $s): JsonResponse{return $this->response($s->platformUpdate($this->getUser(),$companyId,$r));}
    #[Route('/api/workspaces/upload-limits',methods:['GET'])]
    public function settings(Request $r,UploadLimits $s,WorkspaceRequestContext $context): JsonResponse{$a=$context->selectedAgency($this->getUser(),$r);$p=$s->effective($a->membership->getCompany());return $this->response(['maxImageBytes'=>$p['effectiveImageBytes'],'maxPdfBytes'=>$p['effectivePdfBytes']]);}
}
