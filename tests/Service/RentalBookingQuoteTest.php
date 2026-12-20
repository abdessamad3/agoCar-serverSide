<?php

declare(strict_types=1);

namespace App\Tests\Service;

use App\Service\RentalBookingQuote;
use App\Service\RentalPolicyDefinition;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use Symfony\Component\HttpKernel\Exception\ConflictHttpException;
use Symfony\Component\HttpKernel\Exception\UnprocessableEntityHttpException;

final class RentalBookingQuoteTest extends TestCase
{
    private function quote(string $end, array $changes = [], array $rules = [], string $start = '2030-01-01 10:00', string $base = '300.00'): array
    {
        $policy = array_replace(RentalPolicyDefinition::DEFAULTS, $changes);
        $zone = new \DateTimeZone($policy['timezone']);
        return (new RentalBookingQuote())->calculate($base, new \DateTimeImmutable($start, $zone), new \DateTimeImmutable($end, $zone), $policy, $rules, new \DateTimeImmutable('2029-12-01'));
    }
    private function rule(int $id, string $start, string $end, string $value, bool $specific = false, string $type = 'fixed'): array
    {
        return ['id' => $id, 'version' => 2, 'start' => $start, 'end' => $end, 'value' => $value, 'vehicleSpecific' => $specific, 'type' => $type];
    }
    public function testDisabledHoursDoNotForgiveFullDaysOrApplyLateGrace(): void
    {
        $q = $this->quote('2030-01-03 22:00', ['lateGraceMinutes' => 5000, 'lateHoursEnabled' => true, 'lateHourlyPrice' => '90.00']);
        $this->assertSame('600.00', $q['estimatedTotal']); $this->assertSame(2, $q['fullDays']);
        $this->assertSame(0, $q['extraHours']['chargedHours']); $this->assertTrue($q['policyChecksPassed']);
    }
    #[DataProvider('rounding')]
    public function testHourRoundingAndDailyCap(string $end, bool $round, string $rate, int $hours, string $total): void
    {
        $q = $this->quote($end, ['bookingExtraHoursEnabled' => true, 'bookingHourlyPrice' => $rate, 'roundHours' => $round]);
        $this->assertSame($hours, $q['extraHours']['chargedHours']); $this->assertSame($total, $q['estimatedTotal']);
    }
    public static function rounding(): iterable
    {
        yield ['2030-01-02 11:29:59', true, '50.00', 1, '350.00'];
        yield ['2030-01-02 11:30:00', true, '50.00', 2, '400.00'];
        yield ['2030-01-02 11:59:59', false, '50.00', 1, '350.00'];
        yield ['2030-01-02 18:00', true, '50.00', 8, '600.00'];
        yield ['2030-01-02 10:30', true, '0.00', 1, '300.00'];
    }
    public function testEachDailyUnitUsesItsStartSeasonWithoutSplittingAtMidnight(): void
    {
        $rules = [$this->rule(1, '2030-01-03', '2030-01-04', '100.00')];
        $q = $this->quote('2030-01-05 10:00', [], $rules);
        $this->assertSame('1400.00', $q['estimatedTotal']);
        $this->assertSame(['300.00', '300.00', '400.00', '400.00'], array_column($q['dailyUnits'], 'dailyPrice'));
        $this->assertSame(2, $q['dailyUnits'][2]['rule']['version']);
    }
    public function testSpecificRuleWinsDefaultAndPartialHoursUseTheirSeasonCap(): void
    {
        $q = $this->quote('2030-01-02 18:00', ['bookingExtraHoursEnabled' => true, 'bookingHourlyPrice' => '80.00'], [
            $this->rule(1, '2030-01-01', '2030-01-03', '100.00'), $this->rule(2, '2030-01-02', '2030-01-02', '-100.00', true)]);
        $this->assertSame('600.00', $q['estimatedTotal']); $this->assertSame('200.00', $q['extraHours']['dailyCap']);
        $this->assertSame(2, $q['extraHours']['rule']['id']);
    }
    public function testOverlappingTopPriorityRulesRefuseAmbiguousCalculation(): void
    {
        $this->expectException(ConflictHttpException::class);
        $this->quote('2030-01-02 10:00', [], [$this->rule(1, '2030-01-01', '2030-01-01', '1.00'), $this->rule(2, '2030-01-01', '2030-01-01', '2.00')]);
    }
    #[DataProvider('dst')]
    public function testSameLocalClockAcrossDstIsOneDay(string $start, string $end): void
    {
        $q = $this->quote($end, ['timezone' => 'Europe/Paris', 'bookingExtraHoursEnabled' => true, 'bookingHourlyPrice' => '50.00'], [], $start);
        $this->assertSame(1, $q['fullDays']); $this->assertSame('300.00', $q['estimatedTotal']);
        $this->assertSame(0, $q['extraHours']['remainingSeconds']);
    }
    public static function dst(): iterable
    {
        yield ['2030-03-30 10:00', '2030-03-31 10:00'];
        yield ['2030-10-26 10:00', '2030-10-27 10:00'];
    }
    public function testNonexistentDailyBoundaryDoesNotShiftSubsequentDays(): void
    {
        $q = $this->quote('2030-04-01 02:30', ['timezone' => 'Europe/Paris'], [], '2030-03-30 02:30');
        $this->assertSame(2, $q['fullDays']); $this->assertSame('2030-04-01T02:30:00+02:00', $q['dailyUnits'][1]['end']);
    }
    public function testMinimumDaysAndAdvanceAreSeparateViolations(): void
    {
        $q = $this->quote('2030-01-02 10:00', ['minimumRentalDays' => 2, 'minimumAdvanceHours' => 1000]);
        $this->assertSame(['minimum_rental_days', 'minimum_advance_hours'], $q['policyViolations']);
        $this->assertFalse($q['policyChecksPassed']);
    }
    public function testExactPercentRoundingAndZeroFloor(): void
    {
        $q = $this->quote('2030-01-03 10:00', [], [$this->rule(1, '2030-01-01', '2030-01-01', '50.00', false, 'percentage'), $this->rule(2, '2030-01-02', '2030-01-02', '-10.00')], base: '0.01');
        $this->assertSame('0.02', $q['estimatedTotal']);
    }
    public function testOverflowIsRejected(): void
    {
        $this->expectException(UnprocessableEntityHttpException::class);
        $this->quote('2030-01-03 10:00', base: '99999999.99');
    }
    public function testDurationIsBoundedEvenForFreeRates(): void
    {
        $this->expectException(UnprocessableEntityHttpException::class);
        $this->quote('2100-01-01 10:00', base: '0.00');
    }
}
