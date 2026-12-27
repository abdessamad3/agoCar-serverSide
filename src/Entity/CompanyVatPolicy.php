<?php
declare(strict_types=1);
namespace App\Entity;
use Doctrine\ORM\Mapping as ORM;

#[ORM\Entity]
class CompanyVatPolicy
{
    #[ORM\Id,ORM\GeneratedValue,ORM\Column] private ?int $id=null;
    #[ORM\OneToOne(targetEntity:Company::class)]
    #[ORM\JoinColumn(nullable:false,onDelete:'RESTRICT')] private Company $company;
    #[ORM\Column(options:['default'=>false])] private bool $enabled=false;
    #[ORM\Column] private int $version=0;
    public function __construct(Company $company){$this->company=$company;}
    public function getId(): ?int{return $this->id;}
    public function configure(bool $enabled): void{$this->enabled=$enabled;++$this->version;}
    public function data(): array{return ['companyId'=>$this->company->getId(),'enabled'=>$this->enabled,'version'=>$this->version,'enforcedIn'=>['expense_vat_classification']];}
}
