<?php
declare(strict_types=1);
namespace App\Entity;
use Doctrine\ORM\Mapping as ORM;
#[ORM\Entity(readOnly:true)]
#[ORM\UniqueConstraint(name:'uniq_cash_review_version',columns:['account_id','source_version'])]
#[ORM\UniqueConstraint(name:'uniq_cash_review_request',columns:['bureau_id','request_key'])]
class CashReview
{
    #[ORM\Id,ORM\GeneratedValue,ORM\Column] private ?int $id=null;
    #[ORM\ManyToOne(targetEntity:FinancialAccount::class)]
    #[ORM\JoinColumn(nullable:false,onDelete:'RESTRICT')] private FinancialAccount $account;
    #[ORM\Column] private int $companyId;
    #[ORM\Column] private int $bureauId;
    #[ORM\Column] private int $actorUserId;
    #[ORM\Column] private int $sourceVersion;
    #[ORM\Column(nullable:true)] private ?int $previousReviewId;
    #[ORM\Column] private int $previousEntryId;
    #[ORM\Column] private int $cutoffEntryId;
    #[ORM\Column] private int $entryCount;
    #[ORM\Column(length:64)] private string $entryDigest;
    #[ORM\Column(type:'decimal',precision:10,scale:2)] private string $expectedAmount;
    #[ORM\Column(type:'decimal',precision:10,scale:2)] private string $countedAmount;
    #[ORM\Column(type:'decimal',precision:11,scale:2)] private string $differenceAmount;
    #[ORM\Column(length:80)] private string $requestKey;
    #[ORM\Column(length:1000,nullable:true)] private ?string $reason;
    #[ORM\Column(type:'datetime_immutable')] private \DateTimeImmutable $recordedAt;
    public function __construct(FinancialAccount $account,int $actor,array $input,array $period)
    {
        $this->account=$account;$this->companyId=$account->getCompanyId();$this->bureauId=$account->getBureau()->getId();$this->actorUserId=$actor;$this->sourceVersion=$input['expectedReviewVersion'];$this->previousReviewId=$period['previousReviewId'];$this->previousEntryId=$period['previousEntryId'];$this->cutoffEntryId=$period['cutoffEntryId'];$this->entryCount=$period['entryCount'];$this->entryDigest=$period['entryDigest'];$this->expectedAmount=$period['expectedAmount'];$this->countedAmount=$input['countedAmount'];$this->differenceAmount=$input['differenceAmount'];$this->requestKey=$input['requestKey'];$this->reason=$input['reason'];$this->recordedAt=new \DateTimeImmutable('now',new \DateTimeZone('UTC'));
    }
    public function getId(): ?int{return $this->id;}
    public function matches(int $accountId,array $d): bool{return $this->account->getId()===$accountId&&$this->sourceVersion===$d['expectedReviewVersion']&&$this->cutoffEntryId===$d['expectedEntryId']&&$this->countedAmount===$d['countedAmount']&&$this->reason===$d['reason']&&$this->requestKey===$d['requestKey'];}
    public function data(): array{return ['id'=>$this->id,'accountId'=>$this->account->getId(),'companyId'=>$this->companyId,'agencyId'=>$this->bureauId,'actorUserId'=>$this->actorUserId,'sourceVersion'=>$this->sourceVersion,'reviewVersion'=>$this->sourceVersion+1,'previousReviewId'=>$this->previousReviewId,'previousEntryId'=>$this->previousEntryId,'cutoffEntryId'=>$this->cutoffEntryId,'entryCount'=>$this->entryCount,'expectedAmount'=>$this->expectedAmount,'countedAmount'=>$this->countedAmount,'differenceAmount'=>$this->differenceAmount,'status'=>$this->differenceAmount==='0.00'?'matched':'difference_found','reason'=>$this->reason,'recordedAt'=>$this->recordedAt->format(DATE_ATOM),'newCashMovement'=>'0.00'];}
}
