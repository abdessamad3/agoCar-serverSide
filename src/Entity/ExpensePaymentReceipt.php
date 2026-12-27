<?php
declare(strict_types=1);
namespace App\Entity;
use Doctrine\ORM\Mapping as ORM;

#[ORM\Entity(readOnly:true)]
#[ORM\UniqueConstraint(name:'uniq_expense_payment_request',columns:['bureau_id','request_key'])]
class ExpensePaymentReceipt
{
    #[ORM\Id,ORM\GeneratedValue,ORM\Column] private ?int $id=null;
    #[ORM\ManyToOne(targetEntity:WorkspaceExpenseRecord::class)]
    #[ORM\JoinColumn(nullable:false,onDelete:'RESTRICT')] private WorkspaceExpenseRecord $record;
    #[ORM\OneToOne(targetEntity:PaiementDepense::class)]
    #[ORM\JoinColumn(nullable:false,onDelete:'RESTRICT')] private PaiementDepense $payment;
    #[ORM\OneToOne(targetEntity:FinancialAccountEntry::class)]
    #[ORM\JoinColumn(nullable:false,onDelete:'RESTRICT')] private FinancialAccountEntry $entry;
    #[ORM\ManyToOne(targetEntity:FinancialAccount::class)]
    #[ORM\JoinColumn(nullable:false,onDelete:'RESTRICT')] private FinancialAccount $account;
    #[ORM\Column] private int $companyId;
    #[ORM\Column] private int $bureauId;
    #[ORM\Column] private int $actorUserId;
    #[ORM\Column] private int $sourceVersion;
    #[ORM\Column(length:80)] private string $requestKey;
    #[ORM\Column(length:1000)] private string $reason;
    #[ORM\Column(type:'decimal',precision:10,scale:2)] private string $amount;
    #[ORM\Column(type:'decimal',precision:10,scale:2)] private string $paidAfterPayment;
    #[ORM\Column(type:'datetime_immutable')] private \DateTimeImmutable $paidAt;
    #[ORM\Column(type:'datetime_immutable')] private \DateTimeImmutable $recordedAt;
    public function __construct(WorkspaceExpenseRecord $record,PaiementDepense $payment,FinancialAccountEntry $entry,FinancialAccount $account,int $actor,array $d,string $paidAfter)
    {
        $this->record=$record;$this->payment=$payment;$this->entry=$entry;$this->account=$account;$this->companyId=$account->getCompanyId();$this->bureauId=$account->getBureau()->getId();$this->actorUserId=$actor;$this->sourceVersion=$d['expectedVersion'];$this->requestKey=$d['requestKey'];$this->reason=$d['reason'];$this->amount=$d['amount'];$this->paidAfterPayment=$paidAfter;$this->paidAt=$d['paidAt'];$this->recordedAt=$payment->getCreeAu();
    }
    public function getId(): ?int{return $this->id;}
    public function getPaidAt(): \DateTimeImmutable{return $this->paidAt;}
    public function matches(int $expense,array $d,int $company,int $agency): bool{return $this->record->getExpense()->getId()===$expense&&$this->companyId===$company&&$this->bureauId===$agency&&$this->sourceVersion===$d['expectedVersion']&&$this->account->getId()===$d['accountId']&&$this->amount===$d['amount']&&$this->paidAt==$d['paidAt']&&$this->reason===$d['reason']&&$this->requestKey===$d['requestKey'];}
    public function data(): array{return ['id'=>$this->id,'expenseId'=>$this->record->getExpense()->getId(),'expenseRecordId'=>$this->record->getId(),'paymentId'=>$this->payment->getId(),'ledgerEntryId'=>$this->entry->getId(),'accountId'=>$this->account->getId(),'companyId'=>$this->companyId,'agencyId'=>$this->bureauId,'sourceVersion'=>$this->sourceVersion,'requestVersion'=>$this->sourceVersion+1,'amount'=>$this->amount,'paidAfterPayment'=>$this->paidAfterPayment,'paidAt'=>$this->paidAt->format(DATE_ATOM),'recordedAt'=>$this->recordedAt->format(DATE_ATOM),'actorUserId'=>$this->actorUserId,'reason'=>$this->reason,'newOperatingExpense'=>'0.00'];}
}
