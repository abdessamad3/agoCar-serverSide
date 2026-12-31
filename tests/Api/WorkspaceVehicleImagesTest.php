<?php
declare(strict_types=1);
namespace App\Tests\Api;
use App\Entity\{ActivityLog,Utilisateur};
use App\Service\{CompanyFileUsage,WorkspaceVehicleImages};
use App\Tests\Support\WorkspaceFixtures;
use PHPUnit\Framework\Attributes\DataProvider;
use Symfony\Component\HttpFoundation\{BinaryFileResponse,Request};
use Symfony\Component\HttpFoundation\File\UploadedFile;

final class WorkspaceVehicleImagesTest extends ApiTestCase
{
    use WorkspaceFixtures;
    private array $temporary=[];
    private function directory(): string{return dirname(__DIR__,2).'/var/test-vehicle-images';}
    protected function tearDown(): void
    {
        if(is_dir($this->directory()))foreach(glob($this->directory().'/*')?:[] as $path)if(is_file($path)||is_link($path))unlink($path);foreach($this->temporary as $path)if(is_file($path))unlink($path);parent::tearDown();
    }
    private function scope(bool $grant=true,bool $owner=false): array
    {
        $company=$this->company('Fleet images');$agency=$this->agency($company,'Local');$other=$this->agency($company,'Second');$foreign=$this->agency($this->company('Foreign'),'Foreign');$user=$this->makeUser('fleet-images@test.local',['ROLE_USER'],$foreign);$member=$this->member($company,$user,$owner);$assignment=$this->assign($member,$agency,['employee']);$this->assign($member,$other,['employee']);$vehicle=$this->makeVoiture($agency,'PRIVATE-FLEET-CAR');$second=$this->makeVoiture($agency,'PRIVATE-SECOND-CAR');$this->em->flush();if($grant){$assignment->setAllowedPermissions(['vehicle.image_upload']);$this->em->flush();}$this->authenticate($this->token($user));$this->httpClient->setServerParameter('HTTP_X_COMPANY_ID',(string)$company->getId());$this->httpClient->setServerParameter('HTTP_X_AGENCY_ID',(string)$agency->getId());$url='/api/workspaces/vehicles/'.$vehicle->getId().'/images';return compact('company','agency','other','foreign','user','member','assignment','vehicle','second','url');
    }
    private function bytes(string $extension='png'): string{return file_get_contents(dirname(__DIR__).'/Fixtures/raster/sample.'.$extension);}
    private function file(?string $bytes=null,string $name='fleet-original.png'): UploadedFile
    {
        $path=tempnam(dirname(__DIR__,2).'/var','fleet-image-');$this->temporary[]=$path;file_put_contents($path,$bytes??$this->bytes());return new UploadedFile($path,$name,null,null,true);
    }
    private function upload(array $s,array $extra=[],?UploadedFile $file=null): void{$this->httpClient->request('POST',$s['url'],array_replace(['requestKey'=>'private-fleet-image','reason'=>'Vehicle gallery'],$extra),['file'=>$file??$this->file()]);}
    private function body(): array{return json_decode($this->httpClient->getResponse()->getContent(),true);}
    private function image(array $s): array{$this->upload($s);$this->assertResponseIsSuccessful();return $this->body();}
    public static function formats(): iterable{foreach(['png','jpg','webp','heic'] as $extension)yield [$extension];}
    #[DataProvider('formats')]
    public function testFleetOriginalDisplayAndAccountingAreProtectedWithoutChangingVehicleOrMoney(string $extension): void
    {
        $s=$this->scope();$admin=$this->makeUser('fleet-usage-platform@test.local',['ROLE_PLATFORM_ADMIN'],$s['foreign']);$before=$this->db()->fetchAssociative('SELECT * FROM voiture WHERE id=?',[$s['vehicle']->getId()]);$bytes=$this->bytes($extension);$this->upload($s,[],$this->file($bytes,'fleet-original.'.$extension));$this->assertResponseIsSuccessful();$doc=$this->body();$this->assertArrayHasKey('displayImage',$doc);$this->assertSame(24,$doc['displayImage']['width']);$this->assertSame(16,$doc['displayImage']['height']);
        $this->httpClient->request('GET',$doc['url']);$this->assertResponseIsSuccessful();$response=$this->httpClient->getResponse();$this->assertInstanceOf(BinaryFileResponse::class,$response);$this->assertSame($bytes,file_get_contents($response->getFile()->getPathname()));$this->assertSame(0600,fileperms($response->getFile()->getPathname())&0777);$this->assertTrue($response->headers->hasCacheControlDirective('no-store'));
        $this->httpClient->request('GET',$doc['displayImage']['url']);$this->assertResponseIsSuccessful();$this->assertSame('image/webp',$this->httpClient->getResponse()->headers->get('Content-Type'));$this->assertSame('nosniff',$this->httpClient->getResponse()->headers->get('X-Content-Type-Options'));$this->assertSame('Authorization, X-Company-ID, X-Agency-ID',$this->httpClient->getResponse()->headers->get('Vary'));
        $this->httpClient->request('GET',$s['url'].'?limit=1');$this->assertResponseIsSuccessful();$this->assertSame([$doc],$this->body()['items']);$this->assertSame(1,$this->body()['total']);$this->assertSame($before,$this->db()->fetchAssociative('SELECT * FROM voiture WHERE id=?',[$s['vehicle']->getId()]));foreach(['financial_account_entry','depense','paiement','vehicle_bank_payment'] as $table)$this->assertSame(0,(int)$this->db()->fetchOne('SELECT COUNT(*) FROM '.$table));
        $usage=self::getContainer()->get(CompanyFileUsage::class)->platform($admin,$s['company']->getId());$count=(int)$this->db()->fetchOne('SELECT COUNT(*) FROM stored_private_file');$total=(int)$this->db()->fetchOne('SELECT SUM(byte_size) FROM stored_private_file');$this->assertSame(strlen($bytes)+($count===2?$doc['displayImage']['size']:0),$total);$this->assertSame($total,$usage['totals']['usedBytes']);$this->assertSame($total,$usage['registry']['recordedBytes']);$this->assertSame($count,$usage['totals']['uniqueFiles']);$this->assertStringNotContainsString('storedName',json_encode($doc));$this->assertStringNotContainsString('digest',json_encode($doc));
    }
    public static function owners(): iterable{yield [false];yield [true];}
    #[DataProvider('owners')]
    public function testFleetImageUploadRequiresExplicitGrantEvenForOwner(bool $owner): void
    {
        $s=$this->scope(false,$owner);$this->upload($s);$this->assertResponseStatusCodeSame(403);$this->httpClient->request('GET',$s['url']);$this->assertResponseIsSuccessful();$this->assertSame([],$this->body()['items']);$this->db()->update('agency_membership',['allowed_permissions'=>'["vehicle.image_upload"]'],['id'=>$s['assignment']->getId()]);$doc=$this->image($s);$this->db()->update('agency_membership',['denied_permissions'=>'["vehicle.view"]'],['id'=>$s['assignment']->getId()]);foreach([$doc['url'],$doc['displayImage']['url'],$s['url']] as $url){$this->httpClient->request('GET',$url);$this->assertResponseStatusCodeSame(403);}$this->upload($s);$this->assertResponseStatusCodeSame(403);
    }
    public function testFleetImageRetryIgnoresLowerLimitAndDoesNotDuplicateEitherFileOrAudit(): void
    {
        $s=$this->scope();$doc=$this->image($s);$files=glob($this->directory().'/*');$audit=(int)$this->db()->fetchOne('SELECT COUNT(*) FROM activity_log');$this->db()->executeStatement("UPDATE upload_limit_policy SET max_image_bytes=1,version=version+1 WHERE scope_key='platform'");$this->assertSame($doc,$this->image($s));$this->assertSame($files,glob($this->directory().'/*'));$this->assertSame($audit,(int)$this->db()->fetchOne('SELECT COUNT(*) FROM activity_log'));$this->upload($s,['requestKey'=>'new-after-image-limit']);$this->assertResponseStatusCodeSame(413);$this->assertSame(1,(int)$this->db()->fetchOne('SELECT COUNT(*) FROM vehicle_image_record'));
    }
    public function testFleetImageKeysAndSourceIdsCannotBeReusedForDifferentEvidence(): void
    {
        $s=$this->scope();$doc=$this->image($s);$this->upload($s,['reason'=>'Changed note']);$this->assertResponseStatusCodeSame(409);$other=array_replace($s,['url'=>'/api/workspaces/vehicles/'.$s['second']->getId().'/images']);$this->upload($other);$this->assertResponseStatusCodeSame(409);$this->httpClient->request('GET',$other['url'].'/'.$doc['id'].'/download');$this->assertResponseStatusCodeSame(404);$this->assertSame(1,(int)$this->db()->fetchOne('SELECT COUNT(*) FROM vehicle_image_record'));
    }
    public function testFleetImagesFollowVehicleWithinCompanyButKeepOriginalAllocationAgency(): void
    {
        $s=$this->scope();$doc=$this->image($s);$this->db()->update('voiture',['bureau_id'=>$s['other']->getId()],['id'=>$s['vehicle']->getId()]);$this->httpClient->request('GET',$doc['url']);$this->assertResponseStatusCodeSame(404);$this->httpClient->setServerParameter('HTTP_X_AGENCY_ID',(string)$s['other']->getId());$this->httpClient->request('GET',$doc['displayImage']['url']);$this->assertResponseIsSuccessful();$this->httpClient->request('GET',$s['url']);$this->assertResponseIsSuccessful();$this->assertSame([$doc],$this->body()['items']);$this->assertSame([$s['agency']->getId()],array_map('intval',$this->db()->fetchFirstColumn('SELECT DISTINCT bureau_id FROM stored_private_file')));
    }
    public function testFleetImagesNeverCrossCompanyWithTransferredVehicle(): void
    {
        $s=$this->scope();$doc=$this->image($s);$em=self::getContainer()->get('doctrine')->getManager();$this->em=$em;$member=$this->member($em->find(\App\Entity\Company::class,$s['foreign']->getCompany()->getId()),$em->find(Utilisateur::class,$s['user']->getId()));$this->assign($member,$em->find(\App\Entity\Bureau::class,$s['foreign']->getId()),['employee']);$em->flush();$this->db()->update('voiture',['bureau_id'=>$s['foreign']->getId()],['id'=>$s['vehicle']->getId()]);$this->httpClient->setServerParameter('HTTP_X_COMPANY_ID',(string)$s['foreign']->getCompany()->getId());$this->httpClient->setServerParameter('HTTP_X_AGENCY_ID',(string)$s['foreign']->getId());$this->httpClient->request('GET',$s['url']);$this->assertResponseIsSuccessful();$this->assertSame([],$this->body()['items']);foreach([$doc['url'],$doc['displayImage']['url']] as $url){$this->httpClient->request('GET',$url);$this->assertResponseStatusCodeSame(404);}$this->assertSame([$s['company']->getId()],array_map('intval',$this->db()->fetchFirstColumn('SELECT DISTINCT company_id FROM stored_private_file')));
    }
    public function testFleetImageArchiveBlocksNormalAccessWithoutDeletingRetainedBytes(): void
    {
        $s=$this->scope();$doc=$this->image($s);$files=glob($this->directory().'/*');$this->db()->update('voiture',['deleted_at'=>gmdate('Y-m-d H:i:s')],['id'=>$s['vehicle']->getId()]);foreach([$s['url'],$doc['url'],$doc['displayImage']['url']] as $url){$this->httpClient->request('GET',$url);$this->assertResponseStatusCodeSame(404);}$this->upload($s);$this->assertResponseStatusCodeSame(404);$this->assertSame($files,glob($this->directory().'/*'));$this->assertSame(1,(int)$this->db()->fetchOne('SELECT COUNT(*) FROM vehicle_image_record'));
    }
    public function testFleetImageAuditFailureRollsBackFilesAndEvidence(): void
    {
        $s=$this->scope();$em=self::getContainer()->get('doctrine')->getManager();$em->getEventManager()->addEventListener(['onFlush'],new class{public function onFlush(\Doctrine\ORM\Event\OnFlushEventArgs $event):void{foreach($event->getObjectManager()->getUnitOfWork()->getScheduledEntityInsertions() as $row)if($row instanceof ActivityLog&&$row->getEntityType()==='VehicleImageRecord')throw new \RuntimeException('Fleet image audit unavailable');}});$request=Request::create('/images','POST',['requestKey'=>'failed-fleet-image'],[],['file'=>$this->file()],['HTTP_X_COMPANY_ID'=>$s['company']->getId(),'HTTP_X_AGENCY_ID'=>$s['agency']->getId()]);try{self::getContainer()->get(WorkspaceVehicleImages::class)->upload($em->find(Utilisateur::class,$s['user']->getId()),$request,$s['vehicle']->getId());$this->fail('Image audit ignored');}catch(\RuntimeException $error){$this->assertSame('Fleet image audit unavailable',$error->getMessage());}$this->assertSame([],glob($this->directory().'/*')?:[]);foreach(['vehicle_image_record','private_image_display','stored_private_file'] as $table)$this->assertSame(0,(int)$this->db()->fetchOne('SELECT COUNT(*) FROM '.$table));
    }
    public static function badFiles(): iterable{yield ['empty',400];yield ['pdf',415];yield ['svg',415];yield ['broken',422];}
    #[DataProvider('badFiles')]
    public function testInvalidFleetImageLeavesNoFilesOrEvidence(string $kind,int $status): void
    {
        $s=$this->scope();$bytes=match($kind){'empty'=>'','pdf'=>"%PDF-1.4\n%%EOF",'svg'=>'<svg xmlns="http://www.w3.org/2000/svg"/>','broken'=>substr($this->bytes(),0,33)};$this->upload($s,[],$this->file($bytes));$this->assertResponseStatusCodeSame($status);$this->assertSame([],glob($this->directory().'/*')?:[]);$this->assertSame(0,(int)$this->db()->fetchOne('SELECT COUNT(*) FROM stored_private_file'));
    }
    public static function tampering(): iterable{yield ['original'];yield ['display'];yield ['pointer'];}
    #[DataProvider('tampering')]
    public function testFleetImageChangedBytesOrRegistryPointerNeverServeAnotherView(string $kind): void
    {
        $s=$this->scope();$doc=$this->image($s);$original=(int)$this->db()->fetchOne('SELECT original_id FROM vehicle_image_record WHERE id=?',[$doc['id']]);
        if($kind==='pointer'){
            $this->upload($s,['requestKey'=>'other-fleet-image-source']);$this->assertResponseIsSuccessful();$other=$this->body();$pointer=(int)$this->db()->fetchOne('SELECT original_id FROM vehicle_image_record WHERE id=?',[$other['id']]);$this->db()->update('vehicle_image_record',['original_id'=>$pointer],['id'=>$doc['id']]);
        }else{
            $target=$kind==='original'?$original:(int)$this->db()->fetchOne('SELECT display_id FROM private_image_display WHERE original_id=?',[$original]);$name=$this->db()->fetchOne('SELECT stored_name FROM stored_private_file WHERE id=?',[$target]);file_put_contents($this->directory().'/'.$name,'changed',FILE_APPEND);
        }
        $url=$kind==='display'?$doc['displayImage']['url']:$doc['url'];$this->httpClient->request('GET',$url);$this->assertResponseStatusCodeSame(409);
        if($kind!=='pointer'){$this->httpClient->request('GET',$kind==='display'?$doc['url']:$doc['displayImage']['url']);$this->assertResponseIsSuccessful();}
    }
    public function testFleetImageVariantsPaginationAndDowngradeAreBounded(): void
    {
        $s=$this->scope();$doc=$this->image($s);foreach(['variant=unknown','path=/etc/passwd','variant[]=display'] as $query){$this->httpClient->request('GET',$doc['url'].'?'.$query);$this->assertResponseStatusCodeSame(400);}foreach(['limit=51','page=0','unknown=1'] as $query){$this->httpClient->request('GET',$s['url'].'?'.$query);$this->assertResponseStatusCodeSame(422);}require_once dirname(__DIR__,2).'/src/Migrations/Version20261231000708.php';$migration=new \DoctrineMigrations\Version20261231000708($this->db(),new \Psr\Log\NullLogger());$this->expectException(\Doctrine\Migrations\Exception\AbortMigration::class);$migration->down(new \Doctrine\DBAL\Schema\Schema());
    }
}
