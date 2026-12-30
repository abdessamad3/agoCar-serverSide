<?php
declare(strict_types=1);
namespace App\Service;
use Symfony\Component\HttpKernel\Exception\UnprocessableEntityHttpException;
/** Explicit-offset, already-occurred manual financial event times. */
final class FinancialActualTime
{
    public static function parse(mixed $v): \DateTimeImmutable
    {
        if(!is_string($v)||!preg_match('/\A[1-9][0-9]{3}-[0-9]{2}-[0-9]{2}T[0-9]{2}:[0-9]{2}:[0-9]{2}(?:Z|[+-](?:(?:0[0-9]|1[0-3]):[0-5][0-9]|14:00))\z/',$v))throw new UnprocessableEntityHttpException('Use an explicit-offset actual payment time.');
        $text=str_ends_with($v,'Z')?substr($v,0,-1).'+00:00':$v;$at=\DateTimeImmutable::createFromFormat('!Y-m-d\TH:i:sP',$text);
        if(!$at||$at->format('Y-m-d\TH:i:sP')!==$text||$at>new \DateTimeImmutable())throw new UnprocessableEntityHttpException('Use a real time that has already occurred.');$at=$at->setTimezone(new \DateTimeZone('UTC'));if((int)$at->format('Y')<1000||(int)$at->format('Y')>9999)throw new UnprocessableEntityHttpException('Payment time is outside storage limits.');return $at;
    }
}
