<?php
declare(strict_types=1);
namespace App\Service;
use Symfony\Component\HttpKernel\Exception\UnprocessableEntityHttpException;

/** Inclusive local calendar days represented as a half-open UTC interval. */
final class WorkspaceCalendarRange
{
    public function parse(array $query,string $timezone): array
    {
        $zone=new \DateTimeZone($timezone);
        $day=static function(string $key)use($query,$zone):?\DateTimeImmutable{
            if(!array_key_exists($key,$query))return null;
            $text=$query[$key];$value=is_string($text)&&preg_match('/\A[1-9][0-9]{3}-[0-9]{2}-[0-9]{2}\z/',$text)?\DateTimeImmutable::createFromFormat('!Y-m-d',$text,$zone):false;
            if(!$value||$value->format('Y-m-d')!==$text||(int)$value->format('Y')<1000||(int)$value->format('Y')>9998)throw new UnprocessableEntityHttpException('Use a valid local calendar date for '.$key.'.');
            return $value;
        };
        $from=$day('dateFrom');$to=$day('dateTo');
        if($from!==null&&$to!==null&&$from>$to)throw new UnprocessableEntityHttpException('The date range must be chronological.');
        return ['dateFrom'=>$from?->format('Y-m-d'),'dateTo'=>$to?->format('Y-m-d'),'timezone'=>$timezone,'fromUtc'=>$from?->setTimezone(new \DateTimeZone('UTC')),'toExclusiveUtc'=>$to?->modify('+1 day')->setTimezone(new \DateTimeZone('UTC'))];
    }
}
