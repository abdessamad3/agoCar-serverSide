<?php
declare(strict_types=1);
namespace App\Service;
use App\Entity\{VehicleBankFinancing,VehicleBankScheduleVersion};
use App\Security\Workspace\WorkspaceAccess;
use Doctrine\DBAL\ArrayParameterType;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Component\HttpKernel\Exception\{ConflictHttpException,UnprocessableEntityHttpException};

/** Rebuilds payouts from immutable evidence, without depending on ledger services. */
final class VehicleBankPaymentEvidence
{
    public function __construct(private EntityManagerInterface $em,private VehicleBankScheduleEvidence $schedules){}
    private function reject(): never{throw new ConflictHttpException('Vehicle financing payment evidence requires reconciliation.');}
    private function time(string $v): string{return (new \DateTimeImmutable($v,new \DateTimeZone('UTC')))->format(DATE_ATOM);}
    public function reviewLoan(VehicleBankFinancing $f,WorkspaceAccess $a,bool $lock=false): array
    {
        if($f->getCompanyId()!==$a->membership->getCompany()->getId()||$f->getAgencyId()!==$a->bureau->getId())$this->reject();
        $db=$this->em->getConnection();$rows=$db->fetchAllAssociative('SELECT p.*,e.account_id AS entry_account,e.company_id AS entry_company,e.bureau_id AS entry_agency,e.kind AS entry_kind,e.entry_key,e.amount AS entry_amount,e.actor_user_id AS entry_actor,e.reason AS entry_reason,e.occurred_at AS entry_at,e.recorded_at AS entry_recorded,a.company_id AS account_company,a.bureau_id AS account_agency FROM vehicle_bank_payment p LEFT JOIN financial_account_entry e ON e.id=p.entry_id LEFT JOIN financial_account a ON a.id=p.account_id WHERE p.financing_id=? ORDER BY p.sequence_number'.($lock?' FOR UPDATE':''),[$f->getId()]);
        $prefix=[0];$entryIds=[];$total=0;
        foreach($rows as $i=>$row){
            $sequence=$i+1;if((int)$row['sequence_number']!==$sequence||(int)$row['company_id']!==$f->getCompanyId()||(int)$row['bureau_id']!==$f->getAgencyId()||(int)$row['entry_account']!==(int)$row['account_id']||(int)$row['entry_company']!==$f->getCompanyId()||(int)$row['account_company']!==$f->getCompanyId()||(int)$row['entry_agency']!==$f->getAgencyId()||(int)$row['account_agency']!==$f->getAgencyId()||$row['entry_kind']!=='vehicle_bank_payment'||$row['entry_key']!=='bp:'.$f->getId().':'.hash('sha256',$row['request_key'])||(int)$row['entry_actor']!==(int)$row['actor_user_id']||$row['entry_reason']!==$row['reason']||$row['entry_at']!==$row['paid_at']||$row['entry_recorded']!==$row['recorded_at'])$this->reject();
            try{$amount=WorkspacePricingMoney::cents($row['amount'],false);$entry=WorkspacePricingMoney::cents($row['entry_amount']);}catch(UnprocessableEntityHttpException){$this->reject();}if($amount<=0||$entry!==-$amount)$this->reject();
            $source=$this->em->find(VehicleBankScheduleVersion::class,(int)$row['source_schedule_id']);if(!$source)$this->reject();$version=$source->data()['version'];$checked=$this->schedules->version($f,$version);if($checked->getId()!==$source->getId())$this->reject();$snapshot=$checked->snapshot();$checkpoint=$snapshot['paymentCheckpoint']??0;
            if(!is_int($checkpoint)||$checkpoint<0||$checkpoint>$i)$this->reject();$obligation=WorkspacePricingMoney::cents($snapshot['totalScheduledAmount'],false)-($total-$prefix[$checkpoint]);if($obligation<$amount)$this->reject();
            $p=json_decode($row['reviewed_proposal'],true);if(!is_array($p)||($p['sourcePaymentSequence']??null)!==$i||($p['sourceScheduleVersion']??null)!==$version||($p['financingId']??null)!==$f->getId()||($p['vehicleId']??null)!==$f->getVehicleId()||($p['vehicleRegistration']??null)!==$snapshot['vehicleRegistration']||($p['companyId']??null)!==$f->getCompanyId()||($p['agencyId']??null)!==$f->getAgencyId()||($p['sourceAccountId']??null)!==(int)$row['account_id']||($p['amount']??null)!==$row['amount']||($p['paidAt']??null)!==$this->time($row['paid_at'])||($p['currentBankObligation']??null)!==WorkspacePricingMoney::format($obligation)||($p['proposedRemainingBankObligation']??null)!==WorkspacePricingMoney::format($obligation-$amount)||($p['automaticInstallmentAllocation']??null)!==false||($p['installmentsChanged']??null)!==false)$this->reject();
            $total+=$amount;$prefix[]=$total;$entryIds[]=(int)$row['entry_id'];
        }
        $actual=array_map('intval',$db->fetchFirstColumn("SELECT id FROM financial_account_entry WHERE kind='vehicle_bank_payment' AND entry_key LIKE ? AND company_id=? AND bureau_id=?".($lock?' FOR UPDATE':''),['bp:'.$f->getId().':%',$f->getCompanyId(),$f->getAgencyId()]));sort($actual);sort($entryIds);if($actual!==$entryIds)$this->reject();
        return ['paymentSequence'=>count($rows),'paidCents'=>$total,'totalPaidAmount'=>WorkspacePricingMoney::format($total),'prefix'=>$prefix];
    }
    public function state(VehicleBankFinancing $f,VehicleBankScheduleVersion $version,WorkspaceAccess $a,bool $lock=false): array
    {
        $history=$this->reviewLoan($f,$a,$lock);$p=$version->snapshot();$checkpoint=$p['paymentCheckpoint']??0;if(!is_int($checkpoint)||$checkpoint<0||$checkpoint>$history['paymentSequence'])$this->reject();
        $remaining=WorkspacePricingMoney::cents($p['totalScheduledAmount'],false)-($history['paidCents']-$history['prefix'][$checkpoint]);if($remaining<0)$this->reject();
        return ['paymentSequence'=>$history['paymentSequence'],'totalPaidAmount'=>$history['totalPaidAmount'],'bankSchedulePaymentCheckpoint'=>$checkpoint,'outstandingBankObligation'=>WorkspacePricingMoney::format($remaining),'awaitingBankScheduleUpdate'=>$history['paymentSequence']>$checkpoint,'financingClosed'=>false];
    }
    public function reviewAccounts(array $ids,WorkspaceAccess $a,bool $lock=false): void
    {
        if(!$ids)return;$loans=$this->em->getConnection()->fetchFirstColumn('SELECT DISTINCT p.financing_id FROM vehicle_bank_payment p LEFT JOIN financial_account_entry e ON e.id=p.entry_id WHERE p.account_id IN (?) OR e.account_id IN (?)',[$ids,$ids],[ArrayParameterType::INTEGER,ArrayParameterType::INTEGER]);
        foreach($loans as $id){$f=$this->em->find(VehicleBankFinancing::class,(int)$id);if(!$f)$this->reject();$this->reviewLoan($f,$a,$lock);}
    }
}
