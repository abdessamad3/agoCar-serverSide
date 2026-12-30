<?php
declare(strict_types=1);
namespace App\Entity;
use Doctrine\ORM\Mapping as ORM;

/** Original bank contract attribution survives vehicle archive and agency transfer. */
#[ORM\Entity(readOnly:true)]
#[ORM\UniqueConstraint(name:'uniq_bank_financing_request',columns:['company_id','bureau_id','request_key'])]
class VehicleBankFinancing
{
    #[ORM\Id,ORM\GeneratedValue,ORM\Column] private ?int $id=null;
    #[ORM\ManyToOne(targetEntity:Voiture::class),ORM\JoinColumn(nullable:false,onDelete:'RESTRICT')] private Voiture $vehicle;
    #[ORM\ManyToOne(targetEntity:Company::class),ORM\JoinColumn(nullable:false,onDelete:'RESTRICT')] private Company $company;
    #[ORM\ManyToOne(targetEntity:Bureau::class),ORM\JoinColumn(nullable:false,onDelete:'RESTRICT')] private Bureau $bureau;
    #[ORM\Column] private int $actorUserId;
    #[ORM\Column(type:'json',nullable:true)] private ?array $fundingBasis=null;
    #[ORM\Column(length:150)] private string $bankName;
    #[ORM\Column(length:100,nullable:true)] private ?string $contractReference;
    #[ORM\Column(length:80)] private string $requestKey;
    #[ORM\Column(length:1000)] private string $reason;
    #[ORM\Column(type:'datetime_immutable')] private \DateTimeImmutable $recordedAt;
    public function __construct(Voiture $vehicle,Company $company,Bureau $bureau,int $actor,array $d,\DateTimeImmutable $at)
    {
        if($vehicle->getBureau()?->getId()!==$bureau->getId()||$bureau->getCompany()?->getId()!==$company->getId())throw new \LogicException('A scoped original financing vehicle is required.');
        $this->fundingBasis=$d['financingBasis']??null;$this->vehicle=$vehicle;$this->company=$company;$this->bureau=$bureau;$this->actorUserId=$actor;$this->bankName=$d['bankName'];$this->contractReference=$d['contractReference'];$this->requestKey=$d['requestKey'];$this->reason=$d['reason'];$this->recordedAt=$at;
    }
    public function getId(): ?int{return $this->id;}
    public function getVehicleId(): int{return $this->vehicle->getId();}
    public function getCompanyId(): int{return $this->company->getId();}
    public function getAgencyId(): int{return $this->bureau->getId();}
    public function getFundingBasis(): ?array{return $this->fundingBasis;}
    public function matches(array $d): bool{return \App\Service\JsonSnapshotEquality::same($this->fundingBasis??[],$d['financingBasis']??[])&&$this->getVehicleId()===$d['vehicleId']&&$this->bankName===$d['bankName']&&$this->contractReference===$d['contractReference']&&$this->requestKey===$d['requestKey']&&$this->reason===$d['reason'];}
    public function data(): array{return ['id'=>$this->id,'vehicleId'=>$this->getVehicleId(),'companyId'=>$this->getCompanyId(),'agencyId'=>$this->getAgencyId(),'bankName'=>$this->bankName,'contractReference'=>$this->contractReference,'actorUserId'=>$this->actorUserId,'reason'=>$this->reason,'recordedAt'=>$this->recordedAt->format(DATE_ATOM),'financingType'=>'bank','financingBasis'=>$this->fundingBasis];}
}
