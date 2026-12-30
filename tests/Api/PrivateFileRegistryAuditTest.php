<?php

declare(strict_types=1);
namespace App\Tests\Api;

use App\Service\{PrivateCustomerDocumentStorage,StoredPrivateFileRegistry};
use App\Tests\Support\WorkspaceFixtures;
use Symfony\Component\HttpFoundation\File\UploadedFile;

final class PrivateFileRegistryAuditTest extends ApiTestCase
{
    use WorkspaceFixtures;
    private const PDF="%PDF-1.4\n1 0 obj\n<< /Type /Catalog >>\nendobj\n%%EOF\n";
    private array $paths=[];
    protected function tearDown(): void {foreach($this->paths as $p)if(is_file($p)||is_link($p))unlink($p);parent::tearDown();}
    private function addFile(array $s,bool $foreign=false): array
    {
        $temporary=tempnam(dirname(__DIR__,2).'/var','registry-audit-');file_put_contents($temporary,self::PDF);$this->paths[]=$temporary;
        $name=self::getContainer()->get(PrivateCustomerDocumentStorage::class)->put(new UploadedFile($temporary,'PRIVATE-NAME.pdf','application/pdf',null,true),'pdf');
        $path=dirname(__DIR__,2).'/var/test-customer-documents/'.$name;$this->paths[]=$path;
        $record=$this->em->wrapInTransaction(function()use($s,$foreign,$name){$r=self::getContainer()->get(StoredPrivateFileRegistry::class)->record($foreign?$s['other']:$s['company'],$foreign?$s['foreign']:$s['agency'],'customer_documents',$name,$s['owner']->getId());$this->em->flush();return $r->data();});
        return $record+['path'=>$path];
    }
    private function scope(): array
    {
        $company=$this->company('Audit private evidence');$other=$this->company('Other');$agency=$this->agency($company,'Local');$foreign=$this->agency($other,'Foreign');$owner=$this->makeUser('registry-audit-owner@test.local',['ROLE_USER'],$agency);$this->member($company,$owner,true);$admin=$this->makeUser('registry-audit-platform@test.local',['ROLE_PLATFORM_ADMIN'],$foreign);$this->em->flush();
        $s=compact('company','other','agency','foreign','owner','admin');$own=[$this->addFile($s),$this->addFile($s),$this->addFile($s)];$otherFile=$this->addFile($s,true);$this->authenticate($this->token($admin));return $s+compact('own','otherFile');
    }
    private function url(array $s,string $query=''): string {return '/api/platform/companies/'.$s['company']->getId().'/storage-registry-audit'.$query;}
    private function read(array $s,string $query=''): array {$this->httpClient->request('GET',$this->url($s,$query));$this->assertResponseIsSuccessful();return json_decode($this->httpClient->getResponse()->getContent(),true);}
    public function testFullSmallSnapshotVerifiesOnlyOriginalCompanyFilesWithoutNamesOrWrites(): void
    {
        $s=$this->scope();$before=$this->db()->fetchOne('SELECT COUNT(*) FROM activity_log');$r=$this->read($s);
        $this->assertSame(3,$r['inspectedFiles']);$this->assertSame(['verified'=>3],$r['counts']);$this->assertSame(3*strlen(self::PDF),$r['recordedBytesInPage']);$this->assertSame([],$r['findings']);$this->assertTrue($r['wholeSnapshotCoveredByThisResponse']);$this->assertTrue($r['readOnly']);$this->assertFalse($r['changesApplied']);$this->assertFalse($r['coversAllUploadedMedia']);$this->assertSame(0,$r['quotaReleasedBytes']);
        $this->assertSame($before,$this->db()->fetchOne('SELECT COUNT(*) FROM activity_log'));$this->assertStringNotContainsString('PRIVATE',json_encode($r));$this->assertStringNotContainsString($s['own'][0]['storedName'],json_encode($r));$this->assertStringNotContainsString($s['own'][0]['digest'],json_encode($r));$this->assertTrue($this->httpClient->getResponse()->headers->hasCacheControlDirective('no-store'));
    }
    public function testMissingAndChangedFilesAreFindingsWithoutReleasingBytesOrDeletingEvidence(): void
    {
        $s=$this->scope();unlink($s['own'][0]['path']);file_put_contents($s['own'][1]['path'],self::PDF.'changed');file_put_contents($s['own'][2]['path'],str_replace('Catalog','Changed',self::PDF));
        $r=$this->read($s);$this->assertSame(['digest_mismatch'=>1,'missing'=>1,'size_mismatch'=>1],$r['counts']);$this->assertCount(3,$r['findings']);$this->assertFalse($r['allRegisteredFilesInPageVerified']);$this->assertSame(0,$r['quotaReleasedBytes']);$this->assertSame(4,(int)$this->db()->fetchOne('SELECT COUNT(*) FROM stored_private_file'));
    }
    public function testSymlinkedFileIsNotFollowed(): void
    {
        $s=$this->scope();unlink($s['own'][0]['path']);symlink($s['otherFile']['path'],$s['own'][0]['path']);$r=$this->read($s);$this->assertSame(1,$r['counts']['unsafe']);$this->assertSame(2,$r['counts']['verified']);
    }
    public function testMetadataMimeMismatchIsReportedEvenWhenContentDigestMatches(): void
    {
        $s=$this->scope();$this->db()->update('stored_private_file',['mime'=>'image/png'],['id'=>$s['own'][0]['id']]);$r=$this->read($s);$this->assertSame(1,$r['counts']['mime_mismatch']);$this->assertSame(2,$r['counts']['verified']);
    }
    public function testPaginationKeepsThroughIdAndExcludesNewFilesWithoutClaimingWholeAudit(): void
    {
        $s=$this->scope();$first=$this->read($s,'?limit=2');$this->assertTrue($first['hasMore']);$this->assertFalse($first['wholeSnapshotCoveredByThisResponse']);$through=$first['throughId'];
        $em=self::getContainer()->get('doctrine')->getManager();$this->em=$em;$s['company']=$em->find(\App\Entity\Company::class,$s['company']->getId());$s['agency']=$em->find(\App\Entity\Bureau::class,$s['agency']->getId());$s['owner']=$em->find(\App\Entity\Utilisateur::class,$s['owner']->getId());$this->addFile($s);
        $last=$this->read($s,'?limit=2&throughId='.$through.'&after='.$first['nextAfter']);$this->assertSame(1,$last['inspectedFiles']);$this->assertFalse($last['hasMore']);$this->assertNull($last['nextAfter']);$this->assertTrue($last['newerRecordsExcluded']);$this->assertFalse($last['wholeSnapshotCoveredByThisResponse']);$this->assertSame($through,$last['throughId']);
    }
    public function testOwnerAndRevokedPlatformRoleCannotReadIntegrityAudit(): void
    {
        $s=$this->scope();$token=$this->token($s['admin']);$this->authenticate($this->token($s['owner']));$this->httpClient->request('GET',$this->url($s));$this->assertResponseStatusCodeSame(403);
        $this->authenticate($token);$this->read($s);$this->db()->update('utilisateur',['roles'=>'["ROLE_USER"]'],['id'=>$s['admin']->getId()]);$this->httpClient->request('GET',$this->url($s));$this->assertResponseStatusCodeSame(403);
    }
    public function testPathInjectionInvalidCursorAndUnboundedRequestsAreRejected(): void
    {
        $s=$this->scope();foreach(['?path=/etc','?limit=51','?limit=-1','?after[]=1','?throughId=2147483647','?after=4&throughId=1'] as $query){$this->httpClient->request('GET',$this->url($s,$query));$this->assertResponseStatusCodeSame(422);}
        $this->httpClient->request('GET','/api/platform/companies/2147483647/storage-registry-audit');$this->assertResponseStatusCodeSame(404);
    }
    public function testEmptyCompanyAuditIsExplicitlyLimitedToRegisteredScope(): void
    {
        $s=$this->scope();$empty=$this->company('No registered files');$s['company']=$empty;$r=$this->read($s);$this->assertSame(0,$r['throughId']);$this->assertSame(0,$r['inspectedFiles']);$this->assertSame([],$r['findings']);$this->assertTrue($r['wholeSnapshotCoveredByThisResponse']);$this->assertFalse($r['coversAllUploadedMedia']);
    }
}
