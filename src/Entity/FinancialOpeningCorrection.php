<?php
declare(strict_types=1);
namespace App\Entity;

use Doctrine\ORM\Mapping as ORM;

/** Original opening terms are never rewritten. Each correction retains its delta. */
#[ORM\Entity(readOnly: true)]
#[ORM\UniqueConstraint(name: 'uniq_opening_correction_version', columns: ['account_id', 'source_version'])]
#[ORM\UniqueConstraint(name: 'uniq_opening_correction_request', columns: ['bureau_id', 'request_key'])]
class FinancialOpeningCorrection
{
    #[ORM\Id, ORM\GeneratedValue, ORM\Column] private ?int $id = null;
    #[ORM\ManyToOne(targetEntity: FinancialAccount::class)]
    #[ORM\JoinColumn(nullable: false, onDelete: 'RESTRICT')] private FinancialAccount $account;
    #[ORM\OneToOne(targetEntity: FinancialAccountEntry::class)]
    #[ORM\JoinColumn(nullable: false, onDelete: 'RESTRICT')] private FinancialAccountEntry $entry;
    #[ORM\Column] private int $companyId;
    #[ORM\Column] private int $bureauId;
    #[ORM\Column] private int $actorUserId;
    #[ORM\Column] private int $sourceVersion;
    #[ORM\Column(length: 80)] private string $requestKey;
    #[ORM\Column(length: 1000)] private string $reason;
    #[ORM\Column(type: 'decimal', precision: 10, scale: 2)] private string $oldAmount;
    #[ORM\Column(type: 'decimal', precision: 10, scale: 2)] private string $newAmount;
    #[ORM\Column(type: 'decimal', precision: 10, scale: 2)] private string $adjustmentAmount;
    #[ORM\Column(type: 'datetime_immutable')] private \DateTimeImmutable $correctedAt;
    #[ORM\Column(type: 'datetime_immutable')] private \DateTimeImmutable $recordedAt;

    public function __construct(FinancialAccount $account, FinancialAccountEntry $entry, int $actor, array $data, string $oldAmount)
    {
        $this->account = $account; $this->entry = $entry;
        $this->companyId = $account->getCompanyId(); $this->bureauId = $account->getBureau()->getId();
        $this->actorUserId = $actor; $this->sourceVersion = $data['expectedVersion'];
        $this->requestKey = $data['requestKey']; $this->reason = $data['reason'];
        $this->oldAmount = $oldAmount; $this->newAmount = $data['newAmount'];
        $this->adjustmentAmount = $entry->data()['amount'];
        $this->correctedAt = $data['correctedAt'];
        $this->recordedAt = new \DateTimeImmutable($entry->data()['recordedAt']);
    }
    public function getId(): ?int { return $this->id; }
    public function matches(int $accountId, array $data): bool
    {
        return $this->account->getId() === $accountId && $this->sourceVersion === $data['expectedVersion']
            && $this->requestKey === $data['requestKey'] && $this->reason === $data['reason']
            && $this->newAmount === $data['newAmount'] && $this->correctedAt == $data['correctedAt'];
    }
    public function data(): array
    {
        return ['id' => $this->id, 'accountId' => $this->account->getId(), 'ledgerEntryId' => $this->entry->getId(),
            'companyId' => $this->companyId, 'agencyId' => $this->bureauId, 'actorUserId' => $this->actorUserId,
            'sourceVersion' => $this->sourceVersion, 'requestVersion' => $this->sourceVersion + 1,
            'oldAmount' => $this->oldAmount, 'newAmount' => $this->newAmount, 'adjustmentAmount' => $this->adjustmentAmount,
            'correctedAt' => $this->correctedAt->format(DATE_ATOM), 'recordedAt' => $this->recordedAt->format(DATE_ATOM),
            'reason' => $this->reason, 'newOperatingExpense' => '0.00', 'newRentalRevenue' => '0.00'];
    }
}
