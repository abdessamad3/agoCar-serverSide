<?php

declare(strict_types=1);
namespace App\Entity;

use Doctrine\ORM\Mapping as ORM;

/** Noncash settlement evidence; it is never a new Paiement or account entry. */
#[ORM\Entity(readOnly: true)]
#[ORM\UniqueConstraint(name: 'uniq_credit_use_request', columns: ['bureau_id', 'request_key'])]
#[ORM\Index(name: 'idx_credit_use_credit', columns: ['credit_id'])]
#[ORM\Index(name: 'idx_credit_use_rental', columns: ['reservation_id'])]
class CustomerCreditUse
{
    #[ORM\Id, ORM\GeneratedValue, ORM\Column] private ?int $id = null;
    #[ORM\ManyToOne(targetEntity: CustomerCredit::class)]
    #[ORM\JoinColumn(nullable: false, onDelete: 'RESTRICT')] private CustomerCredit $credit;
    #[ORM\ManyToOne(targetEntity: Reservation::class)]
    #[ORM\JoinColumn(nullable: false, onDelete: 'RESTRICT')] private Reservation $reservation;
    #[ORM\Column] private int $companyId;
    #[ORM\Column] private int $bureauId;
    #[ORM\Column] private int $clientId;
    #[ORM\Column] private int $vehicleId;
    #[ORM\Column] private int $actorUserId;
    #[ORM\Column] private int $sourceVersion;
    #[ORM\Column] private int $creditVersion;
    #[ORM\Column] private int $acceptedPriceId;
    #[ORM\Column] private int $confirmationId;
    #[ORM\Column(length: 80)] private string $requestKey;
    #[ORM\Column(type: 'decimal', precision: 10, scale: 2)] private string $amount;
    #[ORM\Column(type: 'decimal', precision: 10, scale: 2)] private string $availableAfterUse;
    #[ORM\Column(type: 'decimal', precision: 10, scale: 2)] private string $outstandingAfterUse;
    #[ORM\Column] private bool $customerApproved = true;
    #[ORM\Column(length: 1000)] private string $reason;
    #[ORM\Column(type: 'datetime_immutable')] private \DateTimeImmutable $recordedAt;

    public function __construct(CustomerCredit $credit, Reservation $r, RentalPriceAcceptance $price, RentalConfirmation $confirmation, int $actor, array $d, string $available, string $remaining)
    {
        $this->credit=$credit; $this->reservation=$r; $this->companyId=$credit->getCompanyId(); $this->bureauId=$credit->getBureauId(); $this->clientId=$r->getClient()->getId(); $this->vehicleId=$r->getVoiture()->getId(); $this->actorUserId=$actor;
        $this->sourceVersion=$d['expectedVersion']; $this->creditVersion=$d['expectedCreditVersion']; $this->acceptedPriceId=$price->getId(); $this->confirmationId=$confirmation->getId(); $this->requestKey=$d['requestKey']; $this->amount=$d['amount']; $this->reason=$d['reason'];
        $this->availableAfterUse=$available; $this->outstandingAfterUse=$remaining; $this->recordedAt=new \DateTimeImmutable('now',new \DateTimeZone('UTC'));
    }
    public function getId(): ?int {return $this->id;}
    public function getCreditId(): int {return $this->credit->getId();}
    public function getCreditVersion(): int {return $this->creditVersion;}
    public function getAmount(): string {return $this->amount;}
    public function getAvailableAfterUse(): string {return $this->availableAfterUse;}
    public function matches(int $r, array $d, int $company, int $agency): bool
    {
        return $this->reservation->getId()===$r && $this->companyId===$company && $this->bureauId===$agency && $this->credit->getId()===$d['creditId'] && $this->sourceVersion===$d['expectedVersion'] && $this->creditVersion===$d['expectedCreditVersion'] && $this->amount===$d['amount'] && $this->reason===$d['reason'] && $this->requestKey===$d['requestKey'];
    }
    public function data(): array
    {
        return ['id'=>$this->id,'creditId'=>$this->credit->getId(),'reservationId'=>$this->reservation->getId(),'amount'=>$this->amount,'availableAfterUse'=>$this->availableAfterUse,'outstandingAfterUse'=>$this->outstandingAfterUse,'currency'=>'MAD','customerApproved'=>$this->customerApproved,'actorUserId'=>$this->actorUserId,'reason'=>$this->reason,'recordedAt'=>$this->recordedAt->format(DATE_ATOM),'sourceVersion'=>$this->sourceVersion,'requestVersion'=>$this->sourceVersion+1,'sourceCreditVersion'=>$this->creditVersion,'creditVersion'=>$this->creditVersion+1,'acceptedPriceId'=>$this->acceptedPriceId,'confirmationId'=>$this->confirmationId,'newCashMovement'=>'0.00','newRentalIncome'=>'0.00'];
    }
}
