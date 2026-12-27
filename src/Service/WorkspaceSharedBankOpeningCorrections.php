<?php
declare(strict_types=1);
namespace App\Service;
use App\Entity\{AgencyMembership,Bureau,FinancialAccount,FinancialAccountEntry,FinancialOpeningCorrection,SharedBankAccount,SharedBankOpeningCorrection,Utilisateur};
use App\Security\Workspace\{WorkspaceAccess,WorkspaceAccessResolver,WorkspaceRequestContext};
use Doctrine\DBAL\LockMode;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpKernel\Exception\{AccessDeniedHttpException,ConflictHttpException,NotFoundHttpException};

final class WorkspaceSharedBankOpeningCorrections
{
    public function __construct(private EntityManagerInterface $em,private WorkspaceRequestContext $context,private WorkspaceAccessResolver $resolver,private WorkspaceOpeningCorrections $definitions,private FinancialAccountLedger $ledger,private ActivityLogService $activity) {}
    private function source(WorkspaceAccess $access,int $id,bool $lock): SharedBankAccount
    {
        $query=$this->em->getRepository(SharedBankAccount::class)->createQueryBuilder('b')->where('b.id=:id AND b.company=:company')->setParameter('id',$id)->setParameter('company',$access->membership->getCompany())->getQuery();if($lock)$query->setLockMode(LockMode::PESSIMISTIC_WRITE);$bank=$query->getOneOrNullResult();
        if(!$bank)throw new NotFoundHttpException('Shared bank not found.');if($lock)$this->em->refresh($bank,LockMode::PESSIMISTIC_WRITE);
        $channel=$this->em->getConnection()->fetchOne('SELECT id FROM financial_account WHERE shared_bank_id=? AND company_id=? AND bureau_id=?'.($lock?' FOR UPDATE':''),[$id,$access->membership->getCompany()->getId(),$access->bureau->getId()]);
        if($bank->getCompany()->getId()!==$access->membership->getCompany()->getId()||!$channel)throw new NotFoundHttpException('Shared bank not found.');return $bank;
    }
    private function visibility(WorkspaceAccess $access,int $id,bool $lock): void
    {
        if(!$access->allows('report.financial_view'))throw new AccessDeniedHttpException('Financial visibility is required.');
        $enabled=$this->em->getConnection()->fetchOne('SELECT g.enabled FROM shared_bank_access g JOIN company_membership m ON m.id=g.membership_id JOIN shared_bank_account b ON b.id=g.bank_id WHERE g.bank_id=? AND m.id=? AND m.active=1 AND m.company_id=? AND b.company_id=m.company_id'.($lock?' FOR UPDATE':''),[$id,$access->membership->getId(),$access->membership->getCompany()->getId()]);
        if(!$enabled)throw new AccessDeniedHttpException('Explicit full bank visibility is required.');
    }
    public function record(Utilisateur $user,Request $request,int $id): array
    {
        $access=$this->context->selectedAgency($user,$request);$this->source($access,$id,false);$this->visibility($access,$id,false);
        if(!$access->allows('financial.account_correct_opening'))throw new AccessDeniedHttpException('Explicit opening correction authority is required.');$data=$this->definitions->correctionDefinition($request);
        return $this->em->wrapInTransaction(function()use($user,$access,$id,$data):array{
            $this->em->refresh($user,LockMode::PESSIMISTIC_WRITE);$this->resolver->lockSharedBanks($access);$bank=$this->source($access,$id,true);$this->em->refresh($access->membership,LockMode::PESSIMISTIC_WRITE);
            $ids=$bank->definition()['agencyIds'];sort($ids);$current=null;
            foreach($ids as $agencyId){$agency=$this->em->find(Bureau::class,$agencyId,LockMode::PESSIMISTIC_WRITE);if(!$agency)throw new NotFoundHttpException('Linked agency not found.');$this->em->refresh($agency,LockMode::PESSIMISTIC_WRITE);
                $assignment=$this->em->getRepository(AgencyMembership::class)->findOneBy(['membership'=>$access->membership,'bureau'=>$agency]);if($assignment)$this->em->refresh($assignment,LockMode::PESSIMISTIC_WRITE);$scope=$this->resolver->resolve($user,$access->membership->getCompany()->getId(),$agencyId);
                if(!$scope->allows('report.financial_view')||!$scope->allows('financial.account_correct_opening'))throw new AccessDeniedHttpException('Explicit opening correction authority is required in every linked agency.');if($agencyId===$access->bureau->getId())$current=$scope;
            }
            if(!$current)throw new NotFoundHttpException('Selected agency is not linked to this bank.');$this->visibility($current,$id,true);$balance=$this->ledger->sharedBalance($bank,$current,true);
            $existing=$this->em->getRepository(SharedBankOpeningCorrection::class)->createQueryBuilder('c')->where('c.companyId=:company AND c.requestKey=:key')->setParameter('company',$bank->getCompany()->getId())->setParameter('key',$data['requestKey'])->getQuery()->setLockMode(LockMode::PESSIMISTIC_WRITE)->getOneOrNullResult();
            if($existing){$this->em->refresh($existing,LockMode::PESSIMISTIC_WRITE);if($existing->matches($id,$data))return $existing->data();throw new ConflictHttpException('This key identifies another shared opening correction.');}
            if($balance['status']!=='active'||$balance['openingVersion']!==$data['expectedVersion'])throw new ConflictHttpException('Use the current opening version of an active shared bank.');
            $primary=$this->em->getRepository(FinancialAccount::class)->createQueryBuilder('a')->where('a.sharedBank=:bank AND IDENTITY(a.bureau)=:agency')->setParameter('bank',$bank)->setParameter('agency',$bank->definition()['openingAgencyId'])->getQuery()->setLockMode(LockMode::PESSIMISTIC_WRITE)->getOneOrNullResult();
            if(!$primary)throw new ConflictHttpException('The original opening channel is missing.');$this->em->refresh($primary,LockMode::PESSIMISTIC_WRITE);
            if($data['correctedAt']<$primary->getOpenedAt())throw new ConflictHttpException('Correction cannot precede the original bank opening.');
            $delta=WorkspacePricingMoney::cents($data['newAmount'],false)-WorkspacePricingMoney::cents($balance['currentOpeningAmount'],false);if($delta===0)throw new ConflictHttpException('The opening amount is unchanged.');
            if(abs(WorkspacePricingMoney::cents($balance['recordedBankBalance'])+$delta)>WorkspacePricingMoney::MAX)throw new ConflictHttpException('Corrected bank balance exceeds supported monetary limits.');
            $childData=$data;$childData['requestKey']='sbopen:'.hash('sha256',$id.':'.$data['requestKey']);$entry=FinancialAccountEntry::openingCorrection($primary,$user->getId(),$childData,WorkspacePricingMoney::format($delta));$child=new FinancialOpeningCorrection($primary,$entry,$user->getId(),$childData,$balance['currentOpeningAmount']);
            $this->em->persist($entry);$this->em->persist($child);$this->em->flush();$proof=new SharedBankOpeningCorrection($bank,$child,$data);$this->em->persist($proof);$this->em->flush();$this->activity->logCreate('SharedBankOpeningCorrection',$proof->getId(),$proof->data(),$current->bureau);return $proof->data();
        });
    }
    public function history(Utilisateur $user,Request $request,int $id): array
    {
        $access=$this->context->selectedAgency($user,$request);return $this->em->getConnection()->transactional(function()use($access,$request,$id):array{
            $bank=$this->source($access,$id,false);$this->visibility($access,$id,false);$balance=$this->ledger->sharedBalance($bank,$access);
            $query=$this->em->getRepository(SharedBankOpeningCorrection::class)->createQueryBuilder('c')->where('c.bank=:bank')->setParameter('bank',$bank);$total=(int)(clone $query)->select('COUNT(c.id)')->getQuery()->getSingleScalarResult();$page=max(1,$request->query->getInt('page',1));$limit=min(100,max(1,$request->query->getInt('limit',20)));
            $rows=$query->orderBy('c.sourceVersion','DESC')->setFirstResult(($page-1)*$limit)->setMaxResults($limit)->getQuery()->getResult();return ['bank'=>$bank->data()+$balance,'data'=>array_map(fn(SharedBankOpeningCorrection $c)=>$c->data(),$rows),'meta'=>['total'=>$total,'page'=>$page,'limit'=>$limit]];
        });
    }
}
