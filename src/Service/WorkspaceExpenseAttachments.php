<?php
declare(strict_types=1);
namespace App\Service;
use App\Entity\{AgencyMembership,Depense,ExpenseAttachment,Utilisateur};
use App\Security\Workspace\{WorkspaceAccess,WorkspaceAccessResolver,WorkspaceRequestContext};
use Doctrine\DBAL\LockMode;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Component\HttpFoundation\{BinaryFileResponse,Request};
use Symfony\Component\HttpFoundation\File\UploadedFile;
use Symfony\Component\HttpKernel\Exception\{AccessDeniedHttpException,BadRequestHttpException,ConflictHttpException,HttpException,NotFoundHttpException,UnprocessableEntityHttpException};

final class WorkspaceExpenseAttachments
{
    private const MIMES=['image/jpeg'=>'jpg','image/png'=>'png','image/webp'=>'webp','application/pdf'=>'pdf'];
    public function __construct(private EntityManagerInterface $em,private WorkspaceRequestContext $context,private WorkspaceAccessResolver $resolver,private PrivateExpenseAttachmentStorage $storage,private ActivityLogService $activity,private UploadLimits $limits,private StoredPrivateFileRegistry $files){}
    private function authorize(WorkspaceAccess $a,bool $write): void
    {
        if(!$a->allows('report.financial_view')||!$a->allows($write?'expense.attachment_upload':'expense.attachment_view'))throw new AccessDeniedHttpException('Expense attachment permission is required.');
    }
    private function source(WorkspaceAccess $a,int $id,bool $lock): Depense
    {
        $filters=$this->em->getFilters();$filtered=$filters->isEnabled('soft_delete');if($filtered)$filters->disable('soft_delete');
        try{
            $q=$this->em->getRepository(Depense::class)->createQueryBuilder('e')->where('e.id=:id AND e.bureau=:agency')->setParameter('id',$id)->setParameter('agency',$a->bureau)->getQuery();if($lock)$q->setLockMode(LockMode::PESSIMISTIC_WRITE);$expense=$q->getOneOrNullResult();if(!$expense)throw new NotFoundHttpException('Expense not found.');if($lock)$this->em->refresh($expense,LockMode::PESSIMISTIC_WRITE);if($expense->getBureau()?->getId()!==$a->bureau->getId())throw new NotFoundHttpException('Expense not found.');
            $params=[$id,$a->membership->getCompany()->getId(),$a->bureau->getId()];$suffix=$lock?' FOR UPDATE':'';
            $record=$this->em->getConnection()->fetchOne('SELECT id FROM workspace_expense_record WHERE expense_id=? AND company_id=? AND bureau_id=?'.$suffix,$params);
            $fee=$record?false:$this->em->getConnection()->fetchOne('SELECT id FROM financial_account_transfer WHERE bank_fee_expense_id=? AND company_id=? AND bureau_id=?'.$suffix,$params);
            if(!$record&&!$fee)throw new ConflictHttpException('Review existing expense provenance before attaching documents.');return $expense;
        }finally{if($filtered)$filters->enable('soft_delete');}
    }
    private function document(WorkspaceAccess $a,Depense $expense,int $id): ExpenseAttachment
    {
        $doc=$this->em->getRepository(ExpenseAttachment::class)->findOneBy(['id'=>$id,'expense'=>$expense,'companyId'=>$a->membership->getCompany()->getId(),'bureauId'=>$a->bureau->getId()]);if(!$doc)throw new NotFoundHttpException('Attachment not found.');return $doc;
    }
    public function listing(Utilisateur $user,Request $r,int $id): array
    {
        $a=$this->context->selectedAgency($user,$r);$this->authorize($a,false);
        return $this->em->getConnection()->transactional(function()use($a,$r,$id):array{
            $expense=$this->source($a,$id,false);$q=$this->em->getRepository(ExpenseAttachment::class)->createQueryBuilder('d')->where('d.expense=:expense AND d.companyId=:company AND d.bureauId=:agency')->setParameter('expense',$expense)->setParameter('company',$a->membership->getCompany()->getId())->setParameter('agency',$a->bureau->getId());$total=(int)(clone $q)->select('COUNT(d.id)')->getQuery()->getSingleScalarResult();$page=max(1,$r->query->getInt('page',1));$limit=min(100,max(1,$r->query->getInt('limit',20)));$rows=$q->orderBy('d.id','DESC')->setFirstResult(($page-1)*$limit)->setMaxResults($limit)->getQuery()->getResult();return ['expenseId'=>$id,'data'=>array_map(fn(ExpenseAttachment $d)=>$d->data(),$rows),'meta'=>['total'=>$total,'page'=>$page,'limit'=>$limit]];
        });
    }
    public function download(Utilisateur $user,Request $r,int $id,int $attachmentId): BinaryFileResponse
    {
        $a=$this->context->selectedAgency($user,$r);$this->authorize($a,false);$expense=$this->source($a,$id,false);return $this->storage->response($this->document($a,$expense,$attachmentId));
    }
    public function upload(Utilisateur $user,Request $r,int $id): array
    {
        $a=$this->context->selectedAgency($user,$r);$this->authorize($a,true);$this->source($a,$id,false);
        if(array_diff(array_keys($r->request->all()),['requestKey','reason'])||array_diff(array_keys($r->files->all()),['file']))throw new UnprocessableEntityHttpException('Unsupported attachment fields.');
        if((int)$r->headers->get('Content-Length','0')>$this->limits->requestMaximum())throw new HttpException(413,'Upload request is too large.');$file=$r->files->get('file');
        if($file instanceof UploadedFile&&in_array($file->getError(),[UPLOAD_ERR_INI_SIZE,UPLOAD_ERR_FORM_SIZE],true))throw new HttpException(413,'The file exceeds the deployment upload limit.');
        if(!$file instanceof UploadedFile||!$file->isValid())throw new BadRequestHttpException('A valid upload is required.');$size=$file->getSize();if($size>$this->limits->transportMaximum())throw new HttpException(413,'The file exceeds the deployment upload limit.');if($size===0)throw new BadRequestHttpException('Empty uploads are not allowed.');$mime=$file->getMimeType();$extension=self::MIMES[$mime]??null;if(!$extension)throw new HttpException(415,'Use JPG, PNG, WEBP or PDF.');
        $input=$r->request->all();$key=$input['requestKey']??null;$reason=$input['reason']??null;if(!is_string($key)||!preg_match('/\A[A-Za-z0-9_-]{8,80}\z/',$key)||($reason!==null&&$reason!==''&&(!is_string($reason)||trim($reason)===''||mb_strlen($reason)>1000)))throw new UnprocessableEntityHttpException('Use a valid request key and optional attachment note.');
        $d=['requestKey'=>$key,'reason'=>$reason===null||$reason===''?null:trim($reason),'originalName'=>PrivateExpenseAttachmentStorage::safeOriginalName($file->getClientOriginalName()),'mime'=>$mime,'size'=>$size,'digest'=>hash_file('sha256',$file->getPathname())];$name=null;
        try{return $this->em->wrapInTransaction(function()use($user,$a,$id,$d,$file,$extension,&$name):array{
            $this->em->refresh($user,LockMode::PESSIMISTIC_WRITE);$this->resolver->lockSharedBanks($a);$this->em->refresh($a->bureau,LockMode::PESSIMISTIC_WRITE);$this->em->refresh($a->membership,LockMode::PESSIMISTIC_WRITE);$assignment=$this->em->getRepository(AgencyMembership::class)->findOneBy(['membership'=>$a->membership,'bureau'=>$a->bureau]);if($assignment)$this->em->refresh($assignment,LockMode::PESSIMISTIC_WRITE);$current=$this->resolver->resolve($user,$a->membership->getCompany()->getId(),$a->bureau->getId());$this->authorize($current,true);$expense=$this->source($current,$id,true);
            $doc=$this->em->getRepository(ExpenseAttachment::class)->createQueryBuilder('d')->where('d.bureauId=:agency AND d.requestKey=:key')->setParameter('agency',$current->bureau->getId())->setParameter('key',$d['requestKey'])->getQuery()->setLockMode(LockMode::PESSIMISTIC_WRITE)->getOneOrNullResult();
            if($doc){$this->em->refresh($doc,LockMode::PESSIMISTIC_WRITE);if($doc->data()['companyId']!==$current->membership->getCompany()->getId()||!$doc->matches($id,$d))throw new ConflictHttpException('This key identifies another attachment.');return $doc->data();}
            if($expense->getDeletedAt()!==null)throw new ConflictHttpException('Archived expenses cannot receive new attachments.');
            $this->limits->assertAllowed($current->membership->getCompany(),$d['mime'],$d['size']);$name=$this->storage->put($file,$extension);$this->files->record($current->membership->getCompany(),$current->bureau,'expense_attachments',$name,$user->getId(),$d);$doc=new ExpenseAttachment($expense,$current->membership->getCompany()->getId(),$user->getId(),$d,$name);$this->em->persist($doc);$this->em->flush();$this->activity->logCreate('ExpenseAttachment',$doc->getId(),$doc->data(),$current->bureau);return $doc->data();
        });}catch(\Throwable $e){if($name!==null)$this->storage->discard($name);throw $e;}
    }
}
