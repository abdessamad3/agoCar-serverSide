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
    #[ORM\OneToOne(targetEntity:FinancialAccountEntry::class)]
    #[ORM\JoinColumn(nullable:true,onDelete:'RESTRICT')] private ?FinancialAccountEntry $entry=null;
    #[ORM\Column(type:'decimal',precision:10,scale:2,nullable:true)] private ?string $balanceBefore=null;
    #[ORM\Column(type:'decimal',precision:10,scale:2,nullable:true)] private ?string $balanceAfter=null;
    #[ORM\Column] private int $companyId;
    #[ORM\Column] private int $bureauId;
    #[ORM\Column] private int $actorUserId;
    #[ORM\Column] private int $sourceVersion;
    #[ORM\Column(length:12)] private string $outcome='reject';
    #[ORM\Column(length:80)] private string $requestKey;
    #[ORM\Column(length:1000)] private string $reason;
    #[ORM\Column(type:'datetime_immutable')] private \DateTimeImmutable $recordedAt;
    public function __construct(CashSettlementRequest $request,int $company,int $agency,int $actor,array $d,?FinancialAccountEntry $entry=null,?string $before=null,?string $after=null)
    {
        $this->request=$request;$this->companyId=$company;$this->bureauId=$agency;$this->actorUserId=$actor;$this->sourceVersion=$d['expectedVersion'];$this->requestKey=$d['requestKey'];$this->reason=$d['reason'];$this->recordedAt=new \DateTimeImmutable('now',new \DateTimeZone('UTC'));
        if($entry!==null){$e=$entry->data();if($entry->getId()===null||$e['accountId']!==$request->getAccountId()||$e['kind']!=='cash_settlement'||$e['amount']!==$request->getAmount()||$e['actorUserId']!==$actor||$e['reason']!==$d['reason']||$before===null||$after===null||\App\Service\WorkspacePricingMoney::cents($before)+\App\Service\WorkspacePricingMoney::cents($request->getAmount())!==\App\Service\WorkspacePricingMoney::cents($after,false))throw new \LogicException('A matching persisted settlement entry and exact balances are required.');$this->outcome='approve';$this->entry=$entry;$this->balanceBefore=$before;$this->balanceAfter=$after;$this->recordedAt=new \DateTimeImmutable($e['recordedAt']);}
        elseif($before!==null||$after!==null)throw new \LogicException('A rejected decision cannot carry a financial posting.');
    }
    public function getId(): ?int{return $this->id;}
}
