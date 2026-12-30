<?php

declare(strict_types=1);
namespace App\Entity;

use Doctrine\ORM\Mapping as ORM;

/** Append-only opening and customer collection ledger evidence. */
#[ORM\Entity(readOnly: true)]
#[ORM\UniqueConstraint(name: 'uniq_financial_entry_key', columns: ['account_id', 'entry_key'])]
class FinancialAccountEntry
{
    #[ORM\Id, ORM\GeneratedValue, ORM\Column] private ?int $id = null;
    #[ORM\ManyToOne(targetEntity: FinancialAccount::class)]
    #[ORM\JoinColumn(nullable: false, onDelete: 'RESTRICT')] private FinancialAccount $account;
    #[ORM\Column] private int $companyId;
    #[ORM\Column] private int $bureauId;
    #[ORM\Column(length: 80)] private string $entryKey = 'opening';
    #[ORM\Column(length: 30)] private string $kind = 'opening_balance';
    #[ORM\Column(type: 'decimal', precision: 10, scale: 2)] private string $amount;
    #[ORM\Column(type: 'datetime_immutable')] private \DateTimeImmutable $occurredAt;
    #[ORM\Column(type: 'datetime_immutable')] private \DateTimeImmutable $recordedAt;
    #[ORM\Column] private int $actorUserId;
    #[ORM\Column(length: 1000)] private string $reason;

