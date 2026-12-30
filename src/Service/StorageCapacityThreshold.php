<?php
declare(strict_types=1);
namespace App\Service;
/** Exact80-percent boundary without integer overflow or rounded-percent decisions. */
final class StorageCapacityThreshold
{
    public const PERCENT=80;
    public static function summarize(int $total,int $free): array
    {
        if($total<=0||$free<0||$free>$total)throw new \RuntimeException('Invalid storage capacity.');$used=$total-$free;$boundary=intdiv($total,5)*4+intdiv(($total%5)*4+4,5);
        return ['totalBytes'=>$total,'freeBytes'=>$free,'usedBytes'=>$used,'usagePercent'=>round($used/$total*100,2),'warningThresholdPercent'=>self::PERCENT,'warningReached'=>$used>=$boundary];
    }
}
