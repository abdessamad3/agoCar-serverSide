<?php
declare(strict_types=1);
namespace App\Service;
/** Read-only capacity of configured private backend volumes, not per-company quotas. */
final class BackendStorageProbe
{
    public function __construct(private array $directories,private string $publicDirectory,private StorageCapacityReaderInterface $reader){}
    private function ancestor(string $directory): string
    {
        if(!str_starts_with($directory,'/'))throw new \RuntimeException('Unsafe storage configuration.');$path=$directory;
        while(!file_exists($path)&&!is_link($path)){$parent=dirname($path);if($parent===$path)throw new \RuntimeException('Storage location is unavailable.');$path=$parent;}
        $root=realpath($path);$public=realpath($this->publicDirectory);if(!$root||!$public||!is_dir($root)||$root===$public||str_starts_with($root,$public.'/'))throw new \RuntimeException('Unsafe storage configuration.');return $root;
    }
    public function report(): array
    {
        $volumes=[];$categories=[];$issues=[];
        foreach($this->directories as $category=>$directory){
            try{if(!is_string($directory))throw new \RuntimeException('Unsafe storage configuration.');$path=$this->ancestor($directory);$sample=$this->reader->measure($path);if(!is_string($sample['device']??null)||$sample['device']===''||!is_int($sample['totalBytes']??null)||!is_int($sample['freeBytes']??null))throw new \RuntimeException('Invalid storage sample.');$capacity=StorageCapacityThreshold::summarize($sample['totalBytes'],$sample['freeBytes']);$key='volume-'.substr(hash('sha256',$sample['device']),0,16);
                if(isset($volumes[$key])){if($volumes[$key]['totalBytes']!==$capacity['totalBytes'])throw new \RuntimeException('Capacity changed during observation.');if($capacity['freeBytes']<$volumes[$key]['freeBytes'])$volumes[$key]=array_replace($volumes[$key],$capacity);$volumes[$key]['categories'][]=$category;}
                else $volumes[$key]=['id'=>$key,'categories'=>[$category]]+$capacity;
                $categories[]=['category'=>$category,'volumeId'=>$key,'directoryExists'=>is_dir($directory),'capacityAvailable'=>true];
            }catch(\RuntimeException){$categories[]=['category'=>$category,'volumeId'=>null,'capacityAvailable'=>false];$issues[]=['type'=>'storage_capacity_unavailable','category'=>$category];}
        }
        $warnings=$issues;foreach($volumes as $volume)if($volume['warningReached'])$warnings[]=['type'=>'storage_usage_threshold','volumeId'=>$volume['id'],'usagePercent'=>$volume['usagePercent'],'thresholdPercent'=>StorageCapacityThreshold::PERCENT];
        return ['scope'=>'backend_private_storage_volumes','measurement'=>'filesystem_capacity','measuredAt'=>(new \DateTimeImmutable('now',new \DateTimeZone('UTC')))->format(DATE_ATOM),'volumes'=>array_values($volumes),'categories'=>$categories,'warnings'=>$warnings,'requiresAttention'=>$warnings!==[],'allVolumesMeasured'=>$issues===[],'companyFileQuotasIncluded'=>false,'readOnly'=>true];
    }
}
