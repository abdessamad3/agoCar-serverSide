<?php
declare(strict_types=1);
namespace App\Entity;
use Doctrine\ORM\Mapping as ORM;
#[ORM\Entity]
#[ORM\UniqueConstraint(name:'uniq_upload_limit_scope',columns:['scope_key'])]
class UploadLimitPolicy
{
    #[ORM\Id,ORM\GeneratedValue,ORM\Column] private ?int $id=null;
    #[ORM\Column(length:40)] private string $scopeKey;
    #[ORM\ManyToOne(targetEntity:Company::class),ORM\JoinColumn(nullable:true,onDelete:'RESTRICT')] private ?Company $company=null;
    #[ORM\Column(nullable:true)] private ?int $maxImageBytes=null;
    #[ORM\Column(nullable:true)] private ?int $maxPdfBytes=null;
    #[ORM\Column] private int $version=0;
    #[ORM\Column] private int $actorUserId=0;
    #[ORM\Column(length:1000)] private string $reason='Approved default upload limits';
    #[ORM\Column(type:'datetime_immutable')] private \DateTimeImmutable $recordedAt;
    public function __construct(?Company $company){$this->company=$company;$this->scopeKey=$company===null?'platform':'company:'.$company->getId();$this->recordedAt=new \DateTimeImmutable('now',new \DateTimeZone('UTC'));}
    public function getId(): ?int{return $this->id;}
    public function matchesScope(?Company $company): bool{return $this->scopeKey===($company===null?'platform':'company:'.$company->getId())&&$this->company?->getId()===$company?->getId();}
    public function change(array $d,int $actor): void{$this->maxImageBytes=$d['maxImageBytes'];$this->maxPdfBytes=$d['maxPdfBytes'];$this->actorUserId=$actor;$this->reason=$d['reason'];$this->recordedAt=new \DateTimeImmutable('now',new \DateTimeZone('UTC'));++$this->version;}
    public function data(): array{return ['id'=>$this->id,'companyId'=>$this->company?->getId(),'maxImageBytes'=>$this->maxImageBytes,'maxPdfBytes'=>$this->maxPdfBytes,'version'=>$this->version,'actorUserId'=>$this->actorUserId,'reason'=>$this->reason,'recordedAt'=>$this->recordedAt->format(DATE_ATOM)];}
}
