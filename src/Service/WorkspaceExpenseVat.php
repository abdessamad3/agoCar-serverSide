<?php
declare(strict_types=1);
namespace App\Service;
use App\Entity\{AgencyMembership,Company,CompanyVatPolicy,Depense,ExpenseVatAssessment,FinancialAccount,Utilisateur};
use App\Security\Workspace\{WorkspaceAccess,WorkspaceAccessResolver,WorkspaceRequestContext};
use Doctrine\DBAL\LockMode;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpKernel\Exception\{AccessDeniedHttpException,BadRequestHttpException,ConflictHttpException,HttpException,NotFoundHttpException,UnprocessableEntityHttpException};

final class WorkspaceExpenseVat
{
    public function __construct(private EntityManagerInterface $em,private WorkspaceRequestContext $context,private WorkspaceAccessResolver $resolver,private FinancialAccountLedger $ledger,private ActivityLogService $activity){}
    private function json(Request $r,array $keys): array
    {
        try{$d=json_decode($r->getContent(),true,512,JSON_THROW_ON_ERROR);}catch(\JsonException){throw new BadRequestHttpException('Invalid JSON.');}
        if(!is_array($d)||!str_starts_with(ltrim($r->getContent()),'{'))throw new BadRequestHttpException('A JSON object is required.');
        if(array_diff(array_keys($d),$keys))throw new UnprocessableEntityHttpException('Unsupported VAT fields.');
        if(!array_key_exists('expectedVersion',$d))throw new HttpException(428,'Current version is required.');
        if(!is_int($d['expectedVersion'])||$d['expectedVersion']<0)throw new UnprocessableEntityHttpException('A nonnegative version is required.');
        if(!is_string($d['reason']??null)||trim($d['reason'])===''||mb_strlen($d['reason'])>1000)throw new UnprocessableEntityHttpException('A VAT review reason is required.');$d['reason']=trim($d['reason']);return $d;
    }
    private function platform(Utilisateur $u): void
    {
        $db=$this->em->getConnection();$row=$db->fetchAssociative('SELECT actif,roles FROM utilisateur WHERE id=?'.($db->isTransactionActive()?' FOR UPDATE':''),[$u->getId()]);
        $roles=$row?json_decode($row['roles'],true):null;if(!$row||!(bool)$row['actif']||!is_array($roles)||!in_array('ROLE_PLATFORM_ADMIN',$roles,true))throw new AccessDeniedHttpException('Platform administration permission is required.');
    }
    private function policy(Company $company,bool $lock): array
    {
        $q=$this->em->getRepository(CompanyVatPolicy::class)->createQueryBuilder('p')->where('p.company=:company')->setParameter('company',$company)->getQuery();if($lock)$q->setLockMode(LockMode::PESSIMISTIC_WRITE);
        $p=$q->getOneOrNullResult();if($p&&$lock)$this->em->refresh($p,LockMode::PESSIMISTIC_WRITE);
        return [$p,$p?->data()??['companyId'=>$company->getId(),'enabled'=>false,'version'=>0,'enforcedIn'=>['expense_vat_classification']]];
    }
    public function platformRead(Utilisateur $user,int $id): array{$this->platform($user);$company=$this->em->find(Company::class,$id);if(!$company)throw new NotFoundHttpException('Company not found.');return $this->policy($company,false)[1];}
    public function platformUpdate(Utilisateur $user,int $id,Request $request): array
    {
        $this->platform($user);$d=$this->json($request,['expectedVersion','enabled','reason']);if(!is_bool($d['enabled']??null))throw new UnprocessableEntityHttpException('Explicit VAT enabled state is required.');
        return $this->em->wrapInTransaction(function()use($user,$id,$d):array{
            $this->em->refresh($user,LockMode::PESSIMISTIC_WRITE);$this->platform($user);$company=$this->em->find(Company::class,$id,LockMode::PESSIMISTIC_WRITE);if(!$company)throw new NotFoundHttpException('Company not found.');$this->em->refresh($company,LockMode::PESSIMISTIC_WRITE);
            [$p,$old]=$this->policy($company,true);if($old['version']!==$d['expectedVersion'])throw new ConflictHttpException('Use the current company VAT version.');
            if(!$p){$p=new CompanyVatPolicy($company);$this->em->persist($p);}$p->configure($d['enabled']);$this->em->flush();$this->activity->logUpdate('CompanyVatPolicy',$p->getId(),$old,$p->data()+['reason'=>$d['reason']]);return $p->data();
        });
    }
    private function authorize(WorkspaceAccess $a,bool $write): void
    {
        if(!$a->allows('report.financial_view')||($write&&!$a->allows('expense.vat_classify')))throw new AccessDeniedHttpException('Expense VAT classification permission is required.');
    }
    private function source(WorkspaceAccess $a,int $id,bool $lock): Depense
    {
        $filters=$this->em->getFilters();$filtered=$filters->isEnabled('soft_delete');if(!$lock&&$filtered)$filters->disable('soft_delete');
        try{
        $q=$this->em->getRepository(Depense::class)->createQueryBuilder('e')->where('e.id=:id AND e.bureau=:agency')->setParameter('id',$id)->setParameter('agency',$a->bureau);if($lock)$q->andWhere('e.deletedAt IS NULL');$q=$q->getQuery();if($lock)$q->setLockMode(LockMode::PESSIMISTIC_WRITE);
        $e=$q->getOneOrNullResult();if(!$e)throw new NotFoundHttpException('Expense not found.');if($lock)$this->em->refresh($e,LockMode::PESSIMISTIC_WRITE);
        if($e->getBureau()?->getId()!==$a->bureau->getId()||($lock&&$e->getDeletedAt()!==null))throw new NotFoundHttpException('Expense not found.');
        $gross=WorkspacePricingMoney::cents($e->getMontant(),false);if($gross<=0)throw new ConflictHttpException('Review the recorded expense amount.');
        if($e->getVoiture()){$vehicleCompany=$this->em->getConnection()->fetchOne('SELECT b.company_id FROM voiture v JOIN bureau b ON b.id=v.bureau_id WHERE v.id=?'.($lock?' FOR UPDATE':''),[$e->getVoiture()->getId()]);if((int)$vehicleCompany!==$a->membership->getCompany()->getId())throw new ConflictHttpException('Review the expense vehicle scope.');}
        // Preserve the underlying fee proof; tax classification cannot cover a broken cash record.
        $rows=$this->em->getConnection()->fetchAllAssociative('SELECT source_account_id,target_account_id FROM financial_account_transfer WHERE bank_fee_expense_id=?'.($lock?' FOR UPDATE':''),[$id]);
        if($rows){$ids=array_unique([...array_column($rows,'source_account_id'),...array_column($rows,'target_account_id')]);$accounts=$this->em->getRepository(FinancialAccount::class)->findBy(['id'=>$ids]);foreach($accounts as $account)if($lock)$this->em->refresh($account,LockMode::PESSIMISTIC_WRITE);$this->ledger->reconcileCompanyAccounts($accounts,$a,$lock);}
        return $e;
        }finally{if(!$lock&&$filtered)$filters->enable('soft_delete');}
    }
    private function history(WorkspaceAccess $a,Depense $expense,bool $lock): array
    {
        $rows=$this->em->getConnection()->fetchAllAssociative('SELECT * FROM expense_vat_assessment WHERE expense_id=? ORDER BY version'.($lock?' FOR UPDATE':''),[$expense->getId()]);$version=0;
        foreach($rows as $r){$gross=WorkspacePricingMoney::cents($r['gross_amount']);$vat=WorkspacePricingMoney::cents($r['vat_amount']);if((int)$r['company_id']!==$a->membership->getCompany()->getId()||(int)$r['bureau_id']!==$a->bureau->getId()||(int)$r['version']!==++$version||(int)$r['policy_version']<1||!in_array((int)$r['recoverable'],[0,1],true)||$gross<=0||$vat<0||$vat>$gross)throw new ConflictHttpException('Expense VAT history requires reconciliation.');}
        if($rows&&end($rows)['gross_amount']!==$expense->getMontant())throw new ConflictHttpException('Expense amount changed; reconcile retained VAT before classification.');return $rows;
    }
    public function settings(Utilisateur $user,Request $request): array{$a=$this->context->selectedAgency($user,$request);$this->authorize($a,false);return $this->policy($a->membership->getCompany(),false)[1];}
    /** Internal cost-only batch over caller-reconciled expenses; no rate or cash is inferred. */
    public function costBreakdowns(WorkspaceAccess $a,array $expenses): array
    {
        $this->authorize($a,false);if(!$this->em->getConnection()->isTransactionActive())throw new \LogicException('VAT cost batches require a consistent transaction.');$result=[];
        foreach(array_chunk($expenses,400) as $chunk){$gross=[];$versions=[];$latest=[];
            foreach($chunk as $e){if($e->getBureau()?->getId()!==$a->bureau->getId())throw new ConflictHttpException('Expense VAT batch scope mismatch.');$amount=WorkspacePricingMoney::cents($e->getMontant());if($amount<=0)throw new ConflictHttpException('Review the expense amount.');$gross[$e->getId()]=$e->getMontant();$versions[$e->getId()]=0;$result[$e->getId()]=['operatingCost'=>$e->getMontant(),'recoverableVatAmount'=>'0.00'];}
            $rows=$this->em->getConnection()->fetchAllAssociative('SELECT * FROM expense_vat_assessment WHERE expense_id IN (?) ORDER BY expense_id,version',[array_keys($gross)],[\Doctrine\DBAL\ArrayParameterType::INTEGER]);
            foreach($rows as $r){$id=(int)$r['expense_id'];$total=WorkspacePricingMoney::cents($r['gross_amount']);$vat=WorkspacePricingMoney::cents($r['vat_amount']);if((int)$r['company_id']!==$a->membership->getCompany()->getId()||(int)$r['bureau_id']!==$a->bureau->getId()||(int)$r['version']!==++$versions[$id]||(int)$r['policy_version']<1||!in_array((int)$r['recoverable'],[0,1],true)||$total<=0||$vat<0||$vat>$total)throw new ConflictHttpException('Expense VAT history requires reconciliation.');$latest[$id]=$r['gross_amount'];$result[$id]=['operatingCost'=>WorkspacePricingMoney::format((bool)$r['recoverable']?$total-$vat:$total),'recoverableVatAmount'=>(bool)$r['recoverable']?$r['vat_amount']:'0.00'];}
            foreach($latest as $id=>$amount)if($amount!==$gross[$id])throw new ConflictHttpException('Expense amount changed; reconcile retained VAT.');
        }return $result;
    }
    public function read(Utilisateur $user,Request $request,int $id): array
    {
        $a=$this->context->selectedAgency($user,$request);$this->authorize($a,false);
        return $this->em->getConnection()->transactional(function()use($a,$id):array{
            $e=$this->source($a,$id,false);$rows=$this->history($a,$e,false);$policy=$this->policy($a->membership->getCompany(),false)[1];$current=null;
            if($rows){$last=end($rows);$current=$this->em->find(ExpenseVatAssessment::class,(int)$last['id'])->data();}
            return ['expenseId'=>$id,'grossAmount'=>$e->getMontant(),'version'=>count($rows),'policy'=>$policy,'current'=>$current,
                'operatingCost'=>$current['operatingCost']??$e->getMontant(),'recoverableVatAmount'=>$current['recoverableVatAmount']??'0.00','recoverable'=>$current['recoverable']??false,
                'classificationStatus'=>$current?'reviewed':'default_nonrecoverable','history'=>array_map(fn(array $r)=>$this->em->find(ExpenseVatAssessment::class,(int)$r['id'])->data(),$rows),'newCashMovement'=>'0.00'];
        });
    }
    public function record(Utilisateur $user,Request $request,int $id): array
    {
        $a=$this->context->selectedAgency($user,$request);$this->authorize($a,true);$d=$this->json($request,['expectedVersion','requestKey','grossAmount','vatAmount','recoverable','reason']);
        if(!is_string($d['requestKey']??null)||!preg_match('/\A[A-Za-z0-9_-]{8,80}\z/',$d['requestKey']))throw new UnprocessableEntityHttpException('Use an 8–80 character request key.');
        foreach(['grossAmount','vatAmount'] as $key)$d[$key]=WorkspacePricingMoney::format(WorkspacePricingMoney::cents($d[$key]??null,false));
        if(!array_key_exists('recoverable',$d))$d['recoverable']=false;if(!is_bool($d['recoverable']))throw new UnprocessableEntityHttpException('Recoverability must be a boolean.');
        if(WorkspacePricingMoney::cents($d['grossAmount'],false)<=0||WorkspacePricingMoney::cents($d['vatAmount'],false)>WorkspacePricingMoney::cents($d['grossAmount'],false))throw new UnprocessableEntityHttpException('VAT must fit the actual gross expense.');
        return $this->em->wrapInTransaction(function()use($user,$a,$id,$d):array{
            $this->em->refresh($user,LockMode::PESSIMISTIC_WRITE);$this->resolver->lockSharedBanks($a);$this->em->refresh($a->bureau,LockMode::PESSIMISTIC_WRITE);$this->em->refresh($a->membership,LockMode::PESSIMISTIC_WRITE);$assignment=$this->em->getRepository(AgencyMembership::class)->findOneBy(['membership'=>$a->membership,'bureau'=>$a->bureau]);if($assignment)$this->em->refresh($assignment,LockMode::PESSIMISTIC_WRITE);
            $current=$this->resolver->resolve($user,$a->membership->getCompany()->getId(),$a->bureau->getId());$this->authorize($current,true);$company=$current->membership->getCompany();$this->em->refresh($company,LockMode::PESSIMISTIC_WRITE);$policy=$this->policy($company,true)[1];
            $e=$this->source($current,$id,true);$rows=$this->history($current,$e,true);
            $q=$this->em->getRepository(ExpenseVatAssessment::class)->createQueryBuilder('v')->where('v.bureauId=:agency AND v.requestKey=:key')->setParameter('agency',$current->bureau->getId())->setParameter('key',$d['requestKey'])->getQuery()->setLockMode(LockMode::PESSIMISTIC_WRITE);$existing=$q->getOneOrNullResult();
            if($existing){$this->em->refresh($existing,LockMode::PESSIMISTIC_WRITE);if($existing->matches($id,$company->getId(),$current->bureau->getId(),$d))return $existing->data();throw new ConflictHttpException('This key identifies another VAT assessment.');}
            if(!$policy['enabled'])throw new ConflictHttpException('Company VAT is disabled.');if(count($rows)!==$d['expectedVersion']||$e->getMontant()!==$d['grossAmount'])throw new ConflictHttpException('Use the current expense amount and VAT version.');
            $proof=new ExpenseVatAssessment($e,$company->getId(),$current->bureau->getId(),$user->getId(),$policy['version'],$d);$this->em->persist($proof);$this->em->flush();$this->activity->logCreate('ExpenseVatAssessment',$proof->getId(),$proof->data(),$current->bureau);return $proof->data();
        });
    }
}
