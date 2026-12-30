<?php

declare(strict_types=1);
namespace App\Service;

use App\Entity\{Bureau,Company,PrivateFileBackfill,Utilisateur};
use Doctrine\DBAL\LockMode;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpKernel\Exception\{BadRequestHttpException,ConflictHttpException,UnprocessableEntityHttpException};

final class PrivateFileRegistryBackfill
{
    public function __construct(private EntityManagerInterface $em,private StorageUsageAccess $access,private PrivateFileRegistryBackfillPreview $preview,
        private StoredPrivateFileRegistry $registry,private UploadLimits $limits,private ActivityLogService $activity) {}
    private function input(Request $request): array
    {
        try{$d=json_decode($request->getContent(),true,512,JSON_THROW_ON_ERROR);}catch(\JsonException){throw new BadRequestHttpException('Invalid JSON.');}
        $keys=['category','sourceId','reviewFingerprint','acceptCurrentAttribution','requestKey','reason','confirmedReviewed'];
        if($request->query->all()!==[]||!is_array($d)||!str_starts_with(ltrim($request->getContent()),'{')||array_diff(array_keys($d),$keys)
            ||!in_array($d['category']??null,['customer_documents','expense_attachments','bank_documents'],true)
            ||!is_int($d['sourceId']??null)||$d['sourceId']<1||$d['sourceId']>2147483647
            ||!is_string($d['reviewFingerprint']??null)||!preg_match('/\A[0-9a-f]{64}\z/',$d['reviewFingerprint'])
            ||!is_bool($d['acceptCurrentAttribution']??false)||($d['confirmedReviewed']??null)!==true
            ||!is_string($d['requestKey']??null)||!preg_match('/\A[A-Za-z0-9][A-Za-z0-9._:-]{0,99}\z/',$d['requestKey'])
            ||!is_string($d['reason']??null)||trim($d['reason'])===''||mb_strlen($d['reason'])>1000)throw new UnprocessableEntityHttpException('Use one reviewed private reference, fingerprint, request key, confirmation and reason.');
        return ['category'=>$d['category'],'sourceId'=>$d['sourceId'],'reviewFingerprint'=>$d['reviewFingerprint'],'acceptCurrentAttribution'=>$d['acceptCurrentAttribution']??false,
            'requestKey'=>$d['requestKey'],'reason'=>trim($d['reason']),'confirmedReviewed'=>true];
    }
    private function existing(Company $company,string $key,bool $lock=false): ?PrivateFileBackfill
    {
        $q=$this->em->getRepository(PrivateFileBackfill::class)->createQueryBuilder('e')->where('e.company=:company AND e.requestKey=:key')->setParameter('company',$company)->setParameter('key',$key)->getQuery();
        if($lock)$q->setLockMode(LockMode::PESSIMISTIC_WRITE);$e=$q->getOneOrNullResult();if($e&&$lock)$this->em->refresh($e,LockMode::PESSIMISTIC_WRITE);return $e;
    }
    private function saved(PrivateFileBackfill $execution,array $data,int $companyId): array
    {
        if(!JsonSnapshotEquality::same($execution->request(),$data))throw new ConflictHttpException('Backfill request key already has different reviewed content.');
        $db=$this->em->getConnection();$row=$db->fetchAssociative('SELECT company_id,bureau_id,category,stored_name,byte_size,digest,mime,origin,actor_user_id FROM stored_private_file WHERE id=?'.($db->isTransactionActive()?' FOR UPDATE':''),[$execution->file()->getId()]);
        if(!$row)throw new ConflictHttpException('Saved file evidence is missing.');
        $f=['companyId'=>(int)$row['company_id'],'agencyId'=>(int)$row['bureau_id'],'category'=>$row['category'],'storedName'=>$row['stored_name'],'bytes'=>(int)$row['byte_size'],'digest'=>$row['digest'],'mime'=>$row['mime'],'origin'=>$row['origin'],'actorUserId'=>(int)$row['actor_user_id']];
        $e=$execution->evidence();foreach($e as $key=>$value)if(($f[$key]??null)!==$value)throw new ConflictHttpException('Saved file evidence requires reconciliation.');
        if($f['companyId']!==$companyId||$f['category']!==$data['category'])throw new ConflictHttpException('Saved file scope requires reconciliation.');return $execution->data();
    }
    private function reviewed(array $candidate,array $data): void
    {
        $proposal=$candidate['proposal'];
        if($proposal['status']==='blocked')throw new ConflictHttpException('Backfill source is blocked; reload its preview.');
        if($proposal['status']==='requires_ownership_review'&&!$data['acceptCurrentAttribution'])throw new UnprocessableEntityHttpException('Explicitly accept current attribution without claiming historical ownership.');
        if(!hash_equals($proposal['reviewFingerprint'],$data['reviewFingerprint']))throw new ConflictHttpException('Backfill source or bytes changed; review a fresh preview.');
    }
    private function lockSource(array $candidate,int $companyId): Bureau
    {
        $db=$this->em->getConnection();$row=$candidate['row'];$source=$candidate['source'];$agencyId=(int)$row['declared_agency'];
        $agency=$db->fetchAssociative('SELECT id,company_id FROM bureau WHERE id=? FOR UPDATE',[$agencyId]);
        if(!$agency||(int)$agency['company_id']!==$companyId)throw new ConflictHttpException('Source agency changed; reload the preview.');
        $parent=$db->fetchAssociative('SELECT id,bureau_id FROM '.$source['parentTable'].' WHERE id=? FOR UPDATE',[(int)$row['parent_id']]);
        if(!$parent||(int)$parent['bureau_id']!==$agencyId)throw new ConflictHttpException('Source parent changed; reload the preview.');
        $leaf=$db->fetchAssociative('SELECT '.$source['parentKey'].' AS parent_id FROM '.$source['documentTable'].' WHERE id=? FOR UPDATE',[(int)$row['id']]);
        if(!$leaf||(int)$leaf['parent_id']!==(int)$row['parent_id'])throw new ConflictHttpException('Source reference changed; reload the preview.');
        return $this->em->getReference(Bureau::class,$agencyId);
    }
    public function platform(Utilisateur $user,int $companyId,Request $request): array
    {
        $company=$this->access->platform($user,$companyId);$data=$this->input($request);
        if($old=$this->existing($company,$data['requestKey'])){$this->access->platform($user,$companyId,$this->em->getConnection()->isTransactionActive());return $this->saved($old,$data,$companyId);}
        $candidate=$this->preview->executionCandidate($companyId,$data['category'],$data['sourceId']);$this->reviewed($candidate,$data);
        return $this->em->wrapInTransaction(function()use($user,$companyId,$company,$data,$candidate):array{
            $this->access->platform($user,$companyId,true);$agency=$this->lockSource($candidate,$companyId);
            // Same source-before-global-policy lock order as native document uploads.
            // Current execution/key reads follow this mutex, avoiding missing-key gap locks before it.
            $this->limits->effective($company,true);
            if($old=$this->existing($company,$data['requestKey'],true))return $this->saved($old,$data,$companyId);
            $current=$this->preview->executionCandidate($companyId,$data['category'],$data['sourceId'],true);$this->reviewed($current,$data);
            $native=$current['native'];$origin=$current['source']['original']?'backfill_saved_document_scope':'backfill_current_registration';
            $file=$this->registry->record($company,$agency,$data['category'],$current['row']['stored_name'],$user->getId(),['size'=>$native['bytes'],'digest'=>$native['digest'],'mime'=>$native['mime']],$origin);
            $this->em->flush();$execution=new PrivateFileBackfill($company,$file,$data,$user->getId());$this->em->persist($execution);$this->em->flush();
            $this->activity->logCreate('PrivateFileBackfill',$execution->getId(),$execution->data(),$agency);return $execution->data();
        });
    }
}
