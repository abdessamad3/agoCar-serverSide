<?php
declare(strict_types=1);
namespace App\Entity;
use Doctrine\ORM\Mapping as ORM;
#[ORM\Entity(readOnly:true)]
#[ORM\UniqueConstraint(name:'uniq_cash_settlement_decision_key',columns:['bureau_id','request_key'])]
class CashSettlementDecision
{
    #[ORM\Id,ORM\GeneratedValue,ORM\Column] private ?int $id=null;
    #[ORM\OneToOne(targetEntity:CashSettlementRequest::class)]
    #[ORM\JoinColumn(nullable:false,onDelete:'RESTRICT')] private CashSettlementRequest $request;
    #[ORM\Column] private int $companyId;
    #[ORM\Column] private int $bureauId;
    #[ORM\Column] private int $actorUserId;
    #[ORM\Column] private int $sourceVersion;
    #[ORM\Column(length:12)] private string $outcome='reject';
    #[ORM\Column(length:80)] private string $requestKey;
    #[ORM\Column(length:1000)] private string $reason;
    #[ORM\Column(type:'datetime_immutable')] private \DateTimeImmutable $recordedAt;
    public function __construct(CashSettlementRequest $request,int $company,int $agency,int $actor,array $d)
    {
        $this->request=$request;$this->companyId=$company;$this->bureauId=$agency;$this->actorUserId=$actor;$this->sourceVersion=$d['expectedVersion'];$this->requestKey=$d['requestKey'];$this->reason=$d['reason'];$this->recordedAt=new \DateTimeImmutable('now',new \DateTimeZone('UTC'));
    }
    public function getId(): ?int{return $this->id;}
}
