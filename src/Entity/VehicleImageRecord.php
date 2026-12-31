<?php
declare(strict_types=1);
namespace App\Entity;
use Doctrine\ORM\Mapping as ORM;

/** Retained private gallery evidence; archive/selection must not rewrite this ownership. */
#[ORM\Entity(readOnly:true)]
#[ORM\UniqueConstraint(name:'uniq_vehicle_image_request',columns:['company_id','request_key'])]
#[ORM\Index(name:'idx_vehicle_image_source',columns:['vehicle_id','company_id'])]
class VehicleImageRecord
{
    #[ORM\Id,ORM\GeneratedValue,ORM\Column] private ?int $id=null;
    #[ORM\ManyToOne(targetEntity:Voiture::class),ORM\JoinColumn(nullable:false,onDelete:'RESTRICT')] private Voiture $vehicle;
    #[ORM\ManyToOne(targetEntity:StoredPrivateFile::class),ORM\JoinColumn(nullable:false,onDelete:'RESTRICT')] private StoredPrivateFile $original;
    #[ORM\Column] private int $companyId;
    #[ORM\Column] private int $bureauId;
    #[ORM\Column] private int $actorUserId;
    #[ORM\Column(length:80)] private string $requestKey;
    #[ORM\Column(length:1000,nullable:true)] private ?string $reason;
    #[ORM\Column(length:255)] private string $originalName;
    #[ORM\Column(type:'json')] private array $originalEvidence;
    #[ORM\Column(type:'datetime_immutable')] private \DateTimeImmutable $recordedAt;
    public function __construct(Voiture $vehicle,StoredPrivateFile $original,int $actor,array $data)
    {
        $e=$original->data();if($e['category']!=='vehicle_images'||$e['companyId']!==$vehicle->getBureau()->getCompany()->getId()||$e['agencyId']!==$vehicle->getBureau()->getId())throw new \LogicException('Vehicle image ownership is inconsistent.');
        $this->vehicle=$vehicle;$this->original=$original;$this->companyId=$e['companyId'];$this->bureauId=$e['agencyId'];$this->actorUserId=$actor;$this->requestKey=$data['requestKey'];$this->reason=$data['reason'];$this->originalName=$data['originalName'];
        $this->originalEvidence=array_intersect_key($e,array_flip(['companyId','agencyId','category','storedName','bytes','digest','mime']));$this->recordedAt=new \DateTimeImmutable('now',new \DateTimeZone('UTC'));
    }
    public function getId(): ?int{return $this->id;}
    public function original(): StoredPrivateFile{return $this->original;}
    public function originalEvidence(): array{return $this->originalEvidence;}
    public function originalName(): string{return $this->originalName;}
    public function matches(int $vehicleId,array $data): bool
    {
        $e=$this->originalEvidence;return $this->vehicle->getId()===$vehicleId&&$this->requestKey===$data['requestKey']&&$this->reason===$data['reason']&&$this->originalName===$data['originalName']&&$e['mime']===$data['mime']&&$e['bytes']===$data['size']&&hash_equals($e['digest'],$data['digest']);
    }
    public function data(): array
    {
        return ['id'=>$this->id,'vehicleId'=>$this->vehicle->getId(),'companyId'=>$this->companyId,'agencyId'=>$this->bureauId,'actorUserId'=>$this->actorUserId,'originalName'=>$this->originalName,'mime'=>$this->originalEvidence['mime'],'size'=>$this->originalEvidence['bytes'],'reason'=>$this->reason,'recordedAt'=>$this->recordedAt->format(DATE_ATOM),'url'=>'/api/workspaces/vehicles/'.$this->vehicle->getId().'/images/'.$this->id.'/download'];
    }
}
