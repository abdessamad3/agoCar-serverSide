<?php
declare(strict_types=1);
namespace App\Tests\Unit;
use App\Service\PrivateStoredFileMeter;
use PHPUnit\Framework\TestCase;
final class PrivateStoredFileMeterTest extends TestCase
{
    private string $root;
    protected function setUp(): void{$this->root=dirname(__DIR__,2).'/var/file-meter-'.bin2hex(random_bytes(6));mkdir($this->root,0700,true);}
    protected function tearDown(): void{foreach(new \DirectoryIterator($this->root) as $f)if(!$f->isDot()&&($f->isFile()||$f->isLink()))unlink($f->getPathname());rmdir($this->root);}
    public function testMeterReadsExactBytesWithoutChangingFileOrFollowingTraversal(): void
    {
        file_put_contents($this->root.'/sample.pdf','12345');$m=new PrivateStoredFileMeter(['test'=>$this->root],dirname(__DIR__,2).'/public');$r=$m->inspect('test','sample.pdf');$this->assertSame('ok',$r['status']);$this->assertSame(5,$r['bytes']);$this->assertSame('unsafe',$m->inspect('test','../sample.pdf')['status']);$this->assertSame('missing',$m->inspect('test','missing.pdf')['status']);$this->assertSame('12345',file_get_contents($this->root.'/sample.pdf'));
    }
    public function testSymlinkedFileAndPublicStorageAreNeverMeasuredAsPrivateFileData(): void
    {
        file_put_contents($this->root.'/actual.pdf','12345');symlink($this->root.'/actual.pdf',$this->root.'/linked.pdf');$m=new PrivateStoredFileMeter(['private'=>$this->root,'public'=>dirname(__DIR__,2).'/public'],dirname(__DIR__,2).'/public');$this->assertSame('unsafe',$m->inspect('private','linked.pdf')['status']);$this->assertSame('configuration',$m->inspect('public','anything.pdf')['status']);
    }
    public function testMissingNewStorageDirectoryIsNotCreatedByUsageInspection(): void
    {
        $m=new PrivateStoredFileMeter(['new'=>$this->root.'/not-created'],dirname(__DIR__,2).'/public');$this->assertTrue($m->configured('new'));$this->assertSame('missing',$m->inspect('new','file.pdf')['status']);$this->assertDirectoryDoesNotExist($this->root.'/not-created');
    }
}
