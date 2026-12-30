<?php
declare(strict_types=1);
namespace App\Service;
use App\Entity\{AgencyMembership,VehicleBankFinancing,VehicleBankScheduleVersion,Voiture,Utilisateur};
use App\Security\Workspace\{WorkspaceAccess,WorkspaceAccessResolver,WorkspaceRequestContext};
use Doctrine\DBAL\LockMode;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpKernel\Exception\{AccessDeniedHttpException,BadRequestHttpException,ConflictHttpException,NotFoundHttpException,UnprocessableEntityHttpException};

final class WorkspaceVehicleBankFinancing
{
    public function __construct(private EntityManagerInterface $em,private WorkspaceRequestContext $context,private WorkspaceAccessResolver $resolver,private WorkspaceVehicleFinancingSchedule $previews,private BankInstallmentSchedule $schedules,private ActivityLogService $activity){}
    private function authorize(WorkspaceAccess $a,bool $write): void
    {
        if(!$a->allows('vehicle.view')||($write?!$a->allows('financing.schedule_manage'):(!$a->allows('financing.schedule_manage')&&!$a->allows('report.financial_view'))))throw new AccessDeniedHttpException('Bank financing source authority is required.');
    }
    private function source(WorkspaceAccess $a,int $id,bool $lock=false): VehicleBankFinancing
    {
        $q=$this->em->getRepository(VehicleBankFinancing::class)->createQueryBuilder('f')->where('f.id=:id AND f.company=:company AND f.bureau=:agency')->setParameter('id',$id)->setParameter('company',$a->membership->getCompany())->setParameter('agency',$a->bureau)->getQuery();if($lock)$q->setLockMode(LockMode::PESSIMISTIC_WRITE);$f=$q->getOneOrNullResult();if(!$f)throw new NotFoundHttpException('Bank financing not found.');if($lock)$this->em->refresh($f,LockMode::PESSIMISTIC_WRITE);return $f;
    }
    private function checkedVersion(VehicleBankFinancing $f,int $version): VehicleBankScheduleVersion
    {
        $v=$this->em->getRepository(VehicleBankScheduleVersion::class)->findOneBy(['financing'=>$f,'versionNumber'=>$version]);if(!$v||!$v->matchesSource($f,$version))throw new ConflictHttpException('The recorded bank schedule is missing or mismatched.');if($version===1&&($v->data()['actorUserId']!==$f->data()['actorUserId']||$v->data()['reason']!==$f->data()['reason']||$v->data()['recordedAt']!==$f->data()['recordedAt']))throw new ConflictHttpException('Initial bank schedule attribution requires reconciliation.');$p=$v->snapshot();
        if(($p['companyId']??null)!==$f->getCompanyId()||($p['agencyId']??null)!==$f->getAgencyId()||($p['vehicleId']??null)!==$f->getVehicleId()||!is_array($p['installments']??null)||!array_is_list($p['installments']))throw new ConflictHttpException('Bank schedule scope requires reconciliation.');
        $rows=[];foreach($p['installments'] as $i=>$row){if(!is_array($row)||($row['sequence']??null)!==$i+1||!isset($row['dueDate'],$row['amount']))throw new ConflictHttpException('Recorded bank rows require reconciliation.');$rows[]=['dueDate'=>$row['dueDate'],'amount'=>$row['amount']];}
        try{$draft=$this->schedules->preview(['rows'=>$rows]);}catch(UnprocessableEntityHttpException){throw new ConflictHttpException('Recorded bank rows require reconciliation.');}if(($p['installmentCount']??null)!==$draft['installmentCount']||($p['totalScheduledAmount']??null)!==$draft['totalScheduledAmount']||($p['currency']??null)!=='MAD')throw new ConflictHttpException('Recorded bank totals require reconciliation.');
        return $v;
    }
    public function record(Utilisateur $user,Request $request): array
    {
        $a=$this->context->selectedAgency($user,$request);$this->authorize($a,true);$companyId=$a->membership->getCompany()->getId();$agencyId=$a->bureau->getId();
        try{$d=json_decode($request->getContent(),true,512,JSON_THROW_ON_ERROR);}catch(\JsonException){throw new BadRequestHttpException('Invalid JSON.');}
        if(!is_array($d)||!str_starts_with(ltrim($request->getContent()),'{')||array_diff(array_keys($d),['vehicleId','bankName','contractReference','scheduleInput','reviewedSchedule','requestKey','reason']))throw new UnprocessableEntityHttpException('Use only vehicle, bank metadata, reviewed schedule, key and reason.');
        if(!is_int($d['vehicleId']??null)||$d['vehicleId']<1||!is_string($d['bankName']??null)||trim($d['bankName'])===''||mb_strlen($d['bankName'])>150||!is_array($d['scheduleInput']??null)||!is_array($d['reviewedSchedule']??null)||array_is_list($d['reviewedSchedule'])||strlen(json_encode($d['reviewedSchedule']))>250000)throw new UnprocessableEntityHttpException('A scoped vehicle, bank name and bounded reviewed bank schedule are required.');
        if(!is_string($d['requestKey']??null)||!preg_match('/\A[A-Za-z0-9_-]{8,80}\z/',$d['requestKey'])||!is_string($d['reason']??null)||trim($d['reason'])===''||mb_strlen($d['reason'])>1000)throw new UnprocessableEntityHttpException('A valid request key and bank-table reason are required.');
        $reference=$d['contractReference']??null;if($reference!==null&&(!is_string($reference)||mb_strlen($reference)>100))throw new UnprocessableEntityHttpException('Use a bounded bank contract reference.');$d['contractReference']=$reference===null||trim($reference)===''?null:trim($reference);$d['bankName']=trim($d['bankName']);$d['reason']=trim($d['reason']);
        $draft=$this->schedules->preview($d['scheduleInput']);if(WorkspacePricingMoney::cents($draft['totalScheduledAmount'],false)<=0)throw new UnprocessableEntityHttpException('Initial bank obligations must be positive; closure needs its separate bank-confirmed workflow.');
        if(!JsonSnapshotEquality::same($draft,array_intersect_key($d['reviewedSchedule'],$draft)))throw new ConflictHttpException('Review the exact bank rows and amounts before saving.');
        return $this->em->wrapInTransaction(function()use($a,$user,$request,$d,$companyId,$agencyId):array{
            $this->em->refresh($user,LockMode::PESSIMISTIC_WRITE);$this->em->refresh($a->bureau,LockMode::PESSIMISTIC_WRITE);$this->em->refresh($a->membership,LockMode::PESSIMISTIC_WRITE);$assignment=$this->em->getRepository(AgencyMembership::class)->findOneBy(['membership'=>$a->membership,'bureau'=>$a->bureau]);if($assignment)$this->em->refresh($assignment,LockMode::PESSIMISTIC_WRITE);$a=$this->resolver->resolve($user,$companyId,$agencyId);$this->authorize($a,true);
            $existing=$this->em->getRepository(VehicleBankFinancing::class)->createQueryBuilder('f')->where('f.company=:company AND f.bureau=:agency AND f.requestKey=:key')->setParameter('company',$a->membership->getCompany())->setParameter('agency',$a->bureau)->setParameter('key',$d['requestKey'])->getQuery()->setLockMode(LockMode::PESSIMISTIC_WRITE)->getOneOrNullResult();
            if($existing){$v=$this->checkedVersion($existing,1);if(!$existing->matches($d)||!JsonSnapshotEquality::same($v->snapshot(),$d['reviewedSchedule']))throw new ConflictHttpException('This key identifies different bank financing.');return $existing->data()+['schedule'=>$v->data(),'financingRecorded'=>true,'paymentRecorded'=>false,'newCashMovement'=>'0.00'];}
            $input=['vehicleId'=>$d['vehicleId']]+$d['scheduleInput'];$preview=Request::create('/bank-schedule-preview','POST',server:$request->server->all(),content:json_encode($input));$p=$this->previews->preview($user,$preview);
            if(!JsonSnapshotEquality::same($p,$d['reviewedSchedule']))throw new ConflictHttpException('The vehicle or reviewed bank table changed; review again.');
            $vehicle=$this->em->find(Voiture::class,$d['vehicleId']);if(!$vehicle)throw new ConflictHttpException('The reviewed vehicle is unavailable.');$at=new \DateTimeImmutable('now',new \DateTimeZone('UTC'));
            $f=new VehicleBankFinancing($vehicle,$a->membership->getCompany(),$a->bureau,$user->getId(),$d,$at);$v=new VehicleBankScheduleVersion($f,1,$user->getId(),$p,$d['reason'],$at);$this->em->persist($f);$this->em->persist($v);$this->em->flush();$this->checkedVersion($f,1);$result=$f->data()+['schedule'=>$v->data(),'financingRecorded'=>true,'paymentRecorded'=>false,'newCashMovement'=>'0.00'];$this->activity->logCreate('VehicleBankFinancing',$f->getId(),$result,$a->bureau);return $result;
        });
    }
    public function show(Utilisateur $user,Request $request,int $id): array
    {
        $a=$this->context->selectedAgency($user,$request);$this->authorize($a,false);return $this->em->getConnection()->transactional(function()use($a,$id):array{$f=$this->source($a,$id);$v=$this->checkedVersion($f,1);return $f->data()+['schedule'=>$v->data(),'paymentRecorded'=>false,'newCashMovement'=>'0.00'];});
    }
}
