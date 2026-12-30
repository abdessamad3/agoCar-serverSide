<?php
declare(strict_types=1);
namespace App\Entity;
use Doctrine\ORM\Mapping as ORM;
#[ORM\Entity]
#[ORM\UniqueConstraint(name:'uniq_platform_storage_alert_scope',columns:['scope_key'])]
class PlatformStorageAlert
{
    #[ORM\Id,ORM\GeneratedValue,ORM\Column] private ?int $id=null;
    #[ORM\Column(length:80)] private string $scopeKey;
    #[ORM\Column(length:40)] private string $kind;
    #[ORM\Column] private bool $active=false;
    #[ORM\Column] private int $episode=0;
    #[ORM\Column(type:'json')] private array $payload=[];
    #[ORM\Column(type:'datetime_immutable',nullable:true)] private ?\DateTimeImmutable $observedAt=null;
    public function __construct(string $key,string $kind){$this->scopeKey=$key;$this->kind=$kind;}
    public function getId(): ?int{return $this->id;}
    public function observe(array $payload,bool $active): bool{$crossing=$active&&!$this->active;if($crossing)++$this->episode;$this->active=$active;$this->payload=$payload;$this->observedAt=new \DateTimeImmutable('now',new \DateTimeZone('UTC'));return $crossing;}
    public function data(): array{return ['id'=>$this->id,'scopeKey'=>$this->scopeKey,'kind'=>$this->kind,'active'=>$this->active,'episode'=>$this->episode,'payload'=>$this->payload,'observedAt'=>$this->observedAt?->format(DATE_ATOM)];}
}
