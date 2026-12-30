<?php
declare(strict_types=1);
namespace App\Service;
use App\Entity\{Company,UploadLimitPolicy,Utilisateur};
use Doctrine\DBAL\LockMode;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpKernel\Exception\{AccessDeniedHttpException,BadRequestHttpException,ConflictHttpException,HttpException,NotFoundHttpException,UnprocessableEntityHttpException};
final class UploadLimits
{
    public const DEFAULT_IMAGE_BYTES=10*1048576;
    public const DEFAULT_PDF_BYTES=20*1048576;
    public function __construct(private EntityManagerInterface $em,private ActivityLogService $activity,private int $maximumFileBytes){}
    public function transportMaximum(): int{return RuntimeUploadLimits::ceiling($this->maximumFileBytes);}
    public function requestMaximum(): int{return $this->transportMaximum()+2*1048576;}
    private function platform(Utilisateur $u): void
    {
        $row=$this->em->getConnection()->fetchAssociative('SELECT actif,roles FROM utilisateur WHERE id=?'.($this->em->getConnection()->isTransactionActive()?' FOR UPDATE':''),[$u->getId()]);$roles=$row?json_decode($row['roles'],true):null;if(!$row||!(bool)$row['actif']||!is_array($roles)||!in_array('ROLE_PLATFORM_ADMIN',$roles,true))throw new AccessDeniedHttpException('Platform administration permission is required.');
    }
    private function record(?Company $company,bool $lock): ?UploadLimitPolicy
    {
        $q=$this->em->getRepository(UploadLimitPolicy::class)->createQueryBuilder('p')->where('p.scopeKey=:key')->setParameter('key',$company===null?'platform':'company:'.$company->getId())->getQuery();if($lock)$q->setLockMode(LockMode::PESSIMISTIC_WRITE);$p=$q->getOneOrNullResult();if($p&&$lock)$this->em->refresh($p,LockMode::PESSIMISTIC_WRITE);if($p&&!$p->matchesScope($company))throw new ConflictHttpException('Upload limit scope requires reconciliation.');if(!$p&&$company===null)throw new ConflictHttpException('Platform upload defaults are missing.');return $p;
    }
    public function effective(Company $company,bool $lock=false): array
    {
        if($lock&&!$this->em->getConnection()->isTransactionActive())throw new \LogicException('Upload policy locking requires a transaction.');$global=$this->record(null,$lock)->data();$own=$this->record($company,$lock)?->data();$image=$own['maxImageBytes']??$global['maxImageBytes']??self::DEFAULT_IMAGE_BYTES;$pdf=$own['maxPdfBytes']??$global['maxPdfBytes']??self::DEFAULT_PDF_BYTES;
        if(!is_int($image)||$image<1||!is_int($pdf)||$pdf<1)throw new ConflictHttpException('Upload limits require reconciliation.');$transport=$this->transportMaximum();return ['maxImageBytes'=>$image,'maxPdfBytes'=>$pdf,'effectiveImageBytes'=>min($image,$transport),'effectivePdfBytes'=>min($pdf,$transport),'platformVersion'=>$global['version'],'companyVersion'=>$own['version']??0];
    }
    /** Early cost guard only; a write must still call assertAllowed under fresh locks. */
    public function assertAllowedForPreparation(Company $company,string $mime,int $size): void
    {
        $p=$this->effective($company,false);$limit=$mime==='application/pdf'?$p['effectivePdfBytes']:$p['effectiveImageBytes'];if($size>$limit)throw new HttpException(413,'The file exceeds its configured upload limit of '.$limit.' bytes.');
    }
    public function assertAllowed(Company $company,string $mime,int $size): void
    {
        $p=$this->effective($company,true);$limit=$mime==='application/pdf'?$p['effectivePdfBytes']:$p['effectiveImageBytes'];if($size>$limit)throw new HttpException(413,'The file exceeds its configured upload limit of '.$limit.' bytes.');
    }
    public function platformRead(Utilisateur $u,?int $companyId): array
    {
        $this->platform($u);return $this->em->getConnection()->transactional(function()use($companyId):array{$company=$companyId===null?null:$this->em->find(Company::class,$companyId);if($companyId!==null&&!$company)throw new NotFoundHttpException('Company not found.');$global=$this->record(null,false);$p=$company===null?$global:$this->record($company,false);$raw=$p?->data()??['id'=>null,'companyId'=>$companyId,'maxImageBytes'=>null,'maxPdfBytes'=>null,'version'=>0];return ['policy'=>$raw,'effective'=>$company===null?['maxImageBytes'=>$raw['maxImageBytes']??self::DEFAULT_IMAGE_BYTES,'maxPdfBytes'=>$raw['maxPdfBytes']??self::DEFAULT_PDF_BYTES]:$this->effective($company),'transportMaximumBytes'=>$this->transportMaximum(),'defaults'=>['maxImageBytes'=>self::DEFAULT_IMAGE_BYTES,'maxPdfBytes'=>self::DEFAULT_PDF_BYTES]];});
    }
    public function platformUpdate(Utilisateur $u,?int $companyId,Request $r): array
    {
        $this->platform($u);try{$d=json_decode($r->getContent(),true,512,JSON_THROW_ON_ERROR);}catch(\JsonException){throw new BadRequestHttpException('Invalid JSON.');}
        if(!is_array($d)||!str_starts_with(ltrim($r->getContent()),'{')||array_diff(array_keys($d),['expectedVersion','maxImageBytes','maxPdfBytes','reason'])||!is_int($d['expectedVersion']??null)||$d['expectedVersion']<0||!array_key_exists('maxImageBytes',$d)||!array_key_exists('maxPdfBytes',$d)||!is_string($d['reason']??null)||trim($d['reason'])===''||mb_strlen($d['reason'])>1000)throw new UnprocessableEntityHttpException('Use current version, explicit image/PDF limits or null inheritance, and a reason.');$d['reason']=trim($d['reason']);foreach(['maxImageBytes','maxPdfBytes'] as $key)if($d[$key]!==null&&(!is_int($d[$key])||$d[$key]<1||$d[$key]>$this->transportMaximum()))throw new UnprocessableEntityHttpException('Limits must fit the deployment upload ceiling.');
        return $this->em->wrapInTransaction(function()use($u,$companyId,$d):array{
            $this->platform($u);$global=$this->record(null,true);$company=$companyId===null?null:$this->em->find(Company::class,$companyId);if($companyId!==null&&!$company)throw new NotFoundHttpException('Company not found.');$p=$company===null?$global:$this->record($company,true);$old=$p?->data();if(($old['version']??0)!==$d['expectedVersion'])throw new ConflictHttpException('Upload limits changed; reload before saving.');$new=$p===null;$p??=new UploadLimitPolicy($company);$p->change($d,$u->getId());$this->em->persist($p);$this->em->flush();if($new)$this->activity->logCreate('UploadLimitPolicy',$p->getId(),$p->data());else $this->activity->logUpdate('UploadLimitPolicy',$p->getId(),$old,$p->data());return $this->platformRead($u,$companyId);
        });
    }
}
