<?php
declare(strict_types=1);
namespace App\Service;

use App\Entity\{AgencyMembership,Utilisateur,VehicleImageRecord,Voiture};
use App\Security\Workspace\{WorkspaceAccess,WorkspaceAccessResolver,WorkspaceRequestContext};
use Doctrine\DBAL\LockMode;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Component\HttpFoundation\{BinaryFileResponse,Request};
use Symfony\Component\HttpFoundation\File\UploadedFile;
use Symfony\Component\HttpKernel\Exception\{AccessDeniedHttpException,BadRequestHttpException,ConflictHttpException,HttpException,NotFoundHttpException,UnprocessableEntityHttpException};

final class WorkspaceVehicleImages
{
    private const CATEGORY='vehicle_images';
    private const MIMES=['image/jpeg'=>'jpg','image/png'=>'png','image/webp'=>'webp','image/heic'=>'heic','image/heif'=>'heif'];
    public function __construct(private EntityManagerInterface $em,private WorkspaceRequestContext $context,private WorkspaceAccessResolver $resolver,private PrivateVehicleImageStorage $storage,private PrivateImageDisplays $images,private UploadLimits $limits,private ActivityLogService $activity){}
    private function authorize(WorkspaceAccess $access,bool $write): void
    {
        if(!$access->allows('vehicle.view')||($write&&!$access->allows('vehicle.image_upload')))throw new AccessDeniedHttpException('Scoped vehicle image permission is required.');
    }
    private function source(WorkspaceAccess $access,int $id,bool $lock=false): Voiture
    {
        $q=$this->em->getRepository(Voiture::class)->createQueryBuilder('v')->where('v.id=:id AND v.bureau=:agency')->setParameter('id',$id)->setParameter('agency',$access->bureau)->getQuery();if($lock)$q->setLockMode(LockMode::PESSIMISTIC_WRITE);$vehicle=$q->getOneOrNullResult();
        if(!$vehicle)throw new NotFoundHttpException('Vehicle not found.');if($lock)$this->em->refresh($vehicle,LockMode::PESSIMISTIC_WRITE);
        if($vehicle->getBureau()?->getId()!==$access->bureau->getId()||$vehicle->getDeletedAt()!==null)throw new NotFoundHttpException('Vehicle not found.');return $vehicle;
    }
    private function checked(VehicleImageRecord $record,int $company): array
    {
        $actual=$record->original()->data();$saved=$record->originalEvidence();foreach($saved as $key=>$value)if(($actual[$key]??null)!==$value)throw new ConflictHttpException('Vehicle image evidence requires reconciliation.');
        if($actual['companyId']!==$company||$record->data()['companyId']!==$company||$actual['category']!==self::CATEGORY)throw new NotFoundHttpException('Vehicle image not found.');return $actual;
    }
    private function outgoing(VehicleImageRecord $record,int $company): array
    {
        $file=$this->checked($record,$company);$base=$record->data();return $base+$this->images->metadata($company,self::CATEGORY,$file['storedName'],$base['url']);
    }
    public function listing(Utilisateur $user,Request $request,int $id): array
    {
        $access=$this->context->selectedAgency($user,$request);$this->authorize($access,false);
        $raw=$request->query->all();$page=$raw['page']??'1';$limit=$raw['limit']??'20';if(array_diff(array_keys($raw),['page','limit'])||!is_string($page)||!preg_match('/\A[1-9][0-9]{0,5}\z/',$page)||!is_string($limit)||!preg_match('/\A[1-9][0-9]?\z/',$limit)||(int)$limit>50)throw new UnprocessableEntityHttpException('Use bounded image pagination.');
        return $this->em->getConnection()->transactional(function()use($access,$id,$page,$limit):array{
            $vehicle=$this->source($access,$id);$company=$access->membership->getCompany()->getId();$q=$this->em->getRepository(VehicleImageRecord::class)->createQueryBuilder('i')->where('i.vehicle=:vehicle AND i.companyId=:company')->setParameter('vehicle',$vehicle)->setParameter('company',$company);$total=(int)(clone $q)->select('COUNT(i.id)')->getQuery()->getSingleScalarResult();
            $rows=$q->orderBy('i.id','DESC')->setFirstResult(((int)$page-1)*(int)$limit)->setMaxResults((int)$limit)->getQuery()->getResult();return ['vehicleId'=>$id,'items'=>array_map(fn(VehicleImageRecord $row)=>$this->outgoing($row,$company),$rows),'page'=>(int)$page,'limit'=>(int)$limit,'total'=>$total];
        });
    }
    public function download(Utilisateur $user,Request $request,int $id,int $imageId): BinaryFileResponse
    {
        $access=$this->context->selectedAgency($user,$request);$this->authorize($access,false);$vehicle=$this->source($access,$id);$company=$access->membership->getCompany()->getId();$record=$this->em->getRepository(VehicleImageRecord::class)->findOneBy(['id'=>$imageId,'vehicle'=>$vehicle,'companyId'=>$company]);if(!$record)throw new NotFoundHttpException('Vehicle image not found.');$file=$this->checked($record,$company);
        $variant=$request->query->get('variant');if(array_diff(array_keys($request->query->all()),['variant'])||($variant!==null&&$variant!=='display'))throw new BadRequestHttpException('Invalid image variant.');
        return $variant==='display'?$this->images->response($company,self::CATEGORY,$file['storedName']):$this->images->originalResponse($company,self::CATEGORY,$file['storedName'],$record->originalName());
    }
    private function locked(Utilisateur $user,WorkspaceAccess $access,int $id,array $data): array
    {
        $this->em->refresh($user,LockMode::PESSIMISTIC_WRITE);$this->em->refresh($access->bureau,LockMode::PESSIMISTIC_WRITE);$this->em->refresh($access->membership,LockMode::PESSIMISTIC_WRITE);$assignment=$this->em->getRepository(AgencyMembership::class)->findOneBy(['membership'=>$access->membership,'bureau'=>$access->bureau]);if($assignment)$this->em->refresh($assignment,LockMode::PESSIMISTIC_WRITE);
        $current=$this->resolver->resolve($user,$access->membership->getCompany()->getId(),$access->bureau->getId());$this->authorize($current,true);$vehicle=$this->source($current,$id,true);$company=$current->membership->getCompany();
        $this->limits->effective($company,true);$record=$this->em->getRepository(VehicleImageRecord::class)->createQueryBuilder('i')->where('i.companyId=:company AND i.requestKey=:key')->setParameter('company',$company->getId())->setParameter('key',$data['requestKey'])->getQuery()->setLockMode(LockMode::PESSIMISTIC_WRITE)->getOneOrNullResult();
        if($record){$this->em->refresh($record,LockMode::PESSIMISTIC_WRITE);$this->checked($record,$company->getId());if(!$record->matches($id,$data))throw new ConflictHttpException('This key identifies another vehicle image.');}
        return [$current,$vehicle,$record];
    }
    public function upload(Utilisateur $user,Request $request,int $id): array
    {
        $access=$this->context->selectedAgency($user,$request);$this->authorize($access,true);$this->source($access,$id);
        if(array_diff(array_keys($request->request->all()),['requestKey','reason'])||array_diff(array_keys($request->files->all()),['file']))throw new UnprocessableEntityHttpException('Unsupported vehicle image fields.');
        if((int)$request->headers->get('Content-Length','0')>$this->limits->requestMaximum())throw new HttpException(413,'Upload request is too large.');$file=$request->files->get('file');
        if($file instanceof UploadedFile&&in_array($file->getError(),[UPLOAD_ERR_INI_SIZE,UPLOAD_ERR_FORM_SIZE],true))throw new HttpException(413,'The file exceeds the deployment upload limit.');if(!$file instanceof UploadedFile||!$file->isValid())throw new BadRequestHttpException('A valid image is required.');$size=$file->getSize();if($size<1)throw new BadRequestHttpException('Empty uploads are not allowed.');if($size>$this->limits->transportMaximum())throw new HttpException(413,'The file exceeds the deployment upload limit.');$mime=$file->getMimeType();$extension=self::MIMES[$mime]??null;if(!$extension)throw new HttpException(415,'Use JPG, PNG, WEBP, HEIC or HEIF.');
        $input=$request->request->all();$key=$input['requestKey']??null;$reason=$input['reason']??null;if(!is_string($key)||!preg_match('/\A[A-Za-z0-9_-]{8,80}\z/',$key)||($reason!==null&&$reason!==''&&(!is_string($reason)||trim($reason)===''||mb_strlen($reason)>1000)))throw new UnprocessableEntityHttpException('Use a valid request key and optional image note.');
        $data=['requestKey'=>$key,'reason'=>$reason===null||$reason===''?null:trim($reason),'originalName'=>PrivateVehicleImageStorage::safeOriginalName($file->getClientOriginalName()),'mime'=>$mime,'size'=>$size,'digest'=>hash_file('sha256',$file->getPathname())];$name=null;$displayName=null;$artifact=null;
        try{
            $retry=$this->em->wrapInTransaction(function()use($user,$access,$id,$data):?array{
                [$current,$vehicle,$record]=$this->locked($user,$access,$id,$data);if($record)return $this->outgoing($record,$current->membership->getCompany()->getId());$this->limits->assertAllowed($current->membership->getCompany(),$data['mime'],$data['size']);return null;
            });if($retry!==null)return $retry;
            $artifact=$this->images->stage($file);
            return $this->em->wrapInTransaction(function()use($user,$access,$id,$data,$file,$extension,$artifact,&$name,&$displayName):array{
                [$current,$vehicle,$record]=$this->locked($user,$access,$id,$data);$company=$current->membership->getCompany();if($record)return $this->outgoing($record,$company->getId());$this->limits->assertAllowed($company,$data['mime'],$data['size']);$name=$this->storage->put($file,$extension);
                $original=$this->images->recordUpload($company,$current->bureau,self::CATEGORY,$name,$artifact,$user->getId(),function(UploadedFile $display)use(&$displayName):string{return $displayName=$this->storage->put($display,'webp');},$data);
                $record=new VehicleImageRecord($vehicle,$original,$user->getId(),$data);$this->em->persist($record);$this->em->flush();$this->activity->logCreate('VehicleImageRecord',$record->getId(),$record->data(),$current->bureau);return $this->outgoing($record,$company->getId());
            });
        }catch(\Throwable $failure){if($displayName!==null&&$displayName!==$name)$this->storage->discard($displayName);if($name!==null)$this->storage->discard($name);throw $failure;}finally{$this->images->discard($artifact);}
    }
}
