<?php

declare(strict_types=1);
namespace App\Tests\Api;

use App\Service\{PrivateCustomerDocumentStorage,StoredPrivateFileRegistry};
use App\Tests\Support\WorkspaceFixtures;
use Symfony\Component\HttpFoundation\File\UploadedFile;
use Symfony\Component\HttpKernel\Exception\ConflictHttpException;

final class StoredPrivateFileRegistryTest extends ApiTestCase
{
    use WorkspaceFixtures;
    private const PDF="%PDF-1.4\n1 0 obj\n<< /Type /Catalog >>\nendobj\n%%EOF\n";
    private array $paths=[];
    protected function tearDown(): void {foreach($this->paths as $p)if(is_file($p)||is_link($p))unlink($p);parent::tearDown();}
    private function scope(): array
    {
        $company=$this->company('File evidence');$agency=$this->agency($company,'Local');$other=$this->company('Foreign');$foreign=$this->agency($other,'Foreign');$user=$this->makeUser('file-evidence@test.local',['ROLE_USER'],$agency);
        $temporary=tempnam(dirname(__DIR__,2).'/var','registry-');file_put_contents($temporary,self::PDF);$this->paths[]=$temporary;
        $name=self::getContainer()->get(PrivateCustomerDocumentStorage::class)->put(new UploadedFile($temporary,'file.pdf','application/pdf',null,true),'pdf');$path=dirname(__DIR__,2).'/var/test-customer-documents/'.$name;$this->paths[]=$path;
        $registry=self::getContainer()->get(StoredPrivateFileRegistry::class);return compact('company','agency','other','foreign','user','name','path','registry');
    }
    private function record(array $s): \App\Entity\StoredPrivateFile {return $s['registry']->record($s['company'],$s['agency'],'customer_documents',$s['name'],$s['user']->getId());}
    public function testVerifiedRecordIsImmutableAndRepeatedRegistrationReusesItsIdentity(): void
    {
        $s=$this->scope();$first=$this->em->wrapInTransaction(function()use($s){$r=$this->record($s);$this->em->flush();return $r->data();});
        $second=$this->em->wrapInTransaction(fn()=>$this->record($s)->data());$this->assertSame($first,$second);$this->assertSame(strlen(self::PDF),$first['bytes']);$this->assertSame(hash('sha256',self::PDF),$first['digest']);$this->assertSame('application/pdf',$first['mime']);$this->assertSame(1,(int)$this->db()->fetchOne('SELECT COUNT(*) FROM stored_private_file'));
    }
    public function testRegistrationRequiresUploadTransaction(): void
    {
        $s=$this->scope();$this->expectException(\LogicException::class);$this->record($s);
    }
    public function testForeignAgencyCannotBeRegisteredUnderAnotherCompany(): void
    {
        $s=$this->scope();$this->expectException(ConflictHttpException::class);$this->em->getConnection()->transactional(fn()=>$s['registry']->record($s['company'],$s['foreign'],'customer_documents',$s['name'],$s['user']->getId()));
    }
    public function testExistingPhysicalKeyCannotBeClaimedByAnotherCompany(): void
    {
        $s=$this->scope();$this->em->wrapInTransaction(fn()=>$this->record($s));
        try{$this->em->getConnection()->transactional(fn()=>$s['registry']->record($s['other'],$s['foreign'],'customer_documents',$s['name'],$s['user']->getId()));$this->fail('Foreign ownership replaced');}catch(ConflictHttpException){$this->assertSame($s['company']->getId(),(int)$this->db()->fetchOne('SELECT company_id FROM stored_private_file'));}
    }
    public function testChangedStoredContentCannotRewriteOriginalByteEvidence(): void
    {
        $s=$this->scope();$this->em->wrapInTransaction(fn()=>$this->record($s));file_put_contents($s['path'],self::PDF.'changed');
        try{$this->em->getConnection()->transactional(fn()=>$this->record($s));$this->fail('Changed file accepted');}catch(ConflictHttpException){$this->assertSame(hash('sha256',self::PDF),$this->db()->fetchOne('SELECT digest FROM stored_private_file'));}
    }
    public function testExpectedMetadataMismatchLeavesNoEvidenceRow(): void
    {
        $s=$this->scope();try{$this->em->getConnection()->transactional(fn()=>$s['registry']->record($s['company'],$s['agency'],'customer_documents',$s['name'],$s['user']->getId(),['size'=>1,'digest'=>hash('sha256',self::PDF),'mime'=>'application/pdf']));$this->fail('Metadata mismatch accepted');}catch(ConflictHttpException){$this->assertSame(0,(int)$this->db()->fetchOne('SELECT COUNT(*) FROM stored_private_file'));}
    }
    public function testTransactionFailureRollsBackRegistryInsertion(): void
    {
        $s=$this->scope();try{$this->em->wrapInTransaction(function()use($s){$this->record($s);$this->em->flush();throw new \RuntimeException('Simulated upload audit failure');});}catch(\RuntimeException $e){$this->assertSame('Simulated upload audit failure',$e->getMessage());}$this->assertSame(0,(int)$this->db()->fetchOne('SELECT COUNT(*) FROM stored_private_file'));
    }
    public function testMigrationCannotDiscardSavedOwnershipEvidence(): void
    {
        $s=$this->scope();$this->em->wrapInTransaction(fn()=>$this->record($s));require_once dirname(__DIR__,2).'/src/Migrations/Version20261230191833.php';$migration=new \DoctrineMigrations\Version20261230191833($this->db(),new \Psr\Log\NullLogger());$this->expectException(\Doctrine\Migrations\Exception\AbortMigration::class);$migration->down(new \Doctrine\DBAL\Schema\Schema());
    }
}
