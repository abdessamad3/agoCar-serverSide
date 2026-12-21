<?php

declare(strict_types=1);
namespace App\Entity;
use Doctrine\ORM\Mapping as ORM;

/** One retained full actual refund of a paid cancellation. */
#[ORM\Entity(readOnly: true)]
#[ORM\UniqueConstraint(name:'uniq_rental_refund_request',columns:['bureau_id','request_key'])]
class RentalRefund
{
    #[ORM\Id,ORM\GeneratedValue,ORM\Column] private ?int $id=null;
    #[ORM\OneToOne(inversedBy:'refund',targetEntity:RentalCancellation::class)]
    #[ORM\JoinColumn(nullable:false,onDelete:'RESTRICT')] private RentalCancellation $cancellation;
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
    #[ORM\Column(type:'datetime_immutable')] private \DateTimeImmutable $refundedAt;
    #[ORM\Column(type:'datetime_immutable')] private \DateTimeImmutable $recordedAt;
    #[ORM\Column(length:1000)] private string $reason;
    #[ORM\Column(length:80,unique:true)] private string $receiptNumber;
    #[ORM\Column(type:'json')] private array $receiptSnapshot;
    public function __construct(RentalCancellation $cancel,Reservation $r,Paiement $p,FinancialAccountEntry $entry,FinancialAccount $account,int $actor,array $d,array $snapshot)
    {
        $this->cancellation=$cancel;$this->payment=$p;$this->ledgerEntry=$entry;$this->account=$account;$this->companyId=$account->getCompanyId();$this->bureauId=$account->getBureau()->getId();
        $this->clientId=$r->getClient()->getId();$this->vehicleId=$r->getVoiture()->getId();$this->actorUserId=$actor;$this->sourceVersion=$d['expectedVersion'];$this->requestKey=$d['requestKey'];
        $this->amount=$d['amount'];$this->refundedAt=$d['refundedAt'];$this->recordedAt=new \DateTimeImmutable('now',new \DateTimeZone('UTC'));$this->reason=$d['reason'];$this->receiptNumber=$snapshot['number'];$this->receiptSnapshot=$snapshot;
    }
    public function getId(): ?int{return $this->id;}
    public function getAmount(): string{return $this->amount;}
    public function getReceiptSnapshot(): array{return $this->receiptSnapshot;}
    public function getReceiptNumber(): string{return $this->receiptNumber;}
    public function matchesScope(int $company,int $agency): bool{return $this->companyId===$company&&$this->bureauId===$agency;}
    public function matchesSource(Reservation $r): bool{return $this->cancellation->getReservationId()===$r->getId()&&$this->clientId===$r->getClient()?->getId()&&$this->vehicleId===$r->getVoiture()->getId();}
    public function matches(array $d): bool
    {
        return $this->cancellation->getId()===$d['cancellationId']&&$this->account->getId()===$d['accountId']&&$this->sourceVersion===$d['expectedVersion']&&$this->requestKey===$d['requestKey']&&$this->amount===$d['amount']&&$this->refundedAt==$d['refundedAt']&&$this->reason===$d['reason'];
    }
    public function data(): array
    {
        return ['id'=>$this->id,'cancellationId'=>$this->cancellation->getId(),'reservationId'=>$this->cancellation->getReservationId(),'paymentId'=>$this->payment->getId(),'ledgerEntryId'=>$this->ledgerEntry->getId(),'accountId'=>$this->account->getId(),
            'amount'=>$this->amount,'currency'=>'MAD','refundedAt'=>$this->refundedAt->format(DATE_ATOM),'recordedAt'=>$this->recordedAt->format(DATE_ATOM),'actorUserId'=>$this->actorUserId,'reason'=>$this->reason,
            'sourceVersion'=>$this->sourceVersion,'requestVersion'=>$this->sourceVersion+1,'cashRefundRecorded'=>true,'remainingRefundDue'=>'0.00','receiptNumber'=>$this->receiptNumber,'receiptReady'=>true];
    }
}
