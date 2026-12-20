<?php

declare(strict_types=1);
namespace App\Entity;

use Doctrine\ORM\Mapping as ORM;

/** Append-only staff-written contact evidence, not an audio/telephone integration. */
#[ORM\Entity(readOnly: true)]
#[ORM\Index(columns: ['bureau_id', 'reservation_id', 'id'], name: 'idx_rental_follow_up_scope')]
class RentalFollowUp
{
    #[ORM\Id, ORM\GeneratedValue, ORM\Column] private ?int $id = null;
    #[ORM\ManyToOne(targetEntity: Reservation::class)]
    #[ORM\JoinColumn(nullable: false, onDelete: 'RESTRICT')] private Reservation $reservation;
    #[ORM\ManyToOne(targetEntity: RentalPriceAcceptance::class)]
    #[ORM\JoinColumn(nullable: true, onDelete: 'RESTRICT')] private ?RentalPriceAcceptance $acceptedPrice;
    #[ORM\Column] private int $actorUserId;
    #[ORM\Column] private int $companyId;
    #[ORM\Column] private int $bureauId;
    #[ORM\Column] private int $requestVersion;
    #[ORM\Column(length: 30)] private string $outcome;
    #[ORM\Column(length: 2000, nullable: true)] private ?string $notes;
    #[ORM\Column(type: 'datetime_immutable')] private \DateTimeImmutable $occurredAt;
    #[ORM\Column(type: 'datetime_immutable', nullable: true)] private ?\DateTimeImmutable $nextFollowUpAt;
    #[ORM\Column(type: 'datetime_immutable')] private \DateTimeImmutable $createdAt;

    public function __construct(Reservation $reservation, ?RentalPriceAcceptance $price, int $actor, int $company, int $agency, int $version, string $outcome, ?string $notes, \DateTimeImmutable $occurred, ?\DateTimeImmutable $next)
    {
        $this->reservation = $reservation; $this->acceptedPrice = $price; $this->actorUserId = $actor; $this->companyId = $company;
        $this->bureauId = $agency; $this->requestVersion = $version; $this->outcome = $outcome; $this->notes = $notes;
        $this->occurredAt = $occurred; $this->nextFollowUpAt = $next; $this->createdAt = new \DateTimeImmutable('now', new \DateTimeZone('UTC'));
    }
    public function getId(): ?int { return $this->id; }
    public function data(): array
    {
        return ['id' => $this->id, 'actorUserId' => $this->actorUserId, 'requestVersion' => $this->requestVersion,
            'outcome' => $this->outcome, 'notes' => $this->notes, 'acceptedPriceId' => $this->acceptedPrice?->getId(),
            'occurredAt' => $this->occurredAt->format(DATE_ATOM), 'nextFollowUpAt' => $this->nextFollowUpAt?->format(DATE_ATOM),
            'createdAt' => $this->createdAt->format(DATE_ATOM)];
    }
}
