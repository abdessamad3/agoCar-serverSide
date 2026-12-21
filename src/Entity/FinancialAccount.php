<?php

declare(strict_types=1);
namespace App\Entity;

use Doctrine\ORM\Mapping as ORM;

#[ORM\Entity(readOnly: true)]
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

    public function __construct(Bureau $bureau, int $companyId, int $actor, array $data)
    {
        $this->bureau = $bureau; $this->companyId = $companyId; $this->actorUserId = $actor;
        $this->requestKey = $data['requestKey']; $this->name = $data['name']; $this->kind = $data['kind'];
        $this->openingAmount = $data['openingAmount']; $this->openedAt = $data['openedAt']; $this->openingReason = $data['reason'];
        $this->createdAt = new \DateTimeImmutable('now', new \DateTimeZone('UTC'));
    }
    public function getId(): ?int { return $this->id; }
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
        return ['id' => $this->id, 'companyId' => $this->companyId, 'agencyId' => $this->bureau->getId(), 'name' => $this->name,
            'kind' => $this->kind, 'currency' => 'MAD', 'scope' => 'agency', 'shared' => false, 'version' => 1,
            'openingAmount' => $this->openingAmount, 'openedAt' => $this->openedAt->format(DATE_ATOM),
            'createdAt' => $this->createdAt->format(DATE_ATOM), 'actorUserId' => $this->actorUserId];
    }
}
