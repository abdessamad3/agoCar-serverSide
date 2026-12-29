<?php
declare(strict_types=1);
namespace App\Service;
use App\Entity\FinancialAccount;
use App\Security\Workspace\WorkspaceAccess;
use Doctrine\DBAL\ArrayParameterType;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Component\HttpKernel\Exception\ConflictHttpException;
/** Retained request/decision/posting proof; never posts money. */
final class CashSettlementHistory
{
    public function __construct(private EntityManagerInterface $em,private CashReviewHistory $reviews,private CashCorrectionHistory $corrections){}
    public function inspect(FinancialAccount $account,WorkspaceAccess $a,bool $lock=false): array{return $this->inspectMany([$account],$a,$lock)[$account->getId()];}
    public function reviewAccounts(array $accounts,WorkspaceAccess $a,bool $lock=false): void{if($accounts)$this->inspectMany($accounts,$a,$lock);}
    private function inspectMany(array $accounts,WorkspaceAccess $a,bool $lock): array
    {
        $byAccount=[];$result=[];foreach($accounts as $account){$byAccount[$account->getId()]=$account;$result[$account->getId()]=['byId'=>[],'pendingIds'=>[],'approvedReviewIds'=>[]];}
        $rows=$this->em->getConnection()->fetchAllAssociative('SELECT s.*,r.account_id AS review_account,r.company_id AS review_company,r.bureau_id AS review_agency,r.source_version AS review_source_version,r.cutoff_entry_id AS review_cutoff,r.expected_amount,r.counted_amount,r.difference_amount,
            d.id AS decision_id,d.company_id AS decision_company,d.bureau_id AS decision_agency,d.actor_user_id AS decision_actor,d.source_version AS decision_version,d.outcome,d.request_key AS decision_key,d.reason AS decision_reason,d.recorded_at AS decision_at,d.entry_id AS decision_entry,d.balance_before,d.balance_after,
            e.id AS actual_entry,e.account_id AS entry_account,e.company_id AS entry_company,e.bureau_id AS entry_agency,e.kind AS entry_kind,e.entry_key,e.amount AS entry_amount,e.actor_user_id AS entry_actor,e.reason AS entry_reason,e.occurred_at AS entry_at,e.recorded_at AS entry_recorded
            FROM cash_settlement_request s LEFT JOIN cash_review r ON r.id=s.review_id LEFT JOIN cash_settlement_decision d ON d.request_id=s.id LEFT JOIN financial_account_entry e ON e.id=d.entry_id WHERE s.account_id IN (?) ORDER BY s.id'.($lock?' FOR UPDATE':''),[array_keys($byAccount)],[ArrayParameterType::INTEGER]);
        $periods=[];
        foreach($rows as $row){
            $account=$byAccount[(int)$row['account_id']];$accountId=$account->getId();$company=$a->membership->getCompany()->getId();$agency=$a->bureau->getId();$diff=$row['review_account']===null?0:WorkspacePricingMoney::cents($row['counted_amount'],false)-WorkspacePricingMoney::cents($row['expected_amount']);
            if((int)$row['company_id']!==$company||(int)$row['bureau_id']!==$agency||(int)$row['review_account']!==$accountId||(int)$row['review_company']!==$company||(int)$row['review_agency']!==$agency||(int)$row['review_version']!==(int)$row['review_source_version']+1||(int)$row['cutoff_entry_id']!==(int)$row['review_cutoff']||$diff===0||abs($diff)>WorkspacePricingMoney::MAX||$row['amount']!==WorkspacePricingMoney::format($diff)||$row['difference_amount']!==$row['amount']||(int)$row['actor_user_id']<1||trim($row['reason'])==='')throw new ConflictHttpException('Cash settlement request evidence requires reconciliation.');
            $request=['id'=>(int)$row['id'],'accountId'=>$accountId,'reviewId'=>(int)$row['review_id'],'companyId'=>$company,'agencyId'=>$agency,'actorUserId'=>(int)$row['actor_user_id'],'reviewVersion'=>(int)$row['review_version'],'cutoffEntryId'=>(int)$row['cutoff_entry_id'],'amount'=>$row['amount'],'reason'=>$row['reason'],'recordedAt'=>self::at($row['recorded_at'])];$decision=null;$status='pending_approval';
            if($row['decision_id']!==null){
                if((int)$row['decision_company']!==$company||(int)$row['decision_agency']!==$agency||(int)$row['decision_actor']<1||(int)$row['decision_version']!==1||!in_array($row['outcome'],['reject','approve'],true)||trim($row['decision_reason'])==='')throw new ConflictHttpException('Cash settlement decision evidence requires reconciliation.');
                $status=$row['outcome']==='approve'?'approved':'rejected';
                if($status==='rejected'){if($row['decision_entry']!==null||$row['balance_before']!==null||$row['balance_after']!==null)throw new ConflictHttpException('Rejected settlement carries an unexpected posting.');}
                else{
                    $periods[$accountId]??=$this->reviews->inspect($account,$a,$lock);$nextEntry=null;foreach($periods[$accountId]['entries'] as $entry)if($entry['id']>(int)$row['cutoff_entry_id']){$nextEntry=$entry['id'];break;}
                    if($row['actual_entry']===null||(int)$row['actual_entry']!==$nextEntry||(int)$row['entry_account']!==$accountId||(int)$row['entry_company']!==$company||(int)$row['entry_agency']!==$agency||$row['entry_kind']!=='cash_settlement'||$row['entry_key']!=='cash-settlement:'.$row['id']||$row['entry_amount']!==$row['amount']||(int)$row['entry_actor']!==(int)$row['decision_actor']||$row['entry_reason']!==$row['decision_reason']||$row['entry_at']!==$row['decision_at']||$row['entry_recorded']!==$row['decision_at']||$row['balance_before']!==$row['expected_amount']||$row['balance_after']!==$row['counted_amount'])throw new ConflictHttpException('Approved cash settlement posting requires reconciliation.');
                    foreach($periods[$accountId]['reviews'] as $review)if((int)$review['source_version']>=(int)$row['review_version']&&(int)$review['cutoff_entry_id']<(int)$row['actual_entry'])throw new ConflictHttpException('Cash approval used an outdated observation.');
                    $result[$accountId]['approvedReviewIds'][]=(int)$row['review_id'];
                }
                $decision=['id'=>(int)$row['decision_id'],'settlementId'=>(int)$row['id'],'actorUserId'=>(int)$row['decision_actor'],'sourceVersion'=>1,'requestVersion'=>2,'outcome'=>$row['outcome'],'reason'=>$row['decision_reason'],'recordedAt'=>self::at($row['decision_at'])];
                if($status==='approved')$decision+=['ledgerEntryId'=>(int)$row['actual_entry'],'balanceBefore'=>$row['balance_before'],'balanceAfter'=>$row['balance_after']];
            }else $result[$accountId]['pendingIds'][]=(int)$row['id'];
            $result[$accountId]['byId'][(int)$row['id']]=['request'=>$request,'status'=>$status,'version'=>$decision===null?1:2,'decision'=>$decision,'newCashMovement'=>$status==='approved'?$row['amount']:'0.00'];
        }
        foreach($result as $state)if(count($state['pendingIds'])>1)throw new ConflictHttpException('Review overlapping pending cash settlement requests.');return $this->corrections->review($byAccount,$result,$a,$lock);
    }
    public function assertHistoricalCorrectionAllowed(FinancialAccount $account,int $entryId,WorkspaceAccess $a): void
    {
        if($account->getKind()!=='cash')return;foreach($this->inspect($account,$a,true)['byId'] as $state)if($state['status']==='approved'&&$entryId<=$state['request']['cutoffEntryId'])throw new ConflictHttpException('Review the possible cash settlement link before correcting this previously counted entry.');
    }
    private static function at(string $at): string{return (new \DateTimeImmutable($at,new \DateTimeZone('UTC')))->format(DATE_ATOM);}
}
