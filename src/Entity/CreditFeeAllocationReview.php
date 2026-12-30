<?php
declare(strict_types=1);
namespace App\Entity;
use Doctrine\ORM\Mapping as ORM;

/** Immutable recorded customer consent and authorized source-allocation review; no money. */
#[ORM\Entity(readOnly:true)]
#[ORM\UniqueConstraint(name:'uniq_credit_fee_review_key',columns:['company_id','bureau_id','request_key'])]
class CreditFeeAllocationReview
{
    #[ORM\Id,ORM\GeneratedValue,ORM\Column] private ?int $id=null;
    #[ORM\ManyToOne(targetEntity:Reservation::class)]
    #[ORM\JoinColumn(nullable:false,onDelete:'RESTRICT')] private Reservation $reservation;
    #[ORM\Column] private int $companyId;
    #[ORM\Column] private int $bureauId;
    #[ORM\Column] private int $clientId;
    #[ORM\Column] private int $actorUserId;
    #[ORM\Column] private int $sourceVersion;
    #[ORM\Column(length:80)] private string $requestKey;
    #[ORM\Column(length:1000)] private string $reason;
    #[ORM\Column] private bool $customerApproved=true;
    #[ORM\Column(type:'json')] private array $requestSnapshot;
    #[ORM\Column(type:'json')] private array $reviewedProposal;
    #[ORM\Column(type:'datetime_immutable')] private \DateTimeImmutable $recordedAt;
    public function __construct(Reservation $r,int $company,int $agency,int $actor,array $request,array $proposal)
    {
        if(($request['customerApproved']??null)!==true||($proposal['sourceAllocationComplete']??false)!==true||($proposal['reservationId']??null)!==$r->getId()||($proposal['requestVersion']??null)!==$r->getWorkspaceDraftVersion())throw new \LogicException('A current customer-approved source proposal is required.');
        $this->reservation=$r;$this->companyId=$company;$this->bureauId=$agency;$this->clientId=$r->getClient()->getId();$this->actorUserId=$actor;$this->sourceVersion=$proposal['requestVersion'];$this->requestKey=$request['requestKey'];$this->reason=$request['reason'];$this->requestSnapshot=$request;$this->reviewedProposal=$proposal;$this->recordedAt=new \DateTimeImmutable('now',new \DateTimeZone('UTC'));
    }
    public function requestSnapshot(): array{return $this->requestSnapshot;}
    public function proposal(): array{return $this->reviewedProposal;}
    public function matches(int $r,array $request,array $proposal): bool{return $this->reservation->getId()===$r&&\App\Service\JsonSnapshotEquality::same($this->requestSnapshot,$request)&&\App\Service\JsonSnapshotEquality::same($this->reviewedProposal,$proposal);}
    public function data(): array{return ['id'=>$this->id,'reservationId'=>$this->reservation->getId(),'companyId'=>$this->companyId,'agencyId'=>$this->bureauId,'clientId'=>$this->clientId,'actorUserId'=>$this->actorUserId,'sourceVersion'=>$this->sourceVersion,'customerApproved'=>$this->customerApproved,'reason'=>$this->reason,'reviewedProposal'=>$this->reviewedProposal,'recordedAt'=>$this->recordedAt->format(DATE_ATOM),'status'=>'review_recorded','executionAvailable'=>false,'newCashMovement'=>'0.00','cancellationRecorded'=>false,'creditRetentionRecorded'=>false];}
}
