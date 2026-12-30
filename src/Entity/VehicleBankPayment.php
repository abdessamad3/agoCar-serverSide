<?php
declare(strict_types=1);
namespace App\Entity;
use Doctrine\ORM\Mapping as ORM;

/** An actual manual early payout. Does not allocate future bank installments. */
#[ORM\Entity(readOnly:true)]
#[ORM\UniqueConstraint(name:'uniq_vehicle_bank_payment_key',columns:['company_id','bureau_id','request_key'])]
#[ORM\UniqueConstraint(name:'uniq_vehicle_bank_payment_sequence',columns:['financing_id','sequence_number'])]
class VehicleBankPayment
{
    #[ORM\Id,ORM\GeneratedValue,ORM\Column] private ?int $id=null;
    #[ORM\ManyToOne(targetEntity:VehicleBankFinancing::class),ORM\JoinColumn(nullable:false,onDelete:'RESTRICT')] private VehicleBankFinancing $financing;
    #[ORM\ManyToOne(targetEntity:VehicleBankScheduleVersion::class),ORM\JoinColumn(nullable:false,onDelete:'RESTRICT')] private VehicleBankScheduleVersion $sourceSchedule;
    #[ORM\ManyToOne(targetEntity:FinancialAccount::class),ORM\JoinColumn(nullable:false,onDelete:'RESTRICT')] private FinancialAccount $account;
    #[ORM\OneToOne(targetEntity:FinancialAccountEntry::class),ORM\JoinColumn(nullable:false,onDelete:'RESTRICT')] private FinancialAccountEntry $entry;
    #[ORM\Column] private int $companyId;
    #[ORM\Column] private int $bureauId;
    #[ORM\Column] private int $sequenceNumber;
    #[ORM\Column(nullable:true)] private ?int $installmentSequence=null;
    #[ORM\Column] private int $actorUserId;
    #[ORM\Column(length:80)] private string $requestKey;
    #[ORM\Column(length:1000)] private string $reason;
    #[ORM\Column(type:'decimal',precision:10,scale:2)] private string $amount;
    #[ORM\Column(type:'datetime_immutable')] private \DateTimeImmutable $paidAt;
    #[ORM\Column(type:'datetime_immutable')] private \DateTimeImmutable $recordedAt;
    #[ORM\Column(type:'json')] private array $reviewedProposal;
    public function __construct(VehicleBankFinancing $f,VehicleBankScheduleVersion $v,FinancialAccount $account,FinancialAccountEntry $entry,int $actor,int $sequence,array $d,\DateTimeImmutable $at)
    {
        if(!$v->matchesSource($f,$d['expectedScheduleVersion'])||$sequence<1||$account->getCompanyId()!==$f->getCompanyId()||$account->getBureau()->getId()!==$f->getAgencyId())throw new \LogicException('A scoped current financing payout is required.');
        $this->installmentSequence=$d['installmentSequence']??null;$this->financing=$f;$this->sourceSchedule=$v;$this->account=$account;$this->entry=$entry;$this->companyId=$f->getCompanyId();$this->bureauId=$f->getAgencyId();$this->sequenceNumber=$sequence;$this->actorUserId=$actor;$this->requestKey=$d['requestKey'];$this->reason=$d['reason'];$this->amount=$d['amount'];$this->paidAt=$d['paidAt'];$this->recordedAt=$at;$this->reviewedProposal=$d['reviewedProposal'];
    }
    public function getId(): ?int{return $this->id;}
    public function matches(int $id,array $d): bool{return $this->installmentSequence===($d['installmentSequence']??null)&&$this->financing->getId()===$id&&$this->sourceSchedule->data()['version']===$d['expectedScheduleVersion']&&$this->account->getId()===$d['accountId']&&$this->amount===$d['amount']&&$this->paidAt==$d['paidAt']&&$this->reason===$d['reason']&&$this->requestKey===$d['requestKey']&&\App\Service\JsonSnapshotEquality::same($this->reviewedProposal,$d['reviewedProposal']);}
    public function data(): array{return ['id'=>$this->id,'financingId'=>$this->financing->getId(),'sourceScheduleVersion'=>$this->sourceSchedule->data()['version'],'paymentSequence'=>$this->sequenceNumber,'companyId'=>$this->companyId,'agencyId'=>$this->bureauId,'accountId'=>$this->account->getId(),'ledgerEntryId'=>$this->entry->getId(),'amount'=>$this->amount,'paidAt'=>$this->paidAt->format(DATE_ATOM),'recordedAt'=>$this->recordedAt->format(DATE_ATOM),'actorUserId'=>$this->actorUserId,'reason'=>$this->reason,'remainingBankObligationAtPayment'=>$this->reviewedProposal['proposedRemainingBankObligation'],'paymentType'=>$this->installmentSequence===null?'early':'installment','installmentSequence'=>$this->installmentSequence,'paymentRecorded'=>true,'newCashMovement'=>\App\Service\WorkspacePricingMoney::format(-\App\Service\WorkspacePricingMoney::cents($this->amount,false)),'newOperatingExpense'=>'0.00','awaitingBankScheduleUpdate'=>true,'automaticInstallmentAllocation'=>false,'installmentsChanged'=>false,'financingClosed'=>false];}
}
