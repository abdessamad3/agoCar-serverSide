<?php

declare(strict_types=1);
namespace App\Entity;

use Doctrine\ORM\Mapping as ORM;

#[ORM\Entity(readOnly: true)]
class PrivateImageDisplay
{
    #[ORM\Id, ORM\GeneratedValue, ORM\Column] private ?int $id=null;
    #[ORM\OneToOne(targetEntity: StoredPrivateFile::class), ORM\JoinColumn(nullable:false,onDelete:'RESTRICT')] private StoredPrivateFile $original;
    #[ORM\ManyToOne(targetEntity: StoredPrivateFile::class), ORM\JoinColumn(nullable:false,onDelete:'RESTRICT')] private StoredPrivateFile $display;
    #[ORM\Column(type:'json')] private array $originalEvidence;
    #[ORM\Column(type:'json')] private array $displayEvidence;
    #[ORM\Column] private int $width;
    #[ORM\Column] private int $height;
    #[ORM\Column(type:'datetime_immutable')] private \DateTimeImmutable $recordedAt;
    public function __construct(StoredPrivateFile $original,StoredPrivateFile $display,array $artifact)
    {
        $this->original=$original;$this->display=$display;$keys=array_flip(['companyId','agencyId','category','storedName','bytes','digest','mime','origin','actorUserId']);
        $this->originalEvidence=array_intersect_key($original->data(),$keys);$this->displayEvidence=array_intersect_key($display->data(),$keys);
        $this->width=$artifact['width'];$this->height=$artifact['height'];$this->recordedAt=new \DateTimeImmutable('now',new \DateTimeZone('UTC'));
    }
    public function original(): StoredPrivateFile {return $this->original;}
    public function display(): StoredPrivateFile {return $this->display;}
    public function originalEvidence(): array {return $this->originalEvidence;}
    public function displayEvidence(): array {return $this->displayEvidence;}
    public function dimensions(): array {return ['width'=>$this->width,'height'=>$this->height];}
}
