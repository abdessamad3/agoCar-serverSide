<?php
declare(strict_types=1);
namespace App\Entity;
use Doctrine\ORM\Mapping as ORM;
#[ORM\Entity(readOnly:true)]
#[ORM\UniqueConstraint(name:'uniq_cash_settlement_request_key',columns:['bureau_id','request_key'])]
class CashSettlementRequest
{
    #[ORM\Id,ORM\GeneratedValue,ORM\Column] private ?int $id=null;
    #[ORM\ManyToOne(targetEntity:FinancialAccount::class)]
    #[ORM\JoinColumn(nullable:false,onDelete:'RESTRICT')] private FinancialAccount $account;
    #[ORM\OneToOne(targetEntity:CashReview::class)]
    #[ORM\JoinColumn(nullable:false,onDelete:'RESTRICT')] private CashReview $review;
    #[ORM\Column] private int $companyId;
    #[ORM\Column] private int $bureauId;
    #[ORM\Column] private int $actorUserId;
    #[ORM\Column] private int $reviewVersion;
    #[ORM\Column] private int $cutoffEntryId;
    #[ORM\Column(type:'decimal',precision:10,scale:2)] private string $amount;
    #[ORM\Column(length:80)] private string $requestKey;
    #[ORM\Column(length:1000)] private string $reason;
    #[ORM\Column(type:'datetime_immutable')] private \DateTimeImmutable $recordedAt;
    public function __construct(FinancialAccount $account,CashReview $review,int $actor,array $d,string $amount)
    {
        $this->account=$account;$this->review=$review;$this->companyId=$account->getCompanyId();$this->bureauId=$account->getBureau()->getId();$this->actorUserId=$actor;$this->reviewVersion=$d['expectedReviewVersion'];$this->cutoffEntryId=$d['expectedEntryId'];$this->amount=$amount;$this->requestKey=$d['requestKey'];$this->reason=$d['reason'];$this->recordedAt=new \DateTimeImmutable('now',new \DateTimeZone('UTC'));
    }
    public function getAccountId(): int{return $this->account->getId();}
    public function getAmount(): string{return $this->amount;}
    public function getId(): ?int{return $this->id;}
}
