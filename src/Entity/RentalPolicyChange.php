<?php

declare(strict_types=1);
namespace App\Entity;
use Doctrine\ORM\Mapping as ORM;

#[ORM\Entity(readOnly: true)]
#[ORM\Index(columns: ['company_id', 'bureau_id'], name: 'idx_rental_policy_history_scope')]
class RentalPolicyChange
{
    #[ORM\Id, ORM\GeneratedValue, ORM\Column] private ?int $id = null;
    #[ORM\Column] private int $actorUserId;
    #[ORM\Column] private int $companyId;
    #[ORM\Column(nullable: true)] private ?int $bureauId;
    #[ORM\Column(length: 20)] private string $scope;
    #[ORM\Column(length: 1000)] private string $reason;
    #[ORM\Column(type: 'json')] private array $beforeState;
    #[ORM\Column(type: 'json')] private array $afterState;
    #[ORM\Column(type: 'datetime_immutable')] private \DateTimeImmutable $createdAt;
    public function __construct(int $actor, int $company, ?int $bureau, string $scope, string $reason, array $before, array $after)
    {
        $this->actorUserId = $actor; $this->companyId = $company; $this->bureauId = $bureau; $this->scope = $scope;
        $this->reason = $reason; $this->beforeState = $before; $this->afterState = $after; $this->createdAt = new \DateTimeImmutable();
    }
}
