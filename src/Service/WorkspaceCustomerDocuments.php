<?php

declare(strict_types=1);

namespace App\Service;

use App\Entity\AgencyMembership;
use App\Entity\Client;
use App\Entity\ClientDocument;
use App\Entity\Utilisateur;
use App\Security\Workspace\WorkspaceAccess;
use App\Security\Workspace\WorkspaceAccessResolver;
use App\Security\Workspace\WorkspaceRequestContext;
use Doctrine\DBAL\LockMode;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Component\HttpFoundation\BinaryFileResponse;
use Symfony\Component\HttpFoundation\File\UploadedFile;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpKernel\Exception\AccessDeniedHttpException;
use Symfony\Component\HttpKernel\Exception\BadRequestHttpException;
use Symfony\Component\HttpKernel\Exception\HttpException;
use Symfony\Component\HttpKernel\Exception\NotFoundHttpException;

final class WorkspaceCustomerDocuments
{
    private const MIMES = ['image/jpeg' => 'jpg', 'image/png' => 'png', 'image/webp' => 'webp', 'image/heic'=>'heic', 'image/heif'=>'heif', 'application/pdf' => 'pdf'];
    public function __construct(private EntityManagerInterface $em, private WorkspaceRequestContext $context,
        private WorkspaceAccessResolver $resolver, private PrivateCustomerDocumentStorage $storage,
        private ActivityLogService $activity, private UploadLimits $limits, private PrivateImageDisplays $images) {}

    public static function metadata(ClientDocument $doc): array
    {
        return ['id' => $doc->getId(), 'documentType' => $doc->getDocumentType(),
            'originalName' => $doc->getOriginalName(), 'uploadedAt' => $doc->getUploadedAt()?->format('Y-m-d H:i:s'),
            'url' => '/api/client/'.$doc->getClient()->getId().'/documents/'.$doc->getId().'/download'];
    }

    public function listing(Utilisateur $user, Request $request, int $id): array
    {
        [$access, $client] = $this->resolve($user, $request, $id, 'customer.document_view');
        return array_map(fn(ClientDocument $doc)=>$this->outgoing($doc,$access->membership->getCompany()->getId()), $this->em->getRepository(ClientDocument::class)->findBy(['client' => $client], ['id' => 'DESC']));
    }

    public function download(Utilisateur $user, Request $request, int $id, int $docId): BinaryFileResponse
    {
        [$access, $client] = $this->resolve($user, $request, $id, 'customer.document_view');$doc=$this->document($client,$docId);
        $variant=$request->query->get('variant');if(array_diff(array_keys($request->query->all()),['variant'])||($variant!==null&&$variant!=='display'))throw new BadRequestHttpException('Invalid document variant.');
        if($variant==='display')return $this->images->response($access->membership->getCompany()->getId(),'customer_documents',$doc->getDocumentName());
        $this->images->assertOriginalIntegrity($access->membership->getCompany()->getId(),'customer_documents',$doc->getDocumentName());return $this->storage->response($doc);
    }

