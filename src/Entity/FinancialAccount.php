<?php

declare(strict_types=1);
namespace App\Entity;

use Doctrine\ORM\Mapping as ORM;

#[ORM\Entity]
#[ORM\UniqueConstraint(name: 'uniq_financial_account_request', columns: ['bureau_id', 'request_key'])]
class FinancialAccount
{
    #[ORM\Id, ORM\GeneratedValue, ORM\Column] private ?int $id = null;
    #[ORM\ManyToOne(targetEntity: Bureau::class)]
    #[ORM\JoinColumn(nullable: false, onDelete: 'RESTRICT')] private Bureau $bureau;
    #[ORM\Column] private int $companyId;
    #[ORM\Column(length: 80)] private string $requestKey;
    #[ORM\Column(length: 100)] private string $name;
    #[ORM\Column(length: 10)] private string $kind;
    #[ORM\Column(type: 'decimal', precision: 10, scale: 2)] private string $openingAmount;
    #[ORM\Column(type: 'datetime_immutable')] private \DateTimeImmutable $openedAt;
    #[ORM\Column(length: 1000)] private string $openingReason;
    #[ORM\Column] private int $actorUserId;
    #[ORM\Column(type: 'datetime_immutable')] private \DateTimeImmutable $createdAt;
    #[ORM\Column(type: 'datetime_immutable', nullable: true)] private ?\DateTimeImmutable $archivedAt = null;
    #[ORM\Column(options: ['default' => 1])] private int $stateVersion = 1;
    #[ORM\ManyToOne(targetEntity: SharedBankAccount::class)]
    #[ORM\JoinColumn(nullable: true, onDelete: 'RESTRICT')] private ?SharedBankAccount $sharedBank = null;

    public function __construct(Bureau $bureau, int $companyId, int $actor, array $data)
    {
        $this->bureau = $bureau; $this->companyId = $companyId; $this->actorUserId = $actor;
        $this->requestKey = $data['requestKey']; $this->name = $data['name']; $this->kind = $data['kind'];
        $this->openingAmount = $data['openingAmount']; $this->openedAt = $data['openedAt']; $this->openingReason = $data['reason'];
        $this->createdAt = new \DateTimeImmutable('now', new \DateTimeZone('UTC'));
        $this->sharedBank=$data['sharedBank']??null;
        if($this->sharedBank && ($this->kind!=='bank' || $this->sharedBank->getCompany()->getId()!==$companyId)) throw new \LogicException('Shared banks require bank channels in the same company.');
    }
    public function getId(): ?int { return $this->id; }
    public function getSharedBank(): ?SharedBankAccount { return $this->sharedBank; }
    public function isArchived(): bool {return $this->archivedAt!==null;}
    public function getArchivedAt(): ?\DateTimeImmutable {return $this->archivedAt;}
    public function getStateVersion(): int {return $this->stateVersion;}
    public function recordStateChange(FinancialAccountStateChange $proof): void
    {
        if($proof->getId()===null||$proof->getAccountId()!==$this->id||$proof->getSourceVersion()!==$this->stateVersion||($proof->getAction()==='archive')===$this->isArchived())throw new \LogicException('A persisted current account state transition is required.');
        $this->archivedAt=$proof->getAction()==='archive'?$proof->getRecordedAt():null;++$this->stateVersion;
    }
    public function getKind(): string { return $this->kind; }
    public function getCompanyId(): int { return $this->companyId; }
    public function getBureau(): Bureau { return $this->bureau; }
    public function getOpeningAmount(): string { return $this->openingAmount; }
    public function getOpenedAt(): \DateTimeImmutable { return $this->openedAt; }
    public function getOpeningReason(): string { return $this->openingReason; }
    public function matches(array $data): bool
    {
        return $this->requestKey === $data['requestKey'] && $this->name === $data['name'] && $this->kind === $data['kind']
            && $this->openingAmount === $data['openingAmount'] && $this->openedAt == $data['openedAt'] && $this->openingReason === $data['reason'];
    }
    public function data(): array
    {
        if($this->sharedBank) return ['id'=>$this->id, 'companyId'=>$this->companyId, 'agencyId'=>$this->bureau->getId(), 'name'=>$this->name, 'kind'=>'bank', 'currency'=>'MAD', 'scope'=>'agency_movements', 'shared'=>true, 'sharedBankId'=>$this->sharedBank->getId(), 'status'=>$this->isArchived()?'archived':'active', 'version'=>$this->stateVersion];
        return ['id' => $this->id, 'companyId' => $this->companyId, 'agencyId' => $this->bureau->getId(), 'name' => $this->name,
            'kind' => $this->kind, 'currency' => 'MAD', 'scope' => 'agency', 'shared' => false, 'version' => $this->stateVersion,
            'status'=>$this->isArchived()?'archived':'active','archivedAt'=>$this->archivedAt?->format(DATE_ATOM),
            'openingAmount' => $this->openingAmount, 'openedAt' => $this->openedAt->format(DATE_ATOM),
            'createdAt' => $this->createdAt->format(DATE_ATOM), 'actorUserId' => $this->actorUserId];
    }
}
