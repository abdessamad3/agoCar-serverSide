<?php
declare(strict_types=1);
namespace App\Controller\Api;
use App\Service\WorkspaceExpenseAttachments;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\{BinaryFileResponse,JsonResponse,Request};
use Symfony\Component\Routing\Attribute\Route;
#[Route('/api/expenses/{id}/attachments',requirements:['id'=>'[1-9][0-9]{0,9}'])]
final class ExpenseAttachmentController extends AbstractController
{
    private function response(array $d): JsonResponse{$r=$this->json($d);$r->headers->set('Cache-Control','private, no-store');return $r;}
    #[Route('',methods:['GET'])]
    public function listing(int $id,Request $r,WorkspaceExpenseAttachments $s): JsonResponse{return $this->response($s->listing($this->getUser(),$r,$id));}
    #[Route('',methods:['POST'])]
    public function upload(int $id,Request $r,WorkspaceExpenseAttachments $s): JsonResponse{return $this->response($s->upload($this->getUser(),$r,$id));}
    #[Route('/{attachmentId}/download',requirements:['attachmentId'=>'[1-9][0-9]{0,9}'],methods:['GET'])]
    public function download(int $id,int $attachmentId,Request $r,WorkspaceExpenseAttachments $s): BinaryFileResponse{return $s->download($this->getUser(),$r,$id,$attachmentId);}
}
