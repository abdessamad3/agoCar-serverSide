<?php

declare(strict_types=1);
namespace App\Service;

use App\Entity\{Company,Utilisateur};
use App\Security\Workspace\WorkspaceRequestContext;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpKernel\Exception\{AccessDeniedHttpException,NotFoundHttpException};

final class StorageUsageAccess
{
    public function __construct(private EntityManagerInterface $em,private WorkspaceRequestContext $context) {}
    public function own(Utilisateur $user,Request $request): Company
    {
        $access=$this->context->selectedAgency($user,$request);
        if(!$access->allows('storage.company_usage_view'))throw new AccessDeniedHttpException('Company storage usage authority is required.');
        return $access->membership->getCompany();
    }
    public function platform(Utilisateur $user,int $companyId,bool $lock=false): Company
    {
        if($lock&&!$this->em->getConnection()->isTransactionActive())throw new \LogicException('Locked storage authority requires a transaction.');
        $row=$this->em->getConnection()->fetchAssociative('SELECT actif,roles FROM utilisateur WHERE id=?'.($lock?' FOR UPDATE':''),[$user->getId()]);$roles=$row?json_decode($row['roles'],true):null;
        if(!$row||!(bool)$row['actif']||!is_array($roles)||!in_array('ROLE_PLATFORM_ADMIN',$roles,true))throw new AccessDeniedHttpException('Platform administration permission is required.');
        $company=$this->em->find(Company::class,$companyId);if(!$company)throw new NotFoundHttpException('Company not found.');return $company;
    }
}
