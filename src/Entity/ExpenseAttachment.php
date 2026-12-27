<?php
declare(strict_types=1);
namespace App\Entity;
use Doctrine\ORM\Mapping as ORM;

#[ORM\Entity(readOnly:true)]
#[ORM\UniqueConstraint(name:'uniq_expense_attachment_request',columns:['bureau_id','request_key'])]
class ExpenseAttachment
{
    #[ORM\Id,ORM\GeneratedValue,ORM\Column] private ?int $id=null;
    #[ORM\ManyToOne(targetEntity:Depense::class)]
    #[ORM\JoinColumn(nullable:false,onDelete:'RESTRICT')] private Depense $expense;
    #[ORM\Column] private int $companyId;
    #[ORM\Column] private int $bureauId;
    #[ORM\Column] private int $actorUserId;
    #[ORM\Column(length:80)] private string $requestKey;
    #[ORM\Column(length:1000,nullable:true)] private ?string $reason;
    #[ORM\Column(length:40)] private string $storedName;
    #[ORM\Column(length:255)] private string $originalName;
    #[ORM\Column(length:32)] private string $mime;
    #[ORM\Column] private int $size;
    #[ORM\Column(length:64)] private string $digest;
    #[ORM\Column(type:'datetime_immutable')] private \DateTimeImmutable $recordedAt;
    public function __construct(Depense $expense,int $company,int $actor,array $d,string $storedName)
    {
        $this->expense=$expense;$this->companyId=$company;$this->bureauId=$expense->getBureau()->getId();$this->actorUserId=$actor;$this->requestKey=$d['requestKey'];$this->reason=$d['reason'];$this->storedName=$storedName;$this->originalName=$d['originalName'];$this->mime=$d['mime'];$this->size=$d['size'];$this->digest=$d['digest'];$this->recordedAt=new \DateTimeImmutable('now',new \DateTimeZone('UTC'));
    }
    public function getId(): ?int{return $this->id;}
    public function getStoredName(): string{return $this->storedName;}
    public function getOriginalName(): string{return $this->originalName;}
    public function getMime(): string{return $this->mime;}
    public function getSize(): int{return $this->size;}
    public function getDigest(): string{return $this->digest;}
    public function matches(int $id,array $d): bool{return $this->expense->getId()===$id&&$this->requestKey===$d['requestKey']&&$this->reason===$d['reason']&&$this->originalName===$d['originalName']&&$this->mime===$d['mime']&&$this->size===$d['size']&&hash_equals($this->digest,$d['digest']);}
    public function data(): array{return ['id'=>$this->id,'expenseId'=>$this->expense->getId(),'companyId'=>$this->companyId,'agencyId'=>$this->bureauId,'actorUserId'=>$this->actorUserId,'originalName'=>$this->originalName,'mime'=>$this->mime,'size'=>$this->size,'reason'=>$this->reason,'recordedAt'=>$this->recordedAt->format(DATE_ATOM),'url'=>'/api/expenses/'.$this->expense->getId().'/attachments/'.$this->id.'/download'];}
}
