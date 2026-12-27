<?php
declare(strict_types=1);
namespace App\Entity;
use Doctrine\ORM\Mapping as ORM;

#[ORM\Entity(readOnly:true)]
#[ORM\UniqueConstraint(name:'uniq_expense_vat_version',columns:['expense_id','version'])]
#[ORM\UniqueConstraint(name:'uniq_expense_vat_request',columns:['bureau_id','request_key'])]
class ExpenseVatAssessment
{
    #[ORM\Id,ORM\GeneratedValue,ORM\Column] private ?int $id=null;
    #[ORM\ManyToOne(targetEntity:Depense::class)]
    #[ORM\JoinColumn(nullable:false,onDelete:'RESTRICT')] private Depense $expense;
    #[ORM\Column] private int $companyId;
    #[ORM\Column] private int $bureauId;
    #[ORM\Column] private int $actorUserId;
    #[ORM\Column] private int $version;
    #[ORM\Column] private int $policyVersion;
    #[ORM\Column(type:'decimal',precision:10,scale:2)] private string $grossAmount;
    #[ORM\Column(type:'decimal',precision:10,scale:2)] private string $vatAmount;
    #[ORM\Column] private bool $recoverable;
    #[ORM\Column(length:80)] private string $requestKey;
    #[ORM\Column(length:1000)] private string $reason;
    #[ORM\Column(type:'datetime_immutable')] private \DateTimeImmutable $recordedAt;
    public function __construct(Depense $expense,int $company,int $agency,int $actor,int $policy,array $d)
    {
        $this->expense=$expense;$this->companyId=$company;$this->bureauId=$agency;$this->actorUserId=$actor;$this->version=$d['expectedVersion']+1;$this->policyVersion=$policy;
        $this->grossAmount=$d['grossAmount'];$this->vatAmount=$d['vatAmount'];$this->recoverable=$d['recoverable'];$this->requestKey=$d['requestKey'];$this->reason=$d['reason'];$this->recordedAt=new \DateTimeImmutable('now',new \DateTimeZone('UTC'));
    }
    public function getId(): ?int{return $this->id;}
    public function matches(int $expense,int $company,int $agency,array $d): bool{return $this->expense->getId()===$expense&&$this->companyId===$company&&$this->bureauId===$agency&&$this->version===$d['expectedVersion']+1&&$this->requestKey===$d['requestKey']&&$this->grossAmount===$d['grossAmount']&&$this->vatAmount===$d['vatAmount']&&$this->recoverable===$d['recoverable']&&$this->reason===$d['reason'];}
    public function data(): array
    {
        $gross=\App\Service\WorkspacePricingMoney::cents($this->grossAmount);$vat=\App\Service\WorkspacePricingMoney::cents($this->vatAmount);
        return ['id'=>$this->id,'expenseId'=>$this->expense->getId(),'companyId'=>$this->companyId,'agencyId'=>$this->bureauId,'version'=>$this->version,'policyVersion'=>$this->policyVersion,
            'grossAmount'=>$this->grossAmount,'vatAmount'=>$this->vatAmount,'netAmount'=>\App\Service\WorkspacePricingMoney::format($gross-$vat),'recoverable'=>$this->recoverable,
            'recoverableVatAmount'=>$this->recoverable?$this->vatAmount:'0.00','operatingCost'=>\App\Service\WorkspacePricingMoney::format($this->recoverable?$gross-$vat:$gross),
            'actorUserId'=>$this->actorUserId,'reason'=>$this->reason,'recordedAt'=>$this->recordedAt->format(DATE_ATOM),'newCashMovement'=>'0.00'];
    }
}
