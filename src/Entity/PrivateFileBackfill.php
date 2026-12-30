<?php

declare(strict_types=1);
namespace App\Entity;

use Doctrine\ORM\Mapping as ORM;

#[ORM\Entity(readOnly: true)]
#[ORM\UniqueConstraint(name: 'uniq_file_backfill_key', columns: ['company_id','request_key'])]
class PrivateFileBackfill
{
    #[ORM\Id, ORM\GeneratedValue, ORM\Column] private ?int $id = null;
    #[ORM\ManyToOne(targetEntity: Company::class), ORM\JoinColumn(nullable: false, onDelete: 'RESTRICT')] private Company $company;
    #[ORM\ManyToOne(targetEntity: StoredPrivateFile::class), ORM\JoinColumn(nullable: false, onDelete: 'RESTRICT')] private StoredPrivateFile $file;
    #[ORM\Column(length: 100)] private string $requestKey;
    #[ORM\Column(type: 'json')] private array $reviewedRequest;
    #[ORM\Column(type: 'json')] private array $fileEvidence;
    #[ORM\Column] private int $actorUserId;
    #[ORM\Column(type: 'datetime_immutable')] private \DateTimeImmutable $recordedAt;

    public function __construct(Company $company,StoredPrivateFile $file,array $request,int $actor)
    {
        $this->company=$company;$this->file=$file;$this->requestKey=$request['requestKey'];$this->reviewedRequest=$request;
        $this->fileEvidence=array_intersect_key($file->data(),array_flip(['companyId','agencyId','category','storedName','bytes','digest','mime','origin','actorUserId']));
        $this->actorUserId=$actor;$this->recordedAt=new \DateTimeImmutable('now',new \DateTimeZone('UTC'));
    }
    public function getId(): ?int {return $this->id;}
    public function file(): StoredPrivateFile {return $this->file;}
    public function request(): array {return $this->reviewedRequest;}
    public function evidence(): array {return $this->fileEvidence;}
    public function data(): array
    {
        return ['id'=>$this->id,'companyId'=>$this->company->getId(),'registryFileId'=>$this->file->getId(),
            'category'=>$this->reviewedRequest['category'],'sourceId'=>$this->reviewedRequest['sourceId'],'requestKey'=>$this->requestKey,
            'registeredBytes'=>$this->fileEvidence['bytes'],'origin'=>$this->fileEvidence['origin'],'originalOwnershipRecorded'=>in_array($this->fileEvidence['origin'],['upload','backfill_saved_document_scope'],true),
            'reason'=>$this->reviewedRequest['reason'],'actorUserId'=>$this->actorUserId,'recordedAt'=>$this->recordedAt->format(DATE_ATOM),
            'physicalFileChanged'=>false,'historicalOwnershipReconstructed'=>false];
    }
}
