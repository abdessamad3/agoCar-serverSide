<?php
declare(strict_types=1);
namespace App\Entity;
use App\Service\WorkspacePricingMoney;
use Doctrine\ORM\Mapping as ORM;

/** Immutable correction of actual receipt excess; original receipt and credit stay intact. */
#[ORM\Entity(readOnly:true)]
#[ORM\UniqueConstraint(name:'uniq_excess_correction_key',columns:['company_id','bureau_id','request_key'])]
#[ORM\UniqueConstraint(name:'uniq_excess_correction_source',columns:['receipt_id','source_version'])]
class ExcessPaymentCorrection
{
    #[ORM\Id,ORM\GeneratedValue,ORM\Column] private ?int $id=null;
    #[ORM\ManyToOne(targetEntity:Reservation::class),ORM\JoinColumn(nullable:false,onDelete:'RESTRICT')] private Reservation $reservation;
    #[ORM\ManyToOne(targetEntity:RentalPaymentReceipt::class),ORM\JoinColumn(nullable:false,onDelete:'RESTRICT')] private RentalPaymentReceipt $receipt;
    #[ORM\ManyToOne(targetEntity:CustomerCredit::class),ORM\JoinColumn(nullable:false,onDelete:'RESTRICT')] private CustomerCredit $credit;
    #[ORM\ManyToOne(targetEntity:FinancialAccount::class),ORM\JoinColumn(nullable:false,onDelete:'RESTRICT')] private FinancialAccount $account;
    #[ORM\OneToOne(targetEntity:FinancialAccountEntry::class),ORM\JoinColumn(nullable:false,onDelete:'RESTRICT')] private FinancialAccountEntry $ledgerEntry;
    #[ORM\Column] private int $companyId;
    #[ORM\Column] private int $bureauId;
    #[ORM\Column] private int $clientId;
    #[ORM\Column] private int $actorUserId;
    #[ORM\Column] private int $sourceVersion;
    #[ORM\Column] private int $creditVersion;
    #[ORM\Column(length:80)] private string $requestKey;
    #[ORM\Column(length:1000)] private string $reason;
    #[ORM\Column(type:'decimal',precision:10,scale:2)] private string $oldAmount;
    #[ORM\Column(type:'decimal',precision:10,scale:2)] private string $newAmount;
    #[ORM\Column(type:'decimal',precision:10,scale:2)] private string $oldCreditAmount;
    #[ORM\Column(type:'decimal',precision:10,scale:2)] private string $newCreditAmount;
    #[ORM\Column(type:'decimal',precision:10,scale:2)] private string $adjustmentAmount;
    #[ORM\Column(type:'decimal',precision:10,scale:2)] private string $availableAfterCorrection;
    #[ORM\Column(type:'json')] private array $requestSnapshot;
    #[ORM\Column(type:'json')] private array $reviewedProposal;
    #[ORM\Column(type:'datetime_immutable')] private \DateTimeImmutable $recordedAt;
    public function __construct(Reservation $r,RentalPaymentReceipt $receipt,CustomerCredit $credit,FinancialAccountEntry $entry,int $actor,array $request,array $p,\DateTimeImmutable $at)
    {
        if($receipt->getId()!==$p['receiptId']||$r->getId()!==$p['reservationId']||$credit->getId()!==$p['creditId']||$credit->getCompanyId()!==$receipt->getCompanyId()||$credit->getBureauId()!==$receipt->getBureauId()||$credit->getClientId()!==$receipt->getClientId()||$credit->getUsageVersion()!==$request['expectedCreditVersion']||$p['issues']!==[]||$p['proposedAvailableCredit']===null)throw new \LogicException('A current supported excess correction proposal is required.');
        $this->reservation=$r;$this->receipt=$receipt;$this->credit=$credit;$this->account=$receipt->getAccount();$this->ledgerEntry=$entry;
        $this->companyId=$receipt->getCompanyId();$this->bureauId=$receipt->getBureauId();$this->clientId=$receipt->getClientId();$this->actorUserId=$actor;
        $this->sourceVersion=$request['expectedVersion'];$this->creditVersion=$request['expectedCreditVersion'];$this->requestKey=$request['requestKey'];$this->reason=$request['reason'];
        $this->oldAmount=$p['originalReceivedAmount'];$this->newAmount=$p['correctedReceivedAmount'];$this->oldCreditAmount=$p['originalCreditAmount'];$this->newCreditAmount=$p['proposedCreditAmount'];
        $this->adjustmentAmount=WorkspacePricingMoney::format(WorkspacePricingMoney::cents($this->newAmount,false)-WorkspacePricingMoney::cents($this->oldAmount,false));$this->availableAfterCorrection=$p['proposedAvailableCredit'];$this->requestSnapshot=$request;$this->reviewedProposal=$p;$this->recordedAt=$at;
    }
    public function getId(): ?int{return $this->id;}
    public function getCreditId(): int{return $this->credit->getId();}
    public function getCreditVersion(): int{return $this->creditVersion;}
    public function getOldCreditAmount(): string{return $this->oldCreditAmount;}
    public function getNewCreditAmount(): string{return $this->newCreditAmount;}
    public function getAvailableAfterCorrection(): string{return $this->availableAfterCorrection;}
    public function matches(int $rental,int $receipt,array $request): bool{return $this->reservation->getId()===$rental&&$this->receipt->getId()===$receipt&&\App\Service\JsonSnapshotEquality::same($this->requestSnapshot,$request);}
    public function data(): array{return ['operation'=>$this->requestSnapshot['operation']??'correct','id'=>$this->id,'reservationId'=>$this->reservation->getId(),'receiptId'=>$this->receipt->getId(),'creditId'=>$this->credit->getId(),'accountId'=>$this->account->getId(),'ledgerEntryId'=>$this->ledgerEntry->getId(),'sourceVersion'=>$this->sourceVersion,'requestVersion'=>$this->sourceVersion+1,'sourceCreditVersion'=>$this->creditVersion,'creditVersion'=>$this->creditVersion+1,'oldAmount'=>$this->oldAmount,'newAmount'=>$this->newAmount,'oldCreditAmount'=>$this->oldCreditAmount,'newCreditAmount'=>$this->newCreditAmount,'availableAfterCorrection'=>$this->availableAfterCorrection,'oldRentalAllocatedAmount'=>WorkspacePricingMoney::format(WorkspacePricingMoney::cents($this->oldAmount,false)-WorkspacePricingMoney::cents($this->oldCreditAmount,false)),'newRentalAllocatedAmount'=>WorkspacePricingMoney::format(WorkspacePricingMoney::cents($this->newAmount,false)-WorkspacePricingMoney::cents($this->newCreditAmount,false)),'rentalPaidAfterCorrection'=>$this->reviewedProposal['proposedRentalPaidAmount'],'rentalDebtAfterCorrection'=>$this->reviewedProposal['proposedRentalDebt'],'adjustmentAmount'=>$this->adjustmentAmount,'actorUserId'=>$this->actorUserId,'reason'=>$this->reason,'recordedAt'=>$this->recordedAt->format(DATE_ATOM),'correctionOnly'=>true,'newCashReceipt'=>'0.00','actualCustomerRefund'=>'0.00','currency'=>'MAD'];}
}
