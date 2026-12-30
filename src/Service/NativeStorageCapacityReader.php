<?php
declare(strict_types=1);
namespace App\Service;
final class NativeStorageCapacityReader implements StorageCapacityReaderInterface
{
    public function measure(string $directory): array
    {
        clearstatcache(true,$directory);$stat=@stat($directory);$total=@disk_total_space($directory);$free=@disk_free_space($directory);
        if(!$stat||$total===false||$free===false||$total>PHP_INT_MAX||$free>PHP_INT_MAX)throw new \RuntimeException('Storage capacity is unavailable.');return ['device'=>(string)$stat['dev'],'totalBytes'=>(int)$total,'freeBytes'=>(int)$free];
    }
}
