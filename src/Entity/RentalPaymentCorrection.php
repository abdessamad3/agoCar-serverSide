<?php

declare(strict_types=1);
namespace App\Entity;
use Doctrine\ORM\Mapping as ORM;

/** Immutable amount correction; original receipt and actual payment evidence stay retained. */
#[ORM\Entity(readOnly:true)]
#[ORM\UniqueConstraint(name:'uniq_payment_correction_request',columns:['bureau_id','request_key'])]
#[ORM\Index(name:'idx_payment_correction_receipt',columns:['receipt_id'])]
#[ORM\Index(name:'idx_payment_correction_rental',columns:['reservation_id'])]
#[ORM\Index(name:'idx_payment_correction_account',columns:['account_id'])]
#[ORM\UniqueConstraint(name:'uniq_cash_correction_receipt',columns:['cash_correction_id','receipt_id'])]
class RentalPaymentCorrection
{
    #[ORM\Id,ORM\GeneratedValue,ORM\Column] private ?int $id=null;
    #[ORM\ManyToOne(targetEntity:RentalPaymentReceipt::class)]
    #[ORM\JoinColumn(nullable:false,onDelete:'RESTRICT')] private RentalPaymentReceipt $receipt;
    #[ORM\OneToOne(targetEntity:self::class)]
    #[ORM\JoinColumn(nullable:true,onDelete:'RESTRICT')] private ?self $previousCorrection;
    #[ORM\ManyToOne(targetEntity:Reservation::class)]
    #[ORM\JoinColumn(nullable:false,onDelete:'RESTRICT')] private Reservation $reservation;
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
    #[ORM\Column(length:1000)] private string $reason;
    #[ORM\Column(type:'decimal',precision:10,scale:2)] private string $oldAmount;
    #[ORM\Column(type:'decimal',precision:10,scale:2)] private string $newAmount;
    #[ORM\Column(type:'decimal',precision:10,scale:2)] private string $adjustmentAmount;
    #[ORM\Column(type:'decimal',precision:10,scale:2)] private string $paidAfterCorrection;
    #[ORM\Column(type:'datetime_immutable')] private \DateTimeImmutable $recordedAt;
    #[ORM\ManyToOne(targetEntity:CashSettlementCorrection::class)]
    #[ORM\JoinColumn(nullable:true,onDelete:'RESTRICT')] private ?CashSettlementCorrection $cashCorrection=null;
    #[ORM\Column(type:'decimal',precision:10,scale:2,nullable:true)] private ?string $settlementPortion=null;
    public function __construct(Reservation $r,RentalPaymentReceipt $receipt,FinancialAccountEntry $entry,int $actor,array $d,string $oldAmount,string $paid,\DateTimeImmutable $at,?CashSettlementCorrection $cashCorrection=null,?string $portion=null)
    {
        $this->reservation=$r;$this->receipt=$receipt;$this->previousCorrection=$receipt->getActiveCorrection();$this->ledgerEntry=$entry;$this->account=$receipt->getAccount();$this->companyId=$receipt->getCompanyId();$this->bureauId=$receipt->getBureauId();$this->clientId=$r->getClient()->getId();$this->vehicleId=$r->getVoiture()->getId();$this->actorUserId=$actor;$this->sourceVersion=$d['expectedVersion'];$this->requestKey=$d['requestKey'];$this->reason=$d['reason'];$this->oldAmount=$oldAmount;$this->newAmount=$d['correctedAmount'];$this->adjustmentAmount=\App\Service\WorkspacePricingMoney::format(\App\Service\WorkspacePricingMoney::cents($this->newAmount,false)-\App\Service\WorkspacePricingMoney::cents($oldAmount,false));$this->paidAfterCorrection=$paid;$this->recordedAt=$at;
        if(($cashCorrection===null)!==($portion===null)||($portion!==null&&(\App\Service\WorkspacePricingMoney::cents($portion,false)<0||(\App\Service\WorkspacePricingMoney::cents($portion,false)===0&&!$cashCorrection->keepsSettlement()))))throw new \LogicException('A linked correction requires its explicitly allocated positive portion.');
        $this->cashCorrection=$cashCorrection;$this->settlementPortion=$portion;
    }
    public function getId(): ?int{return $this->id;}
    public function getReceiptId(): int{return $this->receipt->getId();}
    public function getPreviousId(): ?int{return $this->previousCorrection?->getId();}
    public function getOldAmount(): string{return $this->oldAmount;}
    public function getNewAmount(): string{return $this->newAmount;}
    public function matches(int $rental,int $receipt,array $d,int $company,int $agency): bool
    {
        return $this->reservation->getId()===$rental&&$this->receipt->getId()===$receipt&&$this->sourceVersion===$d['expectedVersion']&&$this->requestKey===$d['requestKey']&&$this->reason===$d['reason']&&$this->newAmount===$d['correctedAmount']&&$this->companyId===$company&&$this->bureauId===$agency;
    }
    public function data(): array
    {
        return ['id'=>$this->id,'receiptId'=>$this->receipt->getId(),'reservationId'=>$this->reservation->getId(),'previousCorrectionId'=>$this->previousCorrection?->getId(),'accountId'=>$this->account->getId(),'ledgerEntryId'=>$this->ledgerEntry->getId(),'oldAmount'=>$this->oldAmount,'newAmount'=>$this->newAmount,'adjustmentAmount'=>$this->adjustmentAmount,'paidAfterCorrection'=>$this->paidAfterCorrection,'actorUserId'=>$this->actorUserId,'reason'=>$this->reason,'recordedAt'=>$this->recordedAt->format(DATE_ATOM),'sourceVersion'=>$this->sourceVersion,'requestVersion'=>$this->sourceVersion+1,'newCashReceipt'=>'0.00','actualCustomerRefund'=>'0.00','correctionOnly'=>true,'currency'=>'MAD']+($this->cashCorrection!==null?['cashSettlementCorrectionId'=>$this->cashCorrection->getId(),'settlementPortion'=>$this->settlementPortion]:[]);
    }
}
