<?php

declare(strict_types=1);
namespace App\Entity;
use Doctrine\ORM\Mapping as ORM;

/** Retained full correction of a mistaken payment entry; no actual customer refund. */
#[ORM\Entity(readOnly:true)]
#[ORM\UniqueConstraint(name:'uniq_payment_void_request',columns:['bureau_id','request_key'])]
#[ORM\Index(name:'idx_payment_void_rental',columns:['reservation_id'])]
#[ORM\Index(name:'idx_payment_void_account',columns:['account_id'])]
class RentalPaymentVoid
{
    #[ORM\Id,ORM\GeneratedValue,ORM\Column] private ?int $id=null;
    #[ORM\OneToOne(inversedBy:'void',targetEntity:RentalPaymentReceipt::class)]
    #[ORM\JoinColumn(nullable:false,onDelete:'RESTRICT')] private RentalPaymentReceipt $receipt;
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
    #[ORM\Column(type:'decimal',precision:10,scale:2)] private string $amount;
    #[ORM\Column(type:'decimal',precision:10,scale:2)] private string $paidAfterVoid;
    #[ORM\Column(type:'datetime_immutable')] private \DateTimeImmutable $recordedAt;
    #[ORM\ManyToOne(targetEntity:CashSettlementCorrection::class)]
    #[ORM\JoinColumn(nullable:true,onDelete:'RESTRICT')] private ?CashSettlementCorrection $cashCorrection=null;
    #[ORM\ManyToOne(targetEntity:RentalPaymentCorrection::class)]
    #[ORM\JoinColumn(nullable:true,onDelete:'RESTRICT')] private ?RentalPaymentCorrection $sourceCorrection=null;
    #[ORM\Column(type:'decimal',precision:10,scale:2,nullable:true)] private ?string $settlementPortion=null;
    public function __construct(Reservation $r,RentalPaymentReceipt $receipt,FinancialAccountEntry $entry,FinancialAccount $account,int $actor,array $d,string $remaining,\DateTimeImmutable $at,?string $effectiveAmount=null,?CashSettlementCorrection $cashCorrection=null,?string $portion=null)
    {
        $this->reservation=$r;$this->receipt=$receipt;$this->ledgerEntry=$entry;$this->account=$account;$this->companyId=$account->getCompanyId();$this->bureauId=$account->getBureau()->getId();$this->clientId=$r->getClient()->getId();$this->vehicleId=$r->getVoiture()->getId();$this->actorUserId=$actor;$this->sourceVersion=$d['expectedVersion'];$this->requestKey=$d['requestKey'];$this->reason=$d['reason'];$this->amount=$effectiveAmount??$receipt->data()['amount'];$this->paidAfterVoid=$remaining;$this->recordedAt=$at;
        if(($cashCorrection===null)!==($portion===null)||($portion!==null&&(\App\Service\WorkspacePricingMoney::cents($portion,false)<0||(\App\Service\WorkspacePricingMoney::cents($portion,false)===0&&!$cashCorrection->keepsSettlement()))))throw new \LogicException('A linked void requires its explicitly allocated positive portion.');
        $this->cashCorrection=$cashCorrection;$this->settlementPortion=$portion;if($cashCorrection!==null)$this->sourceCorrection=$receipt->getActiveCorrection();
    }
    public function getId(): ?int{return $this->id;}
    public function matches(int $rental,int $receipt,array $d,int $company,int $agency): bool
    {
        return $this->reservation->getId()===$rental&&$this->receipt->getId()===$receipt&&$this->sourceVersion===$d['expectedVersion']&&$this->requestKey===$d['requestKey']&&$this->reason===$d['reason']&&$this->companyId===$company&&$this->bureauId===$agency;
    }
    public function data(): array
    {
        return ['id'=>$this->id,'receiptId'=>$this->receipt->getId(),'reservationId'=>$this->reservation->getId(),'accountId'=>$this->account->getId(),'ledgerEntryId'=>$this->ledgerEntry->getId(),'amount'=>$this->amount,'paidAfterVoid'=>$this->paidAfterVoid,'oldPaymentStatus'=>'payee','newPaymentStatus'=>'annulee','actorUserId'=>$this->actorUserId,'reason'=>$this->reason,'recordedAt'=>$this->recordedAt->format(DATE_ATOM),'sourceVersion'=>$this->sourceVersion,'requestVersion'=>$this->sourceVersion+1,'actualCustomerRefund'=>'0.00','correctionOnly'=>true,'currency'=>'MAD']+($this->cashCorrection!==null?['cashSettlementCorrectionId'=>$this->cashCorrection->getId(),'settlementPortion'=>$this->settlementPortion,'sourceCorrectionId'=>$this->sourceCorrection?->getId()]:[]);
    }
}
