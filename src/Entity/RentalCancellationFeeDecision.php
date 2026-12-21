<?php

declare(strict_types=1);

namespace App\Entity;

use Doctrine\ORM\Mapping as ORM;

/** One explicit, retained decision. Collection/correction requires a separate workflow. */
#[ORM\Entity]
class RentalCancellationFeeDecision
{
    #[ORM\Id, ORM\GeneratedValue, ORM\Column]
    private ?int $id = null;
    #[ORM\OneToOne(inversedBy: 'feeDecision', targetEntity: RentalCancellation::class)]
    #[ORM\JoinColumn(nullable: false, onDelete: 'RESTRICT')]
    private RentalCancellation $cancellation;
    #[ORM\Column] private int $actorUserId;
    #[ORM\Column] private int $companyId;
    #[ORM\Column] private int $bureauId;
    #[ORM\Column] private int $sourceVersion;
    #[ORM\Column] private int $clientId;
    #[ORM\Column] private int $vehicleId;
    #[ORM\Column(length: 10)] private string $action;
    #[ORM\Column(length: 1000)] private string $reason;
    #[ORM\Column(type: 'decimal', precision: 10, scale: 2)] private string $assessedAmount;
    #[ORM\Column(type: 'decimal', precision: 10, scale: 2)] private string $approvedAmount;
    #[ORM\Column(type: 'datetime_immutable')] private \DateTimeImmutable $decidedAt;

    public function __construct(RentalCancellation $cancellation, Reservation $reservation, int $actor, int $company, int $agency, array $data, string $assessedAmount)
    {
        $this->cancellation = $cancellation; $this->clientId = $reservation->getClient()->getId(); $this->vehicleId = $reservation->getVoiture()->getId();
        $this->actorUserId = $actor; $this->companyId = $company; $this->bureauId = $agency;
        $this->sourceVersion = $data['expectedVersion']; $this->action = $data['action']; $this->reason = $data['reason'];
        $this->assessedAmount = $assessedAmount; $this->approvedAmount = $data['action'] === 'approve' ? $assessedAmount : '0.00';
        $this->decidedAt = new \DateTimeImmutable('now', new \DateTimeZone('UTC'));
    }
    #[ORM\Column(type:'decimal',precision:10,scale:2,options:['default'=>'0.00'])]
    private string $collectedAmount='0.00';
    public function getCollectedAmount(): string{return $this->collectedAmount;}
    public function getOutstandingAmount(): string
    {
        $approved=\App\Service\WorkspacePricingMoney::cents($this->approvedAmount,false);$collected=\App\Service\WorkspacePricingMoney::cents($this->collectedAmount,false);
        if($collected>$approved)throw new \LogicException('Fee collection balance requires reconciliation.');return \App\Service\WorkspacePricingMoney::format($approved-$collected);
    }
    public function recordCollection(CancellationFeePayment $p): void
    {
        $amount=\App\Service\WorkspacePricingMoney::cents($p->getAmount(),false);
        if($p->getId()===null||$p->getDecisionId()!==$this->id||$amount<=0||$amount>\App\Service\WorkspacePricingMoney::cents($this->getOutstandingAmount(),false)||$p->getOutstandingAfterCollection()!==\App\Service\WorkspacePricingMoney::format(\App\Service\WorkspacePricingMoney::cents($this->getOutstandingAmount(),false)-$amount))throw new \LogicException('A persisted eligible fee collection is required.');
        $this->collectedAmount=\App\Service\WorkspacePricingMoney::format(\App\Service\WorkspacePricingMoney::cents($this->collectedAmount,false)+$amount);
    }
    public function getId(): ?int { return $this->id; }
    public function getAssessedAmount(): string { return $this->assessedAmount; }
    public function getApprovedAmount(): string { return $this->approvedAmount; }
    public function getAction(): string { return $this->action; }
    public function getSourceVersion(): int { return $this->sourceVersion; }
    public function matchesScope(int $company, int $agency): bool { return $this->companyId === $company && $this->bureauId === $agency; }
    public function matchesSource(Reservation $reservation): bool
    {
        return $this->cancellation->getReservationId() === $reservation->getId()
            && $this->clientId === $reservation->getClient()?->getId() && $this->vehicleId === $reservation->getVoiture()->getId();
    }
    public function matches(array $data): bool
    {
        return $this->cancellation->getId() === $data['cancellationId'] && $this->sourceVersion === $data['expectedVersion']
            && $this->action === $data['action'] && $this->reason === $data['reason'];
    }
    public function data(): array
    {
        return ['id' => $this->id, 'cancellationId' => $this->cancellation->getId(), 'reservationId' => $this->cancellation->getReservationId(),
            'actorUserId' => $this->actorUserId, 'action' => $this->action, 'reason' => $this->reason,
            'sourceVersion' => $this->sourceVersion, 'requestVersion' => $this->sourceVersion + 1,
            'assessedAmount' => $this->assessedAmount, 'approvedAmount' => $this->approvedAmount,
            'outstandingFeeDebt' => $this->getOutstandingAmount(), 'collectedFeeAmount' => $this->collectedAmount, 'feePendingReview' => '0.00', 'financialReviewRequired' => false,
            'feeDebtPosted' => $this->approvedAmount !== '0.00', 'cashRefundRecorded' => false,
            'decidedAt' => $this->decidedAt->format(DATE_ATOM),
            'basis' => $this->cancellation->isPaidSettlement() ? 'difference_after_advance' : 'unpaid_fee',
            'retainedAdvanceAmount' => $this->cancellation->isPaidSettlement() ? $this->cancellation->reviewedSettlement()['retainedFromAdvance'] : '0.00',
            'waivedAmount' => $this->action === 'waive' ? $this->assessedAmount : '0.00'];
    }
}
