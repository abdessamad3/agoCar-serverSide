<?php
declare(strict_types=1);
namespace App\Entity;
use Doctrine\ORM\Mapping as ORM;

/** Immutable approval of a reviewed group of receipt errors and an optional related reversal. */
#[ORM\Entity(readOnly:true)]
#[ORM\UniqueConstraint(name:'uniq_cash_correction_key',columns:['bureau_id','request_key'])]
#[ORM\UniqueConstraint(name:'uniq_cash_correction_version',columns:['settlement_id','source_version'])]
class CashSettlementCorrection
{
    #[ORM\Id,ORM\GeneratedValue,ORM\Column] private ?int $id=null;
    #[ORM\ManyToOne(targetEntity:CashSettlementRequest::class)]
    #[ORM\JoinColumn(nullable:false,onDelete:'RESTRICT')] private CashSettlementRequest $settlement;
    #[ORM\ManyToOne(targetEntity:FinancialAccount::class)]
    #[ORM\JoinColumn(nullable:false,onDelete:'RESTRICT')] private FinancialAccount $account;
    #[ORM\OneToOne(targetEntity:FinancialAccountEntry::class)]
    #[ORM\JoinColumn(nullable:true,onDelete:'RESTRICT')] private ?FinancialAccountEntry $entry;
    #[ORM\Column] private int $companyId;
    #[ORM\Column] private int $bureauId;
    #[ORM\Column] private int $actorUserId;
    #[ORM\Column] private int $sourceVersion;
    #[ORM\Column(length:80)] private string $requestKey;
    #[ORM\Column(length:1000)] private string $reason;
    #[ORM\Column(type:'json')] private array $reviewedPlan;
    #[ORM\Column(type:'datetime_immutable')] private \DateTimeImmutable $recordedAt;
    public function __construct(CashSettlementRequest $settlement,FinancialAccount $account,?FinancialAccountEntry $entry,int $actor,array $d,array $plan,\DateTimeImmutable $at)
    {
        if(($entry===null)!==($plan['settlementReversal']==='0.00'))throw new \LogicException('A nonzero reversal needs exactly one posting; a zero reversal needs none.');
        $this->settlement=$settlement;$this->account=$account;$this->entry=$entry;$this->companyId=$account->getCompanyId();$this->bureauId=$account->getBureau()->getId();$this->actorUserId=$actor;$this->sourceVersion=$plan['correctionVersion'];$this->requestKey=$d['requestKey'];$this->reason=$d['reason'];$this->reviewedPlan=$plan;$this->recordedAt=$at;
    }
    public function keepsSettlement(): bool{return ($this->reviewedPlan['settlementEffect']??null)==='keep_settlement';}
    public function getId(): ?int{return $this->id;}
}
