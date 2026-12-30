<?php
declare(strict_types=1);
namespace App\Tests\Api;
use App\Entity\{ActivityLog,Company,Utilisateur};
use App\Service\UploadLimits;
use App\Tests\Support\WorkspaceFixtures;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpKernel\Exception\HttpException;
final class UploadLimitsTest extends ApiTestCase
{
    use WorkspaceFixtures;
    private function scope(): array
    {
        $company=$this->company('Upload limits');$other=$this->company('Other upload limits');$agency=$this->agency($company,'Local');$foreign=$this->agency($other,'Other');$owner=$this->makeUser('upload-owner@test.local',['ROLE_USER'],$agency);$member=$this->member($company,$owner,true);$this->assign($member,$agency,['manager']);$admin=$this->makeUser('upload-platform@test.local',['ROLE_PLATFORM_ADMIN'],$foreign);$this->em->flush();$this->login($admin);return compact('company','other','agency','foreign','owner','member','admin');
    }
    private function login(Utilisateur $u): void{$this->authenticate($this->token($u));}
    private function body(): array{return json_decode($this->httpClient->getResponse()->getContent(),true);}
    private function path(?int $id): string{return $id===null?'/api/platform/upload-limits':'/api/platform/companies/'.$id.'/upload-limits';}
    private function update(?int $company,int $version,?int $image,?int $pdf): void{$this->httpClient->request('PUT',$this->path($company),server:['CONTENT_TYPE'=>'application/json'],content:json_encode(['expectedVersion'=>$version,'maxImageBytes'=>$image,'maxPdfBytes'=>$pdf,'reason'=>'Platform reviewed upload capacity']));}
    public function testApprovedDefaultsAreTenMbImagesTwentyMbPdfAndCompanySettingsAreScoped(): void
    {
        $s=$this->scope();$this->httpClient->request('GET',$this->path(null));$this->assertResponseIsSuccessful();$b=$this->body();$this->assertSame(0,$b['policy']['version']);$this->assertSame(10*1048576,$b['effective']['maxImageBytes']);$this->assertSame(20*1048576,$b['effective']['maxPdfBytes']);$this->assertGreaterThanOrEqual(20*1048576,$b['transportMaximumBytes']);$this->login($s['owner']);$this->httpClient->setServerParameter('HTTP_X_COMPANY_ID',(string)$s['company']->getId());$this->httpClient->setServerParameter('HTTP_X_AGENCY_ID',(string)$s['agency']->getId());$this->httpClient->request('GET','/api/workspaces/upload-limits');$this->assertResponseIsSuccessful();$this->assertSame(['maxImageBytes'=>10*1048576,'maxPdfBytes'=>20*1048576],$this->body());$this->httpClient->setServerParameter('HTTP_X_COMPANY_ID',(string)$s['other']->getId());$this->httpClient->setServerParameter('HTTP_X_AGENCY_ID',(string)$s['foreign']->getId());$this->httpClient->request('GET','/api/workspaces/upload-limits');$this->assertResponseStatusCodeSame(404);
    }
    public function testPlatformDefaultsAndCompanyOverridesInheritResetAndRejectStaleChanges(): void
    {
        $s=$this->scope();$this->update(null,0,1048576,2*1048576);$this->assertResponseIsSuccessful();$this->assertSame(1,$this->body()['policy']['version']);$this->update($s['company']->getId(),0,null,3*1048576);$this->assertResponseIsSuccessful();$this->assertSame(1048576,$this->body()['effective']['maxImageBytes']);$this->assertSame(3*1048576,$this->body()['effective']['maxPdfBytes']);$this->httpClient->request('GET',$this->path($s['other']->getId()));$this->assertResponseIsSuccessful();$this->assertSame(2*1048576,$this->body()['effective']['maxPdfBytes']);$this->update(null,1,4*1048576,5*1048576);$this->assertResponseIsSuccessful();$this->httpClient->request('GET',$this->path($s['company']->getId()));$this->assertResponseIsSuccessful();$this->assertSame(4*1048576,$this->body()['effective']['maxImageBytes']);$this->assertSame(3*1048576,$this->body()['effective']['maxPdfBytes']);$this->update($s['company']->getId(),1,null,null);$this->assertResponseIsSuccessful();$this->assertSame(5*1048576,$this->body()['effective']['maxPdfBytes']);$this->update($s['company']->getId(),1,1,1);$this->assertResponseStatusCodeSame(409);$this->assertSame(4,(int)$this->db()->fetchOne("SELECT COUNT(*) FROM activity_log WHERE entity_type='UploadLimitPolicy'"));
    }
    public function testCompanyOwnersCannotChangePlatformLimitsAndRevokedPlatformRoleIsFresh(): void
    {
        $s=$this->scope();$this->login($s['owner']);foreach([null,$s['company']->getId()] as $id){$this->httpClient->request('GET',$this->path($id));$this->assertResponseStatusCodeSame(403);$this->update($id,0,100,100);$this->assertResponseStatusCodeSame(403);}$this->login($s['admin']);$this->db()->update('utilisateur',['roles'=>json_encode(['ROLE_USER'])],['id'=>$s['admin']->getId()]);$this->update(null,0,100,100);$this->assertResponseStatusCodeSame(403);$this->assertSame(0,(int)$this->db()->fetchOne('SELECT version FROM upload_limit_policy WHERE scope_key=?',['platform']));
    }
    public function testUploadGuardRechecksPolicyAfterPreviouslyCachedDefaults(): void
    {
        $s=$this->scope();$em=self::getContainer()->get('doctrine')->getManager();$service=self::getContainer()->get(UploadLimits::class);$company=$em->find(Company::class,$s['company']->getId());$this->assertSame(20*1048576,$service->effective($company)['maxPdfBytes']);$this->db()->update('upload_limit_policy',['max_pdf_bytes'=>10,'version'=>1],['scope_key'=>'platform']);
        try{$em->getConnection()->transactional(fn()=>$service->assertAllowed($company,'application/pdf',11));$this->fail('Stale upload policy accepted');}catch(HttpException $e){$this->assertSame(413,$e->getStatusCode());}
    }
    public function testPolicyLimitsCannotExceedTransportOrAcceptInvalidBytes(): void
    {
        $s=$this->scope();foreach([0,-1,64*1048576+1] as $bytes){$this->update(null,0,1024,$bytes);$this->assertResponseStatusCodeSame(422);}$this->httpClient->request('PUT',$this->path(null),server:['CONTENT_TYPE'=>'application/json'],content:json_encode(['expectedVersion'=>0,'maxImageBytes'=>'100','maxPdfBytes'=>200,'reason'=>'Review']));$this->assertResponseStatusCodeSame(422);$this->update(9999999,0,100,100);$this->assertResponseStatusCodeSame(404);$this->assertSame(0,(int)$this->db()->fetchOne("SELECT COUNT(*) FROM activity_log WHERE entity_type='UploadLimitPolicy'"));
    }
    public function testUploadLimitAuditFailureRollsBackNewCompanyPolicy(): void
    {
        $s=$this->scope();$this->httpClient->request('GET',$this->path(null));$this->assertResponseIsSuccessful();$em=self::getContainer()->get('doctrine')->getManager();$user=$em->find(Utilisateur::class,$s['admin']->getId());$em->getEventManager()->addEventListener(['onFlush'],new class{public function onFlush(\Doctrine\ORM\Event\OnFlushEventArgs $e):void{foreach($e->getObjectManager()->getUnitOfWork()->getScheduledEntityInsertions() as $x)if($x instanceof ActivityLog&&$x->getEntityType()==='UploadLimitPolicy')throw new \RuntimeException('Upload limit audit unavailable');}});$r=Request::create('/limit','PUT',content:json_encode(['expectedVersion'=>0,'maxImageBytes'=>100,'maxPdfBytes'=>200,'reason'=>'Reviewed policy']));
        try{self::getContainer()->get(UploadLimits::class)->platformUpdate($user,$s['company']->getId(),$r);$this->fail('Audit failure ignored');}catch(\RuntimeException $e){$this->assertSame('Upload limit audit unavailable',$e->getMessage());}$this->assertSame(0,(int)$this->db()->fetchOne('SELECT COUNT(*) FROM upload_limit_policy WHERE company_id=?',[$s['company']->getId()]));
    }
    public function testUploadLimitMigrationCannotDiscardPlatformConfiguration(): void
    {
        $s=$this->scope();$this->update(null,0,1048576,2*1048576);$this->assertResponseIsSuccessful();require_once dirname(__DIR__,2).'/src/Migrations/Version20261230174530.php';$m=new \DoctrineMigrations\Version20261230174530($this->db(),new \Psr\Log\NullLogger());$this->expectException(\Doctrine\Migrations\Exception\AbortMigration::class);$m->down(new \Doctrine\DBAL\Schema\Schema());
    }
}
