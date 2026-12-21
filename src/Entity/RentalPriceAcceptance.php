<?php

declare(strict_types=1);

namespace App\Entity;

use Doctrine\ORM\Mapping as ORM;

/** Append-only accepted pricing evidence; never a posted charge by itself. */
#[ORM\Entity(readOnly: true)]
class RentalPriceAcceptance
{
    #[ORM\Id, ORM\GeneratedValue, ORM\Column] private ?int $id = null;
    #[ORM\ManyToOne(targetEntity: Reservation::class)]
    #[ORM\JoinColumn(nullable: false, onDelete: 'RESTRICT')] private Reservation $reservation;
    #[ORM\Column] private int $actorUserId;
    #[ORM\Column] private int $companyId;
    #[ORM\Column] private int $bureauId;
    #[ORM\Column(length: 1000)] private string $reason;
    #[ORM\Column(type: 'json')] private array $snapshot;
    #[ORM\Column(type: 'datetime_immutable')] private \DateTimeImmutable $acceptedAt;

    public function __construct(Reservation $reservation, int $actor, int $company, int $agency, string $reason, array $snapshot)
    {
        $this->reservation = $reservation; $this->actorUserId = $actor; $this->companyId = $company;
        $this->bureauId = $agency; $this->reason = $reason; $this->snapshot = $snapshot; $this->acceptedAt = new \DateTimeImmutable();
    }
    public function matchesScope(int $company, int $agency): bool { return $this->companyId === $company && $this->bureauId === $agency; }
    public function getId(): ?int { return $this->id; }
    public function getReservationId(): int { return $this->reservation->getId(); }
    public function getSnapshot(): array { return $this->snapshot; }
    public function getReason(): string { return $this->reason; }
    public function summary(): array
    {
        return ['id' => $this->id, 'status' => 'accepted_pending_confirmation', 'acceptedAt' => $this->acceptedAt->format(DATE_ATOM),
            'estimatedTotal' => $this->snapshot['quote']['estimatedTotal'], 'currency' => $this->snapshot['quote']['currency']];
    }
    public function data(): array
    {
        return ['id' => $this->id, 'status' => 'accepted_pending_confirmation', 'acceptedAt' => $this->acceptedAt->format(DATE_ATOM),
            'acceptedBy' => $this->actorUserId, 'companyId' => $this->companyId, 'agencyId' => $this->bureauId,
            'reason' => $this->reason, 'snapshot' => $this->snapshot];
    }
}
