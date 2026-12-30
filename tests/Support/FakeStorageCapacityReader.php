<?php
declare(strict_types=1);
namespace App\Tests\Support;
use App\Service\StorageCapacityReaderInterface;
final class FakeStorageCapacityReader implements StorageCapacityReaderInterface
{
    public function __construct(public array $sample=['device'=>'test-volume','totalBytes'=>1000,'freeBytes'=>200]){}
    public function measure(string $directory): array{return $this->sample;}
}
