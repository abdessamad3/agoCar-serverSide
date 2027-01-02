<?php
declare(strict_types=1);
namespace App\Service;
use App\Entity\{AgencyMembership,VehicleBankDocument,VehicleBankFinancing,VehicleBankScheduleVersion,VehicleBankPayment,VehicleBankClosure,Utilisateur};
use App\Security\Workspace\{WorkspaceAccess,WorkspaceAccessResolver,WorkspaceRequestContext};
use Doctrine\DBAL\LockMode;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Component\HttpFoundation\{BinaryFileResponse,Request};
use Symfony\Component\HttpFoundation\File\UploadedFile;
use Symfony\Component\HttpKernel\Exception\{AccessDeniedHttpException,BadRequestHttpException,ConflictHttpException,HttpException,NotFoundHttpException,UnprocessableEntityHttpException};

final class WorkspaceVehicleBankDocuments
{
    private const MIMES=['image/jpeg'=>'jpg','image/png'=>'png','image/webp'=>'webp','image/heic'=>'heic','image/heif'=>'heif','application/pdf'=>'pdf'];
    public function __construct(private EntityManagerInterface $em,private WorkspaceRequestContext $context,private WorkspaceAccessResolver $resolver,private PrivateBankDocumentStorage $storage,private ActivityLogService $activity,private UploadLimits $limits,private PrivateImageDisplays $images){}
    private function authorize(WorkspaceAccess $a,bool $write): void
    {
        if(!$a->allows('vehicle.view')||!$a->allows($write?'financing.document_upload':'financing.document_view'))throw new AccessDeniedHttpException('Explicit scoped bank document authority is required.');
    }
    /** Metadata choices for independently delegated document users; never financial reports. */
    private function authorizeChoices(WorkspaceAccess $a): void
    {
        if(!$a->allows('vehicle.view')||!($a->allows('financing.document_view')||$a->allows('financing.document_upload')))throw new AccessDeniedHttpException('Explicit scoped bank document authority is required.');
    }
    private function choicePage(array $raw,array $extra=[]): array
    {
        $page=$raw['page']??'1';$limit=$raw['limit']??'20';if(array_diff(array_keys($raw),array_merge(['page','limit'],$extra))||!is_string($page)||!preg_match('/\A[1-9][0-9]{0,5}\z/',$page)||!is_string($limit)||!preg_match('/\A[1-9][0-9]?\z/',$limit)||(int)$limit>50)throw new UnprocessableEntityHttpException('Use bounded document choice pagination without unsupported filters.');return [(int)$page,(int)$limit];
    }
    public function sources(Utilisateur $user,Request $r): array
    {
        $a=$this->context->selectedAgency($user,$r);$this->authorizeChoices($a);$raw=$r->query->all();[$page,$limit]=$this->choicePage($raw,['vehicleId']);$vehicle=$raw['vehicleId']??null;
        if($vehicle!==null&&(!is_string($vehicle)||!preg_match('/\A[1-9][0-9]{0,9}\z/',$vehicle)||(int)$vehicle>2147483647))throw new UnprocessableEntityHttpException('Use a positive optional vehicle ID.');
        return $this->em->getConnection()->transactional(function()use($a,$page,$limit,$vehicle):array{
            $q=$this->em->getRepository(VehicleBankFinancing::class)->createQueryBuilder('f')->where('f.company=:company AND f.bureau=:agency')->setParameter('company',$a->membership->getCompany())->setParameter('agency',$a->bureau);
            if($vehicle!==null)$q->andWhere('IDENTITY(f.vehicle)=:vehicle')->setParameter('vehicle',(int)$vehicle);
            $total=(int)(clone $q)->select('COUNT(f.id)')->getQuery()->getSingleScalarResult();$items=[];
            foreach($q->orderBy('f.id','DESC')->setFirstResult(($page-1)*$limit)->setMaxResults($limit)->getQuery()->getResult() as $f){
                $v=$this->em->getRepository(VehicleBankScheduleVersion::class)->findOneBy(['financing'=>$f,'versionNumber'=>1]);$registration=$v?->data()['vehicleRegistration']??null;
                if(!$v||!$v->matchesSource($f,1)||!is_string($registration)||trim($registration)===''||mb_strlen($registration)>255)throw new ConflictHttpException('Original bank document attribution requires reconciliation.');
                $d=$f->data();$items[]=['financingId'=>$f->getId(),'vehicleId'=>$f->getVehicleId(),'companyId'=>$f->getCompanyId(),'agencyId'=>$f->getAgencyId(),'vehicleRegistration'=>$registration,'bankName'=>$d['bankName'],'contractReference'=>$d['contractReference']];
            }
            return ['companyId'=>$a->membership->getCompany()->getId(),'agencyId'=>$a->bureau->getId(),'items'=>$items,'page'=>$page,'limit'=>$limit,'total'=>$total,'readOnly'=>true,'paymentRecorded'=>false,'newCashMovement'=>'0.00'];
        });
    }
    public function targets(Utilisateur $user,Request $r,int $id): array
    {
        $a=$this->context->selectedAgency($user,$r);$this->authorizeChoices($a);$raw=$r->query->all();[$page,$limit]=$this->choicePage($raw,['targetType']);$type=$raw['targetType']??null;
        if(!is_string($type)||!in_array($type,['financing','schedule','payment','closure'],true))throw new UnprocessableEntityHttpException('Choose a bank document target type.');
        return $this->em->getConnection()->transactional(function()use($a,$id,$page,$limit,$type):array{
            $f=$this->source($a,$id);$items=[];$total=1;
            if($type==='financing'){
                if($page===1)$items[]=['targetType'=>$type,'targetId'=>$id,'number'=>null,'eventAt'=>$f->data()['recordedAt']];
            }else{
                $class=match($type){'schedule'=>VehicleBankScheduleVersion::class,'payment'=>VehicleBankPayment::class,'closure'=>VehicleBankClosure::class};
                $q=$this->em->getRepository($class)->createQueryBuilder('t')->where('t.financing=:f')->setParameter('f',$f);$total=(int)(clone $q)->select('COUNT(t.id)')->getQuery()->getSingleScalarResult();
                foreach($q->orderBy('t.id','DESC')->setFirstResult(($page-1)*$limit)->setMaxResults($limit)->getQuery()->getResult() as $entity){
                    $this->target($f,$type,$entity->getId(),true);$d=$entity->data();$items[]=['targetType'=>$type,'targetId'=>$entity->getId(),'number'=>$type==='schedule'?$d['version']:($type==='payment'?$d['paymentSequence']:null),'eventAt'=>$d[$type==='payment'?'paidAt':($type==='closure'?'confirmedAt':'recordedAt')]];
                }
            }
            return ['financingId'=>$id,'companyId'=>$f->getCompanyId(),'agencyId'=>$f->getAgencyId(),'targetType'=>$type,'items'=>$items,'page'=>$page,'limit'=>$limit,'total'=>$total,'readOnly'=>true,'paymentRecorded'=>false,'newCashMovement'=>'0.00'];
        });
    }
    private function source(WorkspaceAccess $a,int $id,bool $lock=false): VehicleBankFinancing
    {
        $q=$this->em->getRepository(VehicleBankFinancing::class)->createQueryBuilder('f')->where('f.id=:id AND f.company=:company AND f.bureau=:agency')->setParameter('id',$id)->setParameter('company',$a->membership->getCompany())->setParameter('agency',$a->bureau)->getQuery();if($lock)$q->setLockMode(LockMode::PESSIMISTIC_WRITE);$f=$q->getOneOrNullResult();if(!$f)throw new NotFoundHttpException('Bank financing not found.');if($lock)$this->em->refresh($f,LockMode::PESSIMISTIC_WRITE);return $f;
    }
    private function target(VehicleBankFinancing $f,string $type,int $id,bool $stored=false): VehicleBankScheduleVersion|VehicleBankPayment|VehicleBankClosure|null
    {
        if($type==='financing'&&$id===$f->getId())return null;$class=match($type){'schedule'=>VehicleBankScheduleVersion::class,'payment'=>VehicleBankPayment::class,'closure'=>VehicleBankClosure::class,default=>null};$entity=null;
        if($class){$criteria=['id'=>$id,'financing'=>$f];if($type!=='schedule')$criteria+=['companyId'=>$f->getCompanyId(),'bureauId'=>$f->getAgencyId()];$entity=$this->em->getRepository($class)->findOneBy($criteria);if($entity instanceof VehicleBankScheduleVersion&&!$entity->matchesSource($f,$entity->data()['version']))$entity=null;}
        if(!$entity){if($stored)throw new ConflictHttpException('Bank document attribution requires reconciliation.');throw new NotFoundHttpException('Bank document target not found.');}return $entity;
    }
    private function document(WorkspaceAccess $a,VehicleBankFinancing $f,int $id): VehicleBankDocument
    {
        $doc=$this->em->getRepository(VehicleBankDocument::class)->findOneBy(['id'=>$id,'financing'=>$f,'companyId'=>$a->membership->getCompany()->getId(),'bureauId'=>$a->bureau->getId()]);if(!$doc)throw new NotFoundHttpException('Bank document not found.');$target=$doc->target();$this->target($f,$target['type'],$target['id'],true);return $doc;
    }
    private function targetInput(array $input,VehicleBankFinancing $f): array
    {
        $type=$input['targetType']??'financing';$id=$input['targetId']??null;if(!is_string($type)||!in_array($type,['financing','schedule','payment','closure'],true))throw new UnprocessableEntityHttpException('Choose financing, schedule, payment or closure document scope.');
        if($id===null&&$type==='financing')$id=(string)$f->getId();if(!is_string($id)||!preg_match('/\A[1-9][0-9]{0,9}\z/',$id)||(int)$id>2147483647)throw new UnprocessableEntityHttpException('Use a valid bank document target ID.');return [$type,(int)$id];
    }
    public function listing(Utilisateur $user,Request $r,int $id): array
    {
        $a=$this->context->selectedAgency($user,$r);$this->authorize($a,false);
        return $this->em->getConnection()->transactional(function()use($a,$r,$id):array{
            $f=$this->source($a,$id);$raw=$r->query->all();$page=$raw['page']??'1';$limit=$raw['limit']??'20';if(array_diff(array_keys($raw),['page','limit','targetType','targetId'])||!is_string($page)||!preg_match('/\A[1-9][0-9]{0,5}\z/',$page)||!is_string($limit)||!preg_match('/\A[1-9][0-9]?\z/',$limit)||(int)$limit>50||isset($raw['targetId'])&&!isset($raw['targetType']))throw new UnprocessableEntityHttpException('Use bounded pagination and an optional bank document target.');
            $q=$this->em->getRepository(VehicleBankDocument::class)->createQueryBuilder('d')->where('d.financing=:f AND d.companyId=:company AND d.bureauId=:agency')->setParameter('f',$f)->setParameter('company',$f->getCompanyId())->setParameter('agency',$f->getAgencyId());
            if(isset($raw['targetType'])){[$type,$targetId]=$this->targetInput($raw,$f);$this->target($f,$type,$targetId);$q->andWhere('d.targetType=:type')->setParameter('type',$type);if($type!=='financing')$q->andWhere('IDENTITY(d.'.$type.')=:target')->setParameter('target',$targetId);}
            $total=(int)(clone $q)->select('COUNT(d.id)')->getQuery()->getSingleScalarResult();$rows=$q->orderBy('d.id','DESC')->setFirstResult(((int)$page-1)*(int)$limit)->setMaxResults((int)$limit)->getQuery()->getResult();$items=[];foreach($rows as $doc){$t=$doc->target();$this->target($f,$t['type'],$t['id'],true);$items[]=$this->outgoing($doc);}return ['financingId'=>$id,'items'=>$items,'page'=>(int)$page,'limit'=>(int)$limit,'total'=>$total];
        });
    }
    public function download(Utilisateur $user,Request $r,int $id,int $documentId): BinaryFileResponse
    {
        $a=$this->context->selectedAgency($user,$r);$this->authorize($a,false);$f=$this->source($a,$id);$doc=$this->document($a,$f,$documentId);
        $variant=$r->query->get('variant');if(array_diff(array_keys($r->query->all()),['variant'])||($variant!==null&&$variant!=='display'))throw new BadRequestHttpException('Invalid document variant.');
        if($variant==='display')return $this->images->response($a->membership->getCompany()->getId(),'bank_documents',$doc->getStoredName());
        return $this->storage->response($doc);
    }
    public function upload(Utilisateur $user,Request $r,int $id): array
    {
        $a=$this->context->selectedAgency($user,$r);$this->authorize($a,true);$f=$this->source($a,$id);$company=$a->membership->getCompany()->getId();$agency=$a->bureau->getId();$input=$r->request->all();
        if(array_diff(array_keys($input),['requestKey','reason','targetType','targetId'])||array_diff(array_keys($r->files->all()),['file']))throw new UnprocessableEntityHttpException('Unsupported bank document fields.');if((int)$r->headers->get('Content-Length','0')>$this->limits->requestMaximum())throw new HttpException(413,'Upload request is too large.');$file=$r->files->get('file');
        if($file instanceof UploadedFile&&in_array($file->getError(),[UPLOAD_ERR_INI_SIZE,UPLOAD_ERR_FORM_SIZE],true))throw new HttpException(413,'The file exceeds the deployment upload limit.');if(!$file instanceof UploadedFile||!$file->isValid())throw new BadRequestHttpException('A valid upload is required.');$size=$file->getSize();if($size>$this->limits->transportMaximum())throw new HttpException(413,'The file exceeds the deployment upload limit.');if($size===0)throw new BadRequestHttpException('Empty uploads are not allowed.');$mime=$file->getMimeType();$extension=self::MIMES[$mime]??null;if(!$extension)throw new HttpException(415,'Use JPG, PNG, WEBP, HEIC, HEIF or PDF.');
        $key=$input['requestKey']??null;$reason=$input['reason']??null;if(!is_string($key)||!preg_match('/\A[A-Za-z0-9_-]{8,80}\z/',$key)||($reason!==null&&$reason!==''&&(!is_string($reason)||trim($reason)===''||mb_strlen($reason)>1000)))throw new UnprocessableEntityHttpException('Use a valid request key and optional note.');[$type,$targetId]=$this->targetInput($input,$f);$this->target($f,$type,$targetId);
        $d=['targetType'=>$type,'targetId'=>$targetId,'requestKey'=>$key,'reason'=>$reason===null||$reason===''?null:trim($reason),'originalName'=>PrivateBankDocumentStorage::safeOriginalName($file->getClientOriginalName()),'mime'=>$mime,'size'=>$size,'digest'=>hash_file('sha256',$file->getPathname())];$name=null;$displayName=null;$artifact=null;
        try{
            // Resolve exact retries before costly decoding or applying today's size limit.
            if($mime!=='application/pdf'){
                $existing=$this->em->wrapInTransaction(function()use($user,$a,$id,$d): ?array{
                    [$current,$source,$doc]=$this->lockedUpload($user,$a,$id,$d);
                    if($doc)return $this->outgoing($doc);
                    $this->limits->assertAllowed($current->membership->getCompany(),$d['mime'],$d['size']);return null;
                });
                if($existing!==null)return $existing;
                // No financial/source/policy locks remain held while the raster worker runs.
                $artifact=$this->images->stage($file);
            }
            return $this->em->wrapInTransaction(function()use($user,$a,$id,$d,$file,$extension,$artifact,&$name,&$displayName):array{
                [$current,$source,$doc,$target]=$this->lockedUpload($user,$a,$id,$d);
                if($doc)return $this->outgoing($doc);
                $this->limits->assertAllowed($current->membership->getCompany(),$d['mime'],$d['size']);
                $name=$this->storage->put($file,$extension);
                $this->images->recordUpload($current->membership->getCompany(),$current->bureau,'bank_documents',$name,$artifact,$user->getId(),function(UploadedFile $display)use(&$displayName):string{return $displayName=$this->storage->put($display,'webp');},$d);
                $doc=new VehicleBankDocument($source,$target,$user->getId(),$d,$name);
                $this->em->persist($doc);$this->em->flush();$this->activity->logCreate('VehicleBankDocument',$doc->getId(),$doc->data(),$current->bureau);return $this->outgoing($doc);
            });
        }catch(\Throwable $e){
            if($displayName!==null&&$displayName!==$name)$this->storage->discard($displayName);
            if($name!==null)$this->storage->discard($name);throw $e;
        }finally{$this->images->discard($artifact);}
    }
    private function outgoing(VehicleBankDocument $doc): array
    {
        $base=$doc->data();return $base+$this->images->metadata($base['companyId'],'bank_documents',$doc->getStoredName(),$base['url']);
    }
    /** Must run in a write transaction; policy lock precedes absent-key range locks. */
    private function lockedUpload(Utilisateur $user,WorkspaceAccess $access,int $id,array $d): array
    {
        $this->em->refresh($user,LockMode::PESSIMISTIC_WRITE);

        $this->em->refresh($access->bureau,LockMode::PESSIMISTIC_WRITE);$this->em->refresh($access->membership,LockMode::PESSIMISTIC_WRITE);
        $assignment=$this->em->getRepository(AgencyMembership::class)->findOneBy(['membership'=>$access->membership,'bureau'=>$access->bureau]);if($assignment)$this->em->refresh($assignment,LockMode::PESSIMISTIC_WRITE);
        $current=$this->resolver->resolve($user,$access->membership->getCompany()->getId(),$access->bureau->getId());$this->authorize($current,true);
        $source=$this->source($current,$id,true);
        $target=$this->target($source,$d['targetType'],$d['targetId']);
        $this->limits->effective($current->membership->getCompany(),true);
        $doc=$this->em->getRepository(VehicleBankDocument::class)->createQueryBuilder('d')->where('d.bureauId=:agency AND d.requestKey=:key')->setParameter('agency',$current->bureau->getId())->setParameter('key',$d['requestKey'])->getQuery()->setLockMode(LockMode::PESSIMISTIC_WRITE)->getOneOrNullResult();
        if($doc){
            $this->em->refresh($doc,LockMode::PESSIMISTIC_WRITE);if($doc->data()['companyId']!==$current->membership->getCompany()->getId()||!$doc->matches($id,$d))throw new ConflictHttpException('This key identifies another bank document.');
            $this->storage->response($this->document($current,$source,$doc->getId()));
        }

        return [$current,$source,$doc,$target];
    }
}
