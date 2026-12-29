<?php
declare(strict_types=1);

namespace App\Service;

use App\Entity\{FinancialAccount,RentalPaymentReceipt,Utilisateur};
use App\Enum\StatusEnum;
use App\Security\Workspace\{WorkspaceAccess,WorkspaceRequestContext};
use Doctrine\ORM\EntityManagerInterface;
use Doctrine\DBAL\LockMode;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpKernel\Exception\{AccessDeniedHttpException,BadRequestHttpException,ConflictHttpException,HttpException,NotFoundHttpException,UnprocessableEntityHttpException};

/** Read-only, explicitly selected payment errors; never infers their cause or posts money. */
final class WorkspaceCashCorrectionPreview
{
    public function __construct(
        private EntityManagerInterface $em,
        private WorkspaceRequestContext $context,
        private FinancialAccountLedger $ledger,
        private CashReviewHistory $reviews,
        private CashSettlementHistory $settlements,
        private WorkspaceHistoricalPaymentSource $sources,
        private WorkspaceRentalPaymentHistory $payments,
        private WorkspaceAcceptedPrices $prices,
    ) {}

    private function authorize(WorkspaceAccess $a): void
    {
        foreach(['report.financial_view','financial.cash_settlement_decide','rental.view','customer.view','vehicle.view','pricing.view'] as $permission)
            if(!$a->allows($permission))throw new AccessDeniedHttpException('Linked cash correction review permission is required.');
    }

    private function input(Request $r): array
    {
        try{$d=json_decode($r->getContent(),true,512,JSON_THROW_ON_ERROR);}catch(\JsonException){throw new BadRequestHttpException('Invalid JSON.');}
        if(!is_array($d)||!str_starts_with(ltrim($r->getContent()),'{'))throw new BadRequestHttpException('A JSON object is required.');
        if(array_diff(array_keys($d),['expectedVersion','expectedEntryId','corrections','settlementEffect']))throw new UnprocessableEntityHttpException('Unsupported linked review fields.');
        foreach(['expectedVersion','expectedEntryId'] as $key){
            if(!array_key_exists($key,$d))throw new HttpException(428,'Current settlement and account boundaries are required.');
            if(!is_int($d[$key])||$d[$key]<1)throw new UnprocessableEntityHttpException('Use current positive integer boundaries.');
        }
        if(!is_array($d['corrections']??null)||!array_is_list($d['corrections'])||count($d['corrections'])<1||count($d['corrections'])>100)throw new UnprocessableEntityHttpException('Select between 1 and 100 receipt corrections per preview.');
        $effect=$d['settlementEffect']??'reverse_related';if(!in_array($effect,['reverse_related','keep_settlement'],true))throw new UnprocessableEntityHttpException('Choose the reviewed settlement effect.');$d['settlementEffect']=$effect;
        $seen=[];
        foreach($d['corrections'] as &$item){
            if(!is_array($item)||array_is_list($item)||array_diff(array_keys($item),['reservationId','receiptId','expectedVersion','correctedAmount','settlementPortion']))throw new UnprocessableEntityHttpException('Unsupported receipt correction fields.');
            foreach(['reservationId','receiptId','expectedVersion'] as $key)if(!is_int($item[$key]??null)||$item[$key]<1)throw new UnprocessableEntityHttpException('Use positive receipt, rental and version identifiers.');
            if(isset($seen[$item['receiptId']]))throw new UnprocessableEntityHttpException('Select each receipt only once.');
            $seen[$item['receiptId']]=true;
            foreach(['correctedAmount','settlementPortion'] as $key){
                $cents=WorkspacePricingMoney::cents($item[$key]??null,false);
                if($key==='settlementPortion'&&(($effect==='keep_settlement'&&$cents!==0)||($effect==='reverse_related'&&$cents===0)))throw new UnprocessableEntityHttpException('Use zero portions only when explicitly retaining the settlement.');
                $item[$key]=WorkspacePricingMoney::format($cents);
            }
        }
        unset($item);
        return $d;
    }

