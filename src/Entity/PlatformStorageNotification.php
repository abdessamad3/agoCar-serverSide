<?php
declare(strict_types=1);
namespace App\Entity;
use Doctrine\ORM\Mapping as ORM;
/** Separate from legacy/tenant notifications so server data cannot enter those feeds. */
#[ORM\Entity]
#[ORM\UniqueConstraint(name:'uniq_platform_storage_recipient',columns:['user_id','source_id'])]
class PlatformStorageNotification
{
    #[ORM\Id,ORM\GeneratedValue,ORM\Column] private ?int $id=null;
    #[ORM\ManyToOne(targetEntity:Utilisateur::class),ORM\JoinColumn(nullable:false,onDelete:'CASCADE')] private Utilisateur $user;
    #[ORM\ManyToOne(targetEntity:PlatformStorageAlert::class),ORM\JoinColumn(nullable:false,onDelete:'RESTRICT')] private PlatformStorageAlert $source;
    #[ORM\Column(type:'datetime_immutable',nullable:true)] private ?\DateTimeImmutable $readAt=null;
    #[ORM\Column(type:'datetime_immutable')] private \DateTimeImmutable $notifiedAt;
    public function __construct(Utilisateur $user,PlatformStorageAlert $source){$this->user=$user;$this->source=$source;$this->notify();}
    public function getId(): ?int{return $this->id;}
    public function getSource(): PlatformStorageAlert{return $this->source;}
    public function notify(): void{$this->readAt=null;$this->notifiedAt=new \DateTimeImmutable('now',new \DateTimeZone('UTC'));}
    public function markRead(): void{if($this->readAt===null)$this->readAt=new \DateTimeImmutable('now',new \DateTimeZone('UTC'));}
}
