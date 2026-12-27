<?php
declare(strict_types=1);
namespace App\Entity;
use Doctrine\ORM\Mapping as ORM;
use App\Service\WorkspacePricingMoney as Money;
use App\Enum\StatusEnum;

#[ORM\Entity]
#[ORM\UniqueConstraint(name:'uniq_expense_record_request',columns:['bureau_id','request_key'])]
class WorkspaceExpenseRecord
{
    #[ORM\Id,ORM\GeneratedValue,ORM\Column] private ?int $id=null;
    #[ORM\OneToOne(targetEntity:Depense::class)]
    #[ORM\JoinColumn(nullable:false,onDelete:'RESTRICT')] private Depense $expense;
    #[ORM\ManyToOne(targetEntity:Fournisseur::class)]
    #[ORM\JoinColumn(nullable:true,onDelete:'RESTRICT')] private ?Fournisseur $supplier;
    #[ORM\Column(length:255,nullable:true)] private ?string $supplierName;
    #[ORM\Column(nullable:true)] private ?int $vehicleId;
    #[ORM\Column] private int $companyId;
    #[ORM\Column] private int $bureauId;
    #[ORM\Column] private int $actorUserId;
    #[ORM\Column] private int $version=1;
    #[ORM\Column(length:80)] private string $requestKey;
    #[ORM\Column(type:'decimal',precision:10,scale:2)] private string $amount;
    #[ORM\Column(length:50)] private string $category;
    #[ORM\Column(length:1000,nullable:true)] private ?string $description;
    #[ORM\Column(type:'datetime_immutable')] private \DateTimeImmutable $incurredAt;
    #[ORM\Column(type:'date_immutable',nullable:true)] private ?\DateTimeImmutable $dueDate;
    #[ORM\Column(length:64)] private string $timezone;
    #[ORM\Column(type:'datetime_immutable')] private \DateTimeImmutable $recordedAt;
    public function __construct(Depense $expense,?Fournisseur $supplier,int $company,int $agency,int $actor,array $d,string $timezone)
    {
        $this->expense=$expense;$this->supplier=$supplier;$this->supplierName=$supplier?->getRaisonSociale();$this->vehicleId=$d['vehicleId'];$this->companyId=$company;$this->bureauId=$agency;$this->actorUserId=$actor;$this->requestKey=$d['requestKey'];$this->amount=$d['amount'];$this->category=$d['category'];$this->description=$d['description'];$this->incurredAt=$d['incurredAt'];$this->dueDate=$d['dueDate'];$this->timezone=$timezone;$this->recordedAt=$expense->getCreeAu();
    }
    public function getId(): ?int{return $this->id;}
    public function getExpense(): Depense{return $this->expense;}
    public function getVersion(): int{return $this->version;}
    public function matches(array $d): bool{return $this->requestKey===$d['requestKey']&&$this->amount===$d['amount']&&$this->category===$d['category']&&$this->description===$d['description']&&$this->incurredAt==$d['incurredAt']&&$this->dueDate==$d['dueDate']&&$this->supplier?->getId()===$d['supplierId']&&$this->vehicleId===$d['vehicleId'];}
    public function recordPayment(ExpensePaymentReceipt $proof): void
    {
        $paid=Money::cents($this->expense->getMontantPaye()??'0.00',false);$data=$proof->data();$next=$paid+Money::cents($data['amount'],false);
        if($proof->getId()===null||$data['expenseRecordId']!==$this->id||$data['sourceVersion']!==$this->version||Money::format($next)!==$data['paidAfterPayment']||$next>Money::cents($this->amount,false))throw new \LogicException('A persisted current expense payment is required.');
        $this->expense->setMontantPaye(Money::format($next))->setStatut($next===Money::cents($this->amount,false)?StatusEnum::PAYEE:StatusEnum::PARTIEL);
        if($this->expense->getDatePaiement()===null||$proof->getPaidAt()>$this->expense->getDatePaiement())$this->expense->setDatePaiement($proof->getPaidAt());++$this->version;
    }
    public function data(): array{return ['recordId'=>$this->id,'expenseId'=>$this->expense->getId(),'companyId'=>$this->companyId,'agencyId'=>$this->bureauId,'supplierId'=>$this->supplier?->getId(),'supplierName'=>$this->supplierName,'vehicleId'=>$this->vehicleId,'version'=>$this->version,'amount'=>$this->amount,'category'=>$this->category,'description'=>$this->description,'incurredAt'=>$this->incurredAt->format(DATE_ATOM),'dueDate'=>$this->dueDate?->format('Y-m-d'),'timezone'=>$this->timezone,'recordedAt'=>$this->recordedAt->format(DATE_ATOM),'actorUserId'=>$this->actorUserId];}
}