    public function preview(Utilisateur $user,Request $r,int $accountId,int $settlementId): array
    {
        $a=$this->context->selectedAgency($user,$r);$this->authorize($a);$d=$this->input($r);
        return $this->em->getConnection()->transactional(fn():array=>$this->calculate($a,$d,$accountId,$settlementId,false));
    }

    /** Internal shared calculation; a write must hold current company/agency/account locks. */
    public function recalculate(WorkspaceAccess $a,array $plan,int $accountId,int $settlementId): array
    {
        if(!is_array($plan['corrections']??null))throw new UnprocessableEntityHttpException('A reviewed linked correction plan is required.');
        $items=[];foreach($plan['corrections'] as $item){
            if(!is_array($item))throw new UnprocessableEntityHttpException('Use the reviewed receipt selection.');
            $items[]=array_intersect_key($item,array_flip(['reservationId','receiptId','expectedVersion','correctedAmount','settlementPortion']));
        }
        $request=Request::create('/linked-review','POST',content:json_encode(['expectedVersion'=>$plan['settlementVersion']??null,'expectedEntryId'=>$plan['expectedEntryId']??null,'corrections'=>$items,'settlementEffect'=>$plan['settlementEffect']??'reverse_related'],JSON_THROW_ON_ERROR));
        return $this->calculate($a,$this->input($request),$accountId,$settlementId,true);
    }

