<?php
declare(strict_types=1);
namespace App\Tests\Service;
use App\Service\WorkspaceCalendarRange;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use Symfony\Component\HttpKernel\Exception\UnprocessableEntityHttpException;
final class WorkspaceCalendarRangeTest extends TestCase
{
    #[DataProvider('daylightSavingDays')]
    public function testCalendarDaysHaveCorrectUtcBoundariesAcrossClockChanges(string $day,string $start,string $end,int $hours): void
    {
        $r=(new WorkspaceCalendarRange())->parse(['dateFrom'=>$day,'dateTo'=>$day],'America/New_York');$this->assertSame($start,$r['fromUtc']->format('Y-m-d H:i:s'));$this->assertSame($end,$r['toExclusiveUtc']->format('Y-m-d H:i:s'));$this->assertSame($hours*3600,$r['toExclusiveUtc']->getTimestamp()-$r['fromUtc']->getTimestamp());
    }
    public static function daylightSavingDays(): iterable{yield ['2026-03-08','2026-03-08 05:00:00','2026-03-09 04:00:00',23];yield ['2026-11-01','2026-11-01 04:00:00','2026-11-02 05:00:00',25];}
    public function testLeapDayAndOpenBoundariesAreSupported(): void
    {
        $parser=new WorkspaceCalendarRange();$r=$parser->parse(['dateTo'=>'2024-02-29'],'UTC');$this->assertNull($r['fromUtc']);$this->assertSame('2024-03-01 00:00:00',$r['toExclusiveUtc']->format('Y-m-d H:i:s'));$r=$parser->parse(['dateFrom'=>'2026-01-01'],'UTC');$this->assertNull($r['toExclusiveUtc']);$this->assertSame('2026-01-01',$r['dateFrom']);
    }
    #[DataProvider('invalidRanges')]
    public function testInvalidOrReversedCalendarRangesAreRejected(array $query): void
    {
        $this->expectException(UnprocessableEntityHttpException::class);(new WorkspaceCalendarRange())->parse($query,'UTC');
    }
    public static function invalidRanges(): iterable{yield [['dateFrom'=>'2025-02-29']];yield [['dateTo'=>'2026-13-01']];yield [['dateFrom'=>'2026-03-02','dateTo'=>'2026-03-01']];yield [['dateFrom'=>['2026-01-01']]];yield [['dateTo'=>'']];yield [['dateTo'=>'9999-12-31']];}
}
