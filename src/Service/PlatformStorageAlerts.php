<?php
declare(strict_types=1);
namespace App\Service;
use App\Entity\{PlatformStorageNotification,PlatformStorageAlert,Utilisateur};
use Doctrine\DBAL\LockMode;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Component\HttpKernel\Exception\{AccessDeniedHttpException,ConflictHttpException,NotFoundHttpException,UnprocessableEntityHttpException};

/** Platform-only inbox; legacy tenant notifications are never mixed into it. */
final class PlatformStorageAlerts
{
    public function __construct(private EntityManagerInterface $em,private BackendStorageProbe $probe){}
    private function platform(Utilisateur $u): void
    {
        $row=$this->em->getConnection()->fetchAssociative('SELECT actif,roles FROM utilisateur WHERE id=?',[$u->getId()]);$roles=$row?json_decode($row['roles'],true):null;if(!$row||!(bool)$row['actif']||!is_array($roles)||!in_array('ROLE_PLATFORM_ADMIN',$roles,true))throw new AccessDeniedHttpException('Platform administration permission is required.');
    }
    /** No actor is supplied only by the local operator command, never by an HTTP caller. */
    public function check(?Utilisateur $actor=null): array
    {
        if($actor)$this->platform($actor);
        return $this->em->wrapInTransaction(function()use($actor):array{
            $root=$this->em->getRepository(PlatformStorageAlert::class)->createQueryBuilder('s')->where('s.scopeKey=:key')->setParameter('key','probe')->getQuery()->setLockMode(LockMode::PESSIMISTIC_WRITE)->getOneOrNullResult();if(!$root)throw new ConflictHttpException('Storage monitor state is missing.');$this->em->refresh($root,LockMode::PESSIMISTIC_WRITE);if($root->data()['kind']!=='storage_probe_failure')throw new ConflictHttpException('Storage monitor scope requires reconciliation.');if($actor)$this->platform($actor);
            $report=$this->probe->report();$sources=[];$seen=['probe'];$failures=array_values(array_filter($report['warnings'],fn(array $w):bool=>$w['type']==='storage_capacity_unavailable'));$cross=$root->observe(['issues'=>$failures],$failures!==[]);if($root->data()['active'])$sources[]=[$root,$cross];
            foreach($report['volumes'] as $volume){$key='volume:'.$volume['id'];$seen[]=$key;$s=$this->em->getRepository(PlatformStorageAlert::class)->findOneBy(['scopeKey'=>$key]);if($s)$this->em->refresh($s,LockMode::PESSIMISTIC_WRITE);else{$s=new PlatformStorageAlert($key,'storage_usage_warning');$this->em->persist($s);}if($s->data()['kind']!=='storage_usage_warning')throw new ConflictHttpException('Storage volume alert requires reconciliation.');$cross=$s->observe($volume,$volume['warningReached']);if($volume['warningReached'])$sources[]=[$s,$cross];}
            if($report['allVolumesMeasured'])foreach($this->em->getRepository(PlatformStorageAlert::class)->findAll() as $old)if(!in_array($old->data()['scopeKey'],$seen,true))$old->observe($old->data()['payload'],false);
            $this->em->flush();$admins=[];foreach($this->em->getConnection()->fetchAllAssociative('SELECT id,roles FROM utilisateur WHERE actif=1') as $row){$roles=json_decode($row['roles'],true);if(is_array($roles)&&in_array('ROLE_PLATFORM_ADMIN',$roles,true))$admins[]=(int)$row['id'];}$created=0;$reactivated=0;
            foreach($sources as [$source,$crossing])foreach($admins as $id){$recipient=$this->em->getReference(Utilisateur::class,$id);$notification=$this->em->getRepository(PlatformStorageNotification::class)->findOneBy(['user'=>$recipient,'source'=>$source]);$new=$notification===null;if($notification)$this->em->refresh($notification,LockMode::PESSIMISTIC_WRITE);if(!$new&&!$crossing)continue;
                if($new)$notification=new PlatformStorageNotification($recipient,$source);else $notification->notify();$this->em->persist($notification);if($new)++$created;else ++$reactivated;
            }
            $this->em->flush();return ['report'=>$report,'activeAlerts'=>$this->em->getRepository(PlatformStorageAlert::class)->count(['active'=>true]),'notificationsCreated'=>$created,'notificationsReactivated'=>$reactivated];
        });
    }
    public function inbox(Utilisateur $u,array $query=[]): array
    {
        $this->platform($u);$page=$query['page']??'1';$limit=$query['limit']??'20';$resolved=$query['includeResolved']??'0';if(array_diff(array_keys($query),['page','limit','includeResolved'])||!is_string($page)||!preg_match('/\A[1-9][0-9]{0,5}\z/',$page)||!is_string($limit)||!preg_match('/\A[1-9][0-9]?\z/',$limit)||(int)$limit>50||!in_array($resolved,['0','1'],true))throw new UnprocessableEntityHttpException('Use bounded pagination and includeResolved=0 or1.');
        return $this->em->getConnection()->transactional(function()use($u,$page,$limit,$resolved):array{
            $db=$this->em->getConnection();$base=" FROM platform_storage_notification n JOIN platform_storage_alert s ON s.id=n.source_id WHERE n.user_id=? AND s.kind IN ('storage_usage_warning','storage_probe_failure')";$params=[$u->getId()];$filtered=$base.($resolved==='1'?'':' AND s.active=1');$total=(int)$db->fetchOne('SELECT COUNT(*)'.$filtered,$params);$unread=(int)$db->fetchOne('SELECT COUNT(*)'.$base.' AND s.active=1 AND n.read_at IS NULL',$params);$rows=$db->fetchAllAssociative('SELECT n.id,n.read_at,n.notified_at,s.kind,s.active,s.episode,s.payload,s.observed_at'.$filtered.' ORDER BY n.notified_at DESC,n.id DESC LIMIT '.(int)$limit.' OFFSET '.(((int)$page-1)*(int)$limit),$params);$items=[];
            foreach($rows as $row)$items[]=['id'=>(int)$row['id'],'title'=>$row['kind']==='storage_usage_warning'?'Stockage à 80 % ou plus':'Vérification du stockage indisponible','message'=>$row['kind']==='storage_usage_warning'?'Un volume du backend atteint au moins 80 %. Consultez son état actuel dans Stockage.':'La capacité du stockage ne peut pas être vérifiée. Consultez la page Stockage.','type'=>$row['kind'],'priority'=>'HIGH','isRead'=>$row['read_at']!==null,'active'=>(bool)$row['active'],'episode'=>(int)$row['episode'],'capacity'=>json_decode($row['payload'],true),'notifiedAt'=>(new \DateTimeImmutable($row['notified_at'],new \DateTimeZone('UTC')))->format(DATE_ATOM),'observedAt'=>$row['observed_at']===null?null:(new \DateTimeImmutable($row['observed_at'],new \DateTimeZone('UTC')))->format(DATE_ATOM),'destination'=>'platform_storage'];return ['items'=>$items,'page'=>(int)$page,'limit'=>(int)$limit,'total'=>$total,'unreadCount'=>$unread];
        });
    }
    public function read(Utilisateur $u,int $id): array
    {
        $this->platform($u);return $this->em->wrapInTransaction(function()use($u,$id):array{
            $this->platform($u);$n=$this->em->getRepository(PlatformStorageNotification::class)->createQueryBuilder('n')->where('n.id=:id AND n.user=:user')->setParameter('id',$id)->setParameter('user',$u)->getQuery()->setLockMode(LockMode::PESSIMISTIC_WRITE)->getOneOrNullResult();if(!$n)throw new NotFoundHttpException('Storage notification not found.');$source=$n->getSource();if(!in_array($source->data()['kind'],['storage_usage_warning','storage_probe_failure'],true))throw new NotFoundHttpException('Storage notification not found.');$n->markRead();return ['id'=>$id,'isRead'=>true];
        });
    }
}
