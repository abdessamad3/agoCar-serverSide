<?php
declare(strict_types=1);
namespace App\Entity;
use Doctrine\ORM\Mapping as ORM;

#[ORM\Entity(readOnly: true)]
#[ORM\UniqueConstraint(name: 'uniq_shared_bank_state_version', columns: ['bank_id','source_version'])]
#[ORM\UniqueConstraint(name: 'uniq_shared_bank_state_request', columns: ['company_id','request_key'])]
class SharedBankStateChange
{
    #[ORM\Id, ORM\GeneratedValue, ORM\Column] private ?int $id=null;
    #[ORM\ManyToOne(targetEntity: SharedBankAccount::class)]
    #[ORM\JoinColumn(nullable: false, onDelete: 'RESTRICT')] private SharedBankAccount $bank;
    #[ORM\Column] private int $companyId;
    #[ORM\Column] private int $actorUserId;
    #[ORM\Column] private int $sourceVersion;
    #[ORM\Column(length: 12)] private string $action;
    #[ORM\Column(length: 80)] private string $requestKey;
    #[ORM\Column(length: 1000)] private string $reason;
    #[ORM\Column(type: 'json')] private array $channelStateIds;
    #[ORM\Column(type: 'datetime_immutable')] private \DateTimeImmutable $recordedAt;
    public function __construct(SharedBankAccount $bank,int $actor,string $action,array $data,array $channelStateIds,\DateTimeImmutable $at)
    {
        if(!in_array($action,['archive','reactivate'],true))throw new \LogicException('A supported whole-bank action is required.');
        $this->bank=$bank;$this->companyId=$bank->getCompany()->getId();$this->actorUserId=$actor;$this->action=$action;
        $this->sourceVersion=$data['expectedVersion'];$this->requestKey=$data['requestKey'];$this->reason=$data['reason'];$this->channelStateIds=$channelStateIds;$this->recordedAt=$at;
    }
    public function getId(): ?int { return $this->id; }
    public function matches(int $bankId,string $action,array $data): bool
    {
        return $this->bank->getId()===$bankId&&$this->action===$action&&$this->sourceVersion===$data['expectedVersion']&&$this->requestKey===$data['requestKey']&&$this->reason===$data['reason'];
    }
    public function data(): array
    {
        return ['id'=>$this->id,'bankId'=>$this->bank->getId(),'companyId'=>$this->companyId,'action'=>$this->action,
            'sourceVersion'=>$this->sourceVersion,'requestVersion'=>$this->sourceVersion+1,'status'=>$this->action==='archive'?'archived':'active',
            'recordedAt'=>$this->recordedAt->format(DATE_ATOM),'actorUserId'=>$this->actorUserId,'reason'=>$this->reason,
            'channelStateIds'=>$this->channelStateIds,'recordedBankBalanceAtChange'=>'0.00','newCashMovement'=>'0.00'];
    }
}
