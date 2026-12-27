<?php
declare(strict_types=1);
namespace App\Service;
use App\Entity\{FinancialAccount,SharedBankAccount};
use Doctrine\DBAL\LockMode;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Component\HttpKernel\Exception\ConflictHttpException;

/** Bind one whole-bank correction to the original opening channel, never all channels. */
final class SharedBankOpeningHistory
{
    public function __construct(private EntityManagerInterface $em,private FinancialOpeningHistory $openings) {}
    public function review(SharedBankAccount $bank,bool $lock=false): array
    {
        $db=$this->em->getConnection();if(!$db->isTransactionActive())return $db->transactional(fn()=>$this->review($bank,$lock));$definition=$bank->definition();$suffix=$lock?' FOR UPDATE':'';
        $query=$this->em->getRepository(FinancialAccount::class)->createQueryBuilder('a')->where('a.sharedBank=:bank AND IDENTITY(a.bureau)=:agency')->setParameter('bank',$bank)->setParameter('agency',$definition['openingAgencyId'])->getQuery();if($lock)$query->setLockMode(LockMode::PESSIMISTIC_WRITE);$primary=$query->getOneOrNullResult();
        if(!$primary)throw new ConflictHttpException('The shared bank original opening channel is missing.');if($lock)$this->em->refresh($primary,LockMode::PESSIMISTIC_WRITE);
        if($primary->getCompanyId()!==$bank->getCompany()->getId()||$primary->getSharedBank()?->getId()!==$bank->getId()||$primary->getBureau()->getId()!==$definition['openingAgencyId']||$primary->getOpeningAmount()!==$definition['openingAmount']||$primary->getOpenedAt()->format(DATE_ATOM)!==$definition['openedAt'])throw new ConflictHttpException('Shared opening source requires reconciliation.');
        $rogue=$db->fetchOne('SELECT c.id FROM financial_opening_correction c JOIN financial_account a ON a.id=c.account_id WHERE a.shared_bank_id=? AND a.id<>? LIMIT 1'.$suffix,[$bank->getId(),$primary->getId()]);if($rogue)throw new ConflictHttpException('A secondary bank channel has an independent opening correction.');
        $current=$this->openings->review([$primary],$lock)[$primary->getId()];
        $rows=$db->fetchAllAssociative('SELECT p.id,p.company_id AS parent_company,p.source_version AS parent_version,p.request_key AS parent_key,p.snapshot,
            c.id AS child_id,c.account_id,c.entry_id,c.company_id,c.bureau_id,c.actor_user_id,c.source_version,c.request_key,c.reason,c.old_amount,c.new_amount,c.adjustment_amount,c.corrected_at,c.recorded_at
            FROM shared_bank_opening_correction p LEFT JOIN financial_opening_correction c ON c.id=p.correction_id WHERE p.bank_id=? ORDER BY p.source_version'.$suffix,[$bank->getId()]);$version=1;
        foreach($rows as $row){
            if(!$row['child_id']||(int)$row['parent_company']!==$bank->getCompany()->getId()||(int)$row['parent_version']!==$version||(int)$row['source_version']!==$version||(int)$row['account_id']!==$primary->getId()||$row['request_key']!=='sbopen:'.hash('sha256',$bank->getId().':'.$row['parent_key']))throw new ConflictHttpException('Whole shared-bank opening history requires reconciliation.');
            $actual=['id'=>(int)$row['child_id'],'accountId'=>(int)$row['account_id'],'ledgerEntryId'=>(int)$row['entry_id'],'companyId'=>(int)$row['company_id'],'agencyId'=>(int)$row['bureau_id'],'actorUserId'=>(int)$row['actor_user_id'],'sourceVersion'=>(int)$row['source_version'],'requestVersion'=>(int)$row['source_version']+1,'oldAmount'=>$row['old_amount'],'newAmount'=>$row['new_amount'],'adjustmentAmount'=>$row['adjustment_amount'],'correctedAt'=>(new \DateTimeImmutable($row['corrected_at'],new \DateTimeZone('UTC')))->format(DATE_ATOM),'recordedAt'=>(new \DateTimeImmutable($row['recorded_at'],new \DateTimeZone('UTC')))->format(DATE_ATOM),'reason'=>$row['reason'],'newOperatingExpense'=>'0.00','newRentalRevenue'=>'0.00'];
            $snapshot=json_decode($row['snapshot'],true);if(!is_array($snapshot))throw new ConflictHttpException('Shared opening snapshot requires reconciliation.');ksort($snapshot);ksort($actual);if($snapshot!==$actual)throw new ConflictHttpException('Shared opening snapshot does not match retained channel evidence.');++$version;
        }
        if($current['openingVersion']!==$version)throw new ConflictHttpException('Shared bank opening corrections are missing whole-bank proof.');
        return ['originalOpeningAmount'=>$definition['openingAmount']]+$current;
    }
}
