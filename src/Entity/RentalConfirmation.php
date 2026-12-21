<?php

declare(strict_types=1);
namespace App\Entity;

use Doctrine\ORM\Mapping as ORM;

/** Immutable evidence of the explicit, scoped confirmation transaction. */
#[ORM\Entity(readOnly: true)]
class RentalConfirmation
{
    #[ORM\Id, ORM\GeneratedValue, ORM\Column] private ?int $id = null;
    #[ORM\OneToOne(inversedBy: 'workspaceConfirmation', targetEntity: Reservation::class)]
    #[ORM\JoinColumn(nullable: false, onDelete: 'RESTRICT')] private Reservation $reservation;
    #[ORM\ManyToOne(targetEntity: RentalPriceAcceptance::class)]
    #[ORM\JoinColumn(nullable: false, onDelete: 'RESTRICT')] private RentalPriceAcceptance $acceptedPrice;
    #[ORM\ManyToOne(targetEntity: RentalFollowUp::class)]
    #[ORM\JoinColumn(nullable: false, onDelete: 'RESTRICT')] private RentalFollowUp $customerDecision;
    #[ORM\Column] private int $actorUserId;
    #[ORM\Column] private int $companyId;
    #[ORM\Column] private int $bureauId;
    #[ORM\Column] private int $sourceVersion;
    #[ORM\Column(length: 1000)] private string $reason;
    #[ORM\Column(type: 'decimal', precision: 10, scale: 2)] private string $agreedTotal;
    #[ORM\Column(type: 'json')] private array $policySnapshot;
    #[ORM\Column(type: 'datetime_immutable')] private \DateTimeImmutable $confirmedAt;

    public function __construct(Reservation $r, RentalPriceAcceptance $price, RentalFollowUp $decision, int $actor, int $company, int $agency, int $version, string $reason, string $total, array $policy)
    {
        $this->reservation = $r; $this->acceptedPrice = $price; $this->customerDecision = $decision; $this->actorUserId = $actor;
        $this->companyId = $company; $this->bureauId = $agency; $this->sourceVersion = $version; $this->reason = $reason;
        $this->agreedTotal = $total; $this->policySnapshot = $policy; $this->confirmedAt = new \DateTimeImmutable('now', new \DateTimeZone('UTC'));
    }
    public function getId(): ?int { return $this->id; }
    public function getReservationId(): int { return $this->reservation->getId(); }
    public function getSourceVersion(): int { return $this->sourceVersion; }
    public function matchesScope(int $company, int $agency): bool { return $this->companyId === $company && $this->bureauId === $agency; }
    public function matches(array $data): bool
    {
        return $this->sourceVersion === $data['expectedVersion'] && $this->acceptedPrice->getId() === $data['acceptedPriceId']
            && $this->customerDecision->getId() === $data['customerDecisionId'] && $this->reason === $data['reason'];
    }
    public function data(): array
    {
        return ['id' => $this->id, 'reservationId' => $this->reservation->getId(), 'status' => 'confirmed',
            'actorUserId' => $this->actorUserId, 'confirmedAt' => $this->confirmedAt->format(DATE_ATOM),
            'sourceVersion' => $this->sourceVersion, 'requestVersion' => $this->sourceVersion + 1, 'reason' => $this->reason,
            'acceptedPriceId' => $this->acceptedPrice->getId(), 'customerDecisionId' => $this->customerDecision->getId(), 'agreedTotal' => $this->agreedTotal];
    }
}
