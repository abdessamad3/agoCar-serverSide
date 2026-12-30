<?php
declare(strict_types=1);
namespace App\Tests\Unit;
use App\Service\PrivateBankDocumentStorage;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use Symfony\Component\HttpFoundation\File\UploadedFile;
final class PrivateBankDocumentStorageTest extends TestCase
{
    #[DataProvider('unsafeLocations')]
    public function testUploadsCannotUsePublicOrRelativeStorage(string $location): void
    {
        $root=dirname(__DIR__,2);$path=tempnam($root.'/var','unsafe-bank-');file_put_contents($path,'%PDF-1.4');$directory=$location==='public'?$root.'/public/bank-storage-test':$location;
        try{(new PrivateBankDocumentStorage($directory,$root.'/public'))->put(new UploadedFile($path,'bank.pdf','application/pdf',null,true),'pdf');$this->fail('Unsafe bank storage accepted');}catch(\RuntimeException $e){$this->assertStringContainsString($location==='public'?'outside the public':'absolute private',$e->getMessage());$this->assertFileExists($path);}finally{if(is_file($path))unlink($path);}
    }
    public static function unsafeLocations(): iterable{yield ['public'];yield ['relative-bank-storage'];}
    public function testSymlinkToPublicStorageCannotBypassPrivateLocationRule(): void
    {
        $root=dirname(__DIR__,2);$path=tempnam($root.'/var','unsafe-bank-');file_put_contents($path,'%PDF-1.4');$link=$root.'/var/bank-public-link-'.bin2hex(random_bytes(6));symlink($root.'/public',$link);
        try{(new PrivateBankDocumentStorage($link,$root.'/public'))->put(new UploadedFile($path,'bank.pdf','application/pdf',null,true),'pdf');$this->fail('Public symlink accepted');}catch(\RuntimeException $e){$this->assertStringContainsString('outside the public',$e->getMessage());$this->assertFileExists($path);}finally{if(is_link($link))unlink($link);if(is_file($path))unlink($path);}
    }
}
