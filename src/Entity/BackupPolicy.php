<?php

declare(strict_types=1);
namespace App\Entity;

use Doctrine\ORM\Mapping as ORM;

#[ORM\Entity]
#[ORM\UniqueConstraint(name: 'uniq_backup_policy_scope', columns: ['scope_key'])]
class BackupPolicy
{
    #[ORM\Id, ORM\GeneratedValue, ORM\Column] private ?int $id = null;
    #[ORM\Column(length: 20)] private string $scopeKey = 'platform';
    #[ORM\Column(type: 'json')] private array $settings = [];
    #[ORM\Column] private int $version = 0;
    #[ORM\Column] private int $actorUserId = 0;
    #[ORM\Column(length: 1000)] private string $reason = 'Approved backup defaults';
    #[ORM\Column(type: 'datetime_immutable')] private \DateTimeImmutable $recordedAt;

    public function __construct() { $this->recordedAt = new \DateTimeImmutable('now', new \DateTimeZone('UTC')); }
    public function getId(): ?int { return $this->id; }
    public function data(): array
    {
        return ['id' => $this->id, 'version' => $this->version, 'settings' => $this->settings,
            'actorUserId' => $this->actorUserId, 'reason' => $this->reason, 'recordedAt' => $this->recordedAt->format(DATE_ATOM)];
    }
    public function change(array $settings, string $reason, int $actor): void
    {
        $this->settings = $settings; $this->reason = $reason; $this->actorUserId = $actor;
        $this->recordedAt = new \DateTimeImmutable('now', new \DateTimeZone('UTC')); ++$this->version;
    }
}