    private function calculate(WorkspaceAccess $a,array $d,int $accountId,int $settlementId,bool $lock): array
    {
        $this->authorize($a);
        if(!$this->em->getConnection()->isTransactionActive())throw new \LogicException('A consistent linked review transaction is required.');
        $account=$this->em->getRepository(FinancialAccount::class)->findOneBy(['id'=>$accountId,'companyId'=>$a->membership->getCompany()->getId(),'bureau'=>$a->bureau]);
        if(!$account)throw new NotFoundHttpException('Cash account not found.');
        if($lock)$this->em->refresh($account,LockMode::PESSIMISTIC_WRITE);
        if($account->getCompanyId()!==$a->membership->getCompany()->getId()||$account->getBureau()->getId()!==$a->bureau->getId())throw new NotFoundHttpException('Cash account not found.');
        if($account->getKind()!=='cash'||$account->getSharedBank())throw new UnprocessableEntityHttpException('Choose an agency cash account.');
        if($account->isArchived())throw new ConflictHttpException('Review an active cash account.');
        $balance=$this->ledger->balances([$account],$a,$lock)[$accountId]['recordedBalance'];
        $period=$this->reviews->inspect($account,$a,$lock);$states=$this->settlements->inspect($account,$a,$lock);
        $state=$states['byId'][$settlementId]??null;
        if(!$state)throw new NotFoundHttpException('Cash settlement not found.');
        if($state['status']!=='approved'||$d['expectedVersion']!==$state['version']||$d['expectedEntryId']!==$period['cutoffEntryId']||$balance!==$period['expectedAmount'])throw new ConflictHttpException('Refresh the approved settlement and current account boundary.');
        foreach($states['byId'] as $other)if($other['status']==='approved'&&$other['decision']['ledgerEntryId']>$state['decision']['ledgerEntryId'])throw new ConflictHttpException('A later cash settlement requires a broader linked review.');

        if($states['pendingIds'])throw new ConflictHttpException('Resolve pending cash settlement requests before linked correction.');
        $settled=WorkspacePricingMoney::cents($state['remainingAmount']);$direction=WorkspacePricingMoney::cents($state['request']['amount'])<0?-1:1;$keep=$d['settlementEffect']==='keep_settlement';
        $items=[];$rentals=[];$paymentDelta=0;$portion=0;
        foreach($d['corrections'] as $item){
            if(!$a->allows($item['correctedAmount']==='0.00'?'payment.cancel':'payment.correct'))throw new AccessDeniedHttpException('The selected receipt operation requires its own permission.');
            [$row,$rental]=$this->candidate($a,$accountId,$state['request']['cutoffEntryId'],$item,$lock);
            $delta=WorkspacePricingMoney::cents($row['paymentAdjustment']);$related=WorkspacePricingMoney::cents($item['settlementPortion'],false);
            if($delta===0||$related>abs($delta))throw new ConflictHttpException('The explicitly related portion cannot exceed a nonzero receipt error.');
            $id=$item['reservationId'];
            if(isset($rentals[$id])&&$rentals[$id]['expectedVersion']!==$item['expectedVersion'])throw new ConflictHttpException('Use one current version for each rental.');
            $rentals[$id]??=$rental;$rentals[$id]['deltaCents']+=$delta;
            $sign=$delta<0?-1:1;$paymentDelta+=$delta;$portion+=$sign*$direction*$related;$items[]=$row+['settlementReversal'=>WorkspacePricingMoney::format(-$sign*$related)];
        }
        if($portion<0||$portion>abs($settled)||abs($paymentDelta)>WorkspacePricingMoney::MAX)throw new ConflictHttpException('The net explicitly related errors must fit the remaining settlement direction, amount and monetary range.');
        // Stable sign ordering keeps every per-rental intermediate paid total within its agreement.
        usort($items,static fn(array $left,array $right):int=>(WorkspacePricingMoney::cents($left['paymentAdjustment'])<0?0:1)<=>(WorkspacePricingMoney::cents($right['paymentAdjustment'])<0?0:1));
        $order=[];$running=[];
        foreach($items as $item){
            $id=$item['reservationId'];$order[$id]=true;$running[$id]??=WorkspacePricingMoney::cents($rentals[$id]['paidBefore'],false);$running[$id]+=WorkspacePricingMoney::cents($item['paymentAdjustment']);
            if($running[$id]<0||$running[$id]>WorkspacePricingMoney::cents($rentals[$id]['agreedTotal'],false))throw new ConflictHttpException('Review dependent credit, refunds or the rental outstanding amount.');
        }
        $rentalRows=[];
        foreach(array_keys($order) as $id){
            $rental=$rentals[$id];
            $paid=WorkspacePricingMoney::cents($rental['paidBefore'],false)+$rental['deltaCents'];$total=WorkspacePricingMoney::cents($rental['agreedTotal'],false);
            if($paid<0||$paid>$total)throw new ConflictHttpException('Review dependent credit, refunds or the rental outstanding amount.');
            unset($rental['deltaCents']);$rentalRows[]=$rental+['paidAfter'=>WorkspacePricingMoney::format($paid),'outstandingAfter'=>WorkspacePricingMoney::format($total-$paid)];
        }
        $reversal=-$direction*$portion;$net=$paymentDelta+$reversal;$after=WorkspacePricingMoney::cents($balance,false)+$net;
        if($after<0||$after>WorkspacePricingMoney::MAX)throw new ConflictHttpException('The linked correction exceeds the supported cash balance.');
        return ['previewOnly'=>true,'requiresLinkedApproval'=>true,'accountId'=>$accountId,'settlementId'=>$settlementId,'settlementVersion'=>$state['version'],'expectedEntryId'=>$period['cutoffEntryId'],'reviewVersion'=>$period['reviewVersion'],
            'correctionVersion'=>$state['correctionVersion'],'availableSettlementAmount'=>$state['remainingAmount'],'originalSettlementAmount'=>$state['request']['amount'],'paymentAdjustment'=>WorkspacePricingMoney::format($paymentDelta),'settlementReversal'=>WorkspacePricingMoney::format($reversal),'remainingSettlementAmount'=>WorkspacePricingMoney::format($settled+$reversal),
            'netCashAdjustment'=>WorkspacePricingMoney::format($net),'balanceBefore'=>$balance,'balanceAfter'=>WorkspacePricingMoney::format($after),'actualCustomerRefund'=>'0.00','currency'=>'MAD','corrections'=>$items,'rentals'=>$rentalRows]+($keep?['settlementEffect'=>'keep_settlement']:[]);
    }

