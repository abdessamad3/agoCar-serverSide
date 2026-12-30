<?php

declare(strict_types=1);
namespace App\Tests\Unit;
use App\Service\LegacyRegisteredFileMeter;
use PHPUnit\Framework\TestCase;
final class LegacyRegisteredFileMeterTest extends TestCase
{
    private string $root;
    protected function setUp(): void {$this->root=dirname(__DIR__,2).'/var/legacy-meter-'.bin2hex(random_bytes(8));mkdir($this->root.'/uploads/cars',0700,true);mkdir($this->root.'/uploads/logos');file_put_contents($this->root.'/uploads/cars/a.jpg','image');file_put_contents($this->root.'/uploads/logos/logo.png','brand');}
    protected function tearDown(): void {$it=new \RecursiveIteratorIterator(new \RecursiveDirectoryIterator($this->root,\FilesystemIterator::SKIP_DOTS),\RecursiveIteratorIterator::CHILD_FIRST);foreach($it as $f){if($f->isDir()&&!$f->isLink())rmdir($f->getPathname());else unlink($f->getPathname());}rmdir($this->root);}
    public function testOnlyFixedCategoryPrefixOrBasenameCanResolve(): void
    {
        $m=new LegacyRegisteredFileMeter($this->root);$this->assertSame(5,$m->inspect('legacy_vehicle_images','a.jpg')['bytes']);$this->assertSame(5,$m->inspect('legacy_vehicle_gallery','/uploads/cars/a.jpg')['bytes']);$this->assertSame('unsafe',$m->inspect('legacy_vehicle_images','/uploads/logos/logo.png')['status']);$this->assertSame('unsafe',$m->inspect('legacy_vehicle_images','../logos/logo.png')['status']);$this->assertSame('unsafe',$m->inspect('legacy_vehicle_images','https://site/uploads/cars/a.jpg')['status']);$this->assertSame('configuration',$m->inspect('unknown','a.jpg')['status']);
    }
    public function testLinkedFilesAndDirectoriesAreNotFollowed(): void
    {
        $m=new LegacyRegisteredFileMeter($this->root);symlink($this->root.'/uploads/cars/a.jpg',$this->root.'/uploads/cars/linked.jpg');$this->assertSame('unsafe',$m->inspect('legacy_vehicle_images','linked.jpg')['status']);unlink($this->root.'/uploads/logos/logo.png');rmdir($this->root.'/uploads/logos');symlink($this->root.'/uploads/cars',$this->root.'/uploads/logos');$this->assertSame('configuration',$m->inspect('legacy_company_logos','a.jpg')['status']);
    }
    public function testMissingCategoryDirectoryIsNotCreated(): void
    {
        unlink($this->root.'/uploads/logos/logo.png');rmdir($this->root.'/uploads/logos');$m=new LegacyRegisteredFileMeter($this->root);$this->assertTrue($m->configured('legacy_company_logos'));$this->assertSame('missing',$m->inspect('legacy_company_logos','logo.png')['status']);$this->assertDirectoryDoesNotExist($this->root.'/uploads/logos');
    }
    public function testAmbiguousComplianceBasenameCannotGuessWhichHistoricalDirectoryOwnsIt(): void
    {
        mkdir($this->root.'/uploads/compliance');mkdir($this->root.'/uploads/insurance');file_put_contents($this->root.'/uploads/compliance/same.pdf','first');file_put_contents($this->root.'/uploads/insurance/same.pdf','second');
        $m=new LegacyRegisteredFileMeter($this->root);$this->assertSame('unsafe',$m->inspect('legacy_insurance_documents','same.pdf')['status']);$this->assertSame(5,$m->inspect('legacy_insurance_documents','/uploads/compliance/same.pdf')['bytes']);$this->assertSame(6,$m->inspect('legacy_insurance_documents','/uploads/insurance/same.pdf')['bytes']);
    }

}
