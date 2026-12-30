<?php
declare(strict_types=1);
namespace App\Service;

/** JSON object field order is immaterial; list order and scalar types remain significant. */
final class JsonSnapshotEquality
{
    public static function same(array $left,array $right): bool{return self::ordered($left)===self::ordered($right);}
    private static function ordered(array $value): array
    {
        foreach($value as &$child)if(is_array($child))$child=self::ordered($child);unset($child);
        if(!array_is_list($value))ksort($value);return $value;
    }
}
