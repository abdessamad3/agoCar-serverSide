<?php
declare(strict_types=1);
namespace App\Service;
use App\Entity\{Company,Utilisateur};
use App\Security\Workspace\WorkspaceRequestContext;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpKernel\Exception\{AccessDeniedHttpException,NotFoundHttpException};
final class CompanyFileUsage
{
    private const QUERIES=[
        'legacy_damage_photos'=>"SELECT d.id,d.photo AS stored_name,NULL AS expected_size,CASE WHEN (bv.company_id IS NULL OR bv.company_id=COALESCE(bv.company_id,COALESCE(bd.company_id,vbd.company_id),COALESCE(br.company_id,vbr.company_id))) AND (COALESCE(bd.company_id,vbd.company_id) IS NULL OR COALESCE(bd.company_id,vbd.company_id)=COALESCE(bv.company_id,COALESCE(bd.company_id,vbd.company_id),COALESCE(br.company_id,vbr.company_id))) AND (COALESCE(br.company_id,vbr.company_id) IS NULL OR COALESCE(br.company_id,vbr.company_id)=COALESCE(bv.company_id,COALESCE(bd.company_id,vbd.company_id),COALESCE(br.company_id,vbr.company_id))) THEN COALESCE(bv.company_id,COALESCE(bd.company_id,vbd.company_id),COALESCE(br.company_id,vbr.company_id)) ELSE NULL END AS source_company,COALESCE(v.bureau_id,rd.bureau_id,vd.bureau_id,rr.bureau_id,vr.bureau_id) AS source_agency,COALESCE(bv.company_id,COALESCE(bd.company_id,vbd.company_id),COALESCE(br.company_id,vbr.company_id)) AS declared_company,COALESCE(v.bureau_id,rd.bureau_id,vd.bureau_id,rr.bureau_id,vr.bureau_id) AS declared_agency,(v.deleted_at IS NOT NULL OR vd.deleted_at IS NOT NULL OR vr.deleted_at IS NOT NULL OR rd.deleted_at IS NOT NULL OR rr.deleted_at IS NOT NULL) AS archived FROM damage d LEFT JOIN voiture v ON v.id=d.voiture_id LEFT JOIN bureau bv ON bv.id=v.bureau_id LEFT JOIN vehicle_delivery dl ON dl.id=d.vehicle_delivery_id LEFT JOIN reservation rd ON rd.id=dl.reservation_id LEFT JOIN bureau bd ON bd.id=rd.bureau_id LEFT JOIN voiture vd ON vd.id=rd.voiture_id LEFT JOIN bureau vbd ON vbd.id=vd.bureau_id LEFT JOIN vehicle_return_inspection ri ON ri.id=d.return_inspection_id LEFT JOIN reservation rr ON rr.id=ri.reservation_id LEFT JOIN bureau br ON br.id=rr.bureau_id LEFT JOIN voiture vr ON vr.id=rr.voiture_id LEFT JOIN bureau vbr ON vbr.id=vr.bureau_id WHERE ? IN (bv.company_id,COALESCE(bd.company_id,vbd.company_id),COALESCE(br.company_id,vbr.company_id)) AND d.photo IS NOT NULL AND d.photo<>''",
        'legacy_return_photos'=>"SELECT d.id,d.photos AS stored_names,NULL AS stored_name,NULL AS expected_size,COALESCE(rb.company_id,vb.company_id) AS source_company,COALESCE(r.bureau_id,v.bureau_id) AS source_agency,COALESCE(rb.company_id,vb.company_id) AS declared_company,COALESCE(r.bureau_id,v.bureau_id) AS declared_agency,(r.deleted_at IS NOT NULL OR v.deleted_at IS NOT NULL) AS archived FROM vehicle_return_inspection d JOIN reservation r ON r.id=d.reservation_id JOIN voiture v ON v.id=r.voiture_id JOIN bureau vb ON vb.id=v.bureau_id LEFT JOIN bureau rb ON rb.id=r.bureau_id WHERE COALESCE(rb.company_id,vb.company_id)=? AND d.photos IS NOT NULL",
        'legacy_credit_documents'=>"SELECT d.id,d.file_path AS stored_name,NULL AS expected_size,b.company_id AS source_company,v.bureau_id AS source_agency,b.company_id AS declared_company,v.bureau_id AS declared_agency,(v.deleted_at IS NOT NULL) AS archived FROM vehicle_credit_document d JOIN vehicle_credit c ON c.id=d.vehicle_credit_id JOIN voiture v ON v.id=c.voiture_id JOIN bureau b ON b.id=v.bureau_id WHERE b.company_id=? AND d.file_path IS NOT NULL AND d.file_path<>''",
        'legacy_credit_receipts'=>"SELECT d.id,d.file_path AS stored_name,NULL AS expected_size,b.company_id AS source_company,v.bureau_id AS source_agency,b.company_id AS declared_company,v.bureau_id AS declared_agency,(v.deleted_at IS NOT NULL) AS archived FROM payment_attachment d JOIN vehicle_credit_payment p ON p.id=d.payment_id JOIN vehicle_credit c ON c.id=p.vehicle_credit_id JOIN voiture v ON v.id=c.voiture_id JOIN bureau b ON b.id=v.bureau_id WHERE b.company_id=? AND d.file_path IS NOT NULL AND d.file_path<>''",
        'legacy_technical_documents'=>"SELECT d.id,d.file_path AS stored_name,NULL AS expected_size,CASE WHEN b.company_id IS NULL OR vb.company_id=b.company_id THEN vb.company_id ELSE NULL END AS source_company,COALESCE(e.bureau_id,v.bureau_id) AS source_agency,COALESCE(b.company_id,vb.company_id) AS declared_company,COALESCE(e.bureau_id,v.bureau_id) AS declared_agency,(d.deleted_at IS NOT NULL OR e.deleted_at IS NOT NULL OR v.deleted_at IS NOT NULL) AS archived FROM suivi_technique d JOIN voiture v ON v.id=d.voiture_id JOIN bureau vb ON vb.id=v.bureau_id LEFT JOIN depense e ON e.id=d.depense_id LEFT JOIN bureau b ON b.id=e.bureau_id WHERE COALESCE(b.company_id,vb.company_id)=? AND d.file_path IS NOT NULL AND d.file_path<>''",
        'legacy_oil_document'=>"SELECT d.id,d.file_path AS stored_name,NULL AS expected_size,b.company_id AS source_company,e.bureau_id AS source_agency,b.company_id AS declared_company,e.bureau_id AS declared_agency,(d.deleted_at IS NOT NULL OR e.deleted_at IS NOT NULL) AS archived FROM vidange d JOIN depense e ON e.id=d.depense_id JOIN bureau b ON b.id=e.bureau_id WHERE b.company_id=? AND d.file_path IS NOT NULL AND d.file_path<>''",
        'legacy_oil_documents'=>"SELECT d.id,d.file_paths AS stored_names,NULL AS stored_name,NULL AS expected_size,b.company_id AS source_company,e.bureau_id AS source_agency,b.company_id AS declared_company,e.bureau_id AS declared_agency,(d.deleted_at IS NOT NULL OR e.deleted_at IS NOT NULL) AS archived FROM vidange d JOIN depense e ON e.id=d.depense_id JOIN bureau b ON b.id=e.bureau_id WHERE b.company_id=?",
        'legacy_repair_documents'=>"SELECT d.id,d.file_paths AS stored_names,NULL AS stored_name,NULL AS expected_size,b.company_id AS source_company,e.bureau_id AS source_agency,b.company_id AS declared_company,e.bureau_id AS declared_agency,(d.deleted_at IS NOT NULL OR e.deleted_at IS NOT NULL) AS archived FROM reparation d JOIN depense e ON e.id=d.depense_id JOIN bureau b ON b.id=e.bureau_id WHERE b.company_id=?",
        'legacy_adblue_documents'=>"SELECT d.id,d.file_paths AS stored_names,NULL AS stored_name,NULL AS expected_size,b.company_id AS source_company,e.bureau_id AS source_agency,b.company_id AS declared_company,e.bureau_id AS declared_agency,(d.deleted_at IS NOT NULL OR e.deleted_at IS NOT NULL) AS archived FROM adblue d JOIN depense e ON e.id=d.depense_id JOIN bureau b ON b.id=e.bureau_id WHERE b.company_id=?",
        'legacy_expense_documents'=>"SELECT d.id,d.justificatif_name AS stored_name,NULL AS expected_size,b.company_id AS source_company,d.bureau_id AS source_agency,b.company_id AS declared_company,d.bureau_id AS declared_agency,(d.deleted_at IS NOT NULL) AS archived FROM depense d JOIN bureau b ON b.id=d.bureau_id WHERE b.company_id=? AND d.justificatif_name IS NOT NULL AND d.justificatif_name<>''",
        'legacy_expense_receipts'=>"SELECT d.id,d.file_path AS stored_name,NULL AS expected_size,b.company_id AS source_company,e.bureau_id AS source_agency,b.company_id AS declared_company,e.bureau_id AS declared_agency,(d.deleted_at IS NOT NULL OR e.deleted_at IS NOT NULL) AS archived FROM paiement_depense d JOIN depense e ON e.id=d.depense_id JOIN bureau b ON b.id=e.bureau_id WHERE b.company_id=? AND d.file_path IS NOT NULL AND d.file_path<>''",
        'legacy_insurance_documents'=>"SELECT d.id,d.file_path AS stored_name,NULL AS expected_size,b.company_id AS source_company,e.bureau_id AS source_agency,b.company_id AS declared_company,e.bureau_id AS declared_agency,(d.deleted_at IS NOT NULL OR d.archived_at IS NOT NULL OR e.deleted_at IS NOT NULL) AS archived FROM assurance d JOIN depense e ON e.id=d.depense_id JOIN bureau b ON b.id=e.bureau_id WHERE b.company_id=? AND d.file_path IS NOT NULL AND d.file_path<>''",
        'legacy_vignette_documents'=>"SELECT d.id,d.file_path AS stored_name,NULL AS expected_size,b.company_id AS source_company,e.bureau_id AS source_agency,b.company_id AS declared_company,e.bureau_id AS declared_agency,(d.deleted_at IS NOT NULL OR e.deleted_at IS NOT NULL) AS archived FROM vignette d JOIN depense e ON e.id=d.depense_id JOIN bureau b ON b.id=e.bureau_id WHERE b.company_id=? AND d.file_path IS NOT NULL AND d.file_path<>''",
        'legacy_vehicle_images'=>"SELECT d.id,d.image_name AS stored_name,NULL AS expected_size,b.company_id AS source_company,d.bureau_id AS source_agency,b.company_id AS declared_company,d.bureau_id AS declared_agency,(d.deleted_at IS NOT NULL) AS archived FROM voiture d JOIN bureau b ON b.id=d.bureau_id WHERE b.company_id=? AND d.image_name IS NOT NULL AND d.image_name<>''",
        'legacy_vehicle_gallery'=>"SELECT d.id,d.image_name AS stored_name,NULL AS expected_size,b.company_id AS source_company,v.bureau_id AS source_agency,b.company_id AS declared_company,v.bureau_id AS declared_agency,(v.deleted_at IS NOT NULL) AS archived FROM voiture_image d JOIN voiture v ON v.id=d.voiture_id JOIN bureau b ON b.id=v.bureau_id WHERE b.company_id=? AND d.image_name IS NOT NULL AND d.image_name<>''",
        'legacy_company_logos'=>"SELECT d.id,d.logo AS stored_name,NULL AS expected_size,d.id AS source_company,0 AS source_agency,d.id AS declared_company,0 AS declared_agency,0 AS archived FROM company d WHERE d.id=? AND d.logo IS NOT NULL AND d.logo<>''",
        'customer_documents'=>'SELECT d.id,d.document_name AS stored_name,NULL AS expected_size,b.company_id AS source_company,c.bureau_id AS source_agency,b.company_id AS declared_company,c.bureau_id AS declared_agency,(d.deleted_at IS NOT NULL OR c.deleted_at IS NOT NULL) AS archived FROM client_document d JOIN client c ON c.id=d.client_id JOIN bureau b ON b.id=c.bureau_id WHERE b.company_id=?',
        'expense_attachments'=>'SELECT d.id,d.stored_name,d.size AS expected_size,b.company_id AS source_company,e.bureau_id AS source_agency,d.company_id AS declared_company,d.bureau_id AS declared_agency,(e.deleted_at IS NOT NULL) AS archived FROM expense_attachment d LEFT JOIN depense e ON e.id=d.expense_id LEFT JOIN bureau b ON b.id=e.bureau_id WHERE d.company_id=?',
        'bank_documents'=>'SELECT d.id,d.stored_name,d.size AS expected_size,f.company_id AS source_company,f.bureau_id AS source_agency,d.company_id AS declared_company,d.bureau_id AS declared_agency,0 AS archived FROM vehicle_bank_document d LEFT JOIN vehicle_bank_financing f ON f.id=d.financing_id WHERE d.company_id=?',
    ];
    public function __construct(private EntityManagerInterface $em,private WorkspaceRequestContext $context,private PrivateStoredFileMeter $meter,private LegacyRegisteredFileMeter $legacy){}
    public function own(Utilisateur $u,Request $r): array
    {
        $a=$this->context->selectedAgency($u,$r);if(!$a->allows('storage.company_usage_view'))throw new AccessDeniedHttpException('Company storage usage authority is required.');return $this->measure($a->membership->getCompany());
    }
    public function platform(Utilisateur $u,int $id): array
    {
        $row=$this->em->getConnection()->fetchAssociative('SELECT actif,roles FROM utilisateur WHERE id=?',[$u->getId()]);$roles=$row?json_decode($row['roles'],true):null;if(!$row||!(bool)$row['actif']||!is_array($roles)||!in_array('ROLE_PLATFORM_ADMIN',$roles,true))throw new AccessDeniedHttpException('Platform administration permission is required.');$company=$this->em->find(Company::class,$id);if(!$company)throw new NotFoundHttpException('Company not found.');return $this->measure($company);
    }
    private function stats(string $category): array
    {
        return ['category'=>$category,'referenceCount'=>0,'archivedReferenceCount'=>0,'uniqueFiles'=>0,'usedBytes'=>0,'missingReferences'=>0,'unsafeReferences'=>0,'unreadableReferences'=>0,'scopeMismatchReferences'=>0,'sizeMismatchReferences'=>0,'emptyReferences'=>0,'configurationIssues'=>($this->legacy->supports($category)?$this->legacy->configured($category):$this->meter->configured($category))?0:1];
    }
    private function listedNames(mixed $raw): array
    {
        if(!is_string($raw)||!str_starts_with(ltrim($raw),'['))return [null];
        try{$names=json_decode($raw,true,512,JSON_THROW_ON_ERROR);}catch(\JsonException){return [null];}
        return is_array($names)&&array_is_list($names)?$names:[null];
    }
    private function addReference(array &$stats,array &$seen,array $row,mixed $name,int $companyId,string $category): void
    {
        ++$stats['referenceCount'];if((bool)$row['archived'])++$stats['archivedReferenceCount'];
        if((int)$row['source_company']!==$companyId||(int)$row['declared_company']!==$companyId||(int)$row['source_agency']!==(int)$row['declared_agency']){++$stats['scopeMismatchReferences'];return;}
        $file=($this->legacy->supports($category)?$this->legacy:$this->meter)->inspect($category,$name);
        $field=match($file['status']){'missing'=>'missingReferences','unsafe'=>'unsafeReferences','unreadable'=>'unreadableReferences',default=>null};
        if($field!==null){++$stats[$field];return;}if($file['status']!=='ok')return;
        if(!$file['readable'])++$stats['unreadableReferences'];if($file['bytes']===0)++$stats['emptyReferences'];
        if($row['expected_size']!==null&&(int)$row['expected_size']!==$file['bytes'])++$stats['sizeMismatchReferences'];
        if(!isset($seen[$file['key']])){$seen[$file['key']]=true;++$stats['uniqueFiles'];$stats['usedBytes']+=$file['bytes'];}
    }
    /** Recorded ownership is distinct from live filesystem/reference inventory. */
    private function registrySummary(int $companyId): array
    {
        $rows=$this->em->getConnection()->fetchAllAssociative('SELECT category,COUNT(*) AS files,SUM(CASE WHEN byte_size>0 THEN byte_size ELSE 0 END) AS bytes,SUM(CASE WHEN byte_size<=0 THEN 1 ELSE 0 END) AS invalid_sizes FROM stored_private_file WHERE company_id=? GROUP BY category ORDER BY category',[$companyId]);
        $categories=[];$files=0;$bytes=0;$invalid=0;
        foreach($rows as $row){$categories[]=['category'=>$row['category'],'files'=>(int)$row['files'],'recordedBytes'=>(int)$row['bytes']];$files+=(int)$row['files'];$bytes+=(int)$row['bytes'];$invalid+=(int)$row['invalid_sizes'];}
        return ['measurement'=>'recorded_private_upload_bytes','scope'=>'original_company_all_agencies','files'=>$files,'recordedBytes'=>$bytes,'categories'=>$categories,'invalidSizeRecords'=>$invalid,
            'coversAllExistingFiles'=>false,'backfillComplete'=>false,'nativeFileChecksPerformed'=>false,'quotaEnforced'=>false,'addedToFilesystemTotal'=>false];
    }
    private function measure(Company $company): array
    {
        return $this->em->getConnection()->transactional(function()use($company):array{
            $this->meter->reset();$this->legacy->reset();$db=$this->em->getConnection();$seen=[];$categories=[];$companyId=$company->getId();
            foreach(self::QUERIES as $category=>$sql){$s=$this->stats($category);$after=0;
                do{$rows=$db->fetchAllAssociative($sql.' AND d.id>? ORDER BY d.id LIMIT 500',[$companyId,$after]);foreach($rows as $row){$after=(int)$row['id'];
                    $names=array_key_exists('stored_names',$row)?$this->listedNames($row['stored_names']):[$row['stored_name']];
                    foreach($names as $name)$this->addReference($s,$seen,$row,$name,$companyId,$category);
                }}while(count($rows)===500);$categories[]=$s;
            }
            $total=['referenceCount'=>0,'archivedReferenceCount'=>0,'uniqueFiles'=>0,'usedBytes'=>0,'missingReferences'=>0,'unsafeReferences'=>0,'unreadableReferences'=>0,'scopeMismatchReferences'=>0,'sizeMismatchReferences'=>0,'emptyReferences'=>0,'configurationIssues'=>0];foreach($categories as $s)foreach($total as $key=>$unused)$total[$key]+=$s[$key];$issues=$total['missingReferences']+$total['unsafeReferences']+$total['unreadableReferences']+$total['scopeMismatchReferences']+$total['sizeMismatchReferences']+$total['emptyReferences']+$total['configurationIssues'];
            return ['companyId'=>$companyId,'scope'=>'registered_private_and_legacy_files_subtotal','measurement'=>'logical_file_bytes','measuredAt'=>(new \DateTimeImmutable('now',new \DateTimeZone('UTC')))->format(DATE_ATOM),'totals'=>$total,'categories'=>$categories,'registry'=>$this->registrySummary($companyId),'completeForRegisteredScope'=>$issues===0,'includesAllUploadedMedia'=>false,'includesLegacyPublicFiles'=>true,'includesEmbeddedDatabaseMedia'=>false,'includesDatabase'=>false,'includesBackups'=>false,'includesUnregisteredFiles'=>false,'quotaEnforced'=>false,'readOnly'=>true];
        });
    }
}
