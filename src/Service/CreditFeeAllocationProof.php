<?php
declare(strict_types=1);
namespace App\Service;
use App\Security\Workspace\WorkspaceAccess;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Component\HttpKernel\Exception\{ConflictHttpException,NotFoundHttpException};

/** Original immutable consent/cancellation/use backing; current balances are reconstructed separately. */
final class CreditFeeAllocationProof
{
    public function __construct(private EntityManagerInterface $em,private CustomerCreditBacking $backing,private RentalCancellationFees $fees,private WorkspaceRentalCashHistory $cashHistory){}
    private function canonical(array $v): array{foreach($v as &$x)if(is_array($x))$x=$this->canonical($x);unset($x);if(!array_is_list($v))ksort($v);return $v;}
    public function review(int $id,WorkspaceAccess $a,bool $lock=false): array
    {
        $db=$this->em->getConnection();if($lock&&!$db->isTransactionActive())throw new \LogicException('Execution proof locks require a transaction.');
        $g=$db->fetchAssociative('SELECT g.*,c.assessment,c.reservation_id AS cancel_rental,c.company_id AS cancel_company,c.bureau_id AS cancel_agency,c.source_version AS cancel_version,c.original_status,c.initiator,c.actor_user_id AS cancel_actor,c.accepted_price_id,c.confirmation_id,v.company_id AS review_company,v.bureau_id AS review_agency,v.client_id AS review_client,v.reservation_id AS review_rental,v.source_version AS review_version,v.customer_approved,v.reviewed_proposal,r.client_id AS target_client,r.total,r.montant_paye,r.reservation_status,p.snapshot AS frozen_price,p.reservation_id AS price_rental,p.company_id AS price_company,p.bureau_id AS price_agency FROM credit_fee_allocation_execution g JOIN rental_cancellation c ON c.id=g.cancellation_id JOIN credit_fee_allocation_review v ON v.id=g.review_id JOIN reservation r ON r.id=g.reservation_id JOIN rental_price_acceptance p ON p.id=c.accepted_price_id WHERE g.id=? AND g.company_id=? AND g.bureau_id=?'.($lock?' FOR UPDATE':''),[$id,$a->membership->getCompany()->getId(),$a->bureau->getId()]);
        if(!$g)throw new NotFoundHttpException('Credit fee execution not found.');
        $s=json_decode($g['reviewed_settlement'],true);$assessment=json_decode($g['assessment'],true);$v=json_decode($g['reviewed_proposal'],true);$price=json_decode($g['frozen_price'],true);
        if(!is_array($s)||!is_array($v)||!is_array($assessment)||!is_array($price)||!is_array($assessment['reviewedSettlement']??null)||!is_array($v['proposedCreditAllocations']??null))throw new ConflictHttpException('Credit fee execution snapshots require reconciliation.');
        foreach(['cancel_company','review_company','price_company'] as $k)if((int)$g[$k]!==$a->membership->getCompany()->getId())throw new ConflictHttpException('Credit fee execution company requires reconciliation.');
        foreach(['cancel_agency','review_agency','price_agency'] as $k)if((int)$g[$k]!==$a->bureau->getId())throw new ConflictHttpException('Credit fee execution agency requires reconciliation.');
        foreach(['cancel_rental','review_rental','price_rental'] as $k)if((int)$g[$k]!== (int)$g['reservation_id'])throw new ConflictHttpException('Credit fee execution source requires reconciliation.');
        if((int)$g['review_client']!==(int)$g['client_id']||(int)$g['target_client']!==(int)$g['client_id']||(int)$g['review_version']!==(int)$g['source_version']||(int)$g['cancel_version']!==(int)$g['source_version']||(int)$g['cancel_actor']!==(int)$g['actor_user_id']||!(bool)$g['customer_approved']||$g['original_status']!=='confirmed'||$g['initiator']!=='customer'||$g['reservation_status']!=='annulee'||$g['total']!=='0.00'||($assessment['paidSettlement']??false)!==true||!in_array($s['feeFunding']??null,['reviewed_credit_only','reviewed_credit_partial','reviewed_credit_mixed'],true)||($s['creditFeeAllocationReviewId']??null)!==(int)$g['review_id']||$this->canonical($assessment['reviewedSettlement']??[])!==$this->canonical($s))throw new ConflictHttpException('Credit fee execution needs its original consent and cancellation.');
        foreach(['calculatedFee','originalCollectedAmount','retainedFromAdvance','retainedFromCredit','creditRestorationAmount','amountToRefund','feeDifferencePendingReview','originalAppliedCredit'] as $key)if(!is_string($s[$key]??null)||!preg_match('/\A[0-9]{1,8}\.[0-9]{2}\z/',$s[$key])||($v[$key]??null)!==$s[$key])throw new ConflictHttpException('Approved credit fee amounts require reconciliation.');
        $fee=$this->fees->assess($price,'customer')['calculatedFee'];
        $charge=WorkspacePricingMoney::cents($fee,false);$credit=WorkspacePricingMoney::cents($s['retainedFromCredit'],false);$cash=WorkspacePricingMoney::cents($s['originalCollectedAmount'],false);
        if($s['calculatedFee']!==$fee||($assessment['calculatedFee']??null)!==$fee||$charge<=0||$credit<=0||$credit>$charge||$cash>WorkspacePricingMoney::MAX-WorkspacePricingMoney::cents($s['originalAppliedCredit'],false))throw new ConflictHttpException('Original credit-funded fee amounts require reconciliation.');
        $cashRetained=min($cash,$charge-$credit);$pending=$charge-$credit-$cashRetained;
        $mode=$cash>0?'reviewed_credit_mixed':($pending===0?'reviewed_credit_only':'reviewed_credit_partial');
        if($s['retainedFromAdvance']!==WorkspacePricingMoney::format($cashRetained)||$s['amountToRefund']!==WorkspacePricingMoney::format($cash-$cashRetained)||$s['feeDifferencePendingReview']!==WorkspacePricingMoney::format($pending)||$s['feeFunding']!==$mode||!is_array($s['payments']??null)||$this->canonical($s['payments'])!==$this->canonical($v['payments']??[])||($v['sourceAllocationComplete']??false)!==true||($v['executionAvailable']??null)!==false||($s['acceptedPriceId']??null)!==(int)$g['accepted_price_id']||($s['confirmationId']??null)!==(int)$g['confirmation_id'])throw new ConflictHttpException('Original mixed credit/cash allocation requires reconciliation.');
        $filters=$this->em->getFilters();$filtered=$filters->isEnabled('soft_delete');if($filtered)$filters->disable('soft_delete');
        try{
            $r=$this->em->find(\App\Entity\Reservation::class,(int)$g['reservation_id']);if(!$r)throw new ConflictHttpException('Original allocation rental is missing.');
            if($lock)$this->em->refresh($r,\Doctrine\DBAL\LockMode::PESSIMISTIC_WRITE);else $this->em->refresh($r);
            $history=$this->cashHistory->review($r,$a,$lock);
        }finally{if($filtered)$filters->enable('soft_delete');}
        if($history['grossCollectedCents']!==$cash||$this->canonical($history['payments'])!==$this->canonical($s['payments'])||($history['refundedCents']!==0&&$history['refundedCents']!==$cash-$cashRetained)||$g['montant_paye']!==WorkspacePricingMoney::format($cash-$history['refundedCents']))throw new ConflictHttpException('Original real collections, refunds and paid projection require reconciliation.');
        $plan=$s['creditFeeAllocations']??null;if(!is_array($plan)||!array_is_list($plan)||!$plan||count($plan)>100||$this->canonical($plan)!==$this->canonical($v['proposedCreditAllocations']??[]))throw new ConflictHttpException('Original fee source allocation is missing.');
        $uses=$db->fetchAllAssociative('SELECT * FROM customer_credit_use WHERE reservation_id=? ORDER BY id'.($lock?' FOR UPDATE':''),[$g['reservation_id']]);$by=[];foreach($uses as $u)$by[(int)$u['id']]=$u;$seen=[];$credits=[];$used=0;$retained=0;$restored=0;
        foreach($plan as $p){$u=$by[$p['creditUseId']??0]??null;if(!$u||!(bool)$u['customer_approved']||(int)$u['accepted_price_id']!==(int)$g['accepted_price_id']||(int)$u['confirmation_id']!==(int)$g['confirmation_id']||isset($seen[$p['creditUseId']])||(int)$u['credit_id']!==($p['creditId']??null)||(int)$u['company_id']!==(int)$g['company_id']||(int)$u['bureau_id']!==(int)$g['bureau_id']||(int)$u['client_id']!==(int)$g['client_id']||($p['originalUsedAmount']??null)!==$u['amount']||!is_int($p['sourceCreditVersion']??null)||($p['proposedCreditVersion']??null)!==$p['sourceCreditVersion']+1)throw new ConflictHttpException('Credit fee source identities require reconciliation.');
            foreach(['retainedForFee','restoredAmount','proposedAvailableCredit'] as $key)if(!is_string($p[$key]??null)||!preg_match('/\A[0-9]{1,8}\.[0-9]{2}\z/',$p[$key]))throw new ConflictHttpException('Credit fee source money requires reconciliation.');
            $original=WorkspacePricingMoney::cents($u['amount'],false);$take=WorkspacePricingMoney::cents($p['retainedForFee'],false);$return=WorkspacePricingMoney::cents($p['restoredAmount'],false);if($original<=0||$take+$return!==$original||$used>WorkspacePricingMoney::MAX-$original)throw new ConflictHttpException('Credit fee source totals require reconciliation.');$used+=$original;$retained+=$take;$restored+=$return;$seen[$p['creditUseId']]=true;
            if(!isset($credits[$p['creditId']])){$backed=$this->backing->review($p['creditId'],$a,$lock);if((int)$backed['client_id']!==(int)$g['client_id'])throw new ConflictHttpException('Credit fee source customer requires reconciliation.');$credits[$p['creditId']]=true;}
        }
        if(count($seen)!==count($uses)||WorkspacePricingMoney::format($used)!==$s['originalAppliedCredit']||WorkspacePricingMoney::format($retained)!==$s['retainedFromCredit']||WorkspacePricingMoney::format($restored)!==$s['creditRestorationAmount'])throw new ConflictHttpException('Credit fee group totals require reconciliation.');
        return $g+['settlement'=>$s,'allocations'=>$plan];
    }
}
