<?php

declare(strict_types=1);

namespace App\Entity;

use Doctrine\ORM\Mapping as ORM;

/** Append-only authorization history; scalar IDs survive later archival. */
#[ORM\Entity(readOnly: true)]
#[ORM\Index(columns: ['company_id', 'target_user_id'], name: 'idx_workspace_change_target')]
class WorkspaceAccessChange
{
    #[ORM\Id, ORM\GeneratedValue, ORM\Column]
    private ?int $id = null;

    #[ORM\Column]
    private int $actorUserId;

    #[ORM\Column]
    private int $companyId;

    #[ORM\Column]
    private int $targetUserId;

    #[ORM\Column(length: 1000)]
    private string $reason;

    #[ORM\Column(type: 'json')]
    private array $beforeState;

    #[ORM\Column(type: 'json')]
    private array $afterState;

    #[ORM\Column(type: 'datetime_immutable')]
    private \DateTimeImmutable $createdAt;

    public function __construct(int $actorUserId, int $companyId, int $targetUserId, string $reason, array $beforeState, array $afterState)
    {
        $this->actorUserId = $actorUserId;
        $this->companyId = $companyId;
        $this->targetUserId = $targetUserId;
        $this->reason = $reason;
        $this->beforeState = $beforeState;
        $this->afterState = $afterState;
        $this->createdAt = new \DateTimeImmutable();
    }

    public function getId(): ?int { return $this->id; }
}
