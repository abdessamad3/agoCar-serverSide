<?php

declare(strict_types=1);
namespace App\Service;
use App\Entity\Utilisateur;
use App\Security\Workspace\WorkspaceRequestContext;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpKernel\Exception\{AccessDeniedHttpException,BadRequestHttpException,UnprocessableEntityHttpException,HttpException};

/** Management fee recognition events, separate from cash collection and rental revenue. */
final class WorkspaceCancellationFeeReport
{
    public function __construct(private EntityManagerInterface $em,private WorkspaceRequestContext $context,private WorkspaceRentalPolicies $policies,private WorkspaceCalendarRange $calendar,private CreditFeeAllocationProof $creditFees){}
    private function instant(string $value): \DateTimeImmutable
    {
        if(!preg_match('/\A[1-9][0-9]{3}-[0-9]{2}-[0-9]{2}T[0-9]{2}:[0-9]{2}:[0-9]{2}(?:Z|[+-](?:(?:0[0-9]|1[0-3]):[0-5][0-9]|14:00))\z/',$value))throw new BadRequestHttpException('Use explicit-offset report bounds.');
        $text=str_ends_with($value,'Z')?substr($value,0,-1).'+00:00':$value;$date=\DateTimeImmutable::createFromFormat('!Y-m-d\TH:i:sP',$text);
        if(!$date||$date->format('Y-m-d\TH:i:sP')!==$text)throw new BadRequestHttpException('Invalid report period.');$date=$date->setTimezone(new \DateTimeZone('UTC'));
        if((int)$date->format('Y')<1000||(int)$date->format('Y')>9999)throw new BadRequestHttpException('Report bounds exceed storage limits.');return $date;
    }
    public function listing(Utilisateur $user,Request $request,bool $exportAll=false): array
    {
        $a=$this->context->selectedAgency($user,$request);
        foreach(['report.financial_view','rental.view','customer.view','vehicle.view','pricing.view','policy.view'] as $permission)if(!$a->allows($permission))throw new AccessDeniedHttpException('Cancellation fee report permission is required.');
        if($exportAll){
            if(!$a->allows('list.export'))throw new AccessDeniedHttpException('Report export permission is required.');
            if(array_diff(array_keys($request->query->all()),['dateFrom','dateTo','from','to']))throw new UnprocessableEntityHttpException('Export uses all filtered events; omit pagination and unsupported filters.');
        }
        $from=$request->query->getString('from');$to=$request->query->getString('to');$filter='';$params=['company'=>$a->membership->getCompany()->getId(),'agency'=>$a->bureau->getId()];
        $query=$request->query->all();$calendar=null;
        if(array_key_exists('timezone',$query))throw new UnprocessableEntityHttpException('The report timezone is selected by the workspace.');
        $local=array_key_exists('dateFrom',$query)||array_key_exists('dateTo',$query);
        if($local){
            if(array_key_exists('from',$query)||array_key_exists('to',$query))throw new UnprocessableEntityHttpException('Choose local calendar days or explicit-offset bounds, not both.');
            $range=$this->calendar->parse($query,$this->policies->availabilityValues($a)['timezone']);
            $calendar=array_intersect_key($range,array_flip(['dateFrom','dateTo','timezone']));$clauses=[];
            if($range['fromUtc']!==null){$clauses[]='recognized_at>=:fromTime';$params['fromTime']=$range['fromUtc']->format('Y-m-d H:i:s');}
            if($range['toExclusiveUtc']!==null){$clauses[]='recognized_at<:toTime';$params['toTime']=$range['toExclusiveUtc']->format('Y-m-d H:i:s');}
            $filter=' WHERE '.implode(' AND ',$clauses);
        }elseif($from!==''||$to!==''){
            if($from===''||$to==='')throw new BadRequestHttpException('Provide both report bounds.');$start=$this->instant($from);$end=$this->instant($to);if($end<=$start)throw new BadRequestHttpException('The report end must follow its start.');
            $params+=['fromTime'=>$start->format('Y-m-d H:i:s'),'toTime'=>$end->format('Y-m-d H:i:s')];$filter=' WHERE recognized_at>=:fromTime AND recognized_at<:toTime';
        }
        $paid="JSON_UNQUOTE(JSON_EXTRACT(c.assessment,'$.paidSettlement'))='true'";
        $fee="CAST(JSON_UNQUOTE(JSON_EXTRACT(c.assessment,'$.calculatedFee')) AS DECIMAL(10,2))";
        $retained="CAST(JSON_UNQUOTE(JSON_EXTRACT(c.assessment,'$.reviewedSettlement.retainedFromAdvance')) AS DECIMAL(10,2))";
        $retainedCredit="COALESCE(CAST(JSON_UNQUOTE(JSON_EXTRACT(c.assessment,'$.reviewedSettlement.retainedFromCredit')) AS DECIMAL(10,2)),0)";
        $collected="CAST(JSON_UNQUOTE(JSON_EXTRACT(c.assessment,'$.reviewedSettlement.originalCollectedAmount')) AS DECIMAL(10,2))";
        $pending="CASE WHEN $paid THEN CAST(JSON_UNQUOTE(JSON_EXTRACT(c.assessment,'$.reviewedSettlement.feeDifferencePendingReview')) AS DECIMAL(10,2)) ELSE $fee END";
        $base=" FROM rental_cancellation c JOIN reservation r ON r.id=c.reservation_id JOIN client cl ON cl.id=r.client_id JOIN voiture v ON v.id=r.voiture_id JOIN bureau vb ON vb.id=v.bureau_id
            JOIN rental_price_acceptance p ON p.id=c.accepted_price_id AND p.reservation_id=r.id AND p.company_id=c.company_id AND p.bureau_id=c.bureau_id
            LEFT JOIN rental_cancellation_fee_decision d ON d.cancellation_id=c.id
            WHERE c.company_id=:company AND c.bureau_id=:agency AND (r.bureau_id IS NULL OR r.bureau_id=:agency) AND cl.bureau_id=:agency AND vb.company_id=:company
            AND c.original_status='confirmed' AND r.reservation_status='annulee' AND r.total=0
            AND CAST(JSON_UNQUOTE(JSON_EXTRACT(p.snapshot,'$.request.clientId')) AS UNSIGNED)=r.client_id AND CAST(JSON_UNQUOTE(JSON_EXTRACT(p.snapshot,'$.request.vehicleId')) AS UNSIGNED)=r.voiture_id";
        $events="SELECT CONCAT('retained:',c.id) AS event_id,'retained_advance' AS kind,c.cancelled_at AS recognized_at,c.id AS cancellation_id,NULL AS decision_id,r.id AS reservation_id,r.client_id,r.voiture_id AS vehicle_id,$retained AS income,CAST(0 AS DECIMAL(10,2)) AS waived
            $base AND $paid AND $retained>0 AND $retained=LEAST($fee-$retainedCredit,$collected)
            UNION ALL
            SELECT CONCAT('decision:',d.id),CASE WHEN d.action='approve' THEN 'fee_approved' ELSE 'fee_waived' END,d.decided_at,c.id,d.id,r.id,r.client_id,r.voiture_id,
                CASE WHEN d.action='approve' THEN d.approved_amount ELSE 0 END,CASE WHEN d.action='waive' THEN d.assessed_amount ELSE 0 END
            $base AND d.company_id=c.company_id AND d.bureau_id=c.bureau_id AND d.client_id=r.client_id AND d.vehicle_id=r.voiture_id AND d.assessed_amount>0 AND d.assessed_amount=($pending)
                AND ((d.action='approve' AND d.approved_amount=d.assessed_amount) OR (d.action='waive' AND d.approved_amount=0))";
        $events.=" UNION ALL SELECT CONCAT('credit:',g.id),'retained_credit',c.cancelled_at,c.id,NULL,r.id,r.client_id,r.voiture_id,CAST(JSON_UNQUOTE(JSON_EXTRACT(g.reviewed_settlement,'$.retainedFromCredit')) AS DECIMAL(10,2)),CAST(0 AS DECIMAL(10,2)) FROM credit_fee_allocation_execution g JOIN rental_cancellation c ON c.id=g.cancellation_id JOIN reservation r ON r.id=g.reservation_id WHERE g.company_id=:company AND g.bureau_id=:agency";
        $sql=' FROM ('.$events.') events'.$filter;$page=max(1,$request->query->getInt('page',1));$limit=min(100,max(1,$request->query->getInt('limit',20)));
        return $this->em->getConnection()->transactional(function($db)use($sql,$params,$page,$limit,$calendar,$exportAll,$a,$from,$to):array{
            $executions=$db->fetchFirstColumn("SELECT g.id FROM credit_fee_allocation_execution g WHERE g.company_id=:company AND g.bureau_id=:agency UNION SELECT g.id FROM rental_cancellation c LEFT JOIN credit_fee_allocation_execution g ON g.cancellation_id=c.id WHERE c.company_id=:company AND c.bureau_id=:agency AND JSON_UNQUOTE(JSON_EXTRACT(c.assessment,'$.reviewedSettlement.feeFunding')) IN ('reviewed_credit_only','reviewed_credit_partial','reviewed_credit_mixed')",array_intersect_key($params,array_flip(['company','agency'])));
            foreach($executions as $executionId){if(!$executionId)throw new \Symfony\Component\HttpKernel\Exception\ConflictHttpException('Credit fee execution evidence is missing.');try{$this->creditFees->review((int)$executionId,$a);}catch(\Symfony\Component\HttpKernel\Exception\NotFoundHttpException){throw new \Symfony\Component\HttpKernel\Exception\ConflictHttpException('Credit fee execution scope requires reconciliation.');}}
            $summary=$db->fetchAssociative("SELECT COUNT(*) AS total,CAST(COALESCE(SUM(income),0) AS DECIMAL(30,2)) AS income,
                CAST(COALESCE(SUM(CASE WHEN kind='retained_advance' THEN income ELSE 0 END),0) AS DECIMAL(30,2)) AS retained,
                CAST(COALESCE(SUM(CASE WHEN kind='retained_credit' THEN income ELSE 0 END),0) AS DECIMAL(30,2)) AS credit_retained,
                CAST(COALESCE(SUM(CASE WHEN kind='fee_approved' THEN income ELSE 0 END),0) AS DECIMAL(30,2)) AS approved,
                CAST(COALESCE(SUM(waived),0) AS DECIMAL(30,2)) AS waived".$sql,$params);$total=(int)$summary['total'];$rows=[];
            if($exportAll){
                if($total>CancellationFeeReportDocument::MAX_EVENTS)throw new HttpException(413,'Narrow the filters to export at most '.CancellationFeeReportDocument::MAX_EVENTS.' fee events.');
                $page=1;$limit=max(1,$total);
            }
            if($page<=max(1,(int)ceil($total/$limit))){$offset=($page-1)*$limit;$rows=$db->fetchAllAssociative('SELECT *'.$sql.' ORDER BY recognized_at DESC,event_id DESC LIMIT '.$limit.' OFFSET '.$offset,$params);}
            return ['data'=>array_map(static fn($r)=>['id'=>$r['event_id'],'type'=>$r['kind'],'recognizedAt'=>(new \DateTimeImmutable($r['recognized_at'],new \DateTimeZone('UTC')))->format(DATE_ATOM),'reservationId'=>(int)$r['reservation_id'],'cancellationId'=>(int)$r['cancellation_id'],'decisionId'=>$r['decision_id']===null?null:(int)$r['decision_id'],'clientId'=>(int)$r['client_id'],'vehicleId'=>(int)$r['vehicle_id'],'feeIncome'=>$r['income'],'waivedAmount'=>$r['waived'],'newCashMovement'=>'0.00','currency'=>'MAD'],$rows),
                'summary'=>['recognizedFeeIncome'=>$summary['income'],'retainedAdvanceIncome'=>$summary['retained'],'retainedCreditIncome'=>$summary['credit_retained'],'approvedDifferenceIncome'=>$summary['approved'],'waivedDifferences'=>$summary['waived'],'newCashMovement'=>'0.00','currency'=>'MAD'],
                'meta'=>['total'=>$total,'page'=>$page,'limit'=>$limit]]+($calendar!==null?['calendar'=>$calendar]:[])+($exportAll?['context'=>['company'=>$a->membership->getCompany()->getNom(),'agency'=>$a->bureau->getNom(),'generatedAt'=>(new \DateTimeImmutable('now',new \DateTimeZone('UTC')))->format(DATE_ATOM)],'period'=>$calendar!==null?['mode'=>'local_days']+$calendar:['mode'=>$from!==''?'instants':'all','from'=>$from!==''?$from:null,'to'=>$to!==''?$to:null]]:[]);
        });
    }
}
