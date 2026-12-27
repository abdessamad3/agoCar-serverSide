<?php

namespace App\Entity;

use App\Repository\FournisseurRepository;
use Doctrine\ORM\Mapping as ORM;

#[ORM\Entity(repositoryClass: FournisseurRepository::class)]
#[ORM\UniqueConstraint(name:'uniq_supplier_workspace_request',columns:['bureau_id','workspace_request_key'])]
class Fournisseur
{
    #[ORM\ManyToOne(targetEntity:Bureau::class)]
    #[ORM\JoinColumn(nullable:true,onDelete:'RESTRICT')]
    private ?Bureau $bureau=null;
    #[ORM\Column(length:80,nullable:true)] private ?string $workspaceRequestKey=null;
    #[ORM\Column(type:'json',nullable:true)] private ?array $workspaceCreation=null;
    #[ORM\Column(options:['default'=>1])] private int $profileVersion=1;
    #[ORM\Column(options:['default'=>1])] private int $stateVersion=1;
    public function getStateVersion(): int{return $this->stateVersion;}
    public function recordStateChange(SupplierStateChange $proof): void
    {
        $d=$proof->data();if($proof->getId()===null||$d['supplierId']!==$this->id||$d['sourceVersion']!==$this->stateVersion||(($this->deletedAt===null)!==($d['action']==='archive')))throw new \LogicException('A persisted current supplier state change is required.');
        $this->deletedAt=$d['action']==='archive'?$proof->getRecordedAt():null;++$this->stateVersion;
    }
    public function getProfileVersion(): int{return $this->profileVersion;}
    public function getWorkspaceCreation(): ?array{return $this->workspaceCreation;}
    public const EXTRA_PROFILE_LIMITS=['contactFirstName'=>100,'contactLastName'=>100,'city'=>100,'taxIdentifier'=>20,'bankDetails'=>10000,'notes'=>10000];
    public function workspaceProfile(): array{return ['name'=>$this->raisonSociale,'phone'=>$this->telephone,'email'=>$this->email,'address'=>$this->adresse,'contactFirstName'=>$this->prenom,'contactLastName'=>$this->nom,'city'=>$this->ville,'taxIdentifier'=>$this->ice,'bankDetails'=>$this->infoBancaire,'notes'=>$this->notes];}
    /** Expand older four-contact evidence without rewriting its stored JSON. */
    public static function normalizeWorkspaceProfile(array $profile): array
    {
        $base=['name'=>null,'phone'=>null,'email'=>null,'address'=>null];$defaults=$base+array_fill_keys(array_keys(self::EXTRA_PROFILE_LIMITS),null);
        if(array_diff(array_keys($base),array_keys($profile))||array_diff(array_keys($profile),array_keys($defaults)))throw new \UnexpectedValueException('Unsupported supplier profile evidence.');
        return array_replace($defaults,$profile);
    }
    public function applyExtraWorkspaceProfile(array $profile): static
    {
        return $this->setPrenom($profile['contactFirstName'])->setNom($profile['contactLastName'])->setVille($profile['city'])->setIce($profile['taxIdentifier'])->setInfoBancaire($profile['bankDetails'])->setNotes($profile['notes']);
    }
    public function recordProfileChange(SupplierProfileChange $proof): void
    {
        $d=$proof->data();if($proof->getId()===null||$d['supplierId']!==$this->id||$d['sourceVersion']!==$this->profileVersion||$d['before']!==$this->workspaceProfile())throw new \LogicException('A persisted current supplier profile change is required.');
        $this->setRaisonSociale($d['after']['name'])->setTelephone($d['after']['phone'])->setEmail($d['after']['email'])->setAdresse($d['after']['address'])->setEditAu($proof->getRecordedAt())->applyExtraWorkspaceProfile($d['after']);++$this->profileVersion;
    }
    public function getBureau(): ?Bureau{return $this->bureau;}
    public function setBureau(?Bureau $bureau): static{$this->bureau=$bureau;return $this;}
    public function registerWorkspace(string $key,array $data): void{if($this->workspaceRequestKey!==null)throw new \LogicException('Supplier creation evidence is retained.');$this->workspaceRequestKey=$key;$this->workspaceCreation=$data;}
    public function matchesWorkspaceCreation(array $data): bool
    {
        $stored=$this->workspaceCreation;if($stored===null||($stored['requestKey']??null)!==($data['requestKey']??null))return false;unset($stored['requestKey'],$data['requestKey']);
        try{return self::normalizeWorkspaceProfile($stored)===self::normalizeWorkspaceProfile($data);}catch(\UnexpectedValueException){return false;}
    }
    #[ORM\Id]
    #[ORM\GeneratedValue]
    #[ORM\Column]
    private ?int $id = null;

