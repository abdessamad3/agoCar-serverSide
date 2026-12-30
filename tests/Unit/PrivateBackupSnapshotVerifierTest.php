<?php

declare(strict_types=1);
namespace App\Tests\Unit;

use App\Service\{PrivateBackupSnapshotStore,PrivateBackupSnapshotVerifier};
use PHPUnit\Framework\TestCase;

final class PrivateBackupSnapshotVerifierTest extends TestCase
{
    private string $root;
    private array $manifest;
    protected function setUp(): void
    {
        $this->root=dirname(__DIR__,2).'/var/backup-verify-'.bin2hex(random_bytes(8));mkdir($this->root,0700,true);
        mkdir($this->root.'/public');mkdir($this->root.'/source');file_put_contents($this->root.'/dump.sql','SQL-FIXTURE');
        file_put_contents($this->root.'/source/a.pdf','document');file_put_contents($this->root.'/source/b.pdf','document');
        $this->manifest=(new PrivateBackupSnapshotStore($this->root.'/backup',['documents'=>$this->root.'/source'],$this->root.'/public'))->create('one',$this->root.'/dump.sql',new \DateTimeImmutable('2026-12-30T03:00:00+01:00'));
    }
    protected function tearDown(): void
    {
        $iterator=new \RecursiveIteratorIterator(new \RecursiveDirectoryIterator($this->root,\FilesystemIterator::SKIP_DOTS),\RecursiveIteratorIterator::CHILD_FIRST);
        foreach($iterator as $file){if($file->isDir()&&!$file->isLink())rmdir($file->getPathname());else unlink($file->getPathname());}rmdir($this->root);
    }
    private function verify(): array { return (new PrivateBackupSnapshotVerifier($this->root.'/backup',$this->root.'/public'))->verify('one'); }
    private function rewrite(array $manifest): void { file_put_contents($this->root.'/backup/snapshots/one.json',json_encode($manifest)); }
    public function testIndependentVerificationRebuildsActualBytesWithoutClaimingRestoreOrTransfer(): void
    {
        $path=$this->root.'/backup/snapshots/one.json';$before=file_get_contents($path);$r=$this->verify();
        $this->assertTrue($r['integrityVerified']);$this->assertTrue($r['readOnly']);$this->assertFalse($r['applicationRestoreValidated']);$this->assertFalse($r['databaseConsistencyValidated']);$this->assertFalse($r['remoteTransferVerified']);
        $this->assertSame(3,$r['fileReferenceCount']);$this->assertSame(2,$r['uniqueBlobCount']);$this->assertSame(strlen('SQL-FIXTUREdocument'),$r['uniqueBlobBytes']);
        $this->assertSame(hash('sha256',$before),$r['manifestDigest']);$this->assertSame($before,file_get_contents($path));
    }
    public function testOldBackupRemainsVerifiableAfterOriginalSourcesDisappear(): void
    {
        unlink($this->root.'/source/a.pdf');unlink($this->root.'/source/b.pdf');rmdir($this->root.'/source');unlink($this->root.'/dump.sql');
        $this->assertTrue($this->verify()['integrityVerified']);
    }
    public function testMissingBlobIsRejected(): void
    {
        unlink($this->root.'/backup/blobs/'.$this->manifest['files'][0]['digest']);$this->expectException(\RuntimeException::class);$this->verify();
    }
    public function testSameSizeCorruptionIsRejectedByRecomputedDigest(): void
    {
        $file=$this->manifest['files'][0];file_put_contents($this->root.'/backup/blobs/'.$file['digest'],str_repeat('x',$file['bytes']));
        $this->expectException(\RuntimeException::class);$this->verify();
    }
    public function testLinkedBlobIsRejectedEvenWhenItsTargetBytesAreIdentical(): void
    {
        $file=$this->manifest['files'][0];$path=$this->root.'/backup/blobs/'.$file['digest'];rename($path,$this->root.'/elsewhere');symlink($this->root.'/elsewhere',$path);
        $this->expectException(\RuntimeException::class);$this->verify();
    }
    public function testTraversalInManifestCannotBecomeARestorePath(): void
    {
        $m=$this->manifest;$m['files'][1]['path']='../outside';$this->rewrite($m);$this->expectException(\RuntimeException::class);$this->verify();
    }
    public function testDuplicateIdentityIsRejectedEvenIfBytesAreValid(): void
    {
        $m=$this->manifest;$m['files'][]=$m['files'][0];$this->rewrite($m);$this->expectException(\RuntimeException::class);$this->verify();
    }
    public function testMissingDatabaseReferenceCannotPassAsCompletePreparedSnapshot(): void
    {
        $m=$this->manifest;$m['files']=array_values(array_filter($m['files'],fn($f)=>$f['source']!=='database'));$this->rewrite($m);
        $this->expectException(\RuntimeException::class);$this->verify();
    }
    public function testManifestIdentityAndContentAssertionsCannotBeInjected(): void
    {
        $m=$this->manifest;$m['databaseConsistencyValidated']=true;$this->rewrite($m);$this->expectException(\RuntimeException::class);$this->verify();
    }
    public function testMalformedManifestIsRejectedWithoutChanges(): void
    {
        file_put_contents($this->root.'/backup/snapshots/one.json','{');$this->expectException(\RuntimeException::class);$this->verify();
    }
    public function testWrongRecordedSizeIsRejected(): void
    {
        $m=$this->manifest;++$m['files'][0]['bytes'];$this->rewrite($m);$this->expectException(\RuntimeException::class);$this->verify();
    }
    public function testVerificationDoesNotCreateMissingStore(): void
    {
        $verifier=new PrivateBackupSnapshotVerifier($this->root.'/missing',$this->root.'/public');
        try{$verifier->verify('one');$this->fail('Missing store accepted');}catch(\RuntimeException $e){$this->assertDirectoryDoesNotExist($this->root.'/missing');}
    }
    public function testSharedReadLockRefusesVerificationDuringWrite(): void
    {
        $lock=fopen($this->root.'/backup/.lock','rb');flock($lock,LOCK_EX);
        try{try{$this->verify();$this->fail('Read during writer accepted');}catch(\RuntimeException $e){$this->assertStringContainsString('busy',$e->getMessage());}}
        finally{flock($lock,LOCK_UN);fclose($lock);}
    }
    public function testManifestCannotBeReplacedBySymlink(): void
    {
        $path=$this->root.'/backup/snapshots/one.json';rename($path,$this->root.'/elsewhere.json');symlink($this->root.'/elsewhere.json',$path);
        $this->expectException(\RuntimeException::class);$this->verify();
    }
    public function testSnapshotLookupCannotTraverseDirectory(): void
    {
        $this->expectException(\InvalidArgumentException::class);(new PrivateBackupSnapshotVerifier($this->root.'/backup',$this->root.'/public'))->verify('../one');
    }
    #[\PHPUnit\Framework\Attributes\DataProvider('invalidManifestChanges')]
    public function testUnsupportedOrContradictoryManifestFieldsFailClosed(string $key,mixed $value): void
    {
        $m=$this->manifest;$m[$key]=$value;$this->rewrite($m);$this->expectException(\RuntimeException::class);$this->verify();
    }
    public static function invalidManifestChanges(): iterable
    {
        yield ['format',2];yield ['snapshotId','another'];yield ['createdAt','2026-02-30T03:00:00+00:00'];
        yield ['scope','all_platform_data'];yield ['newBlobCount',-1];yield ['files','not-a-list'];yield ['unknownField','value'];
    }
    public function testWindowsTraversalReferenceIsRejected(): void
    {
        $m=$this->manifest;$m['files'][1]['path']='..\\outside';$this->rewrite($m);$this->expectException(\RuntimeException::class);$this->verify();
    }

}
