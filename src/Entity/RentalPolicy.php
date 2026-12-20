<?php

declare(strict_types=1);
namespace App\Entity;
use Doctrine\ORM\Mapping as ORM;

#[ORM\Entity]
class RentalPolicy
{
    #[ORM\Id, ORM\GeneratedValue, ORM\Column] private ?int $id = null;
    #[ORM\OneToOne(targetEntity: Company::class)]
    #[ORM\JoinColumn(nullable: false, onDelete: 'RESTRICT')] private Company $company;
    #[ORM\Column(type: 'json')] private array $platformValues = [];
    #[ORM\Column(type: 'json')] private array $companyValues = [];
    #[ORM\Column(type: 'json', nullable: true)] private ?array $delegation = null;
    #[ORM\Column] private int $version = 1;
    public function __construct(Company $company) { $this->company = $company; }
    public function getPlatformValues(): array { return $this->platformValues; }
    public function setPlatformValues(array $value): void { $this->platformValues = $value; }
    public function getCompanyValues(): array { return $this->companyValues; }
    public function setCompanyValues(array $value): void { $this->companyValues = $value; }
    public function getDelegation(): ?array { return $this->delegation; }
    public function setDelegation(?array $value): void { $this->delegation = $value; }
    public function getVersion(): int { return $this->version; }
    public function advanceVersion(): void { ++$this->version; }
}
