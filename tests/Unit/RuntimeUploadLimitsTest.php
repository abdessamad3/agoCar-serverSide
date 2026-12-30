<?php
declare(strict_types=1);
namespace App\Tests\Unit;
use App\Service\RuntimeUploadLimits;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
final class RuntimeUploadLimitsTest extends TestCase
{
    #[DataProvider('quantities')]
    public function testPhpUploadQuantitiesNormalizeWithoutFloatingPoint(string $v,?int $expected): void{$this->assertSame($expected,RuntimeUploadLimits::bytes($v));}
    public static function quantities(): iterable{yield ['64M',67108864];yield ['68m',71303168];yield ['512K',524288];yield ['1G',1073741824];yield [' 1024 ',1024];yield ['0',null];yield ['-1',null];}
    public function testConfiguredTransportCeilingCanFurtherRestrictPhpLimits(): void{$this->assertSame(1024,RuntimeUploadLimits::ceiling(1024));}
    public function testUnknownTransportConfigurationIsNotSilentlyAccepted(): void{$this->expectException(\RuntimeException::class);RuntimeUploadLimits::bytes('not-a-size');}
}
