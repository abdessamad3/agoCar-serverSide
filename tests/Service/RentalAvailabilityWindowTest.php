<?php

declare(strict_types=1);
namespace App\Tests\Service;

use App\Service\RentalAvailabilityWindow;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use Symfony\Component\HttpKernel\Exception\BadRequestHttpException;

final class RentalAvailabilityWindowTest extends TestCase
{
    #[DataProvider('intervals')]
    public function testPreparationBoundariesAndDst(string $bookingStart, string $bookingEnd, string $start, string $end, int $minutes, bool $blocked): void
    {
        $w = new RentalAvailabilityWindow(); $zone = new \DateTimeZone('Europe/Paris');
        [$a, $b] = $w->requested(new \DateTimeImmutable($start), new \DateTimeImmutable($end), $zone);
        $this->assertSame($blocked, $w->blocks($bookingStart, $bookingEnd, $zone, $a, $b, $minutes));
    }
    public static function intervals(): iterable
    {
        yield ['2030-01-01 10:00:00', '2030-01-02 10:00:00', '2030-01-02 10:59:59', '2030-01-03 10:00', 60, true];
        yield ['2030-01-01 10:00:00', '2030-01-02 10:00:00', '2030-01-02 11:00', '2030-01-03 10:00', 60, false];
        yield ['2030-01-01 10:00:00', '2030-01-02 10:00:00', '2030-01-02 10:00', '2030-01-03 10:00', 0, false];
        yield ['2030-01-02 10:00:00', '2030-01-03 10:00:00', '2030-01-01 10:00', '2030-01-02 09:00', 60, false];
        yield ['2030-01-02 10:00:00', '2030-01-03 10:00:00', '2030-01-01 10:00', '2030-01-02 09:00:01', 60, true];
        yield ['2030-03-30 10:00:00', '2030-03-31 01:30:00', '2030-03-31 03:00', '2030-04-01 10:00', 60, true];
        yield ['2030-03-30 10:00:00', '2030-03-31 01:30:00', '2030-03-31 03:30', '2030-04-01 10:00', 60, false];
        yield ['2030-10-27 02:30:00', '2030-10-27 02:45:00', '2030-10-27 03:30', '2030-10-28 10:00', 60, true];
        yield ['2030-03-31 02:30:00', '2030-03-31 04:00:00', '2030-03-31 05:00', '2030-04-01 10:00', 0, true];
    }
    #[DataProvider('invalidTimes')]
    public function testInvalidAndAmbiguousRequestedWallTimesAreRejected(string $start): void
    {
        $this->expectException(BadRequestHttpException::class);
        (new RentalAvailabilityWindow())->requested(new \DateTimeImmutable($start), new \DateTimeImmutable('2031-01-01'), new \DateTimeZone('Europe/Paris'));
    }
    public static function invalidTimes(): iterable { yield ['2030-03-31 02:30']; yield ['2030-10-27 02:30']; yield ['0999-01-01']; }
    public function testFixedTimezoneAliasesDoNotRequireTransitionTables(): void
    {
        $w = new RentalAvailabilityWindow();
        $this->assertCount(1, $w->instants('2030-01-01 10:00:00', new \DateTimeZone('GMT')));
    }
    public function testLargePreparationEnvelopeIsClampedToDatabaseRange(): void
    {
        $this->assertSame(['1000-01-01 00:00:00', '9999-12-31 23:59:59'], (new RentalAvailabilityWindow())->envelope(new \DateTimeImmutable('1000-01-02'), new \DateTimeImmutable('9999-12-30'), 2147483647));
    }
}
