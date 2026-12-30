<?php
declare(strict_types=1);
namespace App\Entity;
use Doctrine\ORM\Mapping as ORM;

/** Immutable accepted bank rows. Recording a schedule never records a payment. */
#[ORM\Entity(readOnly:true)]
#[ORM\UniqueConstraint(name:'uniq_vehicle_bank_schedule_version',columns:['financing_id','version_number'])]
#[ORM\UniqueConstraint(name:'uniq_bank_schedule_request',columns:['financing_id','request_key'])]
class VehicleBankScheduleVersion
{
    #[ORM\Id,ORM\GeneratedValue,ORM\Column] private ?int $id=null;
    #[ORM\ManyToOne(targetEntity:VehicleBankFinancing::class),ORM\JoinColumn(nullable:false,onDelete:'RESTRICT')] private VehicleBankFinancing $financing;
    #[ORM\Column] private int $companyId;
    #[ORM\Column] private int $bureauId;
    #[ORM\Column] private int $versionNumber;
    #[ORM\Column] private int $actorUserId;
    #[ORM\Column(type:'json')] private array $snapshot;
    #[ORM\Column(length:80,nullable:true)] private ?string $requestKey=null;
    #[ORM\Column(length:1000)] private string $reason;
    #[ORM\Column(type:'datetime_immutable')] private \DateTimeImmutable $recordedAt;
    public function __construct(VehicleBankFinancing $financing,int $version,int $actor,array $snapshot,string $reason,\DateTimeImmutable $at,?string $requestKey=null)
    {
        if($version<1||($snapshot['vehicleId']??null)!==$financing->getVehicleId()||($snapshot['companyId']??null)!==$financing->getCompanyId()||($snapshot['agencyId']??null)!==$financing->getAgencyId())throw new \LogicException('A scoped reviewed bank table is required.');
        $this->financing=$financing;$this->companyId=$financing->getCompanyId();$this->bureauId=$financing->getAgencyId();$this->versionNumber=$version;$this->actorUserId=$actor;$this->snapshot=$snapshot;$this->reason=$reason;$this->recordedAt=$at;$this->requestKey=$requestKey;
    }
    public function getId(): ?int{return $this->id;}
    public function matchesSource(VehicleBankFinancing $financing,int $version): bool{return $this->financing->getId()===$financing->getId()&&$this->companyId===$financing->getCompanyId()&&$this->bureauId===$financing->getAgencyId()&&$this->versionNumber===$version;}
    public function matchesUpdate(string $key,string $reason,array $snapshot): bool{return $this->requestKey===$key&&$this->reason===$reason&&\App\Service\JsonSnapshotEquality::same($this->snapshot,$snapshot);}
    public function snapshot(): array{return $this->snapshot;}
    public function data(): array{return ['id'=>$this->id,'financingId'=>$this->financing->getId(),'version'=>$this->versionNumber,'actorUserId'=>$this->actorUserId,'reason'=>$this->reason,'recordedAt'=>$this->recordedAt->format(DATE_ATOM),'scheduleRecorded'=>true,'paymentRecorded'=>false,'newCashMovement'=>'0.00']+array_intersect_key($this->snapshot,array_flip(['inputMode','frequency','installmentCount','installments','totalScheduledAmount','currency','vehicleRegistration','zeroObligationConfirmation','installmentOrigins']));}
}
