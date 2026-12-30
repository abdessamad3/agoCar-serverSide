<?php
declare(strict_types=1);
namespace App\Entity;
use Doctrine\ORM\Mapping as ORM;

/** Private immutable file attribution; bytes stay in protected backend storage. */
#[ORM\Entity(readOnly:true)]
#[ORM\UniqueConstraint(name:'uniq_vehicle_bank_document_request',columns:['company_id','bureau_id','request_key'])]
class VehicleBankDocument
{
    #[ORM\Id,ORM\GeneratedValue,ORM\Column] private ?int $id=null;
    #[ORM\ManyToOne(targetEntity:VehicleBankFinancing::class),ORM\JoinColumn(nullable:false,onDelete:'RESTRICT')] private VehicleBankFinancing $financing;
    #[ORM\ManyToOne(targetEntity:VehicleBankScheduleVersion::class),ORM\JoinColumn(nullable:true,onDelete:'RESTRICT')] private ?VehicleBankScheduleVersion $schedule=null;
    #[ORM\ManyToOne(targetEntity:VehicleBankPayment::class),ORM\JoinColumn(nullable:true,onDelete:'RESTRICT')] private ?VehicleBankPayment $payment=null;
    #[ORM\ManyToOne(targetEntity:VehicleBankClosure::class),ORM\JoinColumn(nullable:true,onDelete:'RESTRICT')] private ?VehicleBankClosure $closure=null;
    #[ORM\Column] private int $companyId;
    #[ORM\Column] private int $bureauId;
    #[ORM\Column] private int $actorUserId;
    #[ORM\Column(length:16)] private string $targetType;
    #[ORM\Column(length:80)] private string $requestKey;
    #[ORM\Column(length:1000,nullable:true)] private ?string $reason;
    #[ORM\Column(length:40)] private string $storedName;
    #[ORM\Column(length:255)] private string $originalName;
    #[ORM\Column(length:32)] private string $mime;
    #[ORM\Column] private int $size;
    #[ORM\Column(length:64)] private string $digest;
    #[ORM\Column(type:'datetime_immutable')] private \DateTimeImmutable $recordedAt;
    public function __construct(VehicleBankFinancing $f,VehicleBankScheduleVersion|VehicleBankPayment|VehicleBankClosure|null $target,int $actor,array $d,string $storedName)
    {
        $this->financing=$f;$this->companyId=$f->getCompanyId();$this->bureauId=$f->getAgencyId();$this->actorUserId=$actor;$this->targetType=$d['targetType'];
        if($target instanceof VehicleBankScheduleVersion)$this->schedule=$target;elseif($target instanceof VehicleBankPayment)$this->payment=$target;elseif($target instanceof VehicleBankClosure)$this->closure=$target;
        $this->requestKey=$d['requestKey'];$this->reason=$d['reason'];$this->storedName=$storedName;$this->originalName=$d['originalName'];$this->mime=$d['mime'];$this->size=$d['size'];$this->digest=$d['digest'];$this->recordedAt=new \DateTimeImmutable('now',new \DateTimeZone('UTC'));
        if($this->target()['type']!==$d['targetType']||$this->target()['id']!==$d['targetId'])throw new \LogicException('A consistent bank document target is required.');
    }
    public function getId(): ?int{return $this->id;}
    public function getStoredName(): string{return $this->storedName;}
    public function getOriginalName(): string{return $this->originalName;}
    public function getMime(): string{return $this->mime;}
    public function getSize(): int{return $this->size;}
    public function getDigest(): string{return $this->digest;}
    public function target(): array
    {
        $links=array_filter(['schedule'=>$this->schedule,'payment'=>$this->payment,'closure'=>$this->closure]);
        if($links===[]&&$this->targetType==='financing')return ['type'=>'financing','id'=>$this->financing->getId()];
        if(count($links)===1&&isset($links[$this->targetType]))return ['type'=>$this->targetType,'id'=>$links[$this->targetType]->getId()];return ['type'=>'invalid','id'=>0];
    }
    public function matches(int $id,array $d): bool{return $this->financing->getId()===$id&&$this->target()['type']===$d['targetType']&&$this->target()['id']===$d['targetId']&&$this->requestKey===$d['requestKey']&&$this->reason===$d['reason']&&$this->originalName===$d['originalName']&&$this->mime===$d['mime']&&$this->size===$d['size']&&hash_equals($this->digest,$d['digest']);}
    public function data(): array{return ['id'=>$this->id,'financingId'=>$this->financing->getId(),'companyId'=>$this->companyId,'agencyId'=>$this->bureauId,'actorUserId'=>$this->actorUserId,'targetType'=>$this->target()['type'],'targetId'=>$this->target()['id'],'originalName'=>$this->originalName,'mime'=>$this->mime,'size'=>$this->size,'reason'=>$this->reason,'recordedAt'=>$this->recordedAt->format(DATE_ATOM),'url'=>'/api/workspaces/vehicle-financing/'.$this->financing->getId().'/documents/'.$this->id.'/download'];}
}
