<?php

declare(strict_types=1);
namespace App\Entity;
use Doctrine\ORM\Mapping as ORM;

/** Retained actual outgoing cash/bank refund of customer credit, separate from rental principal. */
#[ORM\Entity(readOnly:true)]
#[ORM\UniqueConstraint(name:'uniq_credit_refund_request',columns:['bureau_id','request_key'])]
#[ORM\Index(name:'idx_credit_refund_source',columns:['credit_id'])]
#[ORM\Index(name:'idx_credit_refund_account',columns:['account_id'])]
class CustomerCreditRefund
{
    #[ORM\Id,ORM\GeneratedValue,ORM\Column] private ?int $id=null;
    #[ORM\ManyToOne(targetEntity:CustomerCredit::class)]
    #[ORM\JoinColumn(nullable:false,onDelete:'RESTRICT')] private CustomerCredit $credit;
    #[ORM\OneToOne(targetEntity:Paiement::class)]
    #[ORM\JoinColumn(nullable:false,onDelete:'RESTRICT')] private Paiement $payment;
    #[ORM\OneToOne(targetEntity:FinancialAccountEntry::class)]
    #[ORM\JoinColumn(nullable:false,onDelete:'RESTRICT')] private FinancialAccountEntry $ledgerEntry;
    #[ORM\ManyToOne(targetEntity:FinancialAccount::class)]
    #[ORM\JoinColumn(nullable:false,onDelete:'RESTRICT')] private FinancialAccount $account;
    #[ORM\Column] private int $companyId;
    #[ORM\Column] private int $bureauId;
    #[ORM\Column] private int $clientId;
    #[ORM\Column] private int $actorUserId;
    #[ORM\Column] private int $creditVersion;
    #[ORM\Column(length:80)] private string $requestKey;
    #[ORM\Column(type:'decimal',precision:10,scale:2)] private string $amount;
    #[ORM\Column(type:'decimal',precision:10,scale:2)] private string $availableAfterRefund;
    #[ORM\Column(type:'datetime_immutable')] private \DateTimeImmutable $refundedAt;
    #[ORM\Column(type:'datetime_immutable')] private \DateTimeImmutable $recordedAt;
    #[ORM\Column(length:1000)] private string $reason;
    #[ORM\Column(length:80,unique:true)] private string $receiptNumber;
    #[ORM\Column(type:'json')] private array $receiptSnapshot;
    public function __construct(CustomerCredit $credit,Paiement $payment,FinancialAccountEntry $entry,FinancialAccount $account,int $actor,array $d,string $remaining,array $snapshot)
    {
        $this->credit=$credit;$this->payment=$payment;$this->ledgerEntry=$entry;$this->account=$account;$this->companyId=$credit->getCompanyId();$this->bureauId=$credit->getBureauId();$this->clientId=$credit->getClientId();$this->actorUserId=$actor;$this->creditVersion=$d['expectedCreditVersion'];$this->requestKey=$d['requestKey'];$this->amount=$d['amount'];$this->availableAfterRefund=$remaining;$this->refundedAt=$d['refundedAt'];$this->recordedAt=new \DateTimeImmutable('now',new \DateTimeZone('UTC'));$this->reason=$d['reason'];$this->receiptNumber=$snapshot['number'];$this->receiptSnapshot=$snapshot;
    }
    public function getId(): ?int{return $this->id;}
    public function getCreditId(): int{return $this->credit->getId();}
    public function getCreditVersion(): int{return $this->creditVersion;}
    public function getAmount(): string{return $this->amount;}
    public function getAvailableAfterRefund(): string{return $this->availableAfterRefund;}
    public function getReceiptSnapshot(): array{return $this->receiptSnapshot;}
    public function getReceiptNumber(): string{return $this->receiptNumber;}
    public function matches(CustomerCredit $credit,array $d): bool
    {
        return $credit->getId()===$this->credit->getId()&&$this->companyId===$credit->getCompanyId()&&$this->bureauId===$credit->getBureauId()&&$this->clientId===$credit->getClientId()&&$this->account->getId()===$d['accountId']&&$this->creditVersion===$d['expectedCreditVersion']&&$this->requestKey===$d['requestKey']&&$this->amount===$d['amount']&&$this->refundedAt==$d['refundedAt']&&$this->reason===$d['reason'];
    }
    public function data(): array
    {
        return ['id'=>$this->id,'creditId'=>$this->credit->getId(),'clientId'=>$this->clientId,'accountId'=>$this->account->getId(),'paymentId'=>$this->payment->getId(),'ledgerEntryId'=>$this->ledgerEntry->getId(),'amount'=>$this->amount,'availableAfterRefund'=>$this->availableAfterRefund,'currency'=>'MAD','sourceCreditVersion'=>$this->creditVersion,'creditVersion'=>$this->creditVersion+1,'actorUserId'=>$this->actorUserId,'reason'=>$this->reason,'refundedAt'=>$this->refundedAt->format(DATE_ATOM),'recordedAt'=>$this->recordedAt->format(DATE_ATOM),'cashRefundRecorded'=>true,'receiptNumber'=>$this->receiptNumber,'receiptReady'=>true,'newRentalIncome'=>'0.00'];
    }
}
