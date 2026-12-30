<?php

declare(strict_types=1);
namespace App\Tests\Unit;

use App\Service\PrivateBackupSnapshotStore;
use PHPUnit\Framework\TestCase;

final class PrivateBackupSnapshotStoreTest extends TestCase
{
    private string $root;
    private function store(?string $target=null,?array $sources=null): PrivateBackupSnapshotStore
    {
        return new PrivateBackupSnapshotStore($target??$this->root.'/backup',$sources??['documents'=>$this->root.'/source'],$this->root.'/public');
    }
    protected function setUp(): void
    {
        $this->root=dirname(__DIR__,2).'/var/backup-store-'.bin2hex(random_bytes(8));
        mkdir($this->root,0700,true);mkdir($this->root.'/source',0700);mkdir($this->root.'/public',0700);
        file_put_contents($this->root.'/dump.sql','SQL-FIXTURE-NOT-A-REAL-DATABASE');
        file_put_contents($this->root.'/source/a.pdf','first-document');
    }
    private function create(string $id='one',?PrivateBackupSnapshotStore $store=null): array
    {
        return ($store??$this->store())->create($id,$this->root.'/dump.sql',new \DateTimeImmutable('2026-12-30T03:00:00+01:00'));
    }
    protected function tearDown(): void
    {
        $iterator=new \RecursiveIteratorIterator(new \RecursiveDirectoryIterator($this->root,\FilesystemIterator::SKIP_DOTS),\RecursiveIteratorIterator::CHILD_FIRST);
        foreach($iterator as $file) {if($file->isDir()&&!$file->isLink())rmdir($file->getPathname());else unlink($file->getPathname());}
        rmdir($this->root);
    }
    public function testImmutableManifestHasRelativeNamesExactSizesAndNoAbsolutePaths(): void
    {
        $r=$this->create();$this->assertSame(2,$r['newBlobCount']);$this->assertCount(2,$r['files']);
        $this->assertSame('2026-12-30T02:00:00+00:00',$r['createdAt']);$this->assertFalse($r['databaseConsistencyValidated']);
        $json=file_get_contents($this->root.'/backup/snapshots/one.json');$this->assertStringNotContainsString($this->root,$json);
        $this->assertSame($r,json_decode($json,true));
        foreach($r['files'] as $file){$path=$this->root.'/backup/blobs/'.$file['digest'];$this->assertSame($file['bytes'],filesize($path));$this->assertSame($file['digest'],hash_file('sha256',$path));}
        $this->assertSame('first-document',file_get_contents($this->root.'/source/a.pdf'));
    }
    public function testNextSnapshotReusesUnchangedBlobsAndRetainsEveryHistoricalManifest(): void
    {
        $first=$this->create();$second=$this->create('two');$this->assertSame(0,$second['newBlobCount']);$this->assertSame(0,$second['newBlobBytes']);
        $this->assertSame($first['files'],$second['files']);$this->assertCount(2,glob($this->root.'/backup/blobs/*'));$this->assertCount(2,glob($this->root.'/backup/snapshots/*'));
    }
    public function testChangedAndNewFilesAddOnlyTheirBlobsWithoutChangingOlderSnapshot(): void
    {
        $first=$this->create();$old=file_get_contents($this->root.'/backup/snapshots/one.json');
        file_put_contents($this->root.'/source/a.pdf','changed-document');file_put_contents($this->root.'/source/b.pdf','new-document');
        $second=$this->create('two');$this->assertSame(2,$second['newBlobCount']);$this->assertSame(strlen('changed-documentnew-document'),$second['newBlobBytes']);
        $this->assertSame($old,file_get_contents($this->root.'/backup/snapshots/one.json'));$this->assertCount(3,$second['files']);
        $original=array_values(array_filter($first['files'],fn($f)=>$f['source']==='documents'))[0];
        $this->assertSame('first-document',file_get_contents($this->root.'/backup/blobs/'.$original['digest']));
    }
    public function testIdenticalBytesAcrossFilesAndRootsAreStoredOnceWithAllReferences(): void
    {
        mkdir($this->root.'/second');file_put_contents($this->root.'/second/b.pdf','first-document');
        $r=$this->create('one',$this->store(sources:['documents'=>$this->root.'/source','bank'=>$this->root.'/second']));
        $this->assertSame(2,$r['newBlobCount']);$this->assertCount(3,$r['files']);$this->assertCount(2,glob($this->root.'/backup/blobs/*'));
    }
    public function testNestedPathsArePreservedWithoutFollowingLinkedSources(): void
    {
        mkdir($this->root.'/source/nested');file_put_contents($this->root.'/source/nested/x.png','nested');
        $r=$this->create();$this->assertContains('nested/x.png',array_column($r['files'],'path'));
        symlink($this->root.'/dump.sql',$this->root.'/source/leak.sql');
        try{$this->create('two');$this->fail('Followed linked source');}catch(\RuntimeException $e){$this->assertStringContainsString('Linked',$e->getMessage());}
        $this->assertFileDoesNotExist($this->root.'/backup/snapshots/two.json');$this->assertSame([],glob($this->root.'/backup/staging/*'));
    }
    public function testSymlinkedSourceDirectoryIsRejectedBeforeReadingItsFiles(): void
    {
        symlink($this->root.'/source',$this->root.'/linked');$this->expectException(\RuntimeException::class);
        $this->create('one',$this->store(sources:['docs'=>$this->root.'/linked']));
    }
    public function testMissingSourceFailsRatherThanPublishingAnIncompleteSuccess(): void
    {
        try{$this->create('one',$this->store(sources:['docs'=>$this->root.'/missing']));$this->fail('Missing source accepted');}catch(\RuntimeException $e){$this->assertStringContainsString('missing',$e->getMessage());}
        $this->assertDirectoryDoesNotExist($this->root.'/backup');
    }
    public function testPublicBackupDestinationIsRejected(): void
    {
        $this->expectException(\RuntimeException::class);$this->create('one',$this->store($this->root.'/public/backups'));
    }
    public function testOverlappingSourceAndDestinationIsRejected(): void
    {
        $this->expectException(\RuntimeException::class);$this->create('one',$this->store($this->root.'/source/backups'));
    }
    public function testConcurrentWriterFailsWithoutPublishingAnotherManifest(): void
    {
        $this->create();$lock=fopen($this->root.'/backup/.lock','c');flock($lock,LOCK_EX);
        try{try{$this->create('two');$this->fail('Concurrent write accepted');}catch(\RuntimeException $e){$this->assertStringContainsString('busy',$e->getMessage());}}
        finally{flock($lock,LOCK_UN);fclose($lock);}
        $this->assertFileDoesNotExist($this->root.'/backup/snapshots/two.json');
    }
    public function testExistingSnapshotCannotBeOverwritten(): void
    {
        $this->create();$old=file_get_contents($this->root.'/backup/snapshots/one.json');
        try{$this->create();$this->fail('Snapshot was overwritten');}catch(\RuntimeException $e){$this->assertStringContainsString('already exists',$e->getMessage());}
        $this->assertSame($old,file_get_contents($this->root.'/backup/snapshots/one.json'));
    }
    public function testCorruptedExistingBlobPreventsFalseSuccessfulSnapshot(): void
    {
        $r=$this->create();$f=$r['files'][0];file_put_contents($this->root.'/backup/blobs/'.$f['digest'],str_repeat('x',$f['bytes']));
        try{$this->create('two');$this->fail('Corrupt blob reused');}catch(\RuntimeException $e){$this->assertStringContainsString('integrity',$e->getMessage());}
        $this->assertFileDoesNotExist($this->root.'/backup/snapshots/two.json');$this->assertSame([],glob($this->root.'/backup/staging/*'));
    }
    public function testEmptyDumpCannotBePresentedAsSuccessfulDatabaseBackup(): void
    {
        file_put_contents($this->root.'/dump.sql','');$this->expectException(\RuntimeException::class);$this->create();
    }
    public function testSnapshotIdCannotEscapeDestination(): void
    {
        $this->expectException(\InvalidArgumentException::class);$this->create('../outside');
    }
    public function testPrivateFilesDirectoriesAndManifestsHaveRestrictedPermissions(): void
    {
        $r=$this->create();foreach(['backup','backup/blobs','backup/snapshots','backup/staging'] as $dir)$this->assertSame(0700,fileperms($this->root.'/'.$dir)&0777);
        foreach(['backup/.lock','backup/snapshots/one.json','backup/blobs/'.$r['files'][0]['digest']] as $path)$this->assertSame(0600,fileperms($this->root.'/'.$path)&0777);
    }
    public function testLinkedBlobCannotRedirectWritesToAnotherFile(): void
    {
        $this->create();$target=$this->root.'/backup/blobs/'.hash('sha256','first-document');unlink($target);symlink($this->root.'/dump.sql',$target);
        $this->expectException(\RuntimeException::class);$this->create('two');
    }
    public function testNonRegularLockIsRejectedWithoutOpeningIt(): void
    {
        $this->create();unlink($this->root.'/backup/.lock');mkdir($this->root.'/backup/.lock');
        $this->expectException(\RuntimeException::class);$this->create('two');
    }

    public function testNonPortableSourceNameCannotPublishUnverifiableSnapshot(): void
    {
        file_put_contents($this->root.'/source/bad'.chr(10).'name.pdf','document');
        try{$this->create();$this->fail('Nonportable name accepted');}catch(\RuntimeException $e){$this->assertStringContainsString('portable',$e->getMessage());}
        $this->assertFileDoesNotExist($this->root.'/backup/snapshots/one.json');
    }

}
