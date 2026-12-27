<?php
declare(strict_types=1);
namespace App\Service;
use App\Entity\SharedBankAccount;
use Doctrine\DBAL\ArrayParameterType;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Component\HttpKernel\Exception\ConflictHttpException;

/** State evidence only: never returns agency monetary subtotals or bank funds. */
final class SharedBankStateHistory
{
    public function __construct(private EntityManagerInterface $em) {}
    public function review(SharedBankAccount $bank,bool $lock=false): array
    {
        $db=$this->em->getConnection();
        if(!$db->isTransactionActive())return $db->transactional(fn()=>$this->review($bank,$lock));
        $suffix=$lock?' FOR UPDATE':'';$company=$bank->getCompany()->getId();
        $channels=$db->fetchAllAssociative('SELECT a.id,a.company_id,a.bureau_id,a.state_version,a.archived_at,b.company_id AS agency_company FROM financial_account a JOIN bureau b ON b.id=a.bureau_id WHERE a.shared_bank_id=? ORDER BY a.id'.$suffix,[$bank->getId()]);
        $byId=[];$actual=[];
        foreach($channels as $channel){if((int)$channel['company_id']!==$company||(int)$channel['agency_company']!==$company)throw new ConflictHttpException('Shared bank state scope requires reconciliation.');$byId[(int)$channel['id']]=$channel;$actual[]=(int)$channel['bureau_id'];}
        sort($actual);if($actual!==$bank->definition()['agencyIds'])throw new ConflictHttpException('Shared bank state channels require reconciliation.');
        $children=$db->fetchAllAssociative('SELECT * FROM financial_account_state_change WHERE account_id IN (?) ORDER BY id'.$suffix,[array_keys($byId)],[ArrayParameterType::INTEGER]);$childById=[];foreach($children as $child)$childById[(int)$child['id']]=$child;
        $parents=$db->fetchAllAssociative('SELECT * FROM shared_bank_state_change WHERE bank_id=? ORDER BY source_version'.$suffix,[$bank->getId()]);$version=1;$archivedAt=null;$consumed=[];
        foreach($parents as $parent){$archive=$parent['action']==='archive';$map=json_decode($parent['channel_state_ids'],true);
            if((int)$parent['company_id']!==$company||(int)$parent['source_version']!==$version||!in_array($parent['action'],['archive','reactivate'],true)||$archive===($archivedAt!==null)||!is_array($map)||count($map)!==count($byId)||(int)$parent['actor_user_id']<1||trim($parent['reason'])==='')throw new ConflictHttpException('Whole-bank state history requires reconciliation.');
            foreach($byId as $accountId=>$channel){$proofId=$map[$accountId]??null;$child=is_int($proofId)?($childById[$proofId]??null):null;
                if(!$child||isset($consumed[$proofId])||(int)$child['account_id']!==$accountId||(int)$child['company_id']!==$company||(int)$child['bureau_id']!==(int)$channel['bureau_id']||(int)$child['source_version']!==$version||$child['action']!==$parent['action']||$child['recorded_at']!==$parent['recorded_at']||(int)$child['actor_user_id']!==(int)$parent['actor_user_id']||$child['reason']!==$parent['reason']||$child['request_key']!=='sb:'.hash('sha256',$bank->getId().':'.$parent['request_key']))throw new ConflictHttpException('Shared bank channel state evidence requires reconciliation.');
                $consumed[$proofId]=true;
            }$archivedAt=$archive?$parent['recorded_at']:null;++$version;
        }
        if(count($consumed)!==count($children))throw new ConflictHttpException('A shared bank channel has an independent state change.');
        foreach($channels as $channel)if((int)$channel['state_version']!==$version||$channel['archived_at']!==$archivedAt)throw new ConflictHttpException('Shared bank channel state does not match whole-bank history.');
        return ['status'=>$archivedAt===null?'active':'archived','bankVersion'=>$version,'archivedAt'=>$archivedAt===null?null:(new \DateTimeImmutable($archivedAt,new \DateTimeZone('UTC')))->format(DATE_ATOM)];
    }
}
