<?php

declare(strict_types=1);
namespace App\Service;
use App\Entity\Reservation;
use App\Security\Workspace\WorkspaceAccess;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Component\HttpKernel\Exception\ConflictHttpException;

/** Internal current evidence review; caller authorizes and locks the scoped parent. */
final class WorkspaceRentalPaymentHistory
{
    public function __construct(private EntityManagerInterface $em, private WorkspaceCustomerCreditHistory $credits,private WorkspaceRentalCashHistory $cashHistory) {}
    /** Current payment history must be fully represented by scoped receipt and ledger evidence. */
    public function review(Reservation $r, WorkspaceAccess $a, bool $lock = true): array
    {
        $cash=$this->cashHistory->review($r,$a,$lock);
        $sum=$cash['grossCollectedCents'];$refunded=$cash['refundedCents'];$payments=$cash['payments'];$refunds=$cash['refunds'];
        $effective=$cash['effectiveReceiptAmounts'];$corrected=$cash['correctedReceiptAmounts'];$voided=$cash['voidedPaymentIds'];
        $uses=$this->em->getConnection()->fetchAllAssociative('SELECT * FROM customer_credit_use WHERE reservation_id=? ORDER BY id'.($lock?' FOR UPDATE':''),[$r->getId()]);$applied=0;$reviewed=[];$openUses=[];
        foreach($uses as $use){
            if((int)$use['company_id']!==$a->membership->getCompany()->getId()||(int)$use['bureau_id']!==$a->bureau->getId()||(int)$use['client_id']!==$r->getClient()->getId()||(int)$use['vehicle_id']!==$r->getVoiture()->getId())throw new ConflictHttpException('Credit use scope requires reconciliation.');
            $credit=(int)$use['credit_id'];if(!isset($reviewed[$credit]))$reviewed[$credit]=$this->credits->review($credit,$a,$lock);if(isset($reviewed[$credit]['restoredUseIds'][(int)$use['id']])||isset($reviewed[$credit]['feeAllocatedUseIds'][(int)$use['id']]))continue;$openUses[]=$use;$amount=WorkspacePricingMoney::cents($use['amount'],false);if($amount<=0||$applied>WorkspacePricingMoney::MAX-$amount)throw new ConflictHttpException('Credit use has unsupported amounts.');$applied+=$amount;
        }
        if($sum>WorkspacePricingMoney::MAX-$applied)throw new ConflictHttpException('Rental settlement exceeds supported amounts.');
        if($refunded>$sum||$sum-$refunded+$applied!==WorkspacePricingMoney::cents($r->getMontantPaye()??'0.00',false))throw new ConflictHttpException('Recorded paid total does not match scoped payment history.');
        return ['collectedCents'=>$sum-$refunded+$applied,'creditAppliedCents'=>$applied,'openCreditUses'=>$openUses,'grossCollectedCents'=>$sum,'refundedCents'=>$refunded,'effectiveReceiptAmounts'=>$effective,'correctedReceiptAmounts'=>$corrected,'excessVoids'=>$cash['excessVoids'],'voidedPaymentIds'=>$voided,'payments'=>$payments,'refunds'=>$refunds];
    }
    public function assertNoCollections(Reservation $r,WorkspaceAccess $a): void
    {
        $h=$this->review($r,$a);
        if($h['collectedCents']!==0||$h['grossCollectedCents']!==0||$h['refundedCents']!==0||$h['creditAppliedCents']!==0)throw new ConflictHttpException('Payment history requires financial cancellation/refund review.');
    }

}
