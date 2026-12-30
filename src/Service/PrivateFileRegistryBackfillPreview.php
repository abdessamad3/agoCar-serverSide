<?php

declare(strict_types=1);
namespace App\Service;

use App\Entity\Utilisateur;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpKernel\Exception\UnprocessableEntityHttpException;

/** Preview current private references only. Never claims historical customer ownership. */
final class PrivateFileRegistryBackfillPreview
{
    private const SOURCES = [
        'customer_documents'=>[
            'parentTable'=>'client','documentTable'=>'client_document','parentKey'=>'client_id',
            'fields'=>'d.id,d.client_id AS parent_id,d.document_name AS stored_name,b.company_id AS source_company,c.bureau_id AS source_agency,b.company_id AS declared_company,c.bureau_id AS declared_agency,NULL AS expected_size,NULL AS expected_digest,NULL AS expected_mime,(d.deleted_at IS NOT NULL OR c.deleted_at IS NOT NULL) AS archived',
            'from'=>'client_document d JOIN client c ON c.id=d.client_id JOIN bureau b ON b.id=c.bureau_id',
            'scope'=>'b.company_id=:company','key'=>'d.document_name','basis'=>'current_customer_registration','original'=>false],
        'expense_attachments'=>[
            'parentTable'=>'depense','documentTable'=>'expense_attachment','parentKey'=>'expense_id',
            'fields'=>'d.id,d.expense_id AS parent_id,d.stored_name,b.company_id AS source_company,e.bureau_id AS source_agency,d.company_id AS declared_company,d.bureau_id AS declared_agency,d.size AS expected_size,d.digest AS expected_digest,d.mime AS expected_mime,(e.deleted_at IS NOT NULL) AS archived',
            'from'=>'expense_attachment d LEFT JOIN depense e ON e.id=d.expense_id LEFT JOIN bureau b ON b.id=e.bureau_id',
            'scope'=>'d.company_id=:company','key'=>'d.stored_name','basis'=>'saved_document_scope','original'=>true],
        'bank_documents'=>[
            'parentTable'=>'vehicle_bank_financing','documentTable'=>'vehicle_bank_document','parentKey'=>'financing_id',
            'fields'=>'d.id,d.financing_id AS parent_id,d.stored_name,f.company_id AS source_company,f.bureau_id AS source_agency,d.company_id AS declared_company,d.bureau_id AS declared_agency,d.size AS expected_size,d.digest AS expected_digest,d.mime AS expected_mime,0 AS archived',
            'from'=>'vehicle_bank_document d LEFT JOIN vehicle_bank_financing f ON f.id=d.financing_id',
            'scope'=>'d.company_id=:company','key'=>'d.stored_name','basis'=>'saved_document_scope','original'=>true],
    ];
    public function __construct(private EntityManagerInterface $em,private StorageUsageAccess $access,private PrivateStoredFileMeter $meter) {}
    private function integer(mixed $value,int $minimum,int $maximum): int
    {
        if(!is_string($value)||!preg_match('/\A(?:0|[1-9][0-9]{0,9})\z/',$value)||(int)$value<$minimum||(int)$value>$maximum)throw new UnprocessableEntityHttpException('Invalid backfill preview pagination.');return (int)$value;
    }
    private function native(string $category,mixed $name): array
    {
        $file=$this->meter->inspect($category,$name);
        if($file['status']!=='ok')return ['error'=>$file['status']];
        if(!$file['readable'])return ['error'=>'unreadable'];
        $digest=@hash_file('sha256',$file['key']);$mime=@(new \finfo(FILEINFO_MIME_TYPE))->file($file['key']);
        if(!is_string($digest)||!is_string($mime))return ['error'=>'unreadable'];
        if($file['bytes']<1)return ['error'=>'empty_file'];
        if(!in_array($mime,['application/pdf','image/jpeg','image/png','image/webp'],true))return ['error'=>'unsupported_legacy_mime'];
        return ['bytes'=>$file['bytes'],'digest'=>$digest,'mime'=>$mime];
    }
    private function item(array $row,int $companyId,string $category,array $source,array &$cache): array
    {
        $result=['sourceId'=>(int)$row['id'],'agencyId'=>(int)$row['declared_agency'],'archived'=>(bool)$row['archived'],
            'attributionBasis'=>$source['basis'],'originalOwnershipRecorded'=>$source['original'],'status'=>'blocked'];
        if($row['registry_company']!==null)return $result+['reason'=>(int)$row['registry_company']===$companyId?'already_registered':'registry_ownership_conflict'];
        if((int)$row['source_company']!==$companyId||(int)$row['declared_company']!==$companyId||(int)$row['source_agency']!==(int)$row['declared_agency'])return $result+['reason'=>'scope_mismatch'];
        $key=$category.'|'.($row['stored_name']??'');$file=$cache[$key]??=$this->native($category,$row['stored_name']);
        if(isset($file['error']))return $result+['reason'=>$file['error']];
        if(($row['expected_size']!==null&&(int)$row['expected_size']!==$file['bytes'])||($row['expected_digest']!==null&&!hash_equals($row['expected_digest'],$file['digest']))||($row['expected_mime']!==null&&$row['expected_mime']!==$file['mime']))return $result+['reason'=>'saved_content_mismatch'];
        $proof=['companyId'=>$companyId,'category'=>$category,'sourceId'=>(int)$row['id'],'agencyId'=>(int)$row['declared_agency'],'storedName'=>$row['stored_name'],'bytes'=>$file['bytes'],'digest'=>$file['digest'],'mime'=>$file['mime'],'archived'=>(bool)$row['archived'],'attributionBasis'=>$source['basis']];
        $result['status']=$source['original']?'eligible':'requires_ownership_review';
        return $result+['measuredBytes'=>$file['bytes'],'mime'=>$file['mime'],'reviewFingerprint'=>hash('sha256',json_encode($proof,JSON_THROW_ON_ERROR))];
    }
    /** @internal Re-read by the authorized writer before and after its source locks. */
    public function executionCandidate(int $companyId,string $category,int $sourceId,bool $currentRead=false): array
    {
        $source=self::SOURCES[$category]??null;if(!$source)throw new UnprocessableEntityHttpException('Unsupported private category.');
        $sql='SELECT '.$source['fields'].',rf.company_id AS registry_company FROM '.$source['from'].' LEFT JOIN stored_private_file rf ON rf.category=:category AND rf.stored_name='.$source['key'].' WHERE '.$source['scope'].' AND d.id=:source';
        if($currentRead){if(!$this->em->getConnection()->isTransactionActive())throw new \LogicException('Current backfill reads require source locks and a transaction.');$sql.=' FOR UPDATE';}
        $row=$this->em->getConnection()->fetchAssociative($sql,['company'=>$companyId,'category'=>$category,'source'=>$sourceId]);
        if(!$row)throw new \Symfony\Component\HttpKernel\Exception\NotFoundHttpException('Private source reference not found.');
        $cache=[];$this->meter->reset();$proposal=$this->item($row,$companyId,$category,$source,$cache);$key=$category.'|'.($row['stored_name']??'');
        return ['row'=>$row,'source'=>$source,'proposal'=>$proposal,'native'=>$cache[$key]??null];
    }
    public function platform(Utilisateur $user,int $companyId,Request $request): array
    {
        $company=$this->access->platform($user,$companyId);$query=$request->query->all();$category=$query['category']??null;
        if(!is_string($category)||!isset(self::SOURCES[$category])||array_diff(array_keys($query),['category','after','throughId','limit'])||$request->getContent()!=='')throw new UnprocessableEntityHttpException('Choose one supported private category and bounded preview pagination.');
        $after=$this->integer($query['after']??'0',0,2147483647);$limit=$this->integer($query['limit']??'20',1,50);$source=self::SOURCES[$category];
        return $this->em->getConnection()->transactional(function()use($company,$query,$category,$source,$after,$limit):array{
            $db=$this->em->getConnection();$id=$company->getId();$maximum=(int)$db->fetchOne('SELECT COALESCE(MAX(d.id),0) FROM '.$source['from'].' WHERE '.$source['scope'],['company'=>$id]);$through=$this->integer($query['throughId']??(string)$maximum,0,$maximum);
            if($after>$through)throw new UnprocessableEntityHttpException('Backfill cursor is outside its snapshot.');
            $sql='SELECT '.$source['fields'].',rf.company_id AS registry_company FROM '.$source['from'].' LEFT JOIN stored_private_file rf ON rf.category=:category AND rf.stored_name='.$source['key'].' WHERE '.$source['scope'].' AND (rf.id IS NULL OR rf.company_id<>:registryCompany) AND d.id>:after AND d.id<=:through ORDER BY d.id LIMIT '.($limit+1);
            $rows=$db->fetchAllAssociative($sql,['company'=>$id,'registryCompany'=>$id,'category'=>$category,'after'=>$after,'through'=>$through]);$hasMore=count($rows)>$limit;if($hasMore)array_pop($rows);$cache=[];$items=[];$counts=[];$cursor=$after;$this->meter->reset();
            foreach($rows as $row){$cursor=(int)$row['id'];$item=$this->item($row,$id,$category,$source,$cache);$items[]=$item;$counts[$item['status']]=($counts[$item['status']]??0)+1;}ksort($counts);
            return ['companyId'=>$id,'category'=>$category,'scope'=>'unregistered_private_references_only','items'=>$items,'counts'=>$counts,'after'=>$after,'throughId'=>$through,'currentSourceMaxId'=>$maximum,'limit'=>$limit,'nextAfter'=>$hasMore?$cursor:null,'hasMore'=>$hasMore,
                'wholeCategorySnapshotCoveredByThisResponse'=>$after===0&&!$hasMore,'newerSourceRecordsExcluded'=>$maximum>$through,
                'readOnly'=>true,'changesApplied'=>false,'automaticRegistration'=>false,'historicalOwnershipReconstructed'=>false,'coversAllUploadedMedia'=>false];
        });
    }
}
