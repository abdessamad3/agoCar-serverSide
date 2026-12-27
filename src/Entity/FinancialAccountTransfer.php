<?php

declare(strict_types=1);
namespace App\Entity;

use Doctrine\ORM\Mapping as ORM;

#[ORM\Entity(readOnly: true)]
#[ORM\UniqueConstraint(name: 'uniq_account_transfer_request', columns: ['bureau_id', 'request_key'])]
class FinancialAccountTransfer
{
    #[ORM\Id, ORM\GeneratedValue, ORM\Column] private ?int $id = null;
    #[ORM\ManyToOne(targetEntity: FinancialAccount::class)]
    #[ORM\JoinColumn(nullable: false, onDelete: 'RESTRICT')] private FinancialAccount $sourceAccount;
    #[ORM\ManyToOne(targetEntity: FinancialAccount::class)]
    #[ORM\JoinColumn(nullable: false, onDelete: 'RESTRICT')] private FinancialAccount $targetAccount;
    #[ORM\OneToOne(targetEntity: FinancialAccountEntry::class)]
    #[ORM\JoinColumn(nullable: false, onDelete: 'RESTRICT')] private FinancialAccountEntry $outgoingEntry;
    #[ORM\OneToOne(targetEntity: FinancialAccountEntry::class)]
    #[ORM\JoinColumn(nullable: false, onDelete: 'RESTRICT')] private FinancialAccountEntry $incomingEntry;
    #[ORM\Column] private int $companyId;
    #[ORM\Column] private int $bureauId;
    #[ORM\Column] private int $actorUserId;
    #[ORM\Column(length: 80)] private string $requestKey;
    #[ORM\Column(length: 1000)] private string $reason;
    #[ORM\Column(type: 'decimal', precision: 10, scale: 2)] private string $amount;
    #[ORM\Column(type: 'datetime_immutable')] private \DateTimeImmutable $transferredAt;
    #[ORM\Column(type: 'datetime_immutable')] private \DateTimeImmutable $recordedAt;
    #[ORM\Column(type: 'decimal', precision: 10, scale: 2, options: ['default' => '0.00'])] private string $bankFeeAmount = '0.00';
    #[ORM\OneToOne(targetEntity: Depense::class)]
    #[ORM\JoinColumn(nullable: true, onDelete: 'RESTRICT')] private ?Depense $bankFeeExpense = null;
    #[ORM\OneToOne(targetEntity: PaiementDepense::class)]
    #[ORM\JoinColumn(nullable: true, onDelete: 'RESTRICT')] private ?PaiementDepense $bankFeePayment = null;
    #[ORM\OneToOne(targetEntity: FinancialAccountEntry::class)]
    #[ORM\JoinColumn(nullable: true, onDelete: 'RESTRICT')] private ?FinancialAccountEntry $bankFeeEntry = null;

    public function __construct(FinancialAccount $source, FinancialAccount $target, FinancialAccountEntry $outgoing, FinancialAccountEntry $incoming, int $actor, array $data, \DateTimeImmutable $at, ?Depense $feeExpense=null, ?PaiementDepense $feePayment=null, ?FinancialAccountEntry $feeEntry=null)
    {
        if ($source->getId() === $target->getId() || $source->getCompanyId() !== $target->getCompanyId() || $source->getBureau()->getId() !== $target->getBureau()->getId()) throw new \LogicException('Distinct accounts in the same agency are required.');
        $this->sourceAccount=$source;$this->targetAccount=$target;$this->outgoingEntry=$outgoing;$this->incomingEntry=$incoming;
        $this->companyId=$source->getCompanyId();$this->bureauId=$source->getBureau()->getId();$this->actorUserId=$actor;
        $this->requestKey=$data['requestKey'];$this->reason=$data['reason'];$this->amount=$data['amount'];$this->transferredAt=$data['transferredAt'];$this->recordedAt=$at;
        $this->bankFeeAmount=$data['bankFeeAmount']??'0.00';$this->bankFeeExpense=$feeExpense;$this->bankFeePayment=$feePayment;$this->bankFeeEntry=$feeEntry;
        if(($this->bankFeeAmount==='0.00')!==($feeExpense===null&&$feePayment===null&&$feeEntry===null)||($this->bankFeeAmount!=='0.00'&&($feeExpense===null||$feePayment===null||$feeEntry===null)))throw new \LogicException('Bank fees require their expense, payment and ledger evidence.');
    }
    public function getId(): ?int {return $this->id;}
    public function matches(array $d, int $company, int $agency): bool
    {
        return $this->companyId===$company && $this->bureauId===$agency && $this->requestKey===$d['requestKey']
            && $this->sourceAccount->getId()===$d['sourceAccountId'] && $this->targetAccount->getId()===$d['targetAccountId']
            && $this->amount===$d['amount'] && $this->bankFeeAmount===($d['bankFeeAmount']??'0.00') && $this->transferredAt==$d['transferredAt'] && $this->reason===$d['reason'];
    }
    public function data(): array
    {
        return ['id'=>$this->id,'companyId'=>$this->companyId,'agencyId'=>$this->bureauId,'sourceAccountId'=>$this->sourceAccount->getId(),'targetAccountId'=>$this->targetAccount->getId(),
            'outgoingEntryId'=>$this->outgoingEntry->getId(),'incomingEntryId'=>$this->incomingEntry->getId(),'amount'=>$this->amount,'currency'=>'MAD',
            'bankFeeAmount'=>$this->bankFeeAmount,'bankFeeExpenseId'=>$this->bankFeeExpense?->getId(),'bankFeePaymentId'=>$this->bankFeePayment?->getId(),'bankFeeEntryId'=>$this->bankFeeEntry?->getId(),
            'sourceDebitAmount'=>\App\Service\WorkspacePricingMoney::format(\App\Service\WorkspacePricingMoney::cents($this->amount)+\App\Service\WorkspacePricingMoney::cents($this->bankFeeAmount)),
            'bankFeeVatRecoverable'=>false,'bankFeeVatRecoverableAtRecording'=>false,
            'bankFeeVatClassificationPath'=>$this->bankFeeExpense?->getId()!==null?'/api/expenses/'.$this->bankFeeExpense->getId().'/vat':null,
            'transferredAt'=>$this->transferredAt->format(DATE_ATOM),'recordedAt'=>$this->recordedAt->format(DATE_ATOM),'actorUserId'=>$this->actorUserId,'reason'=>$this->reason,
            'confirmedActualTransfer'=>true,'newRentalIncome'=>'0.00','newCustomerPayment'=>'0.00','bankIntegration'=>false];
    }
}
