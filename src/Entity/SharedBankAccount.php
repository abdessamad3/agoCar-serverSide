<?php
declare(strict_types=1);
namespace App\Entity;
use Doctrine\ORM\Mapping as ORM;

#[ORM\Entity(readOnly: true)]
#[ORM\UniqueConstraint(name: 'uniq_shared_bank_request', columns: ['company_id', 'request_key'])]
class SharedBankAccount
{
    #[ORM\Id, ORM\GeneratedValue, ORM\Column] private ?int $id = null;
    #[ORM\ManyToOne(targetEntity: Company::class)]
    #[ORM\JoinColumn(nullable: false, onDelete: 'RESTRICT')] private Company $company;
    #[ORM\Column(length: 80)] private string $requestKey;
    #[ORM\Column(type: 'json')] private array $definition;
    #[ORM\Column] private int $actorUserId;
    #[ORM\Column(type: 'datetime_immutable')] private \DateTimeImmutable $createdAt;
    public function __construct(Company $company, int $actor, array $definition)
    {
        $this->company=$company; $this->actorUserId=$actor; $this->requestKey=$definition['requestKey'];
        $this->definition=$definition; $this->createdAt=new \DateTimeImmutable('now', new \DateTimeZone('UTC'));
    }
    public function getId(): ?int { return $this->id; }
    public function getActorUserId(): int { return $this->actorUserId; }
    public function getCompany(): Company { return $this->company; }
    public function definition(): array { return $this->definition; }
    public function matches(array $definition): bool { $old=$this->definition; ksort($old); ksort($definition); return $old===$definition; }
    public function data(): array { return ['id'=>$this->id, 'companyId'=>$this->company->getId(), 'name'=>$this->definition['name'], 'kind'=>'bank', 'currency'=>'MAD', 'shared'=>true, 'scope'=>'company_shared_bank']; }
}
