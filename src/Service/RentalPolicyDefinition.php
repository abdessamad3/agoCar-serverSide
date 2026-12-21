<?php

declare(strict_types=1);
namespace App\Service;
use Symfony\Component\HttpKernel\Exception\UnprocessableEntityHttpException;

final class RentalPolicyDefinition
{
    public const DEFAULTS = [
        'refundReceiptPrintLimit' => 1,
        'cancellationRulesEnabled' => false, 'cancellationFeeType' => 'fixed', 'cancellationFeeValue' => '0.00',
        'minimumRentalDays' => 1, 'minimumAdvanceHours' => 0, 'preparationMinutes' => 60, 'lateGraceMinutes' => 60,
        'bookingExtraHoursEnabled' => false, 'bookingHourlyPrice' => '0.00', 'lateHoursEnabled' => false,
        'lateHourlyPrice' => '0.00', 'roundHours' => false, 'excessKmPrice' => '0.00',
        'shortRentalKmPerDay' => 250, 'unlimitedMileageFromDays' => 3, 'timezone' => 'Africa/Casablanca',
    ];
    public const DELEGATABLE = ['minimumRentalDays', 'minimumAdvanceHours', 'preparationMinutes', 'lateGraceMinutes', 'excessKmPrice', 'cancellationFeeValue'];

    public static function value(string $key, mixed $value): mixed
    {
        if (!array_key_exists($key, self::DEFAULTS)) throw new UnprocessableEntityHttpException('Unknown rental policy field.');
        $default = self::DEFAULTS[$key];
        if (is_bool($default)) {
            if (!is_bool($value)) throw new UnprocessableEntityHttpException('Policy switches must be booleans.');
        } elseif ($key === 'refundReceiptPrintLimit') {
            if (!is_int($value) || ($value !== -1 && ($value < 1 || $value > 10000))) throw new UnprocessableEntityHttpException('Use -1 for unlimited receipt copies, or a limit from 1 to 10000.');
        } elseif (is_int($default)) {
            $minimum = in_array($key, ['minimumRentalDays', 'unlimitedMileageFromDays'], true) ? 1 : 0;
            if (!is_int($value) || $value < $minimum || $value > 2147483647) throw new UnprocessableEntityHttpException('Invalid integer policy value.');
        } elseif ($key === 'cancellationFeeType') {
            if (!in_array($value, ['fixed', 'percentage'], true)) throw new UnprocessableEntityHttpException('Choose fixed or percentage cancellation fees.');
        } elseif ($key === 'timezone') {
            if (!is_string($value) || !in_array($value, \DateTimeZone::listIdentifiers(\DateTimeZone::ALL_WITH_BC), true)) throw new UnprocessableEntityHttpException('Use a valid IANA timezone.');
        } else $value = WorkspacePricingMoney::format(WorkspacePricingMoney::cents($value, false));
        return $value;
    }
    public static function defaultsDelegation(): array
    {
        $bounds = [];
        foreach (self::DELEGATABLE as $key) $bounds[$key] = ['min' => $key === 'minimumRentalDays' ? 1 : (in_array($key, ['excessKmPrice', 'cancellationFeeValue'], true) ? '0.00' : 0), 'max' => in_array($key, ['excessKmPrice', 'cancellationFeeValue'], true) ? '99999999.99' : 2147483647];
        return $bounds;
    }
    public static function bounds(mixed $data): ?array
    {
        if ($data === null) return null;
        if (!is_array($data)) throw new UnprocessableEntityHttpException('Delegation must be a field/bounds map.');
        $result = [];
        foreach ($data as $key => $range) {
            if (!is_string($key) || !in_array($key, self::DELEGATABLE, true) || !is_array($range) || array_diff(array_keys($range), ['min', 'max']) || !array_key_exists('min', $range) || !array_key_exists('max', $range)) throw new UnprocessableEntityHttpException('Invalid delegation field or bounds.');
            $range = ['min' => self::value($key, $range['min']), 'max' => self::value($key, $range['max'])];
            if (self::numeric($key, $range['min']) > self::numeric($key, $range['max'])) throw new UnprocessableEntityHttpException('Delegation minimum exceeds maximum.');
            $result[$key] = $range;
        }
        ksort($result); return $result;
    }
    public static function permitted(string $key, mixed $value, array $bounds): bool
    {
        if (!isset($bounds[$key])) return false;
        $number = self::numeric($key, $value);
        return $number >= self::numeric($key, $bounds[$key]['min']) && $number <= self::numeric($key, $bounds[$key]['max']);
    }
    private static function numeric(string $key, mixed $value): int { return in_array($key, ['excessKmPrice', 'cancellationFeeValue'], true) ? WorkspacePricingMoney::cents($value, false) : $value; }
}
