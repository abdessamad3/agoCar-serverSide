<?php
declare(strict_types=1);
namespace App\Entity;
use Doctrine\ORM\Mapping as ORM;

#[ORM\Entity(readOnly:true)]
#[ORM\UniqueConstraint(name:'uniq_supplier_state_version',columns:['supplier_id','source_version'])]
#[ORM\UniqueConstraint(name:'uniq_supplier_state_request',columns:['bureau_id','request_key'])]
class SupplierStateChange
{
    #[ORM\Id,ORM\GeneratedValue,ORM\Column] private ?int $id=null;
    #[ORM\ManyToOne(targetEntity:Fournisseur::class)]
    #[ORM\JoinColumn(nullable:false,onDelete:'RESTRICT')] private Fournisseur $supplier;
    #[ORM\Column] private int $companyId;
    #[ORM\Column] private int $bureauId;
    #[ORM\Column] private int $actorUserId;
    #[ORM\Column] private int $sourceVersion;
    #[ORM\Column(length:12)] private string $action;
    #[ORM\Column(length:80)] private string $requestKey;
    #[ORM\Column(length:1000)] private string $reason;
    #[ORM\Column(type:'datetime_immutable')] private \DateTimeImmutable $recordedAt;
    public function __construct(Fournisseur $supplier,int $company,int $actor,string $action,array $d)
    {
        if(!in_array($action,['archive','reactivate'],true))throw new \LogicException('Unsupported supplier state action.');
        $this->supplier=$supplier;$this->companyId=$company;$this->bureauId=$supplier->getBureau()->getId();$this->actorUserId=$actor;$this->sourceVersion=$d['expectedVersion'];$this->action=$action;$this->requestKey=$d['requestKey'];$this->reason=$d['reason'];$this->recordedAt=new \DateTimeImmutable('now',new \DateTimeZone('UTC'));
    }
    public function getId(): ?int{return $this->id;}
    public function getRecordedAt(): \DateTimeImmutable{return $this->recordedAt;}
    public function matches(int $supplierId,string $action,array $d): bool{return $this->supplier->getId()===$supplierId&&$this->action===$action&&$this->sourceVersion===$d['expectedVersion']&&$this->requestKey===$d['requestKey']&&$this->reason===$d['reason'];}
    public function data(): array{return ['id'=>$this->id,'supplierId'=>$this->supplier->getId(),'companyId'=>$this->companyId,'agencyId'=>$this->bureauId,'actorUserId'=>$this->actorUserId,'sourceVersion'=>$this->sourceVersion,'requestVersion'=>$this->sourceVersion+1,'action'=>$this->action,'status'=>$this->action==='archive'?'archived':'active','reason'=>$this->reason,'recordedAt'=>$this->recordedAt->format(DATE_ATOM)];}
}
