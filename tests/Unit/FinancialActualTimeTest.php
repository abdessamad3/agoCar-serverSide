<?php
declare(strict_types=1);
namespace App\Tests\Unit;
use App\Service\FinancialActualTime;
use PHPUnit\Framework\TestCase;
use PHPUnit\Framework\Attributes\DataProvider;
use Symfony\Component\HttpKernel\Exception\UnprocessableEntityHttpException;
final class FinancialActualTimeTest extends TestCase
{
    public function testExplicitTimeIsNormalizedToUtc(): void{$this->assertSame('2026-12-01T13:00:00+00:00',FinancialActualTime::parse('2026-12-01T14:00:00+01:00')->format(DATE_ATOM));}
    #[DataProvider('invalidTimes')]
    public function testInvalidOrFutureTimeIsRejected(mixed $v): void{$this->expectException(UnprocessableEntityHttpException::class);FinancialActualTime::parse($v);}
    public static function invalidTimes(): iterable{yield ['2026-02-30T00:00:00Z'];yield ['2099-01-01T00:00:00Z'];yield ['2026-01-01'];yield ['2026-12-01T00:00:00+14:01'];yield ['0999-12-01T00:00:00Z'];yield [123];}
}
