<?php
declare(strict_types=1);
namespace App\Service;
use App\Entity\{AgencyMembership,Utilisateur,Voiture};
use App\Security\Workspace\{WorkspaceAccess,WorkspaceAccessResolver,WorkspaceRequestContext};
use Doctrine\DBAL\LockMode;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpKernel\Exception\{AccessDeniedHttpException,BadRequestHttpException,NotFoundHttpException,UnprocessableEntityHttpException};

final class WorkspaceVehicleFinancingSchedule
{
    public function __construct(private EntityManagerInterface $em,private WorkspaceRequestContext $context,private WorkspaceAccessResolver $resolver,private BankInstallmentSchedule $schedule){}
    private function authorize(WorkspaceAccess $a): void
    {
        foreach(['vehicle.view','financing.schedule_manage'] as $p)if(!$a->allows($p))throw new AccessDeniedHttpException('Vehicle viewing and delegated bank schedule authority are required.');
    }
    public function preview(Utilisateur $user,Request $request): array
    {
        $a=$this->context->selectedAgency($user,$request);$this->authorize($a);
        try{$d=json_decode($request->getContent(),true,512,JSON_THROW_ON_ERROR);}catch(\JsonException){throw new BadRequestHttpException('Invalid JSON.');}
        if(!is_array($d)||!str_starts_with(ltrim($request->getContent()),'{')||!is_int($d['vehicleId']??null)||$d['vehicleId']<1)throw new UnprocessableEntityHttpException('A positive vehicle ID and bank schedule input are required.');
        $basis=BankFinancingBasis::fromInput($d['financingBasis']??null);$input=$d;unset($input['vehicleId'],$input['financingBasis']);$draft=$this->schedule->preview($input);$companyId=$a->membership->getCompany()->getId();$agencyId=$a->bureau->getId();
        return $this->em->getConnection()->transactional(function()use($a,$user,$d,$draft,$companyId,$agencyId,$basis):array{
            $this->em->refresh($user,LockMode::PESSIMISTIC_WRITE);$this->em->refresh($a->bureau,LockMode::PESSIMISTIC_WRITE);$this->em->refresh($a->membership,LockMode::PESSIMISTIC_WRITE);
            $assignment=$this->em->getRepository(AgencyMembership::class)->findOneBy(['membership'=>$a->membership,'bureau'=>$a->bureau]);if($assignment)$this->em->refresh($assignment,LockMode::PESSIMISTIC_WRITE);
            $a=$this->resolver->resolve($user,$companyId,$agencyId);$this->authorize($a);
            $filters=$this->em->getFilters();$filtered=$filters->isEnabled('soft_delete');if($filtered)$filters->disable('soft_delete');
            try{
                $vehicle=$this->em->getRepository(Voiture::class)->createQueryBuilder('v')->innerJoin('v.bureau','b')->where('v.id=:id AND v.bureau=:agency AND b.company=:company')->setParameter('id',$d['vehicleId'])->setParameter('agency',$a->bureau)->setParameter('company',$a->membership->getCompany())->getQuery()->setLockMode(LockMode::PESSIMISTIC_WRITE)->getOneOrNullResult();
                if(!$vehicle)throw new NotFoundHttpException('Vehicle financing source not found.');$this->em->refresh($vehicle,LockMode::PESSIMISTIC_WRITE);
                if($vehicle->getBureau()?->getId()!==$a->bureau->getId()||$vehicle->getBureau()?->getCompany()?->getId()!==$a->membership->getCompany()->getId())throw new NotFoundHttpException('Vehicle financing source not found.');
                return ($basis===null?[]:['financingBasis'=>$basis])+['vehicleId'=>$vehicle->getId(),'vehicleRegistration'=>$vehicle->getImmatriculation(),'archived'=>$vehicle->getDeletedAt()!==null,'companyId'=>$a->membership->getCompany()->getId(),'agencyId'=>$a->bureau->getId()]+$draft;
            }finally{if($filtered)$filters->enable('soft_delete');}
        });
    }
}
