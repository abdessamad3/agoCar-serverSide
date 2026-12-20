<?php

declare(strict_types=1);

namespace App\Service;

use Symfony\Component\HttpKernel\Exception\UnprocessableEntityHttpException;

/** Exact two-decimal seasonal adjustments; no floating point or intermediate overflow. */
final class WorkspacePricingMoney
{
    public const MAX = 9999999999;

    public static function cents(mixed $value, bool $signed = true): int
    {
        if ((!is_string($value) && !is_int($value)) || !preg_match('/\A(-?)([0-9]{1,8})(?:\.([0-9]{1,2}))?\z/', (string) $value, $m)) throw new UnprocessableEntityHttpException('Use a decimal string with at most two decimal places.');
        $amount = (int) $m[2] * 100 + (int) str_pad($m[3] ?? '', 2, '0');
        if ($m[1] === '-') $amount = -$amount;
        if (!$signed && $amount < 0) throw new UnprocessableEntityHttpException('The base rate cannot be negative.');
        return $amount;
    }

    public static function format(int $cents): string
    {
        $abs = abs($cents);
        return ($cents < 0 ? '-' : '').intdiv($abs, 100).'.'.str_pad((string) ($abs % 100), 2, '0', STR_PAD_LEFT);
    }

    public static function adjusted(int $base, int $adjustment, string $type): int
    {
        if (!in_array($type, ['percentage', 'fixed'], true)) throw new UnprocessableEntityHttpException('Invalid seasonal adjustment type.');
        if ($type === 'percentage') {
            $factor = 10000 + $adjustment;
            $result = $factor <= 0 ? 0 : intdiv($base, 10000) * $factor + intdiv(($base % 10000) * $factor + 5000, 10000);
        } else $result = max(0, $base + $adjustment);
        if ($result > self::MAX) throw new UnprocessableEntityHttpException('Adjusted daily price exceeds supported limits.');
        return $result;
    }
}
