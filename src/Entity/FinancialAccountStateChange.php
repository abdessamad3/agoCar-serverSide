<?php
declare(strict_types=1);
namespace App\Entity;
use Doctrine\ORM\Mapping as ORM;

#[ORM\Entity(readOnly:true)]
#[ORM\UniqueConstraint(name:'uniq_account_state_version',columns:['account_id','source_version'])]
#[ORM\UniqueConstraint(name:'uniq_account_state_request',columns:['bureau_id','request_key'])]
class FinancialAccountStateChange
{
    #[ORM\Id,ORM\GeneratedValue,ORM\Column] private ?int $id=null;
    #[ORM\ManyToOne(targetEntity:FinancialAccount::class)]
    #[ORM\JoinColumn(nullable:false,onDelete:'RESTRICT')] private FinancialAccount $account;
    #[ORM\Column] private int $companyId;
    #[ORM\Column] private int $bureauId;
    #[ORM\Column] private int $actorUserId;
    #[ORM\Column] private int $sourceVersion;
    #[ORM\Column(length:12)] private string $action;
    #[ORM\Column(length:80)] private string $requestKey;
    #[ORM\Column(length:1000)] private string $reason;
    #[ORM\Column(type:'datetime_immutable')] private \DateTimeImmutable $recordedAt;
    public function __construct(FinancialAccount $account,int $actor,string $action,array $d,?\DateTimeImmutable $recordedAt=null)
    {
        if(!in_array($action,['archive','reactivate'],true))throw new \LogicException('A supported account state action is required.');
        $this->account=$account;$this->companyId=$account->getCompanyId();$this->bureauId=$account->getBureau()->getId();$this->actorUserId=$actor;$this->sourceVersion=$d['expectedVersion'];$this->action=$action;$this->requestKey=$d['requestKey'];$this->reason=$d['reason'];$this->recordedAt=$recordedAt??new \DateTimeImmutable('now',new \DateTimeZone('UTC'));
    }
    public function getId(): ?int{return $this->id;}
    public function getAccountId(): int{return $this->account->getId();}
    public function getSourceVersion(): int{return $this->sourceVersion;}
    public function getAction(): string{return $this->action;}
    public function getRecordedAt(): \DateTimeImmutable{return $this->recordedAt;}
    public function matches(int $id,int $company,int $agency,string $action,array $d): bool{return $this->getAccountId()===$id&&$this->companyId===$company&&$this->bureauId===$agency&&$this->sourceVersion===$d['expectedVersion']&&$this->action===$action&&$this->requestKey===$d['requestKey']&&$this->reason===$d['reason'];}
    public function data(): array{$data=['id'=>$this->id,'accountId'=>$this->getAccountId(),'companyId'=>$this->companyId,'agencyId'=>$this->bureauId,'action'=>$this->action,'sourceVersion'=>$this->sourceVersion,'requestVersion'=>$this->sourceVersion+1,'status'=>$this->action==='archive'?'archived':'active','recordedAt'=>$this->recordedAt->format(DATE_ATOM),'actorUserId'=>$this->actorUserId,'reason'=>$this->reason,'recordedBalanceAtChange'=>'0.00','newCashMovement'=>'0.00'];if($this->account->getSharedBank()){unset($data['recordedBalanceAtChange']);$data+=['balanceScope'=>'whole_shared_bank','sharedBankId'=>$this->account->getSharedBank()->getId(),'recordedBankBalanceAtChange'=>'0.00'];}return $data;}
}
