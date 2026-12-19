<?php

declare(strict_types=1);

namespace App\Entity;

use Doctrine\ORM\Mapping as ORM;

/** Preserve the existing extension history table; new rental flows do not write it. */
#[ORM\Entity(readOnly: true)]
#[ORM\Table(name: 'contract_extension')]
class LegacyContractExtension
{
    #[ORM\Id]
    #[ORM\GeneratedValue]
    #[ORM\Column]
    private ?int $id = null;

    #[ORM\ManyToOne(targetEntity: Contrat::class)]
    #[ORM\JoinColumn(nullable: false, onDelete: 'CASCADE')]
    private ?Contrat $contrat = null;

    #[ORM\Column(type: 'date')]
    private ?\DateTime $dateFrom = null;

    #[ORM\Column(type: 'date')]
    private ?\DateTime $dateTo = null;

    #[ORM\Column(type: 'text', nullable: true)]
    private ?string $notes = null;

    #[ORM\Column(type: 'datetime_immutable')]
    private ?\DateTimeImmutable $creeAu = null;

    public function getId(): ?int { return $this->id; }
    public function getContrat(): ?Contrat { return $this->contrat; }
    public function getDateFrom(): ?\DateTime { return $this->dateFrom; }
    public function getDateTo(): ?\DateTime { return $this->dateTo; }
    public function getNotes(): ?string { return $this->notes; }
    public function getCreeAu(): ?\DateTimeImmutable { return $this->creeAu; }
}
