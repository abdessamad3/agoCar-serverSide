<?php
declare(strict_types=1);
namespace App\Service;
use App\Entity\FinancialAccount;
use App\Security\Workspace\WorkspaceAccess;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Component\HttpKernel\Exception\ConflictHttpException;
/** Request/decision evidence only; no cash movement can be posted by this service. */
final class CashSettlementHistory
{
    public function __construct(private EntityManagerInterface $em){}
    public function inspect(FinancialAccount $account,WorkspaceAccess $a,bool $lock=false): array
    {
        $rows=$this->em->getConnection()->fetchAllAssociative('SELECT s.*,r.account_id AS review_account,r.company_id AS review_company,r.bureau_id AS review_agency,r.source_version AS review_source_version,r.cutoff_entry_id AS review_cutoff,r.expected_amount,r.counted_amount,r.difference_amount,
            d.id AS decision_id,d.company_id AS decision_company,d.bureau_id AS decision_agency,d.actor_user_id AS decision_actor,d.source_version AS decision_version,d.outcome,d.request_key AS decision_key,d.reason AS decision_reason,d.recorded_at AS decision_at
            FROM cash_settlement_request s LEFT JOIN cash_review r ON r.id=s.review_id LEFT JOIN cash_settlement_decision d ON d.request_id=s.id WHERE s.account_id=? ORDER BY s.id'.($lock?' FOR UPDATE':''),[$account->getId()]);
        $byId=[];$pending=[];
        foreach($rows as $row){
            $company=$a->membership->getCompany()->getId();$agency=$a->bureau->getId();$diff=$row['review_account']===null?0:WorkspacePricingMoney::cents($row['counted_amount'],false)-WorkspacePricingMoney::cents($row['expected_amount']);
            if((int)$row['company_id']!==$company||(int)$row['bureau_id']!==$agency||(int)$row['review_account']!==$account->getId()||(int)$row['review_company']!==$company||(int)$row['review_agency']!==$agency||(int)$row['review_version']!==(int)$row['review_source_version']+1||(int)$row['cutoff_entry_id']!==(int)$row['review_cutoff']||$diff===0||abs($diff)>WorkspacePricingMoney::MAX||$row['amount']!==WorkspacePricingMoney::format($diff)||$row['difference_amount']!==$row['amount']||(int)$row['actor_user_id']<1||trim($row['reason'])==='')throw new ConflictHttpException('Cash settlement request evidence requires reconciliation.');
            $request=['id'=>(int)$row['id'],'accountId'=>$account->getId(),'reviewId'=>(int)$row['review_id'],'companyId'=>$company,'agencyId'=>$agency,'actorUserId'=>(int)$row['actor_user_id'],'reviewVersion'=>(int)$row['review_version'],'cutoffEntryId'=>(int)$row['cutoff_entry_id'],'amount'=>$row['amount'],'reason'=>$row['reason'],'recordedAt'=>self::at($row['recorded_at'])];$decision=null;
            if($row['decision_id']!==null){
                if((int)$row['decision_company']!==$company||(int)$row['decision_agency']!==$agency||(int)$row['decision_actor']<1||(int)$row['decision_version']!==1||$row['outcome']!=='reject'||trim($row['decision_reason'])==='')throw new ConflictHttpException('Cash settlement decision evidence requires reconciliation.');
                $decision=['id'=>(int)$row['decision_id'],'settlementId'=>(int)$row['id'],'actorUserId'=>(int)$row['decision_actor'],'sourceVersion'=>1,'requestVersion'=>2,'outcome'=>'reject','reason'=>$row['decision_reason'],'recordedAt'=>self::at($row['decision_at'])];
            }else $pending[]=(int)$row['id'];
            $byId[(int)$row['id']]=['request'=>$request,'status'=>$decision===null?'pending_approval':'rejected','version'=>$decision===null?1:2,'decision'=>$decision,'newCashMovement'=>'0.00'];
        }
        if(count($pending)>1)throw new ConflictHttpException('Review overlapping pending cash settlement requests.');return ['byId'=>$byId,'pendingIds'=>$pending];
    }
    private static function at(string $at): string{return (new \DateTimeImmutable($at,new \DateTimeZone('UTC')))->format(DATE_ATOM);}
}
