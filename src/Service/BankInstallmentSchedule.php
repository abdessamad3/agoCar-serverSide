<?php
declare(strict_types=1);
namespace App\Service;
use Symfony\Component\HttpKernel\Exception\UnprocessableEntityHttpException;

/** Bank-supplied rows or user-entered repeating amounts, never an amortization calculation. */
final class BankInstallmentSchedule
{
    public const MAX_ROWS=600;
    private function date(mixed $value): \DateTimeImmutable
    {
        if(!is_string($value)||!preg_match('/\A[0-9]{4}-[0-9]{2}-[0-9]{2}\z/',$value)||(int)substr($value,0,4)<1000)throw new UnprocessableEntityHttpException('Use a valid bank due date in YYYY-MM-DD format.');
        $date=\DateTimeImmutable::createFromFormat('!Y-m-d',$value,new \DateTimeZone('UTC'));
        if(!$date||$date->format('Y-m-d')!==$value)throw new UnprocessableEntityHttpException('Bank due dates must be real calendar dates.');return $date;
    }
    public function preview(array $data): array
    {
        if(array_diff(array_keys($data),['rows','installmentCount','regularAmount','lastAmount','firstDueDate','frequency','bankConfirmedZero']))throw new UnprocessableEntityHttpException('Unsupported bank schedule fields.');
        if(array_key_exists('bankConfirmedZero',$data)){
            if(count($data)!==1||$data['bankConfirmedZero']!==true)throw new UnprocessableEntityHttpException('A zero bank table must be explicitly identified without invented installments.');
            return ['inputMode'=>'bank_confirmed_zero','frequency'=>null,'installmentCount'=>0,'installments'=>[],'totalScheduledAmount'=>'0.00','currency'=>'MAD','advisoryOnly'=>true,'scheduleRecorded'=>false,'paymentRecorded'=>false,'newCashMovement'=>'0.00'];
        }
        $rows=[];$mode='regular';$frequency=null;
        if(array_key_exists('rows',$data)){
            if(count($data)!==1||!is_array($data['rows'])||!array_is_list($data['rows'])||count($data['rows'])<1||count($data['rows'])>self::MAX_ROWS)throw new UnprocessableEntityHttpException('Use 1–600 explicit bank rows without repeating-schedule fields.');
            $mode='manual';foreach($data['rows'] as $row){
                if(!is_array($row)||array_diff(array_keys($row),['dueDate','amount'])||!array_key_exists('dueDate',$row)||!array_key_exists('amount',$row))throw new UnprocessableEntityHttpException('Each bank row needs only its due date and amount.');
                $rows[]=['sequence'=>count($rows)+1,'dueDate'=>$this->date($row['dueDate'])->format('Y-m-d'),'amount'=>WorkspacePricingMoney::format(WorkspacePricingMoney::cents($row['amount'],false))];
            }
        }else{
            $count=$data['installmentCount']??null;if(!is_int($count)||$count<1||$count>self::MAX_ROWS)throw new UnprocessableEntityHttpException('Use an installment count from 1 to 600.');
            $amount=WorkspacePricingMoney::cents($data['regularAmount']??null,false);$last=array_key_exists('lastAmount',$data)?WorkspacePricingMoney::cents($data['lastAmount'],false):$amount;$first=$this->date($data['firstDueDate']??null);
            $frequency=$data['frequency']??['unit'=>'months','interval'=>1];
            if(!is_array($frequency)||array_diff(array_keys($frequency),['unit','interval'])||!in_array($frequency['unit']??null,['months','weeks','days'],true)||!is_int($frequency['interval']??null)||$frequency['interval']<1||$frequency['interval']>120)throw new UnprocessableEntityHttpException('Choose months, weeks or days and a positive interval up to 120.');
            for($i=0;$i<$count;++$i){
                $offset=$i*$frequency['interval'];
                if($frequency['unit']==='months'){
                    $month=$first->modify('first day of this month')->modify('+'.$offset.' months');$due=$month->setDate((int)$month->format('Y'),(int)$month->format('m'),min((int)$first->format('d'),(int)$month->format('t')));
                }else $due=$first->modify('+'.($offset*($frequency['unit']==='weeks'?7:1)).' days');
                $date=$this->date($due->format('Y-m-d'))->format('Y-m-d');$rows[]=['sequence'=>$i+1,'dueDate'=>$date,'amount'=>WorkspacePricingMoney::format($i===$count-1?$last:$amount)];
            }
        }
        $total=0;foreach($rows as $row){$amount=WorkspacePricingMoney::cents($row['amount'],false);if($total>WorkspacePricingMoney::MAX-$amount)throw new UnprocessableEntityHttpException('The bank schedule total exceeds supported monetary limits.');$total+=$amount;}
        return ['inputMode'=>$mode,'frequency'=>$frequency,'installmentCount'=>count($rows),'installments'=>$rows,'totalScheduledAmount'=>WorkspacePricingMoney::format($total),'currency'=>'MAD',
            'advisoryOnly'=>true,'scheduleRecorded'=>false,'paymentRecorded'=>false,'newCashMovement'=>'0.00'];
    }
}
