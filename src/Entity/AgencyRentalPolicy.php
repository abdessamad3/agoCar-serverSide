<?php

declare(strict_types=1);
namespace App\Entity;
use Doctrine\ORM\Mapping as ORM;

#[ORM\Entity]
class AgencyRentalPolicy
{
    #[ORM\Id, ORM\GeneratedValue, ORM\Column] private ?int $id = null;
    #[ORM\OneToOne(targetEntity: Bureau::class)]
    #[ORM\JoinColumn(nullable: false, onDelete: 'RESTRICT')] private Bureau $bureau;
    #[ORM\Column(type: 'json', name: 'policy_values')] private array $values = [];
    #[ORM\Column] private int $version = 1;
    public function __construct(Bureau $bureau) { $this->bureau = $bureau; }
    public function getValues(): array { return $this->values; }
    public function setValues(array $value): void { $this->values = $value; }
    public function getVersion(): int { return $this->version; }
    public function advanceVersion(): void { ++$this->version; }
}
