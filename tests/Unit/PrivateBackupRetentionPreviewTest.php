<?php

declare(strict_types=1);
namespace App\Tests\Unit;

use App\Service\{BackupSettings,PrivateBackupRetentionPreview,PrivateBackupSnapshotStore,PrivateBackupSnapshotVerifier};
use PHPUnit\Framework\TestCase;

final class PrivateBackupRetentionPreviewTest extends TestCase
{
    private string $root;
    private const NOW='2026-12-30T12:00:00+01:00';
    protected function setUp(): void
    {
        $this->root=dirname(__DIR__,2).'/var/backup-retention-'.bin2hex(random_bytes(8));mkdir($this->root,0700,true);mkdir($this->root.'/public');mkdir($this->root.'/source');file_put_contents($this->root.'/dump.sql','SQL-FIXTURE');file_put_contents($this->root.'/source/shared.pdf','shared');
    }
    protected function tearDown(): void
    {
        $it=new \RecursiveIteratorIterator(new \RecursiveDirectoryIterator($this->root,\FilesystemIterator::SKIP_DOTS),\RecursiveIteratorIterator::CHILD_FIRST);
        foreach($it as $f){if($f->isDir()&&!$f->isLink())rmdir($f->getPathname());else unlink($f->getPathname());}rmdir($this->root);
    }
    private function copy(string $id,string $date,?string $frequency='daily'): array
    {
        return (new PrivateBackupSnapshotStore($this->root.'/backup',['documents'=>$this->root.'/source'],$this->root.'/public'))->create($id,$this->root.'/dump.sql',new \DateTimeImmutable($date),$frequency);
    }
    private function preview(array $changes=[],string $now=self::NOW): array
    {
        return (new PrivateBackupRetentionPreview(new PrivateBackupSnapshotVerifier($this->root.'/backup',$this->root.'/public')))->preview(array_replace(BackupSettings::DEFAULTS,$changes),new \DateTimeImmutable($now));
    }
    public function testDailyCutoffKeepsBoundaryAndProtectsNewestCopy(): void
    {
        $this->copy('old','2026-11-01T12:00:00+01:00');$this->copy('boundary','2026-11-30T12:00:00+01:00');$this->copy('new','2026-12-30T03:00:00+01:00');
        $r=$this->preview();$this->assertSame(['old'],array_column($r['candidateSnapshots'],'snapshotId'));$this->assertCount(2,$r['retained']);
        $this->assertSame('2026-11-30T12:00:00+01:00',$r['dailyCutoff']);$this->assertTrue($r['readOnly']);$this->assertFalse($r['deletionAuthorized']);$this->assertFalse($r['remoteSuccessfulBackupCatalogValidated']);
    }
    public function testLatestCopyIsNeverACandidateEvenLongAfterRetentionExpires(): void
    {
        $this->copy('only','2020-01-01T03:00:00+01:00');$r=$this->preview();$this->assertSame([],$r['candidateSnapshots']);$this->assertSame('latest_verified_copy_protected',$r['retained'][0]['reason']);
    }
    public function testWeeklyCountKeepsLastThreeWithoutRemovingAnotherSchedule(): void
    {
        for($i=1;$i<=4;++$i)$this->copy('week'.$i,'2026-12-0'.$i.'T03:00:00+01:00','weekly');
        $this->copy('daily','2026-01-01T03:00:00+01:00');$r=$this->preview(['frequency'=>'weekly']);
        $this->assertSame(['week1'],array_column($r['candidateSnapshots'],'snapshotId'));$this->assertCount(4,$r['retained']);
    }
    public function testMonthlyCountCanBeChangedBySettings(): void
    {
        for($i=1;$i<=4;++$i)$this->copy('month'.$i,'2026-0'.$i.'-01T03:00:00+01:00','monthly');
        $r=$this->preview(['frequency'=>'monthly','successfulCopiesToKeep'=>2]);$this->assertSame(['month1','month2'],array_column($r['candidateSnapshots'],'snapshotId'));$this->assertCount(2,$r['retained']);
    }
    public function testSharedBlobRemainsProtectedWhileAnyRetainedManifestReferencesIt(): void
    {
        $old=$this->copy('old','2026-01-01T03:00:00+01:00');$this->copy('new','2026-12-30T03:00:00+01:00');$r=$this->preview();
        $this->assertSame([],$r['candidateReleasedBlobDigests']);foreach($old['files'] as $f)$this->assertContains($f['digest'],$r['protectedBlobDigests']);
    }
    public function testOnlyBlobsExclusiveToOldCandidateArePotentiallyReleased(): void
    {
        file_put_contents($this->root.'/source/old.pdf','old-only');$this->copy('old','2026-01-01T03:00:00+01:00');unlink($this->root.'/source/old.pdf');$this->copy('new','2026-12-30T03:00:00+01:00');$r=$this->preview();
        $this->assertSame([hash('sha256','old-only')],$r['candidateReleasedBlobDigests']);$this->assertFileExists($this->root.'/backup/blobs/'.hash('sha256','old-only'));$this->assertFileExists($this->root.'/backup/snapshots/old.json');
    }
    public function testUnclassifiedHistoricalManifestsAreKeptForReview(): void
    {
        $this->copy('old','2020-01-01T03:00:00+01:00',null);$r=$this->preview();$this->assertSame([],$r['candidateSnapshots']);$this->assertSame('unclassified_snapshot_requires_review',$r['retained'][0]['reason']);
        $path=$this->root.'/backup/snapshots/old.json';$m=json_decode(file_get_contents($path),true);unset($m['retentionFrequency']);file_put_contents($path,json_encode($m));
        $this->assertSame([],$this->preview()['candidateSnapshots']);
    }
    public function testCorruptSnapshotAbortsWholePreviewInsteadOfPruningAgainstPartialCatalog(): void
    {
        $old=$this->copy('old','2020-01-01T03:00:00+01:00');$this->copy('new','2026-12-30T03:00:00+01:00');unlink($this->root.'/backup/blobs/'.$old['files'][0]['digest']);
        $this->expectException(\RuntimeException::class);$this->preview();
    }
    public function testUnexpectedCatalogEntryRequiresReview(): void
    {
        $this->copy('one','2026-12-30T03:00:00+01:00');file_put_contents($this->root.'/backup/snapshots/unknown.txt','unknown');$this->expectException(\RuntimeException::class);$this->preview();
    }
    public function testEqualNewestTimesAreAllProtectedInsteadOfGuessingLastCopy(): void
    {
        $this->copy('first','2020-01-01T03:00:00+01:00');$this->copy('second','2020-01-01T03:00:00+01:00');$r=$this->preview();$this->assertSame([],$r['candidateSnapshots']);$this->assertCount(2,$r['retained']);
    }
    public function testCalendarRetentionRespectsMoroccanTimezoneOffsetChange(): void
    {
        $now=new \DateTimeImmutable('2026-03-23T12:00:00',new \DateTimeZone('Africa/Casablanca'));
        $cutoff=$now->modify('-30 days');$this->copy('boundary',$cutoff->format(DATE_ATOM));$this->copy('new',$now->modify('-1 hour')->format(DATE_ATOM));
        $r=$this->preview(now:$now->format(DATE_ATOM));$this->assertSame($cutoff->format(DATE_ATOM),$r['dailyCutoff']);$this->assertSame([],$r['candidateSnapshots']);
    }
    public function testFutureRecordedCopyIsKeptForReview(): void
    {
        $this->copy('future','2027-01-01T03:00:00+01:00');$this->assertSame('future_recorded_time_requires_review',$this->preview()['retained'][0]['reason']);
    }
    public function testCatalogDigestBindsReviewedManifestSetWithoutChangingFiles(): void
    {
        $this->copy('one','2026-12-30T03:00:00+01:00');$a=$this->preview();$this->assertSame($a['catalogDigest'],$this->preview()['catalogDigest']);
        $this->copy('two','2026-12-30T04:00:00+01:00');$this->assertNotSame($a['catalogDigest'],$this->preview()['catalogDigest']);
    }
    public function testFutureClockAnomalyCannotDisplaceLastKnownCopyProtection(): void
    {
        $this->copy('last-known','2020-01-01T03:00:00+01:00');$this->copy('future','2027-01-01T03:00:00+01:00');
        $r=$this->preview();$this->assertSame([],$r['candidateSnapshots']);$this->assertCount(2,$r['retained']);
    }

}
