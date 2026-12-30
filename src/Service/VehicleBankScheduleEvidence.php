<?php
declare(strict_types=1);
namespace App\Service;
use App\Entity\{VehicleBankFinancing,VehicleBankScheduleVersion};
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Component\HttpKernel\Exception\{ConflictHttpException,UnprocessableEntityHttpException};
/** Shared immutable table verification, independent of cash/history services. */
final class VehicleBankScheduleEvidence
{
    public function __construct(private EntityManagerInterface $em,private BankInstallmentSchedule $schedules){}
    public function version(VehicleBankFinancing $f,int $version): VehicleBankScheduleVersion
    {
        $v=$this->em->getRepository(VehicleBankScheduleVersion::class)->findOneBy(['financing'=>$f,'versionNumber'=>$version]);if(!$v||!$v->matchesSource($f,$version))throw new ConflictHttpException('The recorded bank schedule is missing or mismatched.');if($version===1&&($v->data()['actorUserId']!==$f->data()['actorUserId']||$v->data()['reason']!==$f->data()['reason']||$v->data()['recordedAt']!==$f->data()['recordedAt']))throw new ConflictHttpException('Initial bank schedule attribution requires reconciliation.');$p=$v->snapshot();
        try{$basis=BankFinancingBasis::checked($f->getFundingBasis());}catch(UnprocessableEntityHttpException){throw new ConflictHttpException('Recorded financing basis requires reconciliation.');}
        if((isset($p['financingBasis'])&&!is_array($p['financingBasis']))||!JsonSnapshotEquality::same($basis??[],$p['financingBasis']??[]))throw new ConflictHttpException('Bank schedule funding attribution requires reconciliation.');
        if($version>1){$initial=$this->version($f,1)->snapshot();if(($p['financingId']??null)!==$f->getId()||($p['sourceScheduleVersion']??null)!==$version-1||($p['vehicleRegistration']??null)!==($initial['vehicleRegistration']??null))throw new ConflictHttpException('Bank schedule version attribution requires reconciliation.');}
        if(($p['companyId']??null)!==$f->getCompanyId()||($p['agencyId']??null)!==$f->getAgencyId()||($p['vehicleId']??null)!==$f->getVehicleId()||!is_array($p['installments']??null)||!array_is_list($p['installments']))throw new ConflictHttpException('Bank schedule scope requires reconciliation.');
        $rows=[];foreach($p['installments'] as $i=>$row){if(!is_array($row)||($row['sequence']??null)!==$i+1||!isset($row['dueDate'],$row['amount']))throw new ConflictHttpException('Recorded bank rows require reconciliation.');$rows[]=['dueDate'=>$row['dueDate'],'amount'=>$row['amount']];}
        try{
            if(($p['inputMode']??null)==='bank_confirmed_zero'){
                $zero=$p['zeroObligationConfirmation']??null;
                if($version<2||$rows!==[]||!is_int($p['paymentCheckpoint']??null)||$p['paymentCheckpoint']<1||!is_array($zero)||array_diff(array_keys($zero),['bankReference','confirmedAt','confirmedZeroObligation'])||($zero['confirmedZeroObligation']??null)!==true||!is_string($zero['bankReference']??null)||trim($zero['bankReference'])===''||mb_strlen($zero['bankReference'])>150||!is_string($zero['confirmedAt']??null)||FinancialActualTime::parse($zero['confirmedAt'])->format(DATE_ATOM)!==$zero['confirmedAt'])throw new UnprocessableEntityHttpException('The bank zero-obligation evidence is inconsistent.');
                $last=$this->em->getConnection()->fetchOne('SELECT MAX(paid_at) FROM vehicle_bank_payment WHERE financing_id=? AND sequence_number<=?',[$f->getId(),$p['paymentCheckpoint']]);$count=(int)$this->em->getConnection()->fetchOne('SELECT COUNT(*) FROM vehicle_bank_payment WHERE financing_id=? AND sequence_number<=?',[$f->getId(),$p['paymentCheckpoint']]);
                if(!$last||$count!==$p['paymentCheckpoint']||new \DateTimeImmutable($zero['confirmedAt'])<new \DateTimeImmutable($last,new \DateTimeZone('UTC')))throw new UnprocessableEntityHttpException('Recorded zero confirmation must follow its actual payouts.');
                $draft=$this->schedules->preview(['bankConfirmedZero'=>true]);
            }else $draft=$this->schedules->preview(['rows'=>$rows]);
        }catch(UnprocessableEntityHttpException){throw new ConflictHttpException('Recorded bank rows require reconciliation.');}if(($p['installmentCount']??null)!==$draft['installmentCount']||($p['totalScheduledAmount']??null)!==$draft['totalScheduledAmount']||($p['currency']??null)!=='MAD')throw new ConflictHttpException('Recorded bank totals require reconciliation.');
        return $v;
    }
}
