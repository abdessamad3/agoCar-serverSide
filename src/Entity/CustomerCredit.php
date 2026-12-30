<?php

declare(strict_types=1);

namespace App\Entity;

use App\Service\WorkspacePricingMoney;
use Doctrine\ORM\Mapping as ORM;

/** Retained customer liability backed by one actual rental overpayment. */
#[ORM\Entity]
class CustomerCredit
{
    #[ORM\Id, ORM\GeneratedValue, ORM\Column]
    private ?int $id = null;
    #[ORM\OneToOne(targetEntity: RentalPaymentReceipt::class)]
    #[ORM\JoinColumn(nullable: false, onDelete: 'RESTRICT')]
    private RentalPaymentReceipt $sourceReceipt;
    #[ORM\Column] private int $companyId;
    #[ORM\Column] private int $bureauId;
    #[ORM\Column] private int $clientId;
    #[ORM\Column(type: 'decimal', precision: 10, scale: 2)] private string $amount;
    #[ORM\Column(type: 'datetime_immutable')] private \DateTimeImmutable $recordedAt;

    #[ORM\Column(type: 'decimal', precision: 10, scale: 2, options: ['default' => '0.00'])] private string $usedAmount = '0.00';
    #[ORM\Column(type: 'decimal', precision: 10, scale: 2, options: ['default' => '0.00'])] private string $refundedAmount = '0.00';
    #[ORM\Column(options: ['default' => 1])] private int $usageVersion = 1;

    public function __construct(RentalPaymentReceipt $receipt)
    {
        $amount = $receipt->getExcessAmount();
        if (WorkspacePricingMoney::cents($amount, false) <= 0) throw new \LogicException('Customer credit requires positive receipt excess.');
        $this->sourceReceipt = $receipt;
        $this->companyId = $receipt->getCompanyId();
        $this->bureauId = $receipt->getBureauId();
        $this->clientId = $receipt->getClientId();
        $this->amount = $amount;
        $this->recordedAt = $receipt->getRecordedAt();
    }
    #[ORM\Column(type:'decimal',precision:10,scale:2,options:['default'=>'0.00'])] private string $amountAdjustment='0.00';
    public function getId(): ?int {return $this->id;}
    public function getCompanyId(): int {return $this->companyId;}
    public function getBureauId(): int {return $this->bureauId;}
    public function getClientId(): int {return $this->clientId;}
    public function getUsageVersion(): int {return $this->usageVersion;}
    private function capacity(): int{return WorkspacePricingMoney::cents($this->amount,false)+WorkspacePricingMoney::cents($this->amountAdjustment);}
    public function recordSourceCorrection(ExcessPaymentCorrection $proof): void
    {
        $capacity=WorkspacePricingMoney::cents($proof->getNewCreditAmount(),false);$committed=WorkspacePricingMoney::cents($this->usedAmount,false)+WorkspacePricingMoney::cents($this->refundedAmount,false);
        if($proof->getId()===null||$proof->getCreditId()!==$this->id||$proof->getCreditVersion()!==$this->usageVersion||$proof->getOldCreditAmount()!==WorkspacePricingMoney::format($this->capacity())||$capacity<$committed||$proof->getAvailableAfterCorrection()!==WorkspacePricingMoney::format($capacity-$committed))throw new \LogicException('A persisted eligible source credit correction is required.');
        $this->amountAdjustment=WorkspacePricingMoney::format($capacity-WorkspacePricingMoney::cents($this->amount,false));++$this->usageVersion;
    }
    public function recordUse(CustomerCreditUse $proof): void
    {
        $amount=WorkspacePricingMoney::cents($proof->getAmount(),false);
        $available=$this->capacity()-WorkspacePricingMoney::cents($this->usedAmount,false)-WorkspacePricingMoney::cents($this->refundedAmount,false);
        if($proof->getId()===null||$proof->getCreditId()!==$this->id||$proof->getCreditVersion()!==$this->usageVersion||$amount<=0||$amount>$available||$proof->getAvailableAfterUse()!==WorkspacePricingMoney::format($available-$amount))throw new \LogicException('A persisted eligible credit use is required.');
        $this->usedAmount=WorkspacePricingMoney::format(WorkspacePricingMoney::cents($this->usedAmount,false)+$amount);++$this->usageVersion;
    }
    public function recordRestoration(CustomerCreditRestoration $proof): void
    {
        $amount=WorkspacePricingMoney::cents($proof->getAmount(),false);$used=WorkspacePricingMoney::cents($this->usedAmount,false);
        if($proof->getId()===null||$proof->getCreditId()!==$this->id||$proof->getCreditVersion()!==$this->usageVersion||$amount<=0||$amount>$used||$proof->getAvailableAfterRestoration()!==WorkspacePricingMoney::format($this->capacity()-$used-WorkspacePricingMoney::cents($this->refundedAmount,false)+$amount))throw new \LogicException('A persisted eligible credit restoration is required.');
        $this->usedAmount=WorkspacePricingMoney::format($used-$amount);++$this->usageVersion;
    }

    public function recordFeeAllocation(CreditFeeAllocationExecution $proof,array $p): void
    {
        $restored=WorkspacePricingMoney::cents($p['restoredAmount'],false);$retained=WorkspacePricingMoney::cents($p['retainedForFee'],false);$used=WorkspacePricingMoney::cents($this->usedAmount,false);
        if($proof->getId()===null||$proof->getCompanyId()!==$this->companyId||$proof->getBureauId()!==$this->bureauId||$proof->getClientId()!==$this->clientId||!in_array($p,$proof->allocations(),true)||$p['creditId']!==$this->id||$p['sourceCreditVersion']!==$this->usageVersion||$p['proposedCreditVersion']!==$this->usageVersion+1||$restored+$retained!==WorkspacePricingMoney::cents($p['originalUsedAmount'],false)||$restored+$retained<=0||$restored>$used||$p['proposedAvailableCredit']!==WorkspacePricingMoney::format($this->capacity()-$used-WorkspacePricingMoney::cents($this->refundedAmount,false)+$restored))throw new \LogicException('A persisted eligible credit-fee allocation is required.');
        $this->usedAmount=WorkspacePricingMoney::format($used-$restored);++$this->usageVersion;
    }
    public function recordRefund(CustomerCreditRefund $proof): void
    {
        $amount=WorkspacePricingMoney::cents($proof->getAmount(),false);$refunded=WorkspacePricingMoney::cents($this->refundedAmount,false);$available=$this->capacity()-WorkspacePricingMoney::cents($this->usedAmount,false)-$refunded;
        if($proof->getId()===null||$proof->getCreditId()!==$this->id||$proof->getCreditVersion()!==$this->usageVersion||$amount<=0||$amount>$available||$proof->getAvailableAfterRefund()!==WorkspacePricingMoney::format($available-$amount))throw new \LogicException('A persisted eligible credit refund is required.');
        $this->refundedAmount=WorkspacePricingMoney::format($refunded+$amount);++$this->usageVersion;
    }

}
