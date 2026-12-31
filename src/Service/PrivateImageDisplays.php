<?php

declare(strict_types=1);
namespace App\Service;

use App\Entity\{Bureau,Company,PrivateImageDisplay,StoredPrivateFile};
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Component\HttpFoundation\{BinaryFileResponse,ResponseHeaderBag};
use Symfony\Component\HttpFoundation\File\UploadedFile;
use Symfony\Component\HttpKernel\Exception\{ConflictHttpException,HttpException,NotFoundHttpException};

final class PrivateImageDisplays
{
    public function __construct(private EntityManagerInterface $em,private PrivateImageRendition $renderer,private StoredPrivateFileRegistry $registry,private PrivateStoredFileMeter $meter) {}
    public function stage(UploadedFile $file): ?array
    {
        if($file->getMimeType()==='application/pdf')return null;
        try{return $this->renderer->render($file->getPathname());}
        catch(ImageRenditionException $e){$status=match($e->reason){'unsupported_format'=>415,'input_size_limit','pixel_limit'=>413,'decoder_unavailable','unsafe_work_storage','work_storage_unavailable'=>503,default=>422};throw new HttpException($status,'A private display image could not be prepared.',$e);}
    }
    public function discard(?array $artifact): void {if($artifact!==null)$this->renderer->discard($artifact['jobId']);}
    public function recordUpload(Company $company,Bureau $agency,string $category,string $name,?array $artifact,int $actor,callable $storeDisplay,?array $expectedOriginal=null): StoredPrivateFile
    {
        $prepared=$artifact===null?null:['size'=>$artifact['originalSize'],'digest'=>$artifact['originalDigest'],'mime'=>$artifact['originalMime']];
        if($prepared!==null&&$expectedOriginal!==null)foreach($prepared as $key=>$value)if(($expectedOriginal[$key]??null)!==$value)throw new ConflictHttpException('Upload content changed during display preparation.');
        $expected=$expectedOriginal??$prepared;
        $original=$this->registry->record($company,$agency,$category,$name,$actor,$expected);
        if($artifact===null){if($original->data()['mime']!=='application/pdf')throw new ConflictHttpException('Image display evidence is missing.');return $original;}
        $reuse=$artifact['originalMime']==='image/webp'&&$artifact['originalSize']===$artifact['size']&&hash_equals($artifact['originalDigest'],$artifact['digest']);
        if($reuse)$display=$original;
        else{
            $displayName=$storeDisplay(new UploadedFile($artifact['path'],'display.webp','image/webp',null,true));
            $display=$this->registry->record($company,$agency,$category,$displayName,$actor,['size'=>$artifact['size'],'digest'=>$artifact['digest'],'mime'=>'image/webp'],'generated_display');
        }
        $this->em->persist(new PrivateImageDisplay($original,$display,$artifact));return $original;
    }
    private function source(int $companyId,string $category,?string $name): ?StoredPrivateFile
    {
        if($name===null)return null;$source=$this->em->getRepository(StoredPrivateFile::class)->findOneBy(['category'=>$category,'storedName'=>$name]);
        if($source&&$source->data()['companyId']!==$companyId)throw new NotFoundHttpException('Document not found.');return $source;
    }
    private function variant(int $companyId,string $category,?string $name): ?PrivateImageDisplay
    {
        $source=$this->source($companyId,$category,$name);if(!$source)return null;
        $variant=$this->em->getRepository(PrivateImageDisplay::class)->findOneBy(['original'=>$source]);if(!$variant)return null;
        foreach([[$variant->original()->data(),$variant->originalEvidence()],[$variant->display()->data(),$variant->displayEvidence()]] as [$actual,$expected]){
            foreach($expected as $key=>$value)if(($actual[$key]??null)!==$value)throw new ConflictHttpException('Private image evidence requires reconciliation.');
            if($actual['companyId']!==$companyId||$actual['category']!==$category)throw new ConflictHttpException('Private image scope requires reconciliation.');
        }
        $display=$variant->display()->data();$dimensions=$variant->dimensions();if($display['mime']!=='image/webp'||min($dimensions)<1||max($dimensions)>1600)throw new ConflictHttpException('Private display image metadata requires reconciliation.');return $variant;
    }
    public function metadata(int $companyId,string $category,?string $name,string $originalUrl): array
    {
        $variant=$this->variant($companyId,$category,$name);if(!$variant)return [];$data=$variant->display()->data();
        return ['displayImage'=>['url'=>$originalUrl.'?variant=display','mime'=>'image/webp','size'=>$data['bytes'],...$variant->dimensions()]];
    }
    private function checkedFile(array $data): string
    {
        $this->meter->reset();$file=$this->meter->inspect($data['category'],$data['storedName']);if($file['status']!=='ok'||!$file['readable'])throw new NotFoundHttpException('Document not found.');
        $mime=@(new \finfo(FILEINFO_MIME_TYPE))->file($file['key']);$digest=@hash_file('sha256',$file['key']);
        if($file['bytes']!==$data['bytes']||!is_string($digest)||!hash_equals($data['digest'],$digest)||$mime!==$data['mime'])throw new ConflictHttpException('Stored document content requires reconciliation.');return $file['key'];
    }
    public function assertOriginalIntegrity(int $companyId,string $category,?string $name): void
    {
        $source=$this->source($companyId,$category,$name);if($source)$this->checkedFile($source->data());
    }
    public function originalResponse(int $companyId,string $category,string $name,string $originalName): BinaryFileResponse
    {
        $source=$this->source($companyId,$category,$name);if(!$source)throw new NotFoundHttpException('Document not found.');$data=$source->data();$path=$this->checkedFile($data);
        $extension=['image/jpeg'=>'jpg','image/png'=>'png','image/webp'=>'webp','image/heic'=>'heic','image/heif'=>'heif','application/pdf'=>'pdf'][$data['mime']]??null;if(!$extension)throw new NotFoundHttpException('Document not found.');
        $safe=PrivateCustomerDocumentStorage::safeOriginalName($originalName);$name=(pathinfo($safe,PATHINFO_FILENAME)?:'document').'.'.$extension;$fallback=preg_replace('/[^A-Za-z0-9._-]/','_',$name)?:'document';
        $response=new BinaryFileResponse($path);$response->headers->set('Content-Type',$data['mime']);$response->setContentDisposition(ResponseHeaderBag::DISPOSITION_ATTACHMENT,$name,$fallback);
        $response->headers->set('Cache-Control','private, no-store, max-age=0');$response->headers->set('X-Content-Type-Options','nosniff');$response->headers->set('Vary','Authorization, X-Company-ID, X-Agency-ID');return $response;
    }
    public function response(int $companyId,string $category,?string $name): BinaryFileResponse
    {
        $variant=$this->variant($companyId,$category,$name);if(!$variant)throw new NotFoundHttpException('Display image not found.');$path=$this->checkedFile($variant->display()->data());
        $response=new BinaryFileResponse($path);$response->headers->set('Content-Type','image/webp');$response->setContentDisposition(ResponseHeaderBag::DISPOSITION_INLINE,'display.webp');
        $response->headers->set('Cache-Control','private, no-store, max-age=0');$response->headers->set('X-Content-Type-Options','nosniff');$response->headers->set('Vary','Authorization, X-Company-ID, X-Agency-ID');return $response;
    }
}
