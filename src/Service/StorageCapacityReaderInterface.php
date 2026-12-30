<?php
declare(strict_types=1);
namespace App\Service;
interface StorageCapacityReaderInterface
{
    /** @return array{device:string,totalBytes:int,freeBytes:int} */
    public function measure(string $directory): array;
}
