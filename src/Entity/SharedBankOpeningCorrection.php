<?php
declare(strict_types=1);
namespace App\Entity;
use Doctrine\ORM\Mapping as ORM;

#[ORM\Entity(readOnly: true)]
#[ORM\UniqueConstraint(name: 'uniq_shared_opening_version', columns: ['bank_id','source_version'])]
#[ORM\UniqueConstraint(name: 'uniq_shared_opening_request', columns: ['company_id','request_key'])]
class SharedBankOpeningCorrection
{
    #[ORM\Id, ORM\GeneratedValue, ORM\Column] private ?int $id=null;
    #[ORM\ManyToOne(targetEntity: SharedBankAccount::class)]
    #[ORM\JoinColumn(nullable: false, onDelete: 'RESTRICT')] private SharedBankAccount $bank;
    #[ORM\OneToOne(targetEntity: FinancialOpeningCorrection::class)]
    #[ORM\JoinColumn(nullable: false, onDelete: 'RESTRICT')] private FinancialOpeningCorrection $correction;
    #[ORM\Column] private int $companyId;
    #[ORM\Column] private int $sourceVersion;
    #[ORM\Column(length: 80)] private string $requestKey;
    #[ORM\Column(type: 'json')] private array $snapshot;
    public function __construct(SharedBankAccount $bank,FinancialOpeningCorrection $correction,array $data)
    {
        if($correction->getId()===null)throw new \LogicException('Persisted channel correction evidence is required.');
        $this->bank=$bank;$this->correction=$correction;$this->companyId=$bank->getCompany()->getId();$this->sourceVersion=$data['expectedVersion'];$this->requestKey=$data['requestKey'];$this->snapshot=$correction->data();
    }
    public function getId(): ?int { return $this->id; }
    public function matches(int $bankId,array $data): bool
    {
        return $this->bank->getId()===$bankId&&$this->sourceVersion===$data['expectedVersion']&&$this->requestKey===$data['requestKey']&&$this->snapshot['newAmount']===$data['newAmount']&&$this->snapshot['reason']===$data['reason']&&(new \DateTimeImmutable($this->snapshot['correctedAt']))==$data['correctedAt'];
    }
    public function data(): array
    {
        $data=$this->snapshot;unset($data['id']);return ['id'=>$this->id,'bankId'=>$this->bank->getId(),'channelCorrectionId'=>$this->correction->getId(),'scope'=>'whole_shared_bank']+$data;
    }
}
