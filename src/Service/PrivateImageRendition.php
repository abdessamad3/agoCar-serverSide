<?php

declare(strict_types=1);
namespace App\Service;

use Symfony\Component\Process\{ExecutableFinder,Process};

/** Raster-only private staging. Preserves source bytes; caller adopts or discards the result. */
final class PrivateImageRendition
{
    private const FORMATS=['image/jpeg'=>['JPEG','jpg'],'image/png'=>['PNG','png'],'image/webp'=>['WEBP','webp'],'image/heic'=>['HEIC','heic'],'image/heif'=>['HEIC','heic']];
    public function __construct(private string $directory,private string $publicDirectory,private string $binary='magick',private int $maximumInputBytes=67108864) {}

    private function root(bool $create): string
    {
        if(!str_starts_with($this->directory,'/')||preg_match('~(?:^|/)\.{1,2}(?:/|$)~',$this->directory))throw new ImageRenditionException('unsafe_work_storage');
        $directory=rtrim($this->directory,'/');$ancestor=$directory;
        while(!file_exists($ancestor)&&!is_link($ancestor)){$parent=dirname($ancestor);if($parent===$ancestor)throw new ImageRenditionException('unsafe_work_storage');$ancestor=$parent;}
        for($part=$ancestor;$part!=='/';$part=dirname($part))if(is_link($part))throw new ImageRenditionException('unsafe_work_storage');
        $actual=realpath($ancestor);$public=realpath($this->publicDirectory);
        if(!$actual||!$public||!is_dir($actual))throw new ImageRenditionException('unsafe_work_storage');$root=$actual.substr($directory,strlen($ancestor));
        if($root==='/'||$root===$public||str_starts_with($root,$public.'/'))throw new ImageRenditionException('unsafe_work_storage');
        if($create&&!is_dir($root)&&!mkdir($root,0700,true)&&!is_dir($root))throw new ImageRenditionException('work_storage_unavailable');
        return $root;
    }
    private function command(array $arguments,string $job): string
    {
        $binary=str_starts_with($this->binary,'/')?((is_file($this->binary)&&is_executable($this->binary))?realpath($this->binary):null):(preg_match('/\A[A-Za-z0-9._-]+\z/',$this->binary)?(new ExecutableFinder())->find($this->binary):null);if(!is_string($binary))throw new ImageRenditionException('decoder_unavailable');
        $limits=['-limit','memory','128MiB','-limit','map','256MiB','-limit','disk','512MiB','-limit','thread','1','-limit','time','20'];
        $arguments=($arguments[0]??null)==='identify'?['identify',...$limits,...array_slice($arguments,1)]:[...$limits,...$arguments];
        $process=new Process([$binary,...$arguments],null,['MAGICK_TEMPORARY_PATH'=>$job,'MAGICK_THREAD_LIMIT'=>'1']);$process->setTimeout(20);$bytes=0;$overflow=false;
        try{
            $process->run(function(string $type,string $buffer)use(&$bytes,&$overflow,$process):void{$bytes+=strlen($buffer);if($bytes>65536&&!$overflow){$overflow=true;try{$process->signal(9);}catch(\Throwable){}}});
            if($overflow)throw new ImageRenditionException('invalid_image');
            if(!$process->isSuccessful())throw new ImageRenditionException('invalid_image');return trim($process->getOutput());
        }catch(ImageRenditionException $e){throw $e;}catch(\Throwable $e){throw new ImageRenditionException('processing_failed',$e);}
        finally{if($process->isRunning())$process->stop(0.1);}
    }
    private function dimensions(string $input,string $job): array
    {
        $output=$this->command(['identify','-ping','-format','%m %w %h',$input],$job);
        if(!preg_match('/\A(JPEG|PNG|WEBP|HEIC|HEIF) ([1-9][0-9]{0,7}) ([1-9][0-9]{0,7})\z/',$output,$match))throw new ImageRenditionException('invalid_image');
        $width=(int)$match[2];$height=(int)$match[3];if($width>16000||$height>16000||$width*$height>40000000)throw new ImageRenditionException('pixel_limit');return [$width,$height];
    }
    public function render(string $source): array
    {
        clearstatcache(true,$source);$stat=@lstat($source);$path=realpath($source);$public=realpath($this->publicDirectory);
        if(!$stat||!$path||!$public||($stat['mode']&0170000)!==0100000||is_link($source)||!is_readable($path)||str_starts_with($path,$public.'/'))throw new ImageRenditionException('unsafe_source');
        if($stat['size']<1||$stat['size']>$this->maximumInputBytes)throw new ImageRenditionException('input_size_limit');
        $mime=@(new \finfo(FILEINFO_MIME_TYPE))->file($path);$format=is_string($mime)?(self::FORMATS[$mime]??null):null;
        if(!$format)throw new ImageRenditionException('unsupported_format');
        $digest=@hash_file('sha256',$path);if(!is_string($digest))throw new ImageRenditionException('unreadable_source');
        $root=$this->root(true);$jobId=bin2hex(random_bytes(16));$job=$root.'/img-'.$jobId;
        if(!mkdir($job,0700))throw new ImageRenditionException('work_storage_unavailable');
        try{
            $copy=$job.'/source.'.$format[1];if(!copy($path,$copy)||!chmod($copy,0600)||filesize($copy)!==$stat['size']||!hash_equals($digest,(string)@hash_file('sha256',$copy)))throw new ImageRenditionException('source_changed');
            $input=$format[0].':'.$copy.'[0]';[$width,$height]=$this->dimensions($input,$job);$preview=$job.'/display.webp';
            $this->command([$input,'-auto-orient','-strip','-thumbnail','1600x1600>','-quality','82','WEBP:'.$preview],$job);
            clearstatcache(true,$preview);if(!is_file($preview)||is_link($preview)||!chmod($preview,0600)||filesize($preview)<1||filesize($preview)>8*1048576)throw new ImageRenditionException('invalid_output');
            if((new \finfo(FILEINFO_MIME_TYPE))->file($preview)!=='image/webp')throw new ImageRenditionException('invalid_output');
            [$previewWidth,$previewHeight]=$this->dimensions('WEBP:'.$preview.'[0]',$job);
            if(max($previewWidth,$previewHeight)>1600||!hash_equals($digest,(string)@hash_file('sha256',$path)))throw new ImageRenditionException('source_changed');
            // The input copy is not part of the retained artifact or upload allocation.
            unlink($copy);
            return ['jobId'=>$jobId,'path'=>$preview,'mime'=>'image/webp','size'=>filesize($preview),'digest'=>hash_file('sha256',$preview),
                'originalMime'=>$mime,'originalSize'=>$stat['size'],'originalDigest'=>$digest,'originalWidth'=>$width,'originalHeight'=>$height,
                'width'=>$previewWidth,'height'=>$previewHeight,'sourcePreserved'=>true,'orientationApplied'=>true,'displayMetadataStripped'=>true];
        }catch(\Throwable $e){$this->discard($jobId);if($e instanceof ImageRenditionException)throw $e;throw new ImageRenditionException('processing_failed',$e);}
    }
    public function discard(string $jobId): void
    {
        if(!preg_match('/\A[0-9a-f]{32}\z/',$jobId))throw new \InvalidArgumentException('Invalid private image job identifier.');
        $root=$this->root(false);$job=$root.'/img-'.$jobId;if(!file_exists($job)&&!is_link($job))return;
        if(is_link($job)||!is_dir($job)||realpath($job)!==$job)throw new ImageRenditionException('unsafe_work_storage');
        $iterator=new \RecursiveIteratorIterator(new \RecursiveDirectoryIterator($job,\FilesystemIterator::SKIP_DOTS),\RecursiveIteratorIterator::CHILD_FIRST);
        foreach($iterator as $file){if($file->isDir()&&!$file->isLink())rmdir($file->getPathname());else unlink($file->getPathname());}rmdir($job);
    }
}
