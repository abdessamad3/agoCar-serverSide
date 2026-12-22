<?php

declare(strict_types=1);
namespace App\Entity;
use Doctrine\ORM\Mapping as ORM;

/** Retained payment/allocation evidence; this is not yet a printable receipt document. */
#[ORM\Entity]
#[ORM\UniqueConstraint(name: 'uniq_rental_payment_request', columns: ['bureau_id', 'request_key'])]
class RentalPaymentReceipt
{
    #[ORM\Id, ORM\GeneratedValue, ORM\Column] private ?int $id = null;
    #[ORM\ManyToOne(targetEntity: Reservation::class)]
    #[ORM\JoinColumn(nullable: false, onDelete: 'RESTRICT')] private Reservation $reservation;
    #[ORM\OneToOne(targetEntity: Paiement::class)]
    #[ORM\JoinColumn(nullable: false, onDelete: 'RESTRICT')] private Paiement $payment;
    #[ORM\OneToOne(targetEntity: FinancialAccountEntry::class)]
    #[ORM\JoinColumn(nullable: false, onDelete: 'RESTRICT')] private FinancialAccountEntry $ledgerEntry;
    #[ORM\ManyToOne(targetEntity: FinancialAccount::class)]
    #[ORM\JoinColumn(nullable: false, onDelete: 'RESTRICT')] private FinancialAccount $account;
    #[ORM\ManyToOne(targetEntity: RentalPriceAcceptance::class)]
    #[ORM\JoinColumn(nullable: false, onDelete: 'RESTRICT')] private RentalPriceAcceptance $acceptedPrice;
    #[ORM\ManyToOne(targetEntity: RentalConfirmation::class)]
    #[ORM\JoinColumn(nullable: false, onDelete: 'RESTRICT')] private RentalConfirmation $confirmation;
    #[ORM\Column] private int $companyId;
    #[ORM\Column] private int $bureauId;
    #[ORM\Column] private int $clientId;
    #[ORM\Column] private int $vehicleId;
    #[ORM\Column] private int $actorUserId;
    #[ORM\Column] private int $sourceVersion;
    #[ORM\Column(length: 80)] private string $requestKey;
    #[ORM\Column(type: 'decimal', precision: 10, scale: 2)] private string $amount;
    #[ORM\Column(type: 'decimal', precision: 10, scale: 2)] private string $outstandingAfterPayment;
    #[ORM\Column(type: 'decimal', precision: 10, scale: 2)] private string $allocatedAmount;
    #[ORM\Column(options: ['default' => false])] private bool $retainExcessAsCredit = false;
    #[ORM\Column(type: 'datetime_immutable')] private \DateTimeImmutable $receivedAt;
    #[ORM\Column(type: 'datetime_immutable')] private \DateTimeImmutable $recordedAt;
    #[ORM\Column(length: 1000)] private string $reason;
    public function __construct(Reservation $r, Paiement $p, FinancialAccountEntry $entry, FinancialAccount $account, RentalPriceAcceptance $price, RentalConfirmation $confirmation, int $actor, array $data, string $remaining)
    {
        $this->reservation=$r;$this->payment=$p;$this->ledgerEntry=$entry;$this->account=$account;$this->acceptedPrice=$price;$this->confirmation=$confirmation;
        $this->companyId=$account->getCompanyId();$this->bureauId=$account->getBureau()->getId();$this->clientId=$r->getClient()->getId();$this->vehicleId=$r->getVoiture()->getId();$this->actorUserId=$actor;
        $this->sourceVersion=$data['expectedVersion'];$this->requestKey=$data['requestKey'];$this->amount=$data['amount'];$this->outstandingAfterPayment=$remaining;$this->allocatedAmount=$data['allocatedAmount']??$data['amount'];$this->retainExcessAsCredit=$data['retainExcessAsCredit']??false;
        $this->receivedAt=$data['receivedAt'];$this->recordedAt=new \DateTimeImmutable('now',new \DateTimeZone('UTC'));$this->reason=$data['reason'];
    }
    #[ORM\OneToOne(mappedBy:'receipt',targetEntity:RentalPaymentVoid::class)]
    private ?RentalPaymentVoid $void=null;
    #[ORM\OneToOne(targetEntity:RentalPaymentCorrection::class)]
    #[ORM\JoinColumn(nullable:true,onDelete:'RESTRICT')]
    private ?RentalPaymentCorrection $activeCorrection=null;
    public function getActiveCorrection(): ?RentalPaymentCorrection {return $this->activeCorrection;}
    public function recordCorrection(RentalPaymentCorrection $proof): void
    {
        $current=$this->activeCorrection?->getNewAmount()??$this->amount;
        if($proof->getId()===null||$proof->getReceiptId()!==$this->id||$proof->getPreviousId()!==$this->activeCorrection?->getId()||$proof->getOldAmount()!==$current||$proof->getNewAmount()===$current||\App\Service\WorkspacePricingMoney::cents($proof->getNewAmount(),false)<=0)throw new \LogicException('A persisted eligible payment correction is required.');
        $this->activeCorrection=$proof;
    }
    public function getVoid(): ?RentalPaymentVoid {return $this->void;}
    public function recordVoid(RentalPaymentVoid $void): void {if($this->void!==null)throw new \LogicException('Payment void evidence cannot be replaced.');$this->void=$void;}
    public function getPayment(): Paiement {return $this->payment;}
    public function getAccount(): FinancialAccount {return $this->account;}
    public function getId(): ?int {return $this->id;}
    public function getCompanyId(): int {return $this->companyId;}
    public function getBureauId(): int {return $this->bureauId;}
    public function getClientId(): int {return $this->clientId;}
    public function getRecordedAt(): \DateTimeImmutable {return $this->recordedAt;}
    public function getExcessAmount(): string {return \App\Service\WorkspacePricingMoney::format(\App\Service\WorkspacePricingMoney::cents($this->amount,false)-\App\Service\WorkspacePricingMoney::cents($this->allocatedAmount,false));}
    public function matches(int $reservationId, array $d): bool
    {
        return $this->reservation->getId()===$reservationId && $this->account->getId()===$d['accountId'] && $this->sourceVersion===$d['expectedVersion']
            && $this->retainExcessAsCredit===($d['retainExcessAsCredit']??false) && $this->requestKey===$d['requestKey'] && $this->amount===$d['amount'] && $this->receivedAt==$d['receivedAt'] && $this->reason===$d['reason'];
    }
    public function matchesSource(Reservation $r, int $company, int $agency): bool
    {
        return $this->reservation->getId()===$r->getId() && $this->companyId===$company && $this->bureauId===$agency && $this->clientId===$r->getClient()?->getId() && $this->vehicleId===$r->getVoiture()->getId();
    }
    public function data(): array
    {
        return ['id'=>$this->id,'reservationId'=>$this->reservation->getId(),'paymentId'=>$this->payment->getId(),'accountId'=>$this->account->getId(),'ledgerEntryId'=>$this->ledgerEntry->getId(),
            'activeCorrectionId'=>$this->activeCorrection?->getId(),'paymentStatus'=>$this->void!==null?'annulee':'payee','void'=>$this->void?->data(),'amount'=>$this->amount,'rentalAllocatedAmount'=>$this->allocatedAmount,'customerCreditAmount'=>$this->getExcessAmount(),'retainExcessAsCredit'=>$this->retainExcessAsCredit,'outstandingAfterPayment'=>$this->outstandingAfterPayment,'currency'=>'MAD','receivedAt'=>$this->receivedAt->format(DATE_ATOM),'recordedAt'=>$this->recordedAt->format(DATE_ATOM),
            'actorUserId'=>$this->actorUserId,'sourceVersion'=>$this->sourceVersion,'requestVersion'=>$this->sourceVersion+1,'acceptedPriceId'=>$this->acceptedPrice->getId(),'confirmationId'=>$this->confirmation->getId(),'reason'=>$this->reason];
    }
}
