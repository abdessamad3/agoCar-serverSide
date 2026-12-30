<?php

declare(strict_types=1);
namespace App\Tests\Unit;

use App\Service\{ImageRenditionException,PrivateImageRendition};
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Process\Process;

final class PrivateImageRenditionTest extends TestCase
{
    private string $root;
    protected function setUp(): void {$this->root=dirname(__DIR__,2).'/var/rendition-'.bin2hex(random_bytes(8));mkdir($this->root.'/public',0700,true);}
    protected function tearDown(): void
    {
        $it=new \RecursiveIteratorIterator(new \RecursiveDirectoryIterator($this->root,\FilesystemIterator::SKIP_DOTS),\RecursiveIteratorIterator::CHILD_FIRST);
        foreach($it as $file){if($file->isDir()&&!$file->isLink())rmdir($file->getPathname());else unlink($file->getPathname());}rmdir($this->root);
    }
    private function fixture(string $name): string {$path=$this->root.'/'.$name;copy(dirname(__DIR__).'/Fixtures/raster/'.$name,$path);return $path;}
    private function worker(string $binary='magick'): PrivateImageRendition {return new PrivateImageRendition($this->root.'/work',$this->root.'/public',$binary);}
    public static function supportedRasterInputs(): iterable {foreach(['png','jpg','webp','heic'] as $extension)yield $extension=>['sample.'.$extension];}
    #[DataProvider('supportedRasterInputs')]
    public function testRealRasterDecoderProducesPrivateWebpAndPreservesOriginalBytes(string $name): void
    {
        $source=$this->fixture($name);$before=file_get_contents($source);$worker=$this->worker();$result=$worker->render($source);
        $this->assertSame($before,file_get_contents($source));$this->assertSame(hash('sha256',$before),$result['originalDigest']);$this->assertSame(strlen($before),$result['originalSize']);
        $this->assertSame('image/webp',(new \finfo(FILEINFO_MIME_TYPE))->file($result['path']));$this->assertSame(hash_file('sha256',$result['path']),$result['digest']);$this->assertSame(filesize($result['path']),$result['size']);
        $this->assertSame(24,$result['width']);$this->assertSame(16,$result['height']);$this->assertTrue($result['sourcePreserved']);$this->assertTrue($result['displayMetadataStripped']);
        $this->assertSame(0600,fileperms($result['path'])&0777);$this->assertSame(0700,fileperms(dirname($result['path']))&0777);$this->assertFileDoesNotExist(dirname($result['path']).'/source.'.pathinfo($source,PATHINFO_EXTENSION));
        $worker->discard($result['jobId']);$this->assertDirectoryDoesNotExist(dirname($result['path']));$this->assertFileExists($source);
    }
    public function testPreviewIsBoundedToLongEdgeWithoutUpscaling(): void
    {
        $source=$this->fixture('large.png');$worker=$this->worker();$r=$worker->render($source);$this->assertSame(2000,$r['originalWidth']);$this->assertSame(1000,$r['originalHeight']);$this->assertSame(1600,$r['width']);$this->assertSame(800,$r['height']);$worker->discard($r['jobId']);
    }
    public function testExifOrientationIsAppliedOnlyToDisplayAndItsMetadataIsStripped(): void
    {
        $source=$this->fixture('oriented.jpg');$before=file_get_contents($source);$this->assertStringContainsString('Fixture metadata to strip',$before);$worker=$this->worker();$r=$worker->render($source);
        $this->assertSame(16,$r['width']);$this->assertSame(24,$r['height']);$this->assertSame($before,file_get_contents($source));$this->assertStringNotContainsString('Fixture metadata to strip',file_get_contents($r['path']));$worker->discard($r['jobId']);
    }
    public function testUnsupportedSvgNeverCreatesAPrivateWorkJob(): void
    {
        $path=$this->root.'/unsafe.svg';file_put_contents($path,'<svg xmlns="http://www.w3.org/2000/svg"><script>alert(1)</script></svg>');
        try{$this->worker()->render($path);$this->fail('SVG was rendered');}catch(ImageRenditionException $e){$this->assertSame('unsupported_format',$e->reason);}$this->assertDirectoryDoesNotExist($this->root.'/work');
    }
    public function testPdfCannotEnterRasterDecoder(): void
    {
        $path=$this->root.'/document.pdf';file_put_contents($path,"%PDF-1.4\n%%EOF\n");$this->expectException(ImageRenditionException::class);$this->worker()->render($path);
    }
    public function testSourceSymlinkIsRejectedWithoutFollowingIt(): void
    {
        $source=$this->fixture('sample.png');symlink($source,$this->root.'/link.png');try{$this->worker()->render($this->root.'/link.png');$this->fail('Linked source accepted');}catch(ImageRenditionException $e){$this->assertSame('unsafe_source',$e->reason);}$this->assertDirectoryDoesNotExist($this->root.'/work');
    }
    public function testPublicWorkStorageIsRejectedBeforeDirectoryCreation(): void
    {
        $source=$this->fixture('sample.png');$worker=new PrivateImageRendition($this->root.'/public/images',$this->root.'/public');try{$worker->render($source);$this->fail('Public work directory accepted');}catch(ImageRenditionException $e){$this->assertSame('unsafe_work_storage',$e->reason);}$this->assertDirectoryDoesNotExist($this->root.'/public/images');
    }
    public function testUnavailableDecoderCleansItsJobAndPreservesInput(): void
    {
        $source=$this->fixture('sample.png');$before=file_get_contents($source);try{$this->worker('not-an-installed-raster-worker')->render($source);$this->fail('Missing decoder succeeded');}catch(ImageRenditionException $e){$this->assertSame('decoder_unavailable',$e->reason);}$this->assertSame([] ,glob($this->root.'/work/img-*'));$this->assertSame($before,file_get_contents($source));
    }
    public function testInputByteCeilingIsCheckedBeforeAllocatingWorkStorage(): void
    {
        $source=$this->fixture('sample.png');$worker=new PrivateImageRendition($this->root.'/work',$this->root.'/public','magick',10);try{$worker->render($source);$this->fail('Input ceiling ignored');}catch(ImageRenditionException $e){$this->assertSame('input_size_limit',$e->reason);}$this->assertDirectoryDoesNotExist($this->root.'/work');
    }
    public function testExcessiveWorkerOutputIsBoundedAndCleaned(): void
    {
        $source=$this->fixture('sample.png');$binary=$this->root.'/noisy-worker';file_put_contents($binary,"#!/bin/sh\nhead -c 70000 /dev/zero\n");chmod($binary,0700);
        try{$this->worker($binary)->render($source);$this->fail('Unbounded worker output accepted');}catch(ImageRenditionException $e){$this->assertSame('invalid_image',$e->reason);}$this->assertSame([],glob($this->root.'/work/img-*'));
    }
    public function testInvalidImageFailureCannotLeaveStagedOriginalOrPreview(): void
    {
        $source=$this->fixture('sample.png');$bytes=file_get_contents($source);file_put_contents($source,substr($bytes,0,33));
        try{$this->worker()->render($source);$this->fail('Truncated image accepted');}catch(ImageRenditionException){$this->assertSame([],glob($this->root.'/work/img-*'));$this->assertSame(substr($bytes,0,33),file_get_contents($source));}
    }
    public function testDiscardCannotTraverseIntoAnotherDirectory(): void
    {
        $source=$this->fixture('sample.png');try{$this->worker()->discard('../sample.png');$this->fail('Traversal token accepted');}catch(\InvalidArgumentException){$this->assertFileExists($source);}
    }
    public function testEffectiveNativePolicyRejectsUnapprovedRasterOutputCoder(): void
    {
        $source=$this->fixture('sample.png');$output=$this->root.'/forbidden.png';$p=new Process(['magick','PNG:'.$source,'PNG:'.$output]);$p->setTimeout(10);$p->run();$this->assertFalse($p->isSuccessful());$this->assertStringContainsString('security policy',strtolower($p->getErrorOutput()));$this->assertSame(0,is_file($output)?filesize($output):0);
    }
    public function testOversizedPixelCanvasIsRejectedWithoutDecodingOrLeavingAJob(): void
    {
        $width=8000;$height=6000;$row="\0".str_repeat("\x20\x78\xa0",$width);$deflater=deflate_init(ZLIB_ENCODING_DEFLATE);$compressed='';
        for($i=0;$i<$height;++$i)$compressed.=deflate_add($deflater,$row,ZLIB_NO_FLUSH);$compressed.=deflate_add($deflater,'',ZLIB_FINISH);
        $chunk=static fn(string $kind,string $data):string=>pack('N',strlen($data)).$kind.$data.hash('crc32b',$kind.$data,true);
        $png="\x89PNG\r\n\x1a\n".$chunk('IHDR',pack('NNCCCCC',$width,$height,8,2,0,0,0)).$chunk('IDAT',$compressed).$chunk('IEND','');$source=$this->root.'/pixel-limit.png';file_put_contents($source,$png);
        try{$this->worker()->render($source);$this->fail('Oversized pixel canvas accepted');}catch(ImageRenditionException $e){$this->assertSame('pixel_limit',$e->reason);}$this->assertSame([],glob($this->root.'/work/img-*'));$this->assertSame(hash('sha256',$png),hash_file('sha256',$source));
    }
    public function testLinkedWorkDirectoryCannotRedirectPrivateArtifacts(): void
    {
        mkdir($this->root.'/other',0700);symlink($this->root.'/other',$this->root.'/work');$source=$this->fixture('sample.png');
        try{$this->worker()->render($source);$this->fail('Linked work root accepted');}catch(ImageRenditionException $e){$this->assertSame('unsafe_work_storage',$e->reason);}$this->assertSame([],glob($this->root.'/other/*'));
    }

}
