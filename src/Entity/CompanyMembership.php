<?php

declare(strict_types=1);

namespace App\Entity;

use Doctrine\ORM\Mapping as ORM;

#[ORM\Entity]
#[ORM\UniqueConstraint(name: 'uniq_company_membership', columns: ['company_id', 'utilisateur_id'])]
class CompanyMembership
{
    #[ORM\Id, ORM\GeneratedValue, ORM\Column]
    private ?int $id = null;

    #[ORM\ManyToOne(targetEntity: Company::class)]
    #[ORM\JoinColumn(nullable: false, onDelete: 'CASCADE')]
    private Company $company;

    #[ORM\ManyToOne(targetEntity: Utilisateur::class)]
    #[ORM\JoinColumn(nullable: false, onDelete: 'CASCADE')]
    private Utilisateur $utilisateur;

    #[ORM\Column(options: ['default' => false])]
    private bool $owner = false;

    #[ORM\Column(options: ['default' => true])]
    private bool $active = true;

    #[ORM\Column(type: 'json')]
    private array $deniedPermissions = [];

    #[ORM\Column(type: 'datetime_immutable')]
    private \DateTimeImmutable $createdAt;

    public function __construct(Company $company, Utilisateur $utilisateur, bool $owner = false)
    {
        $utilisateur->enableScopedAccess();
        $this->company = $company;
        $this->utilisateur = $utilisateur;
        $this->owner = $owner;
        $this->createdAt = new \DateTimeImmutable();
    }

    public function getId(): ?int { return $this->id; }
    public function getCompany(): Company { return $this->company; }
    public function getUtilisateur(): Utilisateur { return $this->utilisateur; }
    public function isOwner(): bool { return $this->owner; }
    public function setOwner(bool $owner): void { $this->owner = $owner; }
    public function isActive(): bool { return $this->active; }
    public function setActive(bool $active): void { $this->active = $active; }
    public function getDeniedPermissions(): array { return $this->deniedPermissions; }
    public function setDeniedPermissions(array $permissions): void
    {
        $this->deniedPermissions = array_values(array_unique(array_map(static function ($value): string {
            if (!is_string($value) || !preg_match('/\A[a-z][a-z_.]*\z/', $value)) {
                throw new \InvalidArgumentException('Invalid permission name.');
            }
            return $value;
        }, $permissions)));
    }
}
