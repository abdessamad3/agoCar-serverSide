<?php

declare(strict_types=1);
namespace App\Entity;
use Doctrine\ORM\Mapping as ORM;

/** Counts requested PDF deliveries, not physical printer output or new refunds. */
#[ORM\Entity(readOnly:true)]
class CreditRefundReceiptAccess
{
    #[ORM\Id,ORM\GeneratedValue,ORM\Column] private ?int $id=null;
    #[ORM\ManyToOne(targetEntity:CustomerCreditRefund::class)]
    #[ORM\JoinColumn(nullable:false,onDelete:'RESTRICT')] private CustomerCreditRefund $refund;
    #[ORM\Column] private int $actorUserId;
    #[ORM\Column] private int $companyId;
    #[ORM\Column] private int $bureauId;
    #[ORM\Column] private int $printLimit;
    #[ORM\Column] private bool $extraCopy;
    #[ORM\Column(length:1000,nullable:true)] private ?string $reason;
    #[ORM\Column(type:'datetime_immutable')] private \DateTimeImmutable $requestedAt;
    public function __construct(CustomerCreditRefund $refund,int $actor,int $company,int $agency,int $limit,bool $extra,?string $reason)
    {
        $this->refund=$refund;$this->actorUserId=$actor;$this->companyId=$company;$this->bureauId=$agency;$this->printLimit=$limit;$this->extraCopy=$extra;$this->reason=$reason;$this->requestedAt=new \DateTimeImmutable('now',new \DateTimeZone('UTC'));
    }
    public function getId(): ?int{return $this->id;}
    public function data(): array{return ['id'=>$this->id,'refundId'=>$this->refund->getId(),'actorUserId'=>$this->actorUserId,'printLimit'=>$this->printLimit,'extraCopy'=>$this->extraCopy,'reason'=>$this->reason,'requestedAt'=>$this->requestedAt->format(DATE_ATOM)];}
}
