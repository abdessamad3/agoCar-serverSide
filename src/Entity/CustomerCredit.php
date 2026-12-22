<?php

declare(strict_types=1);

namespace App\Entity;

use App\Service\WorkspacePricingMoney;
use Doctrine\ORM\Mapping as ORM;

/** Retained customer liability backed by one actual rental overpayment. */
#[ORM\Entity(readOnly: true)]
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
}
