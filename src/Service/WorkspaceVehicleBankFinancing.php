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
        try{$basis=BankFinancingBasis::checked($f->getFundingBasis());}catch(UnprocessableEntityHttpException){throw new ConflictHttpException('Recorded financing basis requires reconciliation.');}
        if((isset($p['financingBasis'])&&!is_array($p['financingBasis']))||!JsonSnapshotEquality::same($basis??[],$p['financingBasis']??[]))throw new ConflictHttpException('Bank schedule funding attribution requires reconciliation.');
        if($version>1){$initial=$this->checkedVersion($f,1)->snapshot();if(($p['financingId']??null)!==$f->getId()||($p['sourceScheduleVersion']??null)!==$version-1||($p['vehicleRegistration']??null)!==($initial['vehicleRegistration']??null))throw new ConflictHttpException('Bank schedule version attribution requires reconciliation.');}
        if(($p['companyId']??null)!==$f->getCompanyId()||($p['agencyId']??null)!==$f->getAgencyId()||($p['vehicleId']??null)!==$f->getVehicleId()||!is_array($p['installments']??null)||!array_is_list($p['installments']))throw new ConflictHttpException('Bank schedule scope requires reconciliation.');
        $rows=[];foreach($p['installments'] as $i=>$row){if(!is_array($row)||($row['sequence']??null)!==$i+1||!isset($row['dueDate'],$row['amount']))throw new ConflictHttpException('Recorded bank rows require reconciliation.');$rows[]=['dueDate'=>$row['dueDate'],'amount'=>$row['amount']];}
        try{$draft=$this->schedules->preview(['rows'=>$rows]);}catch(UnprocessableEntityHttpException){throw new ConflictHttpException('Recorded bank rows require reconciliation.');}if(($p['installmentCount']??null)!==$draft['installmentCount']||($p['totalScheduledAmount']??null)!==$draft['totalScheduledAmount']||($p['currency']??null)!=='MAD')throw new ConflictHttpException('Recorded bank totals require reconciliation.');
        return $v;
    }
    public function record(Utilisateur $user,Request $request): array
    {
        $a=$this->context->selectedAgency($user,$request);$this->authorize($a,true);$companyId=$a->membership->getCompany()->getId();$agencyId=$a->bureau->getId();
        try{$d=json_decode($request->getContent(),true,512,JSON_THROW_ON_ERROR);}catch(\JsonException){throw new BadRequestHttpException('Invalid JSON.');}
        if(!is_array($d)||!str_starts_with(ltrim($request->getContent()),'{')||array_diff(array_keys($d),['vehicleId','bankName','contractReference','scheduleInput','reviewedSchedule','requestKey','reason','financingBasis']))throw new UnprocessableEntityHttpException('Use only vehicle, bank metadata, reviewed schedule, key and reason.');
        if(!is_int($d['vehicleId']??null)||$d['vehicleId']<1||!is_string($d['bankName']??null)||trim($d['bankName'])===''||mb_strlen($d['bankName'])>150||!is_array($d['scheduleInput']??null)||!is_array($d['reviewedSchedule']??null)||array_is_list($d['reviewedSchedule'])||strlen(json_encode($d['reviewedSchedule']))>250000)throw new UnprocessableEntityHttpException('A scoped vehicle, bank name and bounded reviewed bank schedule are required.');
        if(!is_string($d['requestKey']??null)||!preg_match('/\A[A-Za-z0-9_-]{8,80}\z/',$d['requestKey'])||!is_string($d['reason']??null)||trim($d['reason'])===''||mb_strlen($d['reason'])>1000)throw new UnprocessableEntityHttpException('A valid request key and bank-table reason are required.');
        $reference=$d['contractReference']??null;if($reference!==null&&(!is_string($reference)||mb_strlen($reference)>100))throw new UnprocessableEntityHttpException('Use a bounded bank contract reference.');$d['contractReference']=$reference===null||trim($reference)===''?null:trim($reference);$d['bankName']=trim($d['bankName']);$d['reason']=trim($d['reason']);
        $d['financingBasis']=BankFinancingBasis::fromInput($d['financingBasis']??null);$draft=$this->schedules->preview($d['scheduleInput']);if(WorkspacePricingMoney::cents($draft['totalScheduledAmount'],false)<=0)throw new UnprocessableEntityHttpException('Initial bank obligations must be positive; closure needs its separate bank-confirmed workflow.');
        if(!JsonSnapshotEquality::same($draft,array_intersect_key($d['reviewedSchedule'],$draft)))throw new ConflictHttpException('Review the exact bank rows and amounts before saving.');
        return $this->em->wrapInTransaction(function()use($a,$user,$request,$d,$companyId,$agencyId):array{
            $this->em->refresh($user,LockMode::PESSIMISTIC_WRITE);$this->em->refresh($a->bureau,LockMode::PESSIMISTIC_WRITE);$this->em->refresh($a->membership,LockMode::PESSIMISTIC_WRITE);$assignment=$this->em->getRepository(AgencyMembership::class)->findOneBy(['membership'=>$a->membership,'bureau'=>$a->bureau]);if($assignment)$this->em->refresh($assignment,LockMode::PESSIMISTIC_WRITE);$a=$this->resolver->resolve($user,$companyId,$agencyId);$this->authorize($a,true);
            $existing=$this->em->getRepository(VehicleBankFinancing::class)->createQueryBuilder('f')->where('f.company=:company AND f.bureau=:agency AND f.requestKey=:key')->setParameter('company',$a->membership->getCompany())->setParameter('agency',$a->bureau)->setParameter('key',$d['requestKey'])->getQuery()->setLockMode(LockMode::PESSIMISTIC_WRITE)->getOneOrNullResult();
            if($existing){$v=$this->checkedVersion($existing,1);if(!$existing->matches($d)||!JsonSnapshotEquality::same($v->snapshot(),$d['reviewedSchedule']))throw new ConflictHttpException('This key identifies different bank financing.');return $existing->data()+['schedule'=>$v->data(),'financingRecorded'=>true,'paymentRecorded'=>false,'newCashMovement'=>'0.00'];}
            $input=['vehicleId'=>$d['vehicleId']]+$d['scheduleInput'];if($d['financingBasis']!==null)$input['financingBasis']=array_intersect_key($d['financingBasis'],array_flip(['purchaseAmount','downPaymentAmount']));$preview=Request::create('/bank-schedule-preview','POST',server:$request->server->all(),content:json_encode($input));$p=$this->previews->preview($user,$preview);
            if(!JsonSnapshotEquality::same($p,$d['reviewedSchedule']))throw new ConflictHttpException('The vehicle or reviewed bank table changed; review again.');
            $vehicle=$this->em->find(Voiture::class,$d['vehicleId']);if(!$vehicle)throw new ConflictHttpException('The reviewed vehicle is unavailable.');$at=new \DateTimeImmutable('now',new \DateTimeZone('UTC'));
            $f=new VehicleBankFinancing($vehicle,$a->membership->getCompany(),$a->bureau,$user->getId(),$d,$at);$v=new VehicleBankScheduleVersion($f,1,$user->getId(),$p,$d['reason'],$at);$this->em->persist($f);$this->em->persist($v);$this->em->flush();$this->checkedVersion($f,1);$result=$f->data()+['schedule'=>$v->data(),'financingRecorded'=>true,'paymentRecorded'=>false,'newCashMovement'=>'0.00'];$this->activity->logCreate('VehicleBankFinancing',$f->getId(),$result,$a->bureau);return $result;
        });
    }
    public function show(Utilisateur $user,Request $request,int $id): array
    {
        $a=$this->context->selectedAgency($user,$request);$this->authorize($a,false);return $this->em->getConnection()->transactional(function()use($a,$id):array{$f=$this->source($a,$id);$v=$this->checkedVersion($f,$this->latestNumber($f));return $f->data()+['schedule'=>$v->data(),'paymentRecorded'=>false,'newCashMovement'=>'0.00'];});
    }

    private function latestNumber(VehicleBankFinancing $f): int
    {
        $n=(int)$this->em->createQuery('SELECT MAX(v.versionNumber) FROM App\\Entity\\VehicleBankScheduleVersion v WHERE v.financing=:f')->setParameter('f',$f)->getSingleScalarResult();
        if($n<1)throw new ConflictHttpException('Bank schedule history is missing.');return $n;
    }
    private function updateInput(Request $request,bool $saving): array
    {
        try{$d=json_decode($request->getContent(),true,512,JSON_THROW_ON_ERROR);}catch(\JsonException){throw new BadRequestHttpException('Invalid JSON.');}
        $allowed=$saving?['expectedVersion','scheduleInput','reviewedSchedule','requestKey','reason']:['expectedVersion','scheduleInput'];
        if(!is_array($d)||!str_starts_with(ltrim($request->getContent()),'{')||array_diff(array_keys($d),$allowed)||!is_int($d['expectedVersion']??null)||$d['expectedVersion']<1||$d['expectedVersion']>=2147483647||!is_array($d['scheduleInput']??null))throw new UnprocessableEntityHttpException('Use the current version and bank schedule input.');
        $draft=$this->schedules->preview($d['scheduleInput']);
        if(WorkspacePricingMoney::cents($draft['totalScheduledAmount'],false)<=0)throw new UnprocessableEntityHttpException('Bank-confirmed closure uses its separate workflow.');
        if($saving&&(!is_string($d['requestKey']??null)||!preg_match('/\A[A-Za-z0-9_-]{8,80}\z/',$d['requestKey'])||!is_string($d['reason']??null)||trim($d['reason'])===''||mb_strlen($d['reason'])>1000||!is_array($d['reviewedSchedule']??null)||array_is_list($d['reviewedSchedule'])||strlen(json_encode($d['reviewedSchedule']))>250000))throw new UnprocessableEntityHttpException('A bounded reviewed schedule, request key and reason are required.');
        if($saving){$d['reason']=trim($d['reason']);if(!JsonSnapshotEquality::same($draft,array_intersect_key($d['reviewedSchedule'],$draft))||($d['reviewedSchedule']['sourceScheduleVersion']??null)!==$d['expectedVersion'])throw new ConflictHttpException('Review the exact version and bank rows before saving.');}
        return [$d,$draft];
    }
    private function updateProposal(VehicleBankFinancing $f,int $version,array $draft): array
    {
        $this->checkedVersion($f,$version);$initial=$this->checkedVersion($f,1)->snapshot();
        return ($f->getFundingBasis()===null?[]:['financingBasis'=>$f->getFundingBasis()])+['financingId'=>$f->getId(),'sourceScheduleVersion'=>$version,'vehicleId'=>$f->getVehicleId(),'vehicleRegistration'=>$initial['vehicleRegistration'],'companyId'=>$f->getCompanyId(),'agencyId'=>$f->getAgencyId()]+$draft;
    }
    /** Serializes updates and rechecks revoked assignments before reading/retrying a proposal. */
    private function lockedUpdate(Utilisateur $user,Request $request,int $id,callable $work): array
    {
        $a=$this->context->selectedAgency($user,$request);$this->authorize($a,true);$company=$a->membership->getCompany()->getId();$agency=$a->bureau->getId();
        return $this->em->wrapInTransaction(function()use($a,$user,$company,$agency,$id,$work):array{
            $this->em->refresh($user,LockMode::PESSIMISTIC_WRITE);$this->em->refresh($a->bureau,LockMode::PESSIMISTIC_WRITE);$this->em->refresh($a->membership,LockMode::PESSIMISTIC_WRITE);
            $assignment=$this->em->getRepository(AgencyMembership::class)->findOneBy(['membership'=>$a->membership,'bureau'=>$a->bureau]);if($assignment)$this->em->refresh($assignment,LockMode::PESSIMISTIC_WRITE);
            $a=$this->resolver->resolve($user,$company,$agency);$this->authorize($a,true);return $work($this->source($a,$id,true),$a);
        });
    }
    public function previewUpdate(Utilisateur $user,Request $request,int $id): array
    {
        [$d,$draft]=$this->updateInput($request,false);
        return $this->lockedUpdate($user,$request,$id,function(VehicleBankFinancing $f)use($d,$draft):array{
            $current=$this->latestNumber($f);if($d['expectedVersion']!==$current)throw new ConflictHttpException('The bank schedule changed; reload and review again.');return $this->updateProposal($f,$current,$draft);
        });
    }
    public function updateSchedule(Utilisateur $user,Request $request,int $id): array
    {
        [$d,$draft]=$this->updateInput($request,true);
        return $this->lockedUpdate($user,$request,$id,function(VehicleBankFinancing $f,WorkspaceAccess $a)use($user,$d,$draft):array{
            $old=$this->em->getRepository(VehicleBankScheduleVersion::class)->findOneBy(['financing'=>$f,'requestKey'=>$d['requestKey']]);
            if($old){$number=$old->data()['version'];$old=$this->checkedVersion($f,$number);if(!$old->matchesUpdate($d['requestKey'],$d['reason'],$d['reviewedSchedule']))throw new ConflictHttpException('This key identifies a different bank table update.');return $f->data()+['schedule'=>$old->data(),'paymentRecorded'=>false,'newCashMovement'=>'0.00'];}
            $current=$this->latestNumber($f);if($d['expectedVersion']!==$current)throw new ConflictHttpException('The bank schedule changed; reload and review again.');
            $p=$this->updateProposal($f,$current,$draft);if(!JsonSnapshotEquality::same($p,$d['reviewedSchedule']))throw new ConflictHttpException('The reviewed bank table does not match this financing.');
            $v=new VehicleBankScheduleVersion($f,$current+1,$user->getId(),$p,$d['reason'],new \DateTimeImmutable('now',new \DateTimeZone('UTC')),$d['requestKey']);$this->em->persist($v);$this->em->flush();$this->checkedVersion($f,$current+1);
            $result=$f->data()+['schedule'=>$v->data(),'paymentRecorded'=>false,'newCashMovement'=>'0.00'];$this->activity->logCreate('VehicleBankScheduleVersion',$v->getId(),$result,$a->bureau);return $result;
        });
    }
    public function version(Utilisateur $user,Request $request,int $id,int $version): array
    {
        $a=$this->context->selectedAgency($user,$request);$this->authorize($a,false);$f=$this->source($a,$id);
        if(!$this->em->getRepository(VehicleBankScheduleVersion::class)->findOneBy(['financing'=>$f,'versionNumber'=>$version]))throw new NotFoundHttpException('Bank schedule version not found.');return $f->data()+['schedule'=>$this->checkedVersion($f,$version)->data()];
    }
    public function history(Utilisateur $user,Request $request,int $id): array
    {
        $a=$this->context->selectedAgency($user,$request);$this->authorize($a,false);$f=$this->source($a,$id);[$page,$limit]=$this->pagination($request->query->all());
        $versions=$this->em->createQuery('SELECT v.versionNumber FROM App\\Entity\\VehicleBankScheduleVersion v WHERE v.financing=:f ORDER BY v.versionNumber DESC')->setParameter('f',$f)->setFirstResult(((int)$page-1)*(int)$limit)->setMaxResults((int)$limit)->getScalarResult();$items=[];
        foreach($versions as $row){$data=$this->checkedVersion($f,(int)$row['versionNumber'])->data();unset($data['installments']);$items[]=$data;}
        $total=(int)$this->em->createQuery('SELECT COUNT(v.id) FROM App\\Entity\\VehicleBankScheduleVersion v WHERE v.financing=:f')->setParameter('f',$f)->getSingleScalarResult();
        return ['financingId'=>$id,'items'=>$items,'page'=>(int)$page,'limit'=>(int)$limit,'total'=>$total];
    }

    private function pagination(array $raw): array
    {
        if(array_diff(array_keys($raw),['page','limit']))throw new UnprocessableEntityHttpException('Use page and limit only.');
        $page=$raw['page']??'1';$limit=$raw['limit']??'20';
        if(!is_string($page)||!preg_match('/\A[1-9][0-9]{0,5}\z/',$page)||!is_string($limit)||!preg_match('/\A[1-9][0-9]?\z/',$limit)||(int)$limit>50)throw new UnprocessableEntityHttpException('Use a positive page and limit up to 50.');return [(int)$page,(int)$limit];
    }
    public function listing(Utilisateur $user,Request $request): array
    {
        $a=$this->context->selectedAgency($user,$request);$this->authorize($a,false);$raw=$request->query->all();$vehicle=$raw['vehicleId']??null;unset($raw['vehicleId']);[$page,$limit]=$this->pagination($raw);
        if($vehicle!==null&&(!is_string($vehicle)||!preg_match('/\A[1-9][0-9]{0,9}\z/',$vehicle)||(int)$vehicle>2147483647))throw new UnprocessableEntityHttpException('Use a positive vehicle ID.');
        $q=$this->em->getRepository(VehicleBankFinancing::class)->createQueryBuilder('f')->where('f.company=:company AND f.bureau=:agency')->setParameter('company',$a->membership->getCompany())->setParameter('agency',$a->bureau);
        if($vehicle!==null)$q->andWhere('IDENTITY(f.vehicle)=:vehicle')->setParameter('vehicle',(int)$vehicle);
        $total=(int)(clone $q)->select('COUNT(f.id)')->getQuery()->getSingleScalarResult();$rows=$q->orderBy('f.id','DESC')->setFirstResult(($page-1)*$limit)->setMaxResults($limit)->getQuery()->getResult();$items=[];
        foreach($rows as $f){$v=$this->checkedVersion($f,$this->latestNumber($f))->data();unset($v['installments']);$items[]=$f->data()+['schedule'=>$v,'paymentRecorded'=>false,'newCashMovement'=>'0.00'];}
        return ['items'=>$items,'page'=>$page,'limit'=>$limit,'total'=>$total];
    }

    /** Internal payment operation: table-management authority alone grants no payout. */
    public function paymentSource(WorkspaceAccess $a,int $id,bool $lock): array
    {
        if(!$a->allows('vehicle.view')||!$a->allows('financing.payment_record'))throw new AccessDeniedHttpException('Explicit financing payment authority is required.');
        $f=$this->source($a,$id,$lock);$v=$this->checkedVersion($f,$this->latestNumber($f));return [$f,$v];
    }
}
