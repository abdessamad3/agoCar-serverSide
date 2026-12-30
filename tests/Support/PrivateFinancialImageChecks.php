<?php
declare(strict_types=1);
namespace App\Tests\Support;

use App\Entity\ActivityLog;
use PHPUnit\Framework\Attributes\DataProvider;
use Symfony\Component\HttpFoundation\BinaryFileResponse;

/** Shared HTTP contract for private expense/bank image adapters. */
trait PrivateFinancialImageChecks
{
    abstract protected function financialImageDomain(): string;
    private function imageConfig(array $s): array
    {
        return $this->financialImageDomain()==='expense'
            ? ['table'=>'expense_attachment','category'=>'expense_attachments','entity'=>'ExpenseAttachment','permission'=>'expense.attachment_view','list'=>'/api/expenses/'.$s['id'].'/attachments','listKey'=>'data']
            : ['table'=>'vehicle_bank_document','category'=>'bank_documents','entity'=>'VehicleBankDocument','permission'=>'financing.document_view','list'=>'/api/workspaces/vehicle-financing/'.$s['financing']['id'].'/documents','listKey'=>'items'];
    }
    private function imageBytes(string $extension='png'): string{return file_get_contents(dirname(__DIR__).'/Fixtures/raster/sample.'.$extension);}
    private function uploadImage(array $s,string $extension='png',array $extra=[]): array
    {
        $this->upload($s,$extra,$this->file($this->imageBytes($extension),'original.'.$extension));$this->assertResponseIsSuccessful();return $this->body();
    }
    private function financialImageState(): array
    {
        $result=[];foreach(['financial_account_entry','paiement','paiement_depense','depense','vehicle_bank_payment','vehicle_bank_schedule_version'] as $table)$result[$table]=$this->db()->fetchAllAssociative('SELECT * FROM '.$table.' ORDER BY id');return $result;
    }
    public static function financialRasterFormats(): iterable{foreach(['png','jpg','webp','heic'] as $ext)yield [$ext];}
    #[DataProvider('financialRasterFormats')]
    public function testFinancialImagePreservesOriginalAndMoneyWhileProvidingPrivateDisplay(string $extension): void
    {
        $s=$this->scope();$config=$this->imageConfig($s);$before=$this->financialImageState();$doc=$this->uploadImage($s,$extension);$bytes=$this->imageBytes($extension);
        $this->assertArrayHasKey('displayImage',$doc);$this->assertSame('image/webp',$doc['displayImage']['mime']);$this->assertSame(24,$doc['displayImage']['width']);$this->assertSame(16,$doc['displayImage']['height']);
        $this->httpClient->request('GET',$doc['url']);$this->assertResponseIsSuccessful();$this->assertSame($bytes,file_get_contents($this->httpClient->getResponse()->getFile()->getPathname()));
        $this->httpClient->request('GET',$doc['displayImage']['url']);$this->assertResponseIsSuccessful();$response=$this->httpClient->getResponse();$this->assertInstanceOf(BinaryFileResponse::class,$response);$this->assertSame('image/webp',$response->headers->get('Content-Type'));$this->assertSame($doc['displayImage']['size'],filesize($response->getFile()->getPathname()));$this->assertTrue($response->headers->hasCacheControlDirective('no-store'));$this->assertSame('nosniff',$response->headers->get('X-Content-Type-Options'));$this->assertSame('Authorization, X-Company-ID, X-Agency-ID',$response->headers->get('Vary'));$this->assertStringStartsWith('inline;',$response->headers->get('Content-Disposition'));$this->assertSame(0600,fileperms($response->getFile()->getPathname())&0777);
        $this->httpClient->request('GET',$config['list']);$this->assertResponseIsSuccessful();$this->assertSame([$doc],$this->body()[$config['listKey']]);
        $count=(int)$this->db()->fetchOne('SELECT COUNT(*) FROM stored_private_file');$this->assertContains($count,[1,2]);$total=(int)$this->db()->fetchOne('SELECT SUM(byte_size) FROM stored_private_file');$this->assertSame(strlen($bytes)+($count===2?$doc['displayImage']['size']:0),$total);$this->assertCount($count,$this->files());$this->assertSame(1,(int)$this->db()->fetchOne('SELECT COUNT(*) FROM private_image_display'));$this->assertSame([$config['category']],$this->db()->fetchFirstColumn('SELECT DISTINCT category FROM stored_private_file'));$this->assertSame([$s['company']->getId()],array_map('intval',$this->db()->fetchFirstColumn('SELECT DISTINCT company_id FROM stored_private_file')));
        $this->assertSame($before,$this->financialImageState());$this->assertStringNotContainsString($this->stored($doc['id']),json_encode($doc));$this->assertArrayNotHasKey('digest',$doc);
    }
    public function testFinancialImageExactRetrySurvivesLowerLimitWithoutNewDisplayOrAudit(): void
    {
        $s=$this->scope();$config=$this->imageConfig($s);$doc=$this->uploadImage($s);$before=$this->financialImageState();$files=$this->files();$audit=(int)$this->db()->fetchOne('SELECT COUNT(*) FROM activity_log');
        $this->db()->executeStatement("UPDATE upload_limit_policy SET max_image_bytes=1,version=version+1 WHERE scope_key='platform'");
        if($this->financialImageDomain()==='expense')$this->db()->update('depense',['deleted_at'=>gmdate('Y-m-d H:i:s')],['id'=>$s['id']]);
        $this->assertSame($doc,$this->uploadImage($s));$this->assertSame($files,$this->files());$this->assertSame($audit,(int)$this->db()->fetchOne('SELECT COUNT(*) FROM activity_log'));$this->assertSame(1,(int)$this->db()->fetchOne('SELECT COUNT(*) FROM '.$config['table']));$this->assertSame(1,(int)$this->db()->fetchOne('SELECT COUNT(*) FROM private_image_display'));
        $this->upload($s,['requestKey'=>'different-image-after-limit'],$this->file($this->imageBytes(),'original.png'));$this->assertResponseStatusCodeSame($this->financialImageDomain()==='expense'?409:413);$this->assertSame($files,$this->files());
        // Archiving is the only explicit business-row change in this test.
        if($this->financialImageDomain()==='expense')$this->db()->update('depense',['deleted_at'=>null],['id'=>$s['id']]);$this->assertSame($before,$this->financialImageState());
    }
    public function testFinancialImageDisplayRequiresOriginalPermissionAndAgency(): void
    {
        $s=$this->scope();$config=$this->imageConfig($s);$doc=$this->uploadImage($s);
        $this->db()->update('agency_membership',['denied_permissions'=>json_encode([$config['permission']])],['id'=>$s['assignment']->getId()]);foreach([$doc['url'],$doc['displayImage']['url']] as $url){$this->httpClient->request('GET',$url);$this->assertResponseStatusCodeSame(403);}
        $this->db()->update('agency_membership',['allowed_permissions'=>json_encode([$config['permission']])],['membership_id'=>$s['member']->getId(),'bureau_id'=>$s['other']->getId()]);$this->httpClient->setServerParameter('HTTP_X_AGENCY_ID',(string)$s['other']->getId());$this->httpClient->request('GET',$doc['displayImage']['url']);$this->assertResponseStatusCodeSame(404);
        $this->httpClient->setServerParameter('HTTP_AUTHORIZATION','');$this->httpClient->request('GET',$doc['displayImage']['url']);$this->assertResponseStatusCodeSame(403);
    }
    public function testFinancialImageAuditFailureRollsBackOriginalDisplayAndRegistryTogether(): void
    {
        $s=$this->scope();$config=$this->imageConfig($s);$before=$this->financialImageState();$em=self::getContainer()->get('doctrine')->getManager();
        $em->getEventManager()->addEventListener(['onFlush'],new class($config['entity']){public function __construct(private string $entity){}public function onFlush(\Doctrine\ORM\Event\OnFlushEventArgs $event):void{foreach($event->getObjectManager()->getUnitOfWork()->getScheduledEntityInsertions() as $row)if($row instanceof ActivityLog&&$row->getEntityType()===$this->entity)throw new \RuntimeException('Financial image audit unavailable');}});
        $expense=$this->financialImageDomain()==='expense';$params=['requestKey'=>$expense?'expense-image-rollback':'bank-image-rollback','reason'=>'Image rollback proof'];
        $request=\Symfony\Component\HttpFoundation\Request::create('/private-image','POST',$params,[],['file'=>$this->file($this->imageBytes(),'original.png')],['HTTP_X_COMPANY_ID'=>$s['company']->getId(),'HTTP_X_AGENCY_ID'=>$s['agency']->getId()]);
        $service=self::getContainer()->get($expense?\App\Service\WorkspaceExpenseAttachments::class:\App\Service\WorkspaceVehicleBankDocuments::class);$user=$em->find(\App\Entity\Utilisateur::class,$s['user']->getId());
        try{$service->upload($user,$request,$expense?$s['id']:$s['financing']['id']);$this->fail('Financial image audit failure ignored');}catch(\RuntimeException $error){$this->assertSame('Financial image audit unavailable',$error->getMessage());}
        $this->assertSame([],$this->files());foreach([$config['table'],'private_image_display','stored_private_file'] as $table)$this->assertSame(0,(int)$this->db()->fetchOne('SELECT COUNT(*) FROM '.$table));$this->assertSame($before,$this->financialImageState());
    }
    public function testFinancialInvalidRasterAndUnknownVariantsNeverPublishFiles(): void
    {
        $s=$this->scope();$config=$this->imageConfig($s);$this->upload($s,[],$this->file(substr($this->imageBytes(),0,33),'broken.png'));$this->assertResponseStatusCodeSame(422);$this->assertSame([],$this->files());$this->assertSame(0,(int)$this->db()->fetchOne('SELECT COUNT(*) FROM '.$config['table']));
        $this->upload($s);$this->assertResponseIsSuccessful();$doc=$this->body();$this->assertArrayNotHasKey('displayImage',$doc);$this->httpClient->request('GET',$doc['url'].'?variant=display');$this->assertResponseStatusCodeSame(404);foreach(['variant=other','unknown=1','variant[]=display'] as $query){$this->httpClient->request('GET',$doc['url'].'?'.$query);$this->assertResponseStatusCodeSame(400);}
    }
}
