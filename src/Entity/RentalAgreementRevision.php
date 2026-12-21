<?php

declare(strict_types=1);
namespace App\Entity;
use Doctrine\ORM\Mapping as ORM;

#[ORM\Entity(readOnly: true)]
#[ORM\UniqueConstraint(name: 'uniq_agreement_revision_source', columns: ['reservation_id', 'source_version'])]
class RentalAgreementRevision
{
    #[ORM\Id, ORM\GeneratedValue, ORM\Column] private ?int $id = null;
    #[ORM\ManyToOne(targetEntity: Reservation::class)]
    #[ORM\JoinColumn(nullable: false, onDelete: 'RESTRICT')] private Reservation $reservation;
    #[ORM\ManyToOne(targetEntity: RentalPriceAcceptance::class)]
    #[ORM\JoinColumn(nullable: false, onDelete: 'RESTRICT')] private RentalPriceAcceptance $previousPrice;
    #[ORM\Column] private int $actorUserId;
    #[ORM\Column] private int $companyId;
    #[ORM\Column] private int $bureauId;
    #[ORM\Column] private int $sourceVersion;
    #[ORM\Column(type: 'json')] private array $requestPayload;
    #[ORM\Column(type: 'json')] private array $beforeState;
    #[ORM\Column(type: 'json')] private array $afterState;
    #[ORM\Column(type: 'datetime_immutable')] private \DateTimeImmutable $createdAt;
    public function __construct(Reservation $r, RentalPriceAcceptance $price, int $actor, int $company, int $agency, array $payload, array $before, array $after)
    {
        $this->reservation = $r; $this->previousPrice = $price; $this->actorUserId = $actor; $this->companyId = $company;
        $this->bureauId = $agency; $this->sourceVersion = $payload['expectedVersion']; $this->requestPayload = $payload;
        $this->beforeState = $before; $this->afterState = $after; $this->createdAt = new \DateTimeImmutable('now', new \DateTimeZone('UTC'));
    }
    public function getId(): ?int { return $this->id; }
    public function matches(int $company, int $agency, array $payload): bool { return $this->companyId === $company && $this->bureauId === $agency && $this->requestPayload === $payload; }
    public function data(): array
    {
        return ['id' => $this->id, 'reservationId' => $this->reservation->getId(), 'status' => 'review_required', 'actorUserId' => $this->actorUserId,
            'createdAt' => $this->createdAt->format(DATE_ATOM), 'sourceVersion' => $this->sourceVersion, 'requestVersion' => $this->sourceVersion + 1,
            'previousAcceptedPriceId' => $this->previousPrice->getId(), 'reason' => $this->requestPayload['reason'], 'before' => $this->beforeState, 'after' => $this->afterState];
    }
}
