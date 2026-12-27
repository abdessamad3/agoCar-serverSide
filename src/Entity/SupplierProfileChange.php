<?php
declare(strict_types=1);
namespace App\Entity;
use Doctrine\ORM\Mapping as ORM;

#[ORM\Entity(readOnly:true)]
#[ORM\UniqueConstraint(name:'uniq_supplier_profile_version',columns:['supplier_id','source_version'])]
#[ORM\UniqueConstraint(name:'uniq_supplier_profile_request',columns:['bureau_id','request_key'])]
class SupplierProfileChange
{
    #[ORM\Id,ORM\GeneratedValue,ORM\Column] private ?int $id=null;
    #[ORM\ManyToOne(targetEntity:Fournisseur::class)]
    #[ORM\JoinColumn(nullable:false,onDelete:'RESTRICT')] private Fournisseur $supplier;
    #[ORM\Column] private int $companyId;
    #[ORM\Column] private int $bureauId;
    #[ORM\Column] private int $actorUserId;
    #[ORM\Column] private int $sourceVersion;
    #[ORM\Column(length:80)] private string $requestKey;
    #[ORM\Column(length:1000)] private string $reason;
    #[ORM\Column(type:'json')] private array $beforeProfile;
    #[ORM\Column(type:'json')] private array $afterProfile;
    #[ORM\Column(type:'datetime_immutable')] private \DateTimeImmutable $recordedAt;
    public function __construct(Fournisseur $supplier,int $company,int $actor,array $data,array $after)
    {
        $this->supplier=$supplier;$this->companyId=$company;$this->bureauId=$supplier->getBureau()->getId();$this->actorUserId=$actor;$this->sourceVersion=$data['expectedVersion'];$this->requestKey=$data['requestKey'];$this->reason=$data['reason'];$this->beforeProfile=$supplier->workspaceProfile();$this->afterProfile=$after;$this->recordedAt=new \DateTimeImmutable('now',new \DateTimeZone('UTC'));
    }
    public function getId(): ?int{return $this->id;}
    public function getRecordedAt(): \DateTimeImmutable{return $this->recordedAt;}
    public function matches(int $supplierId,array $data,array $after): bool{return $this->supplier->getId()===$supplierId&&$this->sourceVersion===$data['expectedVersion']&&$this->requestKey===$data['requestKey']&&$this->reason===$data['reason']&&Fournisseur::normalizeWorkspaceProfile($this->afterProfile)===$after;}
    public function data(): array{return ['id'=>$this->id,'supplierId'=>$this->supplier->getId(),'companyId'=>$this->companyId,'agencyId'=>$this->bureauId,'actorUserId'=>$this->actorUserId,'sourceVersion'=>$this->sourceVersion,'requestVersion'=>$this->sourceVersion+1,'before'=>$this->beforeProfile,'after'=>$this->afterProfile,'reason'=>$this->reason,'recordedAt'=>$this->recordedAt->format(DATE_ATOM)];}
}
