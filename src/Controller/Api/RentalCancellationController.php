<?php

declare(strict_types=1);
namespace App\Controller\Api;
use App\Service\WorkspaceRentalCancellation;
use App\Service\WorkspaceCancellationFeeDecision;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\Routing\Attribute\Route;

final class RentalCancellationController extends AbstractController
{
    #[Route('/api/reservation/{id}/credit-fee-allocation-executions/{executionId}',requirements:['id'=>'[1-9][0-9]{0,9}','executionId'=>'[1-9][0-9]{0,9}'],methods:['GET'])]
    public function feeAllocationExecution(int $id,int $executionId,Request $request,\App\Service\WorkspaceCreditFeeExecutions $service): JsonResponse
    {
        $r=$this->json($service->show($this->getUser(),$request,$id,$executionId));$r->headers->set('Cache-Control','private, no-store');return $r;
    }
    #[Route('/api/reservation/{id}/credit-fee-allocation-executions',requirements:['id'=>'[1-9][0-9]{0,9}'],methods:['POST'])]
    public function executeFeeAllocation(int $id,Request $request,\App\Service\WorkspaceCreditFeeExecutions $service): JsonResponse
    {
        $r=$this->json($service->execute($this->getUser(),$request,$id));$r->headers->set('Cache-Control','private, no-store');return $r;
    }
    #[Route('/api/reservation/{id}/credit-fee-allocation-reviews',requirements:['id'=>'[1-9][0-9]{0,9}'],methods:['GET'])]
    public function feeAllocationReviews(int $id,Request $request,\App\Service\WorkspaceCreditFeeAllocationReviews $service): JsonResponse
    {
        $r=$this->json($service->listing($this->getUser(),$request,$id));$r->headers->set('Cache-Control','private, no-store');return $r;
    }
    #[Route('/api/reservation/{id}/credit-fee-allocation-reviews/{reviewId}',requirements:['id'=>'[1-9][0-9]{0,9}','reviewId'=>'[1-9][0-9]{0,9}'],methods:['GET'])]
    public function feeAllocationReview(int $id,int $reviewId,Request $request,\App\Service\WorkspaceCreditFeeAllocationReviews $service): JsonResponse
    {
        $r=$this->json($service->listing($this->getUser(),$request,$id,$reviewId));$r->headers->set('Cache-Control','private, no-store');return $r;
    }
    #[Route('/api/reservation/{id}/credit-fee-allocation-reviews',requirements:['id'=>'[1-9][0-9]{0,9}'],methods:['POST'])]
    public function recordFeeAllocationReview(int $id,Request $request,\App\Service\WorkspaceCreditFeeAllocationReviews $service): JsonResponse
    {
        $r=$this->json($service->record($this->getUser(),$request,$id));$r->headers->set('Cache-Control','private, no-store');return $r;
    }
    #[Route('/api/reservation/{id}/credit-fee-allocation-preview',requirements:['id'=>'[1-9][0-9]{0,9}'],methods:['POST'])]
    public function feeAllocationPreview(int $id,Request $request,WorkspaceRentalCancellation $service): JsonResponse
    {
        $r=$this->json($service->feeAllocationPreview($this->getUser(),$request,$id));$r->headers->set('Cache-Control','private, no-store');return $r;
    }
    #[Route('/api/reservation/{id}/paid-cancellation-preview', requirements: ['id' => '[1-9][0-9]{0,9}'], methods: ['POST'])]
    public function paidPreview(int $id, Request $request, WorkspaceRentalCancellation $service): JsonResponse
    {
        $r = $this->json($service->paidPreview($this->getUser(), $request, $id)); $r->headers->set('Cache-Control', 'private, no-store'); return $r;
    }
    #[Route('/api/reservation/{id}/cancel-paid', requirements: ['id' => '[1-9][0-9]{0,9}'], methods: ['POST'])]
    public function cancelPaid(int $id, Request $request, WorkspaceRentalCancellation $service): JsonResponse
    {
        $r = $this->json($service->cancelPaid($this->getUser(), $request, $id)); $r->headers->set('Cache-Control', 'private, no-store'); return $r;
    }
    #[Route('/api/reservation/{id}/cancellation-fee-decision', requirements: ['id' => '[1-9][0-9]{0,9}'], methods: ['POST'])]
    public function decideFee(int $id, Request $request, WorkspaceCancellationFeeDecision $service): JsonResponse
    {
        $r = $this->json($service->decide($this->getUser(), $request, $id)); $r->headers->set('Cache-Control', 'private, no-store'); return $r;
    }
    #[Route('/api/reservation/{id}/cancellation-preview', requirements: ['id' => '[1-9][0-9]{0,9}'], methods: ['POST'])]
    public function preview(int $id, Request $request, WorkspaceRentalCancellation $service): JsonResponse
    {
        $r = $this->json($service->preview($this->getUser(), $request, $id)); $r->headers->set('Cache-Control', 'private, no-store'); return $r;
    }
    #[Route('/api/reservation/{id}/cancel', requirements: ['id' => '[1-9][0-9]{0,9}'], methods: ['POST'])]
    public function cancel(int $id, Request $request, WorkspaceRentalCancellation $service): JsonResponse
    {
        $r = $this->json($service->cancel($this->getUser(), $request, $id)); $r->headers->set('Cache-Control', 'private, no-store'); return $r;
    }
}
