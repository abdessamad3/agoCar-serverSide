<?php
declare(strict_types=1);
namespace App\Controller\Api;
use App\Service\CompanyFileUsage;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\{JsonResponse,Request};
use Symfony\Component\HttpKernel\Exception\UnprocessableEntityHttpException;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Security\Http\Attribute\IsGranted;
final class CompanyStorageUsageController extends AbstractController
{
    private function response(array $d): JsonResponse{$r=$this->json($d);$r->headers->set('Cache-Control','private, no-store');return $r;}
    #[Route('/api/workspaces/storage-usage',methods:['GET'])]
    public function own(Request $r,CompanyFileUsage $s): JsonResponse{if($r->query->all()!==[])throw new UnprocessableEntityHttpException('Company storage usage uses the selected workspace.');return $this->response($s->own($this->getUser(),$r));}
    #[Route('/api/platform/companies/{companyId}/storage-usage',requirements:['companyId'=>'[1-9][0-9]{0,9}'],methods:['GET'])]
    #[IsGranted('ROLE_PLATFORM_ADMIN')]
    public function platform(int $companyId,Request $r,CompanyFileUsage $s): JsonResponse{if($r->query->all()!==[])throw new UnprocessableEntityHttpException('No storage paths or agency filters may be supplied.');return $this->response($s->platform($this->getUser(),$companyId));}
    #[Route('/api/platform/companies/{companyId}/storage-registry-audit',requirements:['companyId'=>'[1-9][0-9]{0,9}'],methods:['GET'])]
    #[IsGranted('ROLE_PLATFORM_ADMIN')]
    public function registryAudit(int $companyId,Request $r,\App\Service\PrivateFileRegistryAudit $s): JsonResponse{return $this->response($s->platform($this->getUser(),$companyId,$r));}

    #[Route('/api/platform/companies/{companyId}/storage-registry-backfill-preview',requirements:['companyId'=>'[1-9][0-9]{0,9}'],methods:['GET'])]
    #[IsGranted('ROLE_PLATFORM_ADMIN')]
    public function registryPreview(int $companyId,Request $r,\App\Service\PrivateFileRegistryBackfillPreview $s): JsonResponse{return $this->response($s->platform($this->getUser(),$companyId,$r));}

    #[Route('/api/platform/companies/{companyId}/storage-registry-backfill',requirements:['companyId'=>'[1-9][0-9]{0,9}'],methods:['POST'])]
    #[IsGranted('ROLE_PLATFORM_ADMIN')]
    public function registryBackfill(int $companyId,Request $r,\App\Service\PrivateFileRegistryBackfill $s): JsonResponse{return $this->response($s->platform($this->getUser(),$companyId,$r));}

}
