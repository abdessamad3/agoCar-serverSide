<?php
declare(strict_types=1);
namespace App\Service;
use App\Entity\Utilisateur;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Component\HttpKernel\Exception\AccessDeniedHttpException;
final class PlatformStorageUsage
{
    public function __construct(private EntityManagerInterface $em,private BackendStorageProbe $probe){}
    public function report(Utilisateur $u): array
    {
        $row=$this->em->getConnection()->fetchAssociative('SELECT actif,roles FROM utilisateur WHERE id=?',[$u->getId()]);$roles=$row?json_decode($row['roles'],true):null;if(!$row||!(bool)$row['actif']||!is_array($roles)||!in_array('ROLE_PLATFORM_ADMIN',$roles,true))throw new AccessDeniedHttpException('Platform administration permission is required.');return $this->probe->report();
    }
}
