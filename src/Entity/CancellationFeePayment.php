<?php

declare(strict_types=1);
namespace App\Entity;
use Doctrine\ORM\Mapping as ORM;

/** Retained actual collection of an approved fee; separate from rental principal payments. */
#[ORM\Entity(readOnly:true)]
#[ORM\UniqueConstraint(name:'uniq_fee_payment_request',columns:['bureau_id','request_key'])]
class CancellationFeePayment
{
    #[ORM\Id,ORM\GeneratedValue,ORM\Column] private ?int $id=null;
    #[ORM\ManyToOne(targetEntity:RentalCancellationFeeDecision::class)]
    #[ORM\JoinColumn(nullable:false,onDelete:'RESTRICT')] private RentalCancellationFeeDecision $decision;
    #[ORM\OneToOne(targetEntity:Paiement::class)]
    #[ORM\JoinColumn(nullable:false,onDelete:'RESTRICT')] private Paiement $payment;
    #[ORM\OneToOne(targetEntity:FinancialAccountEntry::class)]
    #[ORM\JoinColumn(nullable:false,onDelete:'RESTRICT')] private FinancialAccountEntry $ledgerEntry;
    #[ORM\ManyToOne(targetEntity:FinancialAccount::class)]
    #[ORM\JoinColumn(nullable:false,onDelete:'RESTRICT')] private FinancialAccount $account;
    #[ORM\Column] private int $companyId;
    #[ORM\Column] private int $bureauId;
    #[ORM\Column] private int $clientId;
    #[ORM\Column] private int $vehicleId;
    #[ORM\Column] private int $actorUserId;
    #[ORM\Column] private int $sourceVersion;
    #[ORM\Column(length:80)] private string $requestKey;
    #[ORM\Column(type:'decimal',precision:10,scale:2)] private string $amount;
    #[ORM\Column(type:'decimal',precision:10,scale:2)] private string $outstandingAfterCollection;
    #[ORM\Column(type:'datetime_immutable')] private \DateTimeImmutable $receivedAt;
    #[ORM\Column(type:'datetime_immutable')] private \DateTimeImmutable $recordedAt;
    #[ORM\Column(length:1000)] private string $reason;
    public function __construct(RentalCancellationFeeDecision $decision,Reservation $r,Paiement $payment,FinancialAccountEntry $entry,FinancialAccount $account,int $actor,array $d,string $outstanding)
    {
        $this->decision=$decision;$this->payment=$payment;$this->ledgerEntry=$entry;$this->account=$account;$this->companyId=$account->getCompanyId();$this->bureauId=$account->getBureau()->getId();$this->clientId=$r->getClient()->getId();$this->vehicleId=$r->getVoiture()->getId();$this->actorUserId=$actor;
        $this->sourceVersion=$d['expectedVersion'];$this->requestKey=$d['requestKey'];$this->amount=$d['amount'];$this->outstandingAfterCollection=$outstanding;$this->receivedAt=$d['receivedAt'];$this->recordedAt=new \DateTimeImmutable('now',new \DateTimeZone('UTC'));$this->reason=$d['reason'];
    }
    public function getId(): ?int{return $this->id;}
    public function getDecisionId(): int{return $this->decision->getId();}
    public function getOutstandingAfterCollection(): string{return $this->outstandingAfterCollection;}
    public function getAmount(): string{return $this->amount;}
    public function matches(Reservation $r,array $d,int $company,int $agency): bool
    {
        return $this->companyId===$company&&$this->bureauId===$agency&&$this->clientId===$r->getClient()?->getId()&&$this->vehicleId===$r->getVoiture()->getId()&&$this->decision->getId()===$d['feeDecisionId']
            &&$this->sourceVersion===$d['expectedVersion']&&$this->requestKey===$d['requestKey']&&$this->account->getId()===$d['accountId']&&$this->amount===$d['amount']&&$this->receivedAt==$d['receivedAt']&&$this->reason===$d['reason'];
    }
    public function data(): array
    {
        return ['id'=>$this->id,'feeDecisionId'=>$this->decision->getId(),'paymentId'=>$this->payment->getId(),'ledgerEntryId'=>$this->ledgerEntry->getId(),'accountId'=>$this->account->getId(),
            'amount'=>$this->amount,'outstandingAfterCollection'=>$this->outstandingAfterCollection,'currency'=>'MAD','receivedAt'=>$this->receivedAt->format(DATE_ATOM),'recordedAt'=>$this->recordedAt->format(DATE_ATOM),'actorUserId'=>$this->actorUserId,'reason'=>$this->reason,
            'sourceVersion'=>$this->sourceVersion,'requestVersion'=>$this->sourceVersion+1,'newFeeIncome'=>'0.00'];
    }
}
