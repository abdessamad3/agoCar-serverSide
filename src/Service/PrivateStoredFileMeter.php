<?php
declare(strict_types=1);
namespace App\Service;
/** Reads registered file sizes only; never streams bytes, creates directories or removes files. */
final class PrivateStoredFileMeter
{
    private array $roots=[];
    public function __construct(private array $directories,private string $publicDirectory){}
    public function reset(): void{$this->roots=[];}
    private function root(string $category): array
    {
        if(isset($this->roots[$category]))return $this->roots[$category];$directory=$this->directories[$category]??null;if(!is_string($directory)||!str_starts_with($directory,'/'))return $this->roots[$category]=['safe'=>false,'root'=>null];$ancestor=$directory;
        while(!file_exists($ancestor)&&!is_link($ancestor)){$parent=dirname($ancestor);if($parent===$ancestor)return $this->roots[$category]=['safe'=>false,'root'=>null];$ancestor=$parent;}
        $actual=realpath($ancestor);$public=realpath($this->publicDirectory);if(!$actual||!$public||!is_dir($actual)||$actual===$public||str_starts_with($actual,$public.'/'))return $this->roots[$category]=['safe'=>false,'root'=>null];$root=realpath($directory);return $this->roots[$category]=['safe'=>true,'root'=>$root===false?null:$root];
    }
    public function configured(string $category): bool{return $this->root($category)['safe'];}
    public function inspect(string $category,mixed $name): array
    {
        $r=$this->root($category);if(!$r['safe'])return ['status'=>'configuration'];if(!is_string($name)||!preg_match('/\A[A-Za-z0-9][A-Za-z0-9._-]{0,254}\z/',$name))return ['status'=>'unsafe'];if($r['root']===null)return ['status'=>'missing'];$candidate=$r['root'].'/'.$name;clearstatcache(true,$candidate);if(is_link($candidate))return ['status'=>'unsafe'];$path=realpath($candidate);if(!$path||!is_file($path))return ['status'=>'missing'];if(dirname($path)!==$r['root'])return ['status'=>'unsafe'];$size=@filesize($path);if($size===false||!is_int($size)||$size<0)return ['status'=>'unreadable'];return ['status'=>'ok','bytes'=>$size,'readable'=>is_readable($path),'key'=>$path];
    }
}