    public function __construct(FinancialAccount $account, int $actor)
    {
        if($account->isArchived())throw new \Symfony\Component\HttpKernel\Exception\ConflictHttpException('Reactivate the archived account before recording a new movement.');
        $this->account = $account; $this->companyId = $account->getCompanyId(); $this->bureauId = $account->getBureau()->getId();
        $this->amount = $account->getOpeningAmount(); $this->occurredAt = $account->getOpenedAt(); $this->reason = $account->getOpeningReason();
        $this->actorUserId = $actor; $this->recordedAt = new \DateTimeImmutable('now', new \DateTimeZone('UTC'));
    }
    public static function rentalPayment(FinancialAccount $account, Paiement $payment, int $actor, string $reason): self
    {
        if ($payment->getId() === null || $payment->getMontant() === null || \App\Service\WorkspacePricingMoney::cents($payment->getMontant(), false) <= 0) throw new \LogicException('A persisted positive payment is required.');
        $entry = new self($account, $actor); $entry->entryKey = 'payment:'.$payment->getId(); $entry->kind = 'rental_payment';
        $entry->amount = $payment->getMontant(); $entry->occurredAt = $payment->getDatePaiement(); $entry->reason = $reason; return $entry;
    }
    public static function rentalRefund(FinancialAccount $account,Paiement $payment,int $actor,string $reason): self
    {
        if($payment->getId()===null||$payment->getMontant()===null||\App\Service\WorkspacePricingMoney::cents($payment->getMontant())>=0)throw new \LogicException('A persisted negative refund payment is required.');
        $entry=new self($account,$actor);$entry->entryKey='refund:'.$payment->getId();$entry->kind='rental_refund';$entry->amount=$payment->getMontant();$entry->occurredAt=$payment->getDatePaiement();$entry->reason=$reason;return $entry;
    }
    public static function cancellationFeePayment(FinancialAccount $account,Paiement $payment,int $actor,string $reason): self
    {
        $entry=self::rentalPayment($account,$payment,$actor,$reason);$entry->entryKey='fee-payment:'.$payment->getId();$entry->kind='cancellation_fee_payment';return $entry;
    }
    public static function customerCreditRefund(FinancialAccount $account,Paiement $payment,int $actor,string $reason): self
    {
        $entry=self::rentalRefund($account,$payment,$actor,$reason);$entry->entryKey='credit-refund:'.$payment->getId();$entry->kind='customer_credit_refund';return $entry;
    }
    public static function paymentVoid(FinancialAccount $account,Paiement $payment,int $actor,string $reason,\DateTimeImmutable $at,?string $effectiveAmount=null): self
    {
        $amount=$effectiveAmount??$payment->getMontant();
        if($payment->getId()===null||\App\Service\WorkspacePricingMoney::cents($amount,false)<=0)throw new \LogicException('A retained positive payment is required.');
        $entry=new self($account,$actor);$entry->entryKey='void-payment:'.$payment->getId();$entry->kind='payment_void';$entry->amount=\App\Service\WorkspacePricingMoney::format(-\App\Service\WorkspacePricingMoney::cents($amount,false));$entry->occurredAt=$at;$entry->recordedAt=$at;$entry->reason=$reason;return $entry;
    }
    public static function paymentCorrection(FinancialAccount $account,int $receiptId,int $version,string $adjustment,int $actor,string $reason,\DateTimeImmutable $at): self
    {
        if($receiptId<1||$version<1||\App\Service\WorkspacePricingMoney::cents($adjustment)===0)throw new \LogicException('A nonzero payment correction is required.');
        $entry=new self($account,$actor);$entry->entryKey='payment-correction:'.$receiptId.':'.$version;$entry->kind='payment_correction';$entry->amount=$adjustment;$entry->occurredAt=$at;$entry->recordedAt=$at;$entry->reason=$reason;return $entry;
    }
    public static function accountTransfer(FinancialAccount $account, int $actor, array $data, bool $incoming, \DateTimeImmutable $recordedAt): self
    {
        $amount=\App\Service\WorkspacePricingMoney::cents($data['amount'],false);
        if($amount<=0)throw new \LogicException('A positive actual transfer is required.');
        $entry=new self($account,$actor);$entry->entryKey='transfer:'.hash('sha256',$data['requestKey']).($incoming?':in':':out');
        $entry->kind=$incoming?'account_transfer_in':'account_transfer_out';$entry->amount=\App\Service\WorkspacePricingMoney::format($incoming?$amount:-$amount);
        $entry->occurredAt=$data['transferredAt'];$entry->recordedAt=$recordedAt;$entry->reason=$data['reason'];return $entry;
    }
    public static function openingCorrection(FinancialAccount $account, int $actor, array $data, string $adjustment): self
    {
        if (\App\Service\WorkspacePricingMoney::cents($adjustment) === 0) throw new \LogicException('A nonzero opening correction is required.');
        $entry = new self($account, $actor);
        $entry->entryKey = 'opening-correction:'.$data['expectedVersion']; $entry->kind = 'opening_correction';
        $entry->amount = $adjustment; $entry->occurredAt = $data['correctedAt']; $entry->reason = $data['reason'];
        return $entry;
    }
    public static function cashSettlement(FinancialAccount $account,CashSettlementRequest $request,int $actor,string $reason,\DateTimeImmutable $at): self
    {
        if($request->getId()===null||$request->getAccountId()!==$account->getId()||\App\Service\WorkspacePricingMoney::cents($request->getAmount())===0)throw new \LogicException('A persisted scoped residual request is required.');
        $entry=new self($account,$actor);$entry->entryKey='cash-settlement:'.$request->getId();$entry->kind='cash_settlement';$entry->amount=$request->getAmount();$entry->occurredAt=$at;$entry->recordedAt=$at;$entry->reason=$reason;return $entry;
    }
    public function getAccount(): FinancialAccount{return $this->account;}
    public static function cashSettlementReversal(FinancialAccount $account,int $actor,string $key,string $amount,string $reason,\DateTimeImmutable $at): self
    {
        if($account->getKind()!=='cash'||$account->getSharedBank()||\App\Service\WorkspacePricingMoney::cents($amount)===0)throw new \LogicException('A nonzero cash settlement reversal is required.');
        $entry=new self($account,$actor);$entry->entryKey='cash-link:'.hash('sha256',$key);$entry->kind='cash_settlement_reversal';$entry->amount=$amount;$entry->occurredAt=$at;$entry->recordedAt=$at;$entry->reason=$reason;return $entry;
    }
    public function getId(): ?int { return $this->id; }
    public static function expensePayment(FinancialAccount $account,PaiementDepense $payment,int $actor,string $reason): self
    {
        if($payment->getId()===null||\App\Service\WorkspacePricingMoney::cents($payment->getMontant(),false)<=0)throw new \LogicException('A persisted positive expense payment is required.');
        $entry=new self($account,$actor);$entry->entryKey='expense-payment:'.$payment->getId();$entry->kind='expense_payment';$entry->amount=\App\Service\WorkspacePricingMoney::format(-\App\Service\WorkspacePricingMoney::cents($payment->getMontant(),false));$entry->occurredAt=$payment->getDatePaiement();$entry->recordedAt=$payment->getCreeAu();$entry->reason=$reason;return $entry;
    }
    public static function transferBankFee(FinancialAccount $account,int $actor,array $data,\DateTimeImmutable $recordedAt): self
    {
        $fee=\App\Service\WorkspacePricingMoney::cents($data['bankFeeAmount'],false);if($fee<=0)throw new \LogicException('A positive actual bank fee is required.');
        $entry=new self($account,$actor);$entry->entryKey='transfer:'.hash('sha256',$data['requestKey']).':fee';$entry->kind='transfer_bank_fee';$entry->amount=\App\Service\WorkspacePricingMoney::format(-$fee);
        $entry->occurredAt=$data['transferredAt'];$entry->recordedAt=$recordedAt;$entry->reason=$data['reason'];return $entry;
    }
    public static function excessPaymentCorrection(FinancialAccount $account,int $receiptId,int $version,string $delta,int $actor,string $reason,\DateTimeImmutable $at): self
    {
        if(\App\Service\WorkspacePricingMoney::cents($delta)===0)throw new \LogicException('A nonzero actual receipt correction is required.');
        $e=new self($account,$actor);$e->kind='rental_excess_correction';$e->entryKey='excess-correction:'.$receiptId.':'.$version;$e->amount=$delta;$e->reason=$reason;$e->occurredAt=$at;$e->recordedAt=$at;return $e;
    }
    public static function vehicleBankPayment(FinancialAccount $account,int $actor,int $financingId,array $d,\DateTimeImmutable $at): self
    {
        $amount=\App\Service\WorkspacePricingMoney::cents($d['amount'],false);if($amount<=0)throw new \LogicException('A positive actual financing payment is required.');
        $e=new self($account,$actor);$e->kind='vehicle_bank_payment';$e->entryKey='bp:'.$financingId.':'.hash('sha256',$d['requestKey']);$e->amount=\App\Service\WorkspacePricingMoney::format(-$amount);$e->occurredAt=$d['paidAt'];$e->recordedAt=$at;$e->reason=$d['reason'];return $e;
    }
    public function data(): array
    {
        return ['id' => $this->id, 'accountId' => $this->account->getId(), 'kind' => $this->kind, 'amount' => $this->amount,
            'occurredAt' => $this->occurredAt->format(DATE_ATOM), 'recordedAt' => $this->recordedAt->format(DATE_ATOM),
            'actorUserId' => $this->actorUserId, 'agencyId' => $this->bureauId, 'reason' => $this->reason,
            'cashSettlementRecorded'=>$this->kind==='cash_settlement', 'paymentAmountCorrectionRecorded' => in_array($this->kind,['payment_correction','rental_excess_correction'],true), 'paymentCorrectionRecorded' => $this->kind === 'payment_void', 'bankFinancingPaymentRecorded'=>$this->kind==='vehicle_bank_payment', 'affectsRentalRevenue' => false, 'customerPaymentRecorded' => $this->kind === 'rental_payment', 'customerRefundRecorded' => $this->kind === 'rental_refund', 'customerCreditRefundRecorded' => $this->kind === 'customer_credit_refund', 'cancellationFeePaymentRecorded' => $this->kind === 'cancellation_fee_payment'];
    }
}
