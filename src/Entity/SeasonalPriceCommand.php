<?php
declare(strict_types=1);
namespace App\Entity;
use Doctrine\ORM\Mapping as ORM;

/** Immutable acknowledgement of an explicitly keyed seasonal-pricing command. */
#[ORM\Entity(readOnly:true)]
#[ORM\Index(name:'idx_seasonal_command_rule',columns:['rule_id'])]
#[ORM\UniqueConstraint(name:'uniq_seasonal_command_request',columns:['company_id','bureau_id','request_key'])]
class SeasonalPriceCommand
{
    #[ORM\Id,ORM\GeneratedValue,ORM\Column] private ?int $id=null;
    #[ORM\ManyToOne(targetEntity:TarifSaisonnier::class),ORM\JoinColumn(name:'rule_id',nullable:false,onDelete:'RESTRICT')] private TarifSaisonnier $rule;
    #[ORM\Column] private int $companyId;
    #[ORM\Column] private int $bureauId;
    #[ORM\Column] private int $actorUserId;
    #[ORM\Column(length:16)] private string $operation;
    #[ORM\Column(length:80)] private string $requestKey;
    #[ORM\Column(type:'json')] private array $requestInput;
    #[ORM\Column(type:'json')] private array $acceptedResult;
    #[ORM\Column(type:'datetime_immutable')] private \DateTimeImmutable $recordedAt;
    public function __construct(TarifSaisonnier $rule,int $company,int $agency,int $actor,string $operation,string $key,array $input,array $result)
    {
        if($rule->getBureau()?->getId()!==$agency||$rule->getBureau()?->getCompany()?->getId()!==$company||!in_array($operation,['create','update','archive'],true)||($result['id']??null)!==$rule->getId())throw new \LogicException('A scoped seasonal command result is required.');
        $this->rule=$rule;$this->companyId=$company;$this->bureauId=$agency;$this->actorUserId=$actor;$this->operation=$operation;$this->requestKey=$key;$this->requestInput=$input;$this->acceptedResult=$result;$this->recordedAt=new \DateTimeImmutable('now',new \DateTimeZone('UTC'));
    }
    public function matches(string $operation,?int $id,string $key,array $input): bool
    {
        return $key===$this->requestKey&&$operation===$this->operation&&($operation==='create'?$id===null:$this->rule->getId()===$id)&&\App\Service\JsonSnapshotEquality::same($this->requestInput,$input);
    }
    public function getRuleId(): int{return $this->rule->getId();}
    public function result(int $company,int $agency): array
    {
        if($this->companyId!==$company||$this->bureauId!==$agency||($this->acceptedResult['id']??null)!==$this->rule->getId())throw new \Symfony\Component\HttpKernel\Exception\ConflictHttpException('Seasonal command attribution requires reconciliation.');
        return $this->acceptedResult;
    }
}
