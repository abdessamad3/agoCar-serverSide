<?php

declare(strict_types=1);
namespace App\Entity;

use Doctrine\ORM\Mapping as ORM;

#[ORM\Entity(readOnly: true)]
#[ORM\UniqueConstraint(name: 'uniq_private_file_key', columns: ['category', 'stored_name'])]
#[ORM\Index(name: 'idx_private_file_company', columns: ['company_id'])]
class StoredPrivateFile
{
    #[ORM\Id, ORM\GeneratedValue, ORM\Column] private ?int $id = null;
    #[ORM\ManyToOne(targetEntity: Company::class), ORM\JoinColumn(nullable: false, onDelete: 'RESTRICT')] private Company $company;
    #[ORM\ManyToOne(targetEntity: Bureau::class), ORM\JoinColumn(nullable: false, onDelete: 'RESTRICT')] private Bureau $bureau;
    #[ORM\Column(length: 30)] private string $category;
    #[ORM\Column(length: 255)] private string $storedName;
    #[ORM\Column] private int $byteSize;
    #[ORM\Column(length: 64)] private string $digest;
    #[ORM\Column(length: 100)] private string $mime;
    #[ORM\Column(length: 40, options: ['default'=>'upload'])] private string $origin = 'upload';
    #[ORM\Column] private int $actorUserId;
    #[ORM\Column(type: 'datetime_immutable')] private \DateTimeImmutable $recordedAt;

    public function __construct(Company $company, Bureau $bureau, string $category, string $name, int $bytes, string $digest, string $mime, int $actor, string $origin = 'upload')
    {
        $this->company = $company; $this->bureau = $bureau; $this->category = $category; $this->storedName = $name;
        $this->byteSize = $bytes; $this->digest = $digest; $this->mime = $mime; $this->actorUserId = $actor; $this->origin = $origin;
        $this->recordedAt = new \DateTimeImmutable('now', new \DateTimeZone('UTC'));
    }
    public function getId(): ?int {return $this->id;}
    public function data(): array
    {
        return ['id' => $this->id, 'companyId' => $this->company->getId(), 'agencyId' => $this->bureau->getId(),
            'category' => $this->category, 'storedName' => $this->storedName, 'bytes' => $this->byteSize,
            'digest' => $this->digest, 'mime' => $this->mime, 'origin' => $this->origin, 'originalOwnershipRecorded' => in_array($this->origin, ['upload','generated_display','backfill_saved_document_scope'], true), 'actorUserId' => $this->actorUserId, 'recordedAt' => $this->recordedAt->format(DATE_ATOM)];
    }
}
