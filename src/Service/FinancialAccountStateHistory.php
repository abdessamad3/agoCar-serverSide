<?php
declare(strict_types=1);
namespace App\Service;
use App\Security\Workspace\WorkspaceAccess;
use Doctrine\DBAL\ArrayParameterType;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Component\HttpKernel\Exception\ConflictHttpException;

final class FinancialAccountStateHistory
{
    public function __construct(private EntityManagerInterface $em){}
    public function review(array $accounts,WorkspaceAccess $a,bool $lock): void
    {
        $states=[];foreach($accounts as $account)$states[$account->getId()]=['account'=>$account,'version'=>1,'at'=>null];
        $rows=$this->em->getConnection()->fetchAllAssociative('SELECT * FROM financial_account_state_change WHERE account_id IN (?) ORDER BY account_id,source_version'.($lock?' FOR UPDATE':''),[array_keys($states)],[ArrayParameterType::INTEGER]);
        foreach($rows as $r){$s=&$states[(int)$r['account_id']];$archive=$r['action']==='archive';
            if((int)$r['company_id']!==$a->membership->getCompany()->getId()||(int)$r['bureau_id']!==$a->bureau->getId()||(int)$r['source_version']!==$s['version']||!in_array($r['action'],['archive','reactivate'],true)||$archive===($s['at']!==null)||(int)$r['actor_user_id']<1||trim($r['reason'])==='')throw new ConflictHttpException('Financial account state history requires reconciliation.');
            $s['at']=$archive?$r['recorded_at']:null;++$s['version'];unset($s);
        }
        foreach($states as $s){$account=$s['account'];if($account->getStateVersion()!==$s['version']||$account->getArchivedAt()?->format('Y-m-d H:i:s')!==$s['at'])throw new ConflictHttpException('Financial account state does not match retained history.');}
    }
}
