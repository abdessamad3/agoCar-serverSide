<?php
declare(strict_types=1);
namespace App\Service;
use App\Entity\FinancialAccount;
use App\Security\Workspace\WorkspaceAccess;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Component\HttpKernel\Exception\ConflictHttpException;
/** Validates retained review boundaries against immutable entries without copying file/ledger bodies. */
final class CashReviewHistory
{
    public function __construct(private EntityManagerInterface $em){}
    public function inspect(FinancialAccount $account,WorkspaceAccess $a,bool $lock=false): array
    {
        $db=$this->em->getConnection();$suffix=$lock?' FOR UPDATE':'';
        $entries=$db->fetchAllAssociative('SELECT id,kind,amount,occurred_at,recorded_at,actor_user_id,reason FROM financial_account_entry WHERE account_id=? ORDER BY id'.$suffix,[$account->getId()]);
        foreach($entries as &$entry){$entry['id']=(int)$entry['id'];$entry['actor_user_id']=(int)$entry['actor_user_id'];}unset($entry);
        $reviews=$db->fetchAllAssociative('SELECT * FROM cash_review WHERE account_id=? ORDER BY source_version'.$suffix,[$account->getId()]);$cursor=0;$sum=0;$lastId=0;$version=0;$lastReview=null;$from=0;$latestDifference='0.00';
        foreach($reviews as $review){
            $cutoff=(int)$review['cutoff_entry_id'];$period=[];
            while(isset($entries[$cursor])&&$entries[$cursor]['id']<=$cutoff){$entry=$entries[$cursor++];$period[]=$entry;$sum+=WorkspacePricingMoney::cents($entry['amount']);$lastId=$entry['id'];}
            $counted=WorkspacePricingMoney::cents($review['counted_amount'],false);$difference=WorkspacePricingMoney::format($counted-$sum);
            if((int)$review['company_id']!==$a->membership->getCompany()->getId()||(int)$review['bureau_id']!==$a->bureau->getId()||(int)$review['actor_user_id']<1||(int)$review['source_version']!==$version||($review['previous_review_id']===null?null:(int)$review['previous_review_id'])!==$lastReview||(int)$review['previous_entry_id']!==$from||$cutoff<$from||$cutoff!==$lastId||(int)$review['entry_count']!==count($period)||!hash_equals($review['entry_digest'],self::digest($period))||$review['expected_amount']!==WorkspacePricingMoney::format($sum)||$review['difference_amount']!==$difference||($difference!=='0.00'&&trim($review['reason']??'')===''))throw new ConflictHttpException('Cash review evidence requires reconciliation.');
            $lastReview=(int)$review['id'];$latestDifference=$difference;$from=$cutoff;++$version;
        }
        $currentPeriod=array_slice($entries,$cursor);foreach($currentPeriod as $entry){$sum+=WorkspacePricingMoney::cents($entry['amount']);$lastId=$entry['id'];}
        return ['reviewVersion'=>$version,'previousReviewId'=>$lastReview,'previousEntryId'=>$from,'cutoffEntryId'=>$lastId,'entryCount'=>count($currentPeriod),'entryDigest'=>self::digest($currentPeriod),'expectedAmount'=>WorkspacePricingMoney::format($sum),'latestDifference'=>$latestDifference,'entries'=>$entries,'reviews'=>$reviews];
    }
    public static function digest(array $entries): string{return hash('sha256',json_encode($entries,JSON_THROW_ON_ERROR|JSON_UNESCAPED_UNICODE|JSON_UNESCAPED_SLASHES));}
}
