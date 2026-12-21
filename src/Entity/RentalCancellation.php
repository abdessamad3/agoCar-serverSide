<?php

declare(strict_types=1);
namespace App\Entity;
use Doctrine\ORM\Mapping as ORM;

#[ORM\Entity(readOnly: true)]
class RentalCancellation
{
    #[ORM\Id, ORM\GeneratedValue, ORM\Column] private ?int $id = null;
    #[ORM\OneToOne(inversedBy: 'workspaceCancellation', targetEntity: Reservation::class)]
    #[ORM\JoinColumn(nullable: false, onDelete: 'RESTRICT')] private Reservation $reservation;
    #[ORM\ManyToOne(targetEntity: RentalPriceAcceptance::class)]
    #[ORM\JoinColumn(nullable: true, onDelete: 'RESTRICT')] private ?RentalPriceAcceptance $acceptedPrice;
    #[ORM\ManyToOne(targetEntity: RentalConfirmation::class)]
    #[ORM\JoinColumn(nullable: true, onDelete: 'RESTRICT')] private ?RentalConfirmation $confirmation;
    #[ORM\Column] private int $actorUserId;
    #[ORM\Column] private int $companyId;
    #[ORM\Column] private int $bureauId;
    #[ORM\Column] private int $sourceVersion;
    #[ORM\Column(length: 20)] private string $initiator;
    #[ORM\Column(length: 1000)] private string $reason;
    #[ORM\Column(length: 30)] private string $originalStatus;
    #[ORM\Column(type: 'decimal', precision: 10, scale: 2)] private string $originalPostedTotal;
    #[ORM\Column(type: 'json')] private array $assessment;
    #[ORM\Column(type: 'datetime_immutable')] private \DateTimeImmutable $cancelledAt;
    public function __construct(Reservation $r, ?RentalPriceAcceptance $price, ?RentalConfirmation $confirmation, int $actor, int $company, int $agency, array $data, array $assessment)
    {
        $this->reservation = $r; $this->acceptedPrice = $price; $this->confirmation = $confirmation; $this->actorUserId = $actor; $this->companyId = $company; $this->bureauId = $agency;
        $this->sourceVersion = $data['expectedVersion']; $this->initiator = $data['initiator']; $this->reason = $data['reason'];
        $this->originalStatus = $r->getReservationStatus(); $this->originalPostedTotal = $r->getTotal(); $this->assessment = $assessment;
        $this->cancelledAt = new \DateTimeImmutable('now', new \DateTimeZone('UTC'));
    }
    #[ORM\OneToOne(mappedBy: 'cancellation', targetEntity: RentalCancellationFeeDecision::class)]
    private ?RentalCancellationFeeDecision $feeDecision = null;
    public function getFeeDecision(): ?RentalCancellationFeeDecision { return $this->feeDecision; }
    public function recordFeeDecision(RentalCancellationFeeDecision $decision): void
    {
        if ($this->feeDecision !== null) throw new \LogicException('The retained fee decision cannot be replaced.');
        $this->feeDecision = $decision;
    }
    public function isPaidSettlement(): bool { return ($this->assessment['paidSettlement'] ?? false) === true; }
    public function reviewedSettlement(): array { return $this->assessment['reviewedSettlement'] ?? []; }
    public function getId(): ?int { return $this->id; }
    public function getReservationId(): int { return $this->reservation->getId(); }
    public function getSourceVersion(): int { return $this->sourceVersion; }
    public function getOriginalStatus(): string { return $this->originalStatus; }
    public function matchesScope(int $company, int $agency): bool { return $this->companyId === $company && $this->bureauId === $agency; }
    public function matches(array $d): bool { return $this->sourceVersion === $d['expectedVersion'] && $this->initiator === $d['initiator'] && $this->reason === $d['reason']; }
    public function data(): array
    {
        return ['id' => $this->id, 'reservationId' => $this->reservation->getId(), 'status' => 'cancelled', 'actorUserId' => $this->actorUserId,
            'sourceVersion' => $this->sourceVersion, 'requestVersion' => $this->sourceVersion + 1, 'initiator' => $this->initiator, 'reason' => $this->reason,
            'cancelledAt' => $this->cancelledAt->format(DATE_ATOM), 'originalStatus' => $this->originalStatus, 'originalPostedTotal' => $this->originalPostedTotal,
            'acceptedPriceId' => $this->acceptedPrice?->getId(), 'confirmationId' => $this->confirmation?->getId(), 'calculatedFee' => $this->assessment['calculatedFee'],
            'feePendingReview' => $this->isPaidSettlement() ? $this->reviewedSettlement()['feeDifferencePendingReview'] : $this->assessment['calculatedFee'], 'financialReviewRequired' => $this->assessment['financialReviewRequired'],
            'feeDebtPosted' => false, 'amountToRefund' => $this->isPaidSettlement() ? $this->reviewedSettlement()['amountToRefund'] : '0.00', 'cashRefundRecorded' => false,
            ...($this->isPaidSettlement() ? ['paidSettlement' => true, 'originalCollectedAmount' => $this->reviewedSettlement()['originalCollectedAmount'], 'retainedFromAdvance' => $this->reviewedSettlement()['retainedFromAdvance'], 'refundStatus' => $this->reviewedSettlement()['amountToRefund'] === '0.00' ? 'none_due' : 'due', 'reviewedSettlement' => $this->reviewedSettlement()] : [])];
    }
}
