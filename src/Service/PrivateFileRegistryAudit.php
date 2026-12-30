<?php

declare(strict_types=1);
namespace App\Service;

use App\Entity\Utilisateur;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpKernel\Exception\UnprocessableEntityHttpException;

/** Read-only native checks in bounded pages; never repairs/releases recorded allocations. */
final class PrivateFileRegistryAudit
{
    public function __construct(private EntityManagerInterface $em,private StorageUsageAccess $access,private PrivateStoredFileMeter $meter) {}
    private function integer(mixed $value,int $minimum,int $maximum): int
    {
        if(!is_string($value)||!preg_match('/\A(?:0|[1-9][0-9]{0,9})\z/',$value)||(int)$value<$minimum||(int)$value>$maximum)throw new UnprocessableEntityHttpException('Invalid registry audit pagination.');return (int)$value;
    }
    private function finding(array $row): string
    {
        $file=$this->meter->inspect($row['category'],$row['stored_name']);
        if($file['status']!=='ok')return $file['status'];
        if(!$file['readable'])return 'unreadable';
        if($file['bytes']<1||$file['bytes']!==(int)$row['byte_size'])return 'size_mismatch';
        $digest=@hash_file('sha256',$file['key']);if(!is_string($digest))return 'unreadable';
        if(!hash_equals($row['digest'],$digest))return 'digest_mismatch';
        $mime=@(new \finfo(FILEINFO_MIME_TYPE))->file($file['key']);
        if(!is_string($mime))return 'unreadable';
        return $mime===$row['mime']?'verified':'mime_mismatch';
    }
    public function platform(Utilisateur $user,int $companyId,Request $request): array
    {
        $company=$this->access->platform($user,$companyId);
        $query=$request->query->all();
        if(array_diff(array_keys($query),['after','throughId','limit'])||$request->getContent()!=='')throw new UnprocessableEntityHttpException('Only registry audit pagination may be supplied.');
        $after=$this->integer($query['after']??'0',0,2147483647);$limit=$this->integer($query['limit']??'20',1,50);
        return $this->em->getConnection()->transactional(function()use($company,$query,$after,$limit):array{
            $db=$this->em->getConnection();$id=$company->getId();$maximum=(int)$db->fetchOne('SELECT COALESCE(MAX(id),0) FROM stored_private_file WHERE company_id=?',[$id]);
            $through=$this->integer($query['throughId']??(string)$maximum,0,$maximum);
            if($after>$through)throw new UnprocessableEntityHttpException('Registry audit cursor is outside its snapshot.');
            $rows=$db->fetchAllAssociative('SELECT id,category,stored_name,byte_size,digest,mime FROM stored_private_file WHERE company_id=? AND id>? AND id<=? ORDER BY id LIMIT '.($limit+1),[$id,$after,$through]);
            $hasMore=count($rows)>$limit;if($hasMore)array_pop($rows);$this->meter->reset();$counts=[];$findings=[];$cursor=$after;$recordedBytes=0;
            foreach($rows as $row){$cursor=(int)$row['id'];$kind=$this->finding($row);$counts[$kind]=($counts[$kind]??0)+1;$recordedBytes+=max(0,(int)$row['byte_size']);if($kind!=='verified')$findings[]=['fileId'=>$cursor,'kind'=>$kind];}
            ksort($counts);
            return ['companyId'=>$id,'scope'=>'registered_private_files_only','readOnly'=>true,'changesApplied'=>false,
                'throughId'=>$through,'currentMaxId'=>$maximum,'after'=>$after,'nextAfter'=>$hasMore?$cursor:null,'limit'=>$limit,'hasMore'=>$hasMore,
                'inspectedFiles'=>count($rows),'recordedBytesInPage'=>$recordedBytes,'counts'=>$counts,'findings'=>$findings,
                'wholeSnapshotCoveredByThisResponse'=>$after===0&&!$hasMore,'newerRecordsExcluded'=>$maximum>$through,
                'allRegisteredFilesInPageVerified'=>count($findings)===0,'coversAllUploadedMedia'=>false,'quotaReleasedBytes'=>0,
                'measuredAt'=>(new \DateTimeImmutable('now',new \DateTimeZone('UTC')))->format(DATE_ATOM)];
        });
    }
}