    #[ORM\Column(length: 255)]
    private ?string $raisonSociale = null;

    #[ORM\Column(length: 100, nullable: true)]
    private ?string $nom = null;

    #[ORM\Column(length: 100, nullable: true)]
    private ?string $prenom = null;

    #[ORM\Column(length: 30, nullable: true)]
    private ?string $telephone = null;

    #[ORM\Column(length: 180, nullable: true)]
    private ?string $email = null;

    #[ORM\Column(length: 255, nullable: true)]
    private ?string $adresse = null;

    #[ORM\Column(length: 100, nullable: true)]
    private ?string $ville = null;

    #[ORM\Column(length: 20, nullable: true)]
    private ?string $ice = null;

    #[ORM\Column(type: 'text', nullable: true)]
    private ?string $infoBancaire = null;

    #[ORM\Column(type: 'text', nullable: true)]
    private ?string $notes = null;

    #[ORM\Column(type: 'datetime_immutable')]
    private ?\DateTimeImmutable $creeAu = null;

    #[ORM\Column(type: 'datetime_immutable', nullable: true)]
    private ?\DateTimeImmutable $editAu = null;

    #[ORM\Column(type: 'datetime_immutable', nullable: true)]
    private ?\DateTimeImmutable $deletedAt = null;

    public function getId(): ?int { return $this->id; }
    public function getRaisonSociale(): ?string { return $this->raisonSociale; }
    public function setRaisonSociale(string $raisonSociale): static { $this->raisonSociale = $raisonSociale; return $this; }
    public function getNom(): ?string { return $this->nom; }
    public function setNom(?string $nom): static { $this->nom = $nom; return $this; }
    public function getPrenom(): ?string { return $this->prenom; }
    public function setPrenom(?string $prenom): static { $this->prenom = $prenom; return $this; }
    public function getTelephone(): ?string { return $this->telephone; }
    public function setTelephone(?string $telephone): static { $this->telephone = $telephone; return $this; }
    public function getEmail(): ?string { return $this->email; }
    public function setEmail(?string $email): static { $this->email = $email; return $this; }
    public function getAdresse(): ?string { return $this->adresse; }
    public function setAdresse(?string $adresse): static { $this->adresse = $adresse; return $this; }
    public function getVille(): ?string { return $this->ville; }
    public function setVille(?string $ville): static { $this->ville = $ville; return $this; }
    public function getIce(): ?string { return $this->ice; }
    public function setIce(?string $ice): static { $this->ice = $ice; return $this; }
    public function getInfoBancaire(): ?string { return $this->infoBancaire; }
    public function setInfoBancaire(?string $infoBancaire): static { $this->infoBancaire = $infoBancaire; return $this; }
    public function getNotes(): ?string { return $this->notes; }
    public function setNotes(?string $notes): static { $this->notes = $notes; return $this; }
    public function getCreeAu(): ?\DateTimeImmutable { return $this->creeAu; }
    public function setCreeAu(\DateTimeImmutable $creeAu): static { $this->creeAu = $creeAu; return $this; }
    public function getEditAu(): ?\DateTimeImmutable { return $this->editAu; }
    public function setEditAu(?\DateTimeImmutable $editAu): static { $this->editAu = $editAu; return $this; }
    public function getDeletedAt(): ?\DateTimeImmutable { return $this->deletedAt; }
    public function setDeletedAt(?\DateTimeImmutable $deletedAt): static { $this->deletedAt = $deletedAt; return $this; }
}
