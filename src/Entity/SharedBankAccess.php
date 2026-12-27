<?php
declare(strict_types=1);
namespace App\Entity;
use Doctrine\ORM\Mapping as ORM;

#[ORM\Entity]
#[ORM\UniqueConstraint(name: 'uniq_shared_bank_member', columns: ['bank_id', 'membership_id'])]
class SharedBankAccess
{
    #[ORM\Id, ORM\GeneratedValue, ORM\Column] private ?int $id = null;
    #[ORM\ManyToOne(targetEntity: SharedBankAccount::class)]
    #[ORM\JoinColumn(nullable: false, onDelete: 'RESTRICT')] private SharedBankAccount $bank;
    #[ORM\ManyToOne(targetEntity: CompanyMembership::class)]
    #[ORM\JoinColumn(nullable: false, onDelete: 'RESTRICT')] private CompanyMembership $membership;
    #[ORM\Column] private bool $enabled=false;
    #[ORM\Column] private int $version=0;
    public function __construct(SharedBankAccount $bank, CompanyMembership $membership) { $this->bank=$bank; $this->membership=$membership; }
    public function change(bool $enabled): void { $this->enabled=$enabled; ++$this->version; }
    public function data(): array { return ['bankId'=>$this->bank->getId(), 'membershipId'=>$this->membership->getId(), 'enabled'=>$this->enabled, 'version'=>$this->version]; }
}