    private function candidate(WorkspaceAccess $a,int $accountId,int $cutoff,array $item,bool $lock): array
    {
        $r=$this->sources->rental($a,$item['reservationId'],$lock);
        $receipt=$this->em->find(RentalPaymentReceipt::class,$item['receiptId']);
        if(!$receipt||!$receipt->matchesSource($r,$a->membership->getCompany()->getId(),$a->bureau->getId())||$receipt->getAccount()->getId()!==$accountId)throw new NotFoundHttpException('Payment receipt not found.');
        if($lock){$this->em->refresh($receipt,LockMode::PESSIMISTIC_WRITE);$this->em->refresh($receipt->getPayment(),LockMode::PESSIMISTIC_WRITE);if($receipt->getActiveCorrection())$this->em->refresh($receipt->getActiveCorrection(),LockMode::PESSIMISTIC_WRITE);}
        if(!$receipt->matchesSource($r,$a->membership->getCompany()->getId(),$a->bureau->getId())||$receipt->getAccount()->getId()!==$accountId)throw new NotFoundHttpException('Payment receipt not found.');
        $data=$receipt->data();$history=$this->payments->review($r,$a,$lock);
        if($item['expectedVersion']!==$r->getWorkspaceDraftVersion()||$r->getReservationStatus()!=='confirmed'||$r->getWorkspaceCancellation()!==null||$receipt->getVoid()!==null||$receipt->getPayment()->getStatut()!==StatusEnum::PAYEE)throw new ConflictHttpException('Review the current confirmed rental and active receipt.');
        $entry=$receipt->getActiveCorrection()?->data()['ledgerEntryId']??$data['ledgerEntryId'];
        if($entry>$cutoff)throw new ConflictHttpException('The current receipt amount was not part of this counted settlement.');
        $db=$this->em->getConnection();
        foreach(['vehicle_delivery','vehicle_return_inspection'] as $table)if($db->fetchOne('SELECT id FROM '.$table.' WHERE reservation_id=? LIMIT 1'.($lock?' FOR UPDATE':''),[$r->getId()]))throw new ConflictHttpException('Delivered rentals require operational correction review.');
        if($data['customerCreditAmount']!=='0.00'||$db->fetchOne('SELECT id FROM customer_credit WHERE source_receipt_id=? LIMIT 1'.($lock?' FOR UPDATE':''),[$receipt->getId()])||$history['refundedCents']!==0)throw new ConflictHttpException('Dependent credit or refunds require a broader settlement review.');
        $price=$this->prices->current($r,$a,$lock);$confirmation=$r->getWorkspaceConfirmation();
        if(!$price||!$confirmation||!$confirmation->matchesScope($a->membership->getCompany()->getId(),$a->bureau->getId())||$confirmation->data()['acceptedPriceId']!==$price->getId()||$confirmation->data()['agreedTotal']!==$r->getTotal()||$data['acceptedPriceId']!==$price->getId()||$data['confirmationId']!==$confirmation->getId())throw new ConflictHttpException('Review the retained confirmed agreement.');
        $old=$history['correctedReceiptAmounts'][$receipt->getId()]??null;
        if($old===null)throw new ConflictHttpException('The receipt is missing from reconciled payment history.');
        $delta=WorkspacePricingMoney::cents($item['correctedAmount'],false)-WorkspacePricingMoney::cents($old,false);
        return [$item+['oldAmount'=>$old,'activeCorrectionId'=>$receipt->getActiveCorrection()?->getId(),'ledgerEntryId'=>$entry,'paymentAdjustment'=>WorkspacePricingMoney::format($delta),'originalActorUserId'=>$data['actorUserId'],'receivedAt'=>$data['receivedAt']]+($item['correctedAmount']==='0.00'?['operation'=>'void']:[]),
            ['reservationId'=>$r->getId(),'expectedVersion'=>$r->getWorkspaceDraftVersion(),'paidBefore'=>WorkspacePricingMoney::format($history['collectedCents']),'agreedTotal'=>$r->getTotal(),'deltaCents'=>0]];
    }
}
