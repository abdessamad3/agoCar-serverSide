<?php

declare(strict_types=1);

namespace App\Entity;

use Doctrine\ORM\Mapping as ORM;

#[ORM\Entity]
#[ORM\UniqueConstraint(name: 'uniq_agency_membership', columns: ['membership_id', 'bureau_id'])]
class AgencyMembership
{
    public const ROLES = ['manager', 'accountant', 'employee', 'mechanic'];

    #[ORM\Id, ORM\GeneratedValue, ORM\Column]
    private ?int $id = null;

    #[ORM\ManyToOne(targetEntity: CompanyMembership::class)]
    #[ORM\JoinColumn(nullable: false, onDelete: 'CASCADE')]
    private CompanyMembership $membership;

    #[ORM\ManyToOne(targetEntity: Bureau::class)]
    #[ORM\JoinColumn(nullable: false, onDelete: 'CASCADE')]
    private Bureau $bureau;

    #[ORM\Column(type: 'json')]
    private array $roles = [];

    #[ORM\Column(type: 'json')]
    private array $allowedPermissions = [];

    #[ORM\Column(type: 'json')]
    private array $deniedPermissions = [];

    #[ORM\Column(options: ['default' => true])]
    private bool $active = true;

    public function __construct(CompanyMembership $membership, Bureau $bureau, array $roles = [])
    {
        $company = $bureau->getCompany();
        if (!$company || ($company !== $membership->getCompany()
            && ($company->getId() === null || $company->getId() !== $membership->getCompany()->getId()))) {
            throw new \InvalidArgumentException('Agency and membership must belong to the same company.');
        }
        $this->membership = $membership;
        $this->bureau = $bureau;
        $this->setRoles($roles);
    }

    public function getId(): ?int { return $this->id; }
    public function getMembership(): CompanyMembership { return $this->membership; }
    public function getBureau(): Bureau { return $this->bureau; }
    public function getRoles(): array { return $this->roles; }
    public function setRoles(array $roles): void
    {
        foreach ($roles as $role) {
            if (!is_string($role) || !in_array($role, self::ROLES, true)) {
                throw new \InvalidArgumentException('Unsupported agency role.');
            }
        }
        $this->roles = array_values(array_unique($roles));
    }
    public function isActive(): bool { return $this->active; }
    public function setActive(bool $active): void { $this->active = $active; }
    public function getAllowedPermissions(): array { return $this->allowedPermissions; }
    public function getDeniedPermissions(): array { return $this->deniedPermissions; }
    public function setAllowedPermissions(array $permissions): void { $this->allowedPermissions = self::permissions($permissions); }
    public function setDeniedPermissions(array $permissions): void { $this->deniedPermissions = self::permissions($permissions); }
    private static function permissions(array $values): array
    {
        foreach ($values as $value) {
            if (!is_string($value) || !preg_match('/\A[a-z][a-z_.]*\z/', $value)) {
                throw new \InvalidArgumentException('Invalid permission name.');
            }
        }
        return array_values(array_unique($values));
    }
}
