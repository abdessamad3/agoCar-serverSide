<?php
declare(strict_types=1);
namespace App\Service;

use App\Entity\{Client,Reservation,Utilisateur};
use App\Repository\ReservationRepository;
use App\Security\Workspace\WorkspaceAccess;
use App\Trait\PaginationTrait;
use Doctrine\ORM\{EntityManagerInterface,QueryBuilder};
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpKernel\Exception\{AccessDeniedHttpException,BadRequestHttpException,NotFoundHttpException};

/** Company directory projection; balances keep the original per-agency read model. */
final class WorkspaceCustomerReads
{
    use PaginationTrait;
    public function __construct(private EntityManagerInterface $em,private WorkspaceReadScopes $scopes,private ReservationRepository $rentals){}
    private function pageNumber(Request $request): int
    {
        $raw=$request->query->get('page','1');if((!is_string($raw)&&!is_int($raw))||!preg_match('/\A[1-9][0-9]{0,5}\z/',(string)$raw))throw new BadRequestHttpException('Use a bounded positive page.');return (int)$raw;
    }
    private function narrow(array $accesses,string $permission): array
    {
        $accesses=array_filter($accesses,fn(WorkspaceAccess $access)=>$access->allows($permission));if(!$accesses)throw new AccessDeniedHttpException('Filter viewing permission is required.');return $accesses;
    }
    private function query(array $accesses,Request $request,bool $filters): QueryBuilder
    {
        $qb=$this->em->getRepository(Client::class)->createQueryBuilder('c')->where('IDENTITY(c.bureau) IN (:agencies)')->setParameter('agencies',array_keys($accesses))->orderBy('c.id','DESC');
        $search=trim($request->query->getString('search'));if($search!=='')$qb->andWhere('(c.nom LIKE :search OR c.prenom LIKE :search OR c.cin LIKE :search OR c.telephone LIKE :search)')->setParameter('search','%'.$search.'%');
        if(!$filters)return $qb;
        $nationality=trim($request->query->getString('nationalite'));if($nationality!=='')$qb->andWhere('c.nationalite=:nationality')->setParameter('nationality',$nationality);
        if($request->query->getBoolean('hasActiveReservation',false)){
            $active=$this->em->createQueryBuilder()->select('1')->from(Reservation::class,'activeRental')->innerJoin('activeRental.voiture','activeVehicle')->where('activeRental.client=c')->andWhere('IDENTITY(activeVehicle.bureau)=IDENTITY(c.bureau)')->andWhere('(activeRental.bureau IS NULL OR IDENTITY(activeRental.bureau)=IDENTITY(c.bureau))')->andWhere('activeRental.deletedAt IS NULL AND activeRental.reservationStatus IN (:activeStatuses)');
            $qb->andWhere($qb->expr()->exists($active->getDQL()))->setParameter('activeStatuses',['confirmed','in_progress']);
        }
        if($request->query->getBoolean('expiringDocs',false))$qb->andWhere('(c.cinExpiration IS NOT NULL AND c.cinExpiration<=:soon) OR (c.passeportExpiration IS NOT NULL AND c.passeportExpiration<=:soon) OR (c.permisExpiration IS NOT NULL AND c.permisExpiration<=:soon)')->setParameter('soon',new \DateTimeImmutable('+30 days'));
        return $qb;
    }
    /** Constant-size ID batches; do not retain all customer entities or use an unscoped balance query. */
    private function scan(QueryBuilder $base): \Generator
    {
        $before=null;
        do{
            $q=(clone $base)->select('c.id AS id','IDENTITY(c.bureau) AS agency')->setMaxResults(500);if($before!==null)$q->andWhere('c.id<:before')->setParameter('before',$before);$rows=$q->getQuery()->getArrayResult();
            if(!$rows)return;yield $rows;$before=(int)$rows[array_key_last($rows)]['id'];
        }while(count($rows)===500);
    }
    private function groups(array $rows): array
    {
        $groups=[];foreach($rows as $row){if($row instanceof Client){$id=$row->getId();$agency=$row->getBureau()->getId();}else{$id=(int)$row['id'];$agency=(int)$row['agency'];}$groups[$agency][]=$id;}return $groups;
    }
    private function balances(array $rows,array $accesses,bool $feesOnly=false): array
    {
        $result=[];foreach($this->groups($rows) as $agency=>$ids){if(!$accesses[$agency]->allows('report.financial_view'))continue;$values=$feesOnly?$this->rentals->getCancellationFeeDebtsForClients($ids,$agency):$this->rentals->getOutstandingDebtForClients($ids,$agency);$result+=$values;}return $result;
    }
    private function ordered(QueryBuilder $base,array $ids): array
    {
        if(!$ids)return [];$rows=(clone $base)->andWhere('c.id IN (:pageIds)')->setParameter('pageIds',$ids)->getQuery()->getResult();$indexed=[];foreach($rows as $row)$indexed[$row->getId()]=$row;$ordered=[];foreach($ids as $id)if(isset($indexed[$id]))$ordered[]=$indexed[$id];return $ordered;
    }
    private function records(array $rows,array $accesses,callable $serialize,?array $debts=null): array
    {
        $debts??=$this->balances($rows,$accesses);$fees=$this->balances($rows,$accesses,true);$result=[];
        foreach($rows as $client){$financial=$accesses[$client->getBureau()->getId()]->allows('report.financial_view');$result[]=$serialize($client,$debts[$client->getId()]??null,$financial)+($financial?['cancellationFeeDebt'=>$fees[$client->getId()]??0.0]:[]);}return $result;
    }
    public function listing(Utilisateur $user,Request $request,callable $serialize): array
    {
        return $this->em->getConnection()->transactional(function()use($user,$request,$serialize):array{
            $accesses=$this->scopes->allowed($user,$request,'customer.view');$hasDebt=$request->query->getBoolean('hasDebt',false);if($hasDebt)$accesses=$this->narrow($accesses,'report.financial_view');if($request->query->getBoolean('hasActiveReservation',false))$accesses=$this->narrow($accesses,'rental.view');$base=$this->query($accesses,$request,true);$page=$this->pageNumber($request);
            if(!$hasDebt){[$rows,$total]=$this->paginateQb($base,$page);return ['data'=>$this->records($rows,$accesses,$serialize),'meta'=>$this->paginateMeta($total,$page)];}
            $total=0;$offset=($page-1)*self::PER_PAGE;$ids=[];$pageDebts=[];
            foreach($this->scan($base) as $batch){$debts=$this->balances($batch,$accesses);foreach($batch as $row){$id=(int)$row['id'];$debt=$debts[$id]??0.0;if($debt<=0)continue;if($total>=$offset&&count($ids)<self::PER_PAGE){$ids[]=$id;$pageDebts[$id]=$debt;}++$total;}}
            return ['data'=>$this->records($this->ordered($base,$ids),$accesses,$serialize,$pageDebts),'meta'=>$this->paginateMeta($total,$page)];
        });
    }
    public function debtors(Utilisateur $user,Request $request,callable $serialize): array
    {
        return $this->em->getConnection()->transactional(function()use($user,$request,$serialize):array{
            $accesses=$this->narrow($this->scopes->allowed($user,$request,'customer.view'),'report.financial_view');$page=$this->pageNumber($request);$base=$this->query($accesses,$request,false);$ranked=[];
            foreach($this->scan($base) as $batch){$debts=$this->balances($batch,$accesses);foreach($batch as $row){$id=(int)$row['id'];$debt=$debts[$id]??0.0;if($debt>0)$ranked[]=['id'=>$id,'debt'=>$debt];}}
            usort($ranked,fn($a,$b)=>($b['debt']<=>$a['debt'])?:($b['id']<=>$a['id']));$selected=array_slice($ranked,($page-1)*self::PER_PAGE,self::PER_PAGE);$debts=array_column($selected,'debt','id');$data=$this->records($this->ordered($base,array_column($selected,'id')),$accesses,$serialize,$debts);
            return ['data'=>$data,'meta'=>$this->paginateMeta(count($ranked),$page)+['grandTotal'=>array_sum(array_column($ranked,'debt')),'highRiskCount'=>count(array_filter($ranked,fn($row)=>$row['debt']>=5000))]];
        });
    }
    public function show(Utilisateur $user,Request $request,int $id,callable $serialize): array
    {
        return $this->em->getConnection()->transactional(function()use($user,$request,$id,$serialize):array{
            $accesses=$this->scopes->allowed($user,$request,'customer.view');$client=$this->em->getRepository(Client::class)->findOneBy(['id'=>$id,'bureau'=>array_keys($accesses)]);if(!$client)throw new NotFoundHttpException('Client introuvable');return $this->records([$client],$accesses,$serialize)[0]+['editAu'=>$client->getEditAu()?->format('Y-m-d H:i:s')];
        });
    }
}
