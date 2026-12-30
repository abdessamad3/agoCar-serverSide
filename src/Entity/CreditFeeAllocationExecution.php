<?php
declare(strict_types=1);
namespace App\Entity;
use Doctrine\ORM\Mapping as ORM;

/** Immutable execution proof closing original credit uses; no cash posting. */
#[ORM\Entity(readOnly:true)]
#[ORM\UniqueConstraint(name:'uniq_credit_fee_execution_key',columns:['company_id','bureau_id','request_key'])]
class CreditFeeAllocationExecution
{
    #[ORM\Id,ORM\GeneratedValue,ORM\Column] private ?int $id=null;
    #[ORM\OneToOne(targetEntity:CreditFeeAllocationReview::class)]
    #[ORM\JoinColumn(nullable:false,onDelete:'RESTRICT')] private CreditFeeAllocationReview $review;
    #[ORM\OneToOne(targetEntity:RentalCancellation::class)]
    #[ORM\JoinColumn(nullable:false,onDelete:'RESTRICT')] private RentalCancellation $cancellation;
    #[ORM\OneToOne(targetEntity:Reservation::class)]
    #[ORM\JoinColumn(nullable:false,onDelete:'RESTRICT')] private Reservation $reservation;
    #[ORM\Column] private int $companyId;
    #[ORM\Column] private int $bureauId;
    #[ORM\Column] private int $clientId;
    #[ORM\Column] private int $actorUserId;
    #[ORM\Column] private int $sourceVersion;
    #[ORM\Column(length:80)] private string $requestKey;
    #[ORM\Column(length:1000)] private string $reason;
    #[ORM\Column(type:'json')] private array $reviewedSettlement;
    #[ORM\Column(type:'datetime_immutable')] private \DateTimeImmutable $recordedAt;
    public function __construct(CreditFeeAllocationReview $review,RentalCancellation $cancel,Reservation $r,int $actor,array $d,array $settlement)
    {
        $v=$review->data();if(!$v['customerApproved']||$v['reservationId']!==$r->getId()||$v['sourceVersion']!==$d['expectedVersion']||$cancel->getSourceVersion()!==$d['expectedVersion'])throw new \LogicException('A current immutable consent review and matching cancellation are required.');
        $this->review=$review;$this->cancellation=$cancel;$this->reservation=$r;$this->companyId=$v['companyId'];$this->bureauId=$v['agencyId'];$this->clientId=$v['clientId'];$this->actorUserId=$actor;$this->sourceVersion=$d['expectedVersion'];$this->requestKey=$d['requestKey'];$this->reason=$d['reason'];$this->reviewedSettlement=$settlement;$this->recordedAt=new \DateTimeImmutable('now',new \DateTimeZone('UTC'));
    }
    public function getId(): ?int{return $this->id;}
    public function getCompanyId(): int{return $this->companyId;}
    public function getBureauId(): int{return $this->bureauId;}
    public function getClientId(): int{return $this->clientId;}
    public function allocations(): array{return $this->reviewedSettlement['creditFeeAllocations'];}
    public function matches(int $r,array $d): bool{return $this->reservation->getId()===$r&&$this->review->data()['id']===$d['reviewId']&&$this->sourceVersion===$d['expectedVersion']&&$this->requestKey===$d['requestKey']&&$this->reason===$d['reason'];}
    public function data(): array{return ['id'=>$this->id,'reviewId'=>$this->review->data()['id'],'cancellationId'=>$this->cancellation->getId(),'reservationId'=>$this->reservation->getId(),'sourceVersion'=>$this->sourceVersion,'requestVersion'=>$this->sourceVersion+1,'actorUserId'=>$this->actorUserId,'retainedFromCredit'=>$this->reviewedSettlement['retainedFromCredit'],'feePendingReview'=>$this->reviewedSettlement['feeDifferencePendingReview'],'feeDebtPosted'=>false,'financialReviewRequired'=>$this->reviewedSettlement['feeDifferencePendingReview']!=='0.00'||$this->reviewedSettlement['amountToRefund']!=='0.00','retainedFromAdvance'=>$this->reviewedSettlement['retainedFromAdvance'],'amountToRefund'=>$this->reviewedSettlement['amountToRefund'],'restoredCreditAmount'=>$this->reviewedSettlement['creditRestorationAmount'],'recordedAt'=>$this->recordedAt->format(DATE_ATOM),'reason'=>$this->reason,'creditRetentionRecorded'=>true,'cancellationRecorded'=>true,'newCashMovement'=>'0.00'];}
}