    public function upload(Utilisateur $user, Request $request, int $id): array
    {
        [$access, $client] = $this->resolve($user, $request, $id, 'customer.document_upload');
        if (array_diff(array_keys($request->request->all()), ['documentType']) || array_diff(array_keys($request->files->all()), ['file'])) {
            throw new BadRequestHttpException('Unsupported document fields.');
        }
        if ((int) $request->headers->get('Content-Length', '0') > $this->limits->requestMaximum()) throw new HttpException(413, 'Upload request is too large.');
        $file = $request->files->get('file');
        if ($file instanceof UploadedFile && in_array($file->getError(), [UPLOAD_ERR_INI_SIZE, UPLOAD_ERR_FORM_SIZE], true)) {
            throw new HttpException(413, 'The file exceeds the deployment upload limit.');
        }
        if (!$file instanceof UploadedFile || !$file->isValid()) throw new BadRequestHttpException('A valid upload is required.');
        if ($file->getSize() > $this->limits->transportMaximum()) throw new HttpException(413, 'The file exceeds the deployment upload limit.');
        if ($file->getSize() === 0) throw new BadRequestHttpException('Empty uploads are not allowed.');
        $extension = self::MIMES[$file->getMimeType()] ?? null;
        if (!$extension) throw new HttpException(415, 'Use JPG, PNG, WEBP, HEIC or PDF.');
        $type = $request->request->get('documentType', 'autre');
        if (!is_string($type) || !in_array($type, ['cin', 'passeport', 'permis', 'autre'], true)) throw new BadRequestHttpException('Invalid document type.');
        $name = null;$displayName=null;$artifact=null;
        try {
            $this->limits->assertAllowedForPreparation($access->membership->getCompany(),$file->getMimeType(),$file->getSize());
            $artifact=$this->images->stage($file);
            return $this->em->wrapInTransaction(function () use ($user, $access, $client, $file, $extension, $type, $artifact, &$name, &$displayName): array {
                $this->recheck($user, $access, $client, 'customer.document_upload');
                $this->limits->assertAllowed($access->membership->getCompany(), $file->getMimeType(), $file->getSize());
                $name = $this->storage->put($file, $extension);
                $this->images->recordUpload($access->membership->getCompany(),$access->bureau,'customer_documents',$name,$artifact,$user->getId(),function(UploadedFile $image)use(&$displayName):string{return $displayName=$this->storage->put($image,'webp');});
                if ($type !== 'autre') {
                    foreach ($this->em->getRepository(ClientDocument::class)->findBy(['client' => $client, 'documentType' => $type]) as $old) {
                        $old->setDeletedAt(new \DateTimeImmutable());
                        $this->activity->logArchive('ClientDocument', $old->getId(), self::metadata($old), $access->bureau);
                    }
                }
                $doc = (new ClientDocument())->setClient($client)->setDocumentType($type)->setDocumentName($name)
                    ->setOriginalName(PrivateCustomerDocumentStorage::safeOriginalName($file->getClientOriginalName()))
                    ->setUploadedAt(new \DateTimeImmutable());
                $this->em->persist($doc); $this->em->flush();
                $this->activity->logCreate('ClientDocument', $doc->getId(), self::metadata($doc), $access->bureau);
                return $this->outgoing($doc,$access->membership->getCompany()->getId());
            });
        } catch (\Throwable $failure) {
            if($displayName!==null&&$displayName!==$name)$this->storage->discard($displayName);
            if ($name !== null) $this->storage->discard($name);
            throw $failure;
        }finally{$this->images->discard($artifact);}
    }

    private function outgoing(ClientDocument $doc,int $companyId): array
    {
        $base=self::metadata($doc);return $base+$this->images->metadata($companyId,'customer_documents',$doc->getDocumentName(),$base['url']);
    }

    public function archive(Utilisateur $user, Request $request, int $id, int $docId): void
    {
        [$access, $client] = $this->resolve($user, $request, $id, 'customer.document_archive');
        $this->em->wrapInTransaction(function () use ($user, $access, $client, $docId): void {
            $this->recheck($user, $access, $client, 'customer.document_archive');
            $doc = $this->document($client, $docId);
            $doc->setDeletedAt(new \DateTimeImmutable());
            $this->activity->logArchive('ClientDocument', $doc->getId(), self::metadata($doc), $access->bureau);
        });
    }

    private function resolve(Utilisateur $user, Request $request, int $id, string $permission): array
    {
        $access = $this->context->selectedAgency($user, $request);
        if (!$access->allows($permission)) throw new AccessDeniedHttpException('Document permission is required.');
        $client = $this->em->getRepository(Client::class)->findOneBy(['id' => $id, 'bureau' => $access->bureau]);
        if (!$client) throw new NotFoundHttpException('Client introuvable');
        return [$access, $client];
    }

    private function document(Client $client, int $id): ClientDocument
    {
        $doc = $this->em->getRepository(ClientDocument::class)->findOneBy(['id' => $id, 'client' => $client]);
        if (!$doc) throw new NotFoundHttpException('Document not found.');
        return $doc;
    }

    private function recheck(Utilisateur $user, WorkspaceAccess $access, Client $client, string $permission): void
    {
        $this->em->refresh($user, LockMode::PESSIMISTIC_WRITE);
        $this->em->refresh($access->bureau, LockMode::PESSIMISTIC_WRITE);
        $this->em->refresh($access->membership, LockMode::PESSIMISTIC_WRITE);
        $assignment = $this->em->getRepository(AgencyMembership::class)->findOneBy(['membership' => $access->membership, 'bureau' => $access->bureau]);
        if ($assignment) $this->em->refresh($assignment, LockMode::PESSIMISTIC_WRITE);
        $current = $this->resolver->resolve($user, $access->membership->getCompany()->getId(), $access->bureau->getId());
        if (!$current->allows($permission)) throw new AccessDeniedHttpException('Document permission is required.');
        $this->em->refresh($client, LockMode::PESSIMISTIC_WRITE);
        if ($client->getBureau()?->getId() !== $current->bureau->getId() || $client->getDeletedAt() !== null) throw new NotFoundHttpException('Client introuvable');
    }
}
