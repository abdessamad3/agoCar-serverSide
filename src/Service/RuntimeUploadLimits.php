<?php
declare(strict_types=1);
namespace App\Service;
/** PHP's request/file limits are deployment constraints, not tenant allowances. */
final class RuntimeUploadLimits
{
    public static function bytes(string $value): ?int
    {
        $value=trim($value);if(in_array($value,['','0','-1'],true))return null;
        if(!preg_match('/\A([0-9]+)\s*([KMG]?)\z/i',$value,$m))throw new \RuntimeException('Invalid PHP upload size configuration.');
        $factor=match(strtoupper($m[2])){'K'=>1024,'M'=>1048576,'G'=>1073741824,default=>1};$n=(int)$m[1];return $n>intdiv(PHP_INT_MAX,$factor)?PHP_INT_MAX:$n*$factor;
    }
    public static function ceiling(int $configured): int
    {
        if($configured<1)throw new \RuntimeException('A positive upload transport ceiling is required.');$values=[$configured,2147483647];$file=self::bytes((string)ini_get('upload_max_filesize'));$post=self::bytes((string)ini_get('post_max_size'));if($file!==null)$values[]=$file;if($post!==null)$values[]=max(0,$post-2*1048576);return min($values);
    }
}
