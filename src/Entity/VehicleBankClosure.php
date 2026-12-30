<?php
declare(strict_types=1);
namespace App\Entity;
use Doctrine\ORM\Mapping as ORM;

/** Explicit bank confirmation, never an invented cash payment or debt write-off. */
#[ORM\Entity(readOnly:true)]
#[ORM\UniqueConstraint(name:'uniq_vehicle_bank_closure_financing',columns:['financing_id'])]
#[ORM\UniqueConstraint(name:'uniq_vehicle_bank_closure_request',columns:['company_id','bureau_id','request_key'])]
class VehicleBankClosure
{
    #[ORM\Id,ORM\GeneratedValue,ORM\Column] private ?int $id=null;
    #[ORM\ManyToOne(targetEntity:VehicleBankFinancing::class),ORM\JoinColumn(nullable:false,onDelete:'RESTRICT')] private VehicleBankFinancing $financing;
    #[ORM\Column] private int $companyId;
    #[ORM\Column] private int $bureauId;
    #[ORM\Column] private int $sourceScheduleVersion;
    #[ORM\Column] private int $sourcePaymentSequence;
    #[ORM\Column] private int $actorUserId;
    #[ORM\Column(length:80)] private string $requestKey;
    #[ORM\Column(length:1000)] private string $reason;
    #[ORM\Column(length:150)] private string $bankReference;
    #[ORM\Column(type:'datetime_immutable')] private \DateTimeImmutable $confirmedAt;
    #[ORM\Column(type:'datetime_immutable')] private \DateTimeImmutable $recordedAt;
    #[ORM\Column(type:'json')] private array $reviewedClosure;
    public function __construct(VehicleBankFinancing $f,int $actor,array $d,\DateTimeImmutable $at)
    {
        $this->financing=$f;$this->companyId=$f->getCompanyId();$this->bureauId=$f->getAgencyId();$this->actorUserId=$actor;$this->sourceScheduleVersion=$d['expectedScheduleVersion'];$this->sourcePaymentSequence=$d['expectedPaymentSequence'];$this->requestKey=$d['requestKey'];$this->reason=$d['reason'];$this->bankReference=$d['bankReference'];$this->confirmedAt=$d['confirmedAt'];$this->recordedAt=$at;$this->reviewedClosure=$d['reviewedClosure'];
    }
    public function getId(): ?int{return $this->id;}
    public function matches(int $id,array $d): bool{return $this->financing->getId()===$id&&$this->sourceScheduleVersion===$d['expectedScheduleVersion']&&$this->sourcePaymentSequence===$d['expectedPaymentSequence']&&$this->bankReference===$d['bankReference']&&$this->confirmedAt==$d['confirmedAt']&&$this->requestKey===$d['requestKey']&&$this->reason===$d['reason']&&\App\Service\JsonSnapshotEquality::same($this->reviewedClosure,$d['reviewedClosure']);}
    public function matchesState(VehicleBankFinancing $f,VehicleBankScheduleVersion $v,array $state): bool
    {
        $p=$this->reviewedClosure;return $this->financing->getId()===$f->getId()&&$this->companyId===$f->getCompanyId()&&$this->bureauId===$f->getAgencyId()&&$this->sourceScheduleVersion===$v->data()['version']&&$this->sourcePaymentSequence===$state['paymentSequence']&&$state['paymentSequence']>0&&$state['outstandingBankObligation']==='0.00'&&($p['financingId']??null)===$f->getId()&&($p['companyId']??null)===$f->getCompanyId()&&($p['agencyId']??null)===$f->getAgencyId()&&($p['vehicleId']??null)===$f->getVehicleId()&&($p['vehicleRegistration']??null)===$v->data()['vehicleRegistration']&&($p['sourceScheduleVersion']??null)===$this->sourceScheduleVersion&&($p['sourcePaymentSequence']??null)===$this->sourcePaymentSequence&&($p['outstandingBankObligation']??null)==='0.00'&&($p['totalPaidAmount']??null)===$state['totalPaidAmount']&&($p['bankReference']??null)===$this->bankReference&&($p['confirmedAt']??null)===$this->confirmedAt->format(DATE_ATOM);
    }
    public function data(): array{return ['id'=>$this->id,'financingId'=>$this->financing->getId(),'companyId'=>$this->companyId,'agencyId'=>$this->bureauId,'sourceScheduleVersion'=>$this->sourceScheduleVersion,'sourcePaymentSequence'=>$this->sourcePaymentSequence,'bankReference'=>$this->bankReference,'confirmedAt'=>$this->confirmedAt->format(DATE_ATOM),'recordedAt'=>$this->recordedAt->format(DATE_ATOM),'actorUserId'=>$this->actorUserId,'reason'=>$this->reason,'financingClosed'=>true,'bankClosureConfirmed'=>true,'paymentRecorded'=>false,'newCashMovement'=>'0.00','newOperatingExpense'=>'0.00'];}
}
