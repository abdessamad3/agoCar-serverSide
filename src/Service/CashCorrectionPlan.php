<?php
declare(strict_types=1);
namespace App\Service;
/** Strict values and list order; JSON object member order carries no meaning. */
final class CashCorrectionPlan
{
    public static function canonical(array $value): string
    {
        $sort=static function(array $value)use(&$sort):array{
            if(!array_is_list($value))ksort($value);
            foreach($value as &$item)if(is_array($item))$item=$sort($item);
            return $value;
        };
        return json_encode($sort($value),JSON_THROW_ON_ERROR|JSON_PRESERVE_ZERO_FRACTION);
    }
}
