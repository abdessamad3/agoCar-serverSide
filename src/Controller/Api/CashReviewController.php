<?php
declare(strict_types=1);
namespace App\Controller\Api;
use App\Service\WorkspaceCashReviews;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\{JsonResponse,Request};
use Symfony\Component\Routing\Attribute\Route;
#[Route('/api/financial-accounts/{id}',requirements:['id'=>'[1-9][0-9]{0,9}'])]
final class CashReviewController extends AbstractController
{
    private function response(array $d): JsonResponse{$r=$this->json($d);$r->headers->set('Cache-Control','private, no-store');return $r;}
    #[Route('/cash-review-preview',methods:['GET'])]
    public function preview(int $id,Request $r,WorkspaceCashReviews $s): JsonResponse{return $this->response($s->preview($this->getUser(),$r,$id));}
    #[Route('/cash-reviews',methods:['POST'])]
    public function record(int $id,Request $r,WorkspaceCashReviews $s): JsonResponse{return $this->response($s->record($this->getUser(),$r,$id));}
    #[Route('/cash-reviews',methods:['GET'])]
    public function listing(int $id,Request $r,WorkspaceCashReviews $s): JsonResponse{return $this->response($s->listing($this->getUser(),$r,$id));}
    #[Route('/cash-reviews/{reviewId}',requirements:['reviewId'=>'[1-9][0-9]{0,9}'],methods:['GET'])]
    public function detail(int $id,int $reviewId,Request $r,WorkspaceCashReviews $s): JsonResponse{return $this->response($s->listing($this->getUser(),$r,$id,$reviewId));}
}
