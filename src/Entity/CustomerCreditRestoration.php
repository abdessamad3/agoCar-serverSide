<?php

declare(strict_types=1);
namespace App\Entity;
use Doctrine\ORM\Mapping as ORM;

/** Restores one full noncash use on a reviewed cancellation with no fees retained from credit. */
#[ORM\Entity(readOnly: true)]
#[ORM\Index(name: 'idx_credit_restore_credit', columns: ['credit_id'])]
#[ORM\Index(name: 'idx_credit_restore_cancel', columns: ['cancellation_id'])]
class CustomerCreditRestoration
{
    #[ORM\Id, ORM\GeneratedValue, ORM\Column] private ?int $id = null;
    #[ORM\OneToOne(targetEntity: CustomerCreditUse::class)]
    #[ORM\JoinColumn(nullable: false, onDelete: 'RESTRICT')] private CustomerCreditUse $creditUse;
    #[ORM\ManyToOne(targetEntity: CustomerCredit::class)]
    #[ORM\JoinColumn(nullable: false, onDelete: 'RESTRICT')] private CustomerCredit $credit;
    #[ORM\ManyToOne(targetEntity: RentalCancellation::class)]
    #[ORM\JoinColumn(nullable: false, onDelete: 'RESTRICT')] private RentalCancellation $cancellation;
    #[ORM\Column] private int $companyId;
    #[ORM\Column] private int $bureauId;
    #[ORM\Column] private int $clientId;
    #[ORM\Column] private int $actorUserId;
    #[ORM\Column] private int $creditVersion;
    #[ORM\Column(type: 'decimal', precision: 10, scale: 2)] private string $amount;
    #[ORM\Column(type: 'decimal', precision: 10, scale: 2)] private string $availableAfterRestoration;
    #[ORM\Column(type: 'datetime_immutable')] private \DateTimeImmutable $recordedAt;
    public function __construct(CustomerCredit $credit,CustomerCreditUse $use,RentalCancellation $cancel,int $actor,int $version,string $available)
    {
        $this->credit=$credit;$this->creditUse=$use;$this->cancellation=$cancel;$this->companyId=$credit->getCompanyId();$this->bureauId=$credit->getBureauId();$this->clientId=$credit->getClientId();$this->actorUserId=$actor;$this->creditVersion=$version;$this->amount=$use->getAmount();$this->availableAfterRestoration=$available;$this->recordedAt=new \DateTimeImmutable('now',new \DateTimeZone('UTC'));
    }
    public function getId(): ?int {return $this->id;}
    public function getCreditId(): int {return $this->credit->getId();}
    public function getCreditVersion(): int {return $this->creditVersion;}
    public function getAmount(): string {return $this->amount;}
    public function getAvailableAfterRestoration(): string {return $this->availableAfterRestoration;}
    public function data(): array
    {
        return ['id'=>$this->id,'creditUseId'=>$this->creditUse->getId(),'creditId'=>$this->credit->getId(),'cancellationId'=>$this->cancellation->getId(),'amount'=>$this->amount,'availableAfterRestoration'=>$this->availableAfterRestoration,'sourceCreditVersion'=>$this->creditVersion,'creditVersion'=>$this->creditVersion+1,'actorUserId'=>$this->actorUserId,'recordedAt'=>$this->recordedAt->format(DATE_ATOM),'newCashMovement'=>'0.00'];
    }

}
