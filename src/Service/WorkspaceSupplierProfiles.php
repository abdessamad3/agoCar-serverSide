<?php
declare(strict_types=1);
namespace App\Service;
use App\Entity\{AgencyMembership,Fournisseur,SupplierProfileChange,SupplierStateChange,Utilisateur};
use App\Security\Workspace\{WorkspaceAccess,WorkspaceAccessResolver,WorkspaceRequestContext};
use Doctrine\DBAL\LockMode;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpKernel\Exception\{AccessDeniedHttpException,BadRequestHttpException,ConflictHttpException,HttpException,NotFoundHttpException,UnprocessableEntityHttpException};

final class WorkspaceSupplierProfiles
{
    public function __construct(private EntityManagerInterface $em,private WorkspaceRequestContext $context,private WorkspaceAccessResolver $resolver,private ActivityLogService $activity,private SupplierStateHistory $states){}
    private function authorize(WorkspaceAccess $a,bool $write): void{if(!$a->allows('report.financial_view')||($write&&!$a->allows('supplier.profile_manage')))throw new AccessDeniedHttpException('Supplier profile permission is required.');}
    private function source(WorkspaceAccess $a,int $id,bool $lock): Fournisseur
    {
        $filters=$this->em->getFilters();$enabled=$filters->isEnabled('soft_delete');if($enabled)$filters->disable('soft_delete');
        try{$q=$this->em->getRepository(Fournisseur::class)->createQueryBuilder('f')->where('f.id=:id AND f.bureau=:agency')->setParameter('id',$id)->setParameter('agency',$a->bureau)->getQuery();if($lock)$q->setLockMode(LockMode::PESSIMISTIC_WRITE);$f=$q->getOneOrNullResult();if(!$f)throw new NotFoundHttpException('Supplier not found.');if($lock)$this->em->refresh($f,LockMode::PESSIMISTIC_WRITE);if($f->getBureau()?->getId()!==$a->bureau->getId())throw new NotFoundHttpException('Supplier not found.');return $f;}finally{if($enabled)$filters->enable('soft_delete');}
    }
    private function review(Fournisseur $f,WorkspaceAccess $a,bool $lock,bool $strictState=false): void
    {
        $creation=$f->getWorkspaceCreation();if($creation===null)throw new ConflictHttpException('Review legacy supplier provenance before editing this profile.');unset($creation['requestKey']);try{$profile=Fournisseur::normalizeWorkspaceProfile($creation);}catch(\UnexpectedValueException){throw new ConflictHttpException('Supplier creation requires reconciliation.');}$version=1;
        $rows=$this->em->getConnection()->fetchAllAssociative('SELECT * FROM supplier_profile_change WHERE supplier_id=? ORDER BY source_version'.($lock?' FOR UPDATE':''),[$f->getId()]);
        foreach($rows as $r){$before=json_decode($r['before_profile'],true);$after=json_decode($r['after_profile'],true);if(!is_array($before)||!is_array($after))throw new ConflictHttpException('Supplier profile history requires reconciliation.');try{$before=Fournisseur::normalizeWorkspaceProfile($before);$after=Fournisseur::normalizeWorkspaceProfile($after);}catch(\UnexpectedValueException){throw new ConflictHttpException('Supplier profile history requires reconciliation.');}
            if((int)$r['company_id']!==$a->membership->getCompany()->getId()||(int)$r['bureau_id']!==$a->bureau->getId()||(int)$r['source_version']!==$version||$before!==$profile||!is_array($after)||array_keys($after)!==array_keys($profile)||$after===$before||(int)$r['actor_user_id']<1||trim($r['reason'])==='')throw new ConflictHttpException('Supplier profile history requires reconciliation.');$profile=$after;++$version;
        }
        $this->states->review($f,$a,$lock,$strictState);
        if($f->getProfileVersion()!==$version||$f->workspaceProfile()!==$profile)throw new ConflictHttpException('Supplier profile cache requires reconciliation.');
    }
    private function text(mixed $value,int $max,bool $optional=false): ?string{if($optional&&($value===null||$value===''))return null;if(!is_string($value)||trim($value)===''||mb_strlen($value)>$max)throw new UnprocessableEntityHttpException('Use valid supplier contact text.');return trim($value);}
    public function update(Utilisateur $user,Request $request,int $id): array
    {
        $a=$this->context->selectedAgency($user,$request);$this->authorize($a,true);
        try{$d=json_decode($request->getContent(),true,512,JSON_THROW_ON_ERROR);}catch(\JsonException){throw new BadRequestHttpException('Invalid JSON.');}
        if(!is_array($d)||!str_starts_with(ltrim($request->getContent()),'{'))throw new BadRequestHttpException('A JSON object is required.');if(array_diff(array_keys($d),array_merge(['expectedVersion','requestKey','reason','name','phone','email','address'],array_keys(Fournisseur::EXTRA_PROFILE_LIMITS))))throw new UnprocessableEntityHttpException('Unsupported supplier profile fields.');if(!array_key_exists('expectedVersion',$d))throw new HttpException(428,'Current supplier profile version is required.');
        if(!is_int($d['expectedVersion'])||$d['expectedVersion']<1||!is_string($d['requestKey']??null)||!preg_match('/\A[A-Za-z0-9_-]{8,80}\z/',$d['requestKey']))throw new UnprocessableEntityHttpException('Use a current version and an 8–80 character request key.');$d['reason']=$this->text($d['reason']??null,1000);
        $after=['name'=>$this->text($d['name']??null,255),'phone'=>$this->text($d['phone']??null,30,true),'email'=>$this->text($d['email']??null,180,true),'address'=>$this->text($d['address']??null,255,true)];if($after['email']!==null&&!filter_var($after['email'],FILTER_VALIDATE_EMAIL))throw new UnprocessableEntityHttpException('Use a valid supplier email.');foreach(Fournisseur::EXTRA_PROFILE_LIMITS as $field=>$max)$after[$field]=$this->text($d[$field]??null,$max,true);
        return $this->em->wrapInTransaction(function()use($user,$a,$id,$d,$after):array{
            $this->em->refresh($user,LockMode::PESSIMISTIC_WRITE);$this->resolver->lockSharedBanks($a);$this->em->refresh($a->bureau,LockMode::PESSIMISTIC_WRITE);$this->em->refresh($a->membership,LockMode::PESSIMISTIC_WRITE);$assignment=$this->em->getRepository(AgencyMembership::class)->findOneBy(['membership'=>$a->membership,'bureau'=>$a->bureau]);if($assignment)$this->em->refresh($assignment,LockMode::PESSIMISTIC_WRITE);$current=$this->resolver->resolve($user,$a->membership->getCompany()->getId(),$a->bureau->getId());$this->authorize($current,true);$f=$this->source($current,$id,true);$this->review($f,$current,true);
            $existing=$this->em->getRepository(SupplierProfileChange::class)->createQueryBuilder('c')->where('c.bureauId=:agency AND c.requestKey=:key')->setParameter('agency',$current->bureau->getId())->setParameter('key',$d['requestKey'])->getQuery()->setLockMode(LockMode::PESSIMISTIC_WRITE)->getOneOrNullResult();if($existing){$this->em->refresh($existing,LockMode::PESSIMISTIC_WRITE);if($existing->matches($id,$d,$after))return $existing->data();throw new ConflictHttpException('This key identifies another supplier profile change.');}
            if($f->getDeletedAt()!==null||$f->getProfileVersion()!==$d['expectedVersion']||$f->workspaceProfile()===$after)throw new ConflictHttpException('Use a changed profile and current version of an active supplier.');
            $proof=new SupplierProfileChange($f,$current->membership->getCompany()->getId(),$user->getId(),$d,$after);$this->em->persist($proof);$this->em->flush();$f->recordProfileChange($proof);$this->em->flush();$this->activity->logCreate('SupplierProfileChange',$proof->getId(),$proof->data(),$current->bureau);return $proof->data();
        });
    }
    public function history(Utilisateur $user,Request $request,int $id): array
    {
        $a=$this->context->selectedAgency($user,$request);$this->authorize($a,false);return $this->em->getConnection()->transactional(function()use($a,$request,$id):array{$f=$this->source($a,$id,false);$this->review($f,$a,false);$q=$this->em->getRepository(SupplierProfileChange::class)->createQueryBuilder('c')->where('c.supplier=:supplier')->setParameter('supplier',$f);$total=(int)(clone $q)->select('COUNT(c.id)')->getQuery()->getSingleScalarResult();$page=max(1,$request->query->getInt('page',1));$limit=min(100,max(1,$request->query->getInt('limit',20)));$rows=$q->orderBy('c.sourceVersion','DESC')->setFirstResult(($page-1)*$limit)->setMaxResults($limit)->getQuery()->getResult();return ['supplierId'=>$id,'version'=>$f->getProfileVersion(),'profile'=>$f->workspaceProfile(),'data'=>array_map(fn(SupplierProfileChange $c)=>$c->data(),$rows),'meta'=>['total'=>$total,'page'=>$page,'limit'=>$limit]];});
    }
    private function stateAuthority(WorkspaceAccess $a): void
    {
        if(!$a->allows('report.financial_view')||!$a->allows('supplier.state_manage'))throw new AccessDeniedHttpException('Supplier state permission is required.');
    }
    public function changeState(Utilisateur $user,Request $request,int $id,string $action): array
    {
        if(!in_array($action,['archive','reactivate'],true))throw new BadRequestHttpException('Unsupported supplier state action.');
        $a=$this->context->selectedAgency($user,$request);$this->stateAuthority($a);
        try{$d=json_decode($request->getContent(),true,512,JSON_THROW_ON_ERROR);}catch(\JsonException){throw new BadRequestHttpException('Invalid JSON.');}
        if(!is_array($d)||!str_starts_with(ltrim($request->getContent()),'{'))throw new BadRequestHttpException('A JSON object is required.');
        if(array_diff(array_keys($d),['expectedVersion','requestKey','reason']))throw new UnprocessableEntityHttpException('Unsupported supplier state fields.');
        if(!array_key_exists('expectedVersion',$d))throw new HttpException(428,'Current supplier state version is required.');
        if(!is_int($d['expectedVersion'])||$d['expectedVersion']<1||!is_string($d['requestKey']??null)||!preg_match('/\A[A-Za-z0-9_-]{8,80}\z/',$d['requestKey']))throw new UnprocessableEntityHttpException('Use a current state version and valid request key.');$d['reason']=$this->text($d['reason']??null,1000);
        return $this->em->wrapInTransaction(function()use($user,$a,$id,$action,$d):array{
            $this->em->refresh($user,LockMode::PESSIMISTIC_WRITE);$this->resolver->lockSharedBanks($a);$this->em->refresh($a->bureau,LockMode::PESSIMISTIC_WRITE);$this->em->refresh($a->membership,LockMode::PESSIMISTIC_WRITE);$assignment=$this->em->getRepository(AgencyMembership::class)->findOneBy(['membership'=>$a->membership,'bureau'=>$a->bureau]);if($assignment)$this->em->refresh($assignment,LockMode::PESSIMISTIC_WRITE);$current=$this->resolver->resolve($user,$a->membership->getCompany()->getId(),$a->bureau->getId());$this->stateAuthority($current);
            $f=$this->source($current,$id,true);$this->review($f,$current,true,true);
            $existing=$this->em->getRepository(SupplierStateChange::class)->createQueryBuilder('c')->where('c.bureauId=:agency AND c.requestKey=:key')->setParameter('agency',$current->bureau->getId())->setParameter('key',$d['requestKey'])->getQuery()->setLockMode(LockMode::PESSIMISTIC_WRITE)->getOneOrNullResult();
            if($existing){$this->em->refresh($existing,LockMode::PESSIMISTIC_WRITE);if($existing->matches($id,$action,$d))return $existing->data();throw new ConflictHttpException('This key identifies another supplier state change.');}
            if($f->getStateVersion()!==$d['expectedVersion']||(($f->getDeletedAt()===null)!==($action==='archive')))throw new ConflictHttpException('Use the current state version and a changed supplier state.');
            $proof=new SupplierStateChange($f,$current->membership->getCompany()->getId(),$user->getId(),$action,$d);$this->em->persist($proof);$this->em->flush();$f->recordStateChange($proof);$this->em->flush();$this->activity->logCreate('SupplierStateChange',$proof->getId(),$proof->data(),$current->bureau);return $proof->data();
        });
    }
    public function stateHistory(Utilisateur $user,Request $request,int $id): array
    {
        $a=$this->context->selectedAgency($user,$request);$this->authorize($a,false);
        return $this->em->getConnection()->transactional(function()use($a,$request,$id):array{
            $f=$this->source($a,$id,false);$this->states->review($f,$a,false,true);$q=$this->em->getRepository(SupplierStateChange::class)->createQueryBuilder('c')->where('c.supplier=:supplier')->setParameter('supplier',$f);$total=(int)(clone $q)->select('COUNT(c.id)')->getQuery()->getSingleScalarResult();$page=max(1,$request->query->getInt('page',1));$limit=min(100,max(1,$request->query->getInt('limit',20)));$rows=$q->orderBy('c.sourceVersion','DESC')->setFirstResult(($page-1)*$limit)->setMaxResults($limit)->getQuery()->getResult();
            return ['supplierId'=>$id,'stateVersion'=>$f->getStateVersion(),'status'=>$f->getDeletedAt()===null?'active':'archived','data'=>array_map(fn(SupplierStateChange $c)=>$c->data(),$rows),'meta'=>['total'=>$total,'page'=>$page,'limit'=>$limit]];
        });
    }

}
