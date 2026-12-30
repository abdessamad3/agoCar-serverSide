<?php
declare(strict_types=1);
namespace App\Service;
use App\Entity\{AgencyMembership,CustomerCredit,ExcessPaymentCorrection,FinancialAccountEntry,RentalPaymentReceipt,Reservation,Utilisateur};
use App\Security\Workspace\{WorkspaceAccess,WorkspaceAccessResolver,WorkspaceRequestContext};
use Doctrine\DBAL\LockMode;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpKernel\Exception\{AccessDeniedHttpException,BadRequestHttpException,ConflictHttpException,UnprocessableEntityHttpException};

final class WorkspaceExcessPaymentCorrections
{
    public function __construct(private EntityManagerInterface $em,private WorkspaceRequestContext $context,private WorkspaceAccessResolver $resolver,private WorkspaceRentalPaymentCorrections $previews,private WorkspaceCustomerCreditHistory $credits,private ExcessPaymentCorrectionProof $proof,private FinancialAccountLedger $ledger,private WorkspaceRentalPaymentHistory $rentalHistory,private WorkspaceHistoricalPaymentSource $sources,private ActivityLogService $activity){}
    private function authorize(WorkspaceAccess $a,bool $void=false): void
    {
        foreach([$void?'payment.cancel':'payment.correct','report.financial_view','rental.view','customer.view','vehicle.view','pricing.view'] as $p)
            if(!$a->allows($p))throw new AccessDeniedHttpException('Excess receipt correction authority and source viewing are required.');
    }
    private function canonical(array $v): array{foreach($v as &$x)if(is_array($x))$x=$this->canonical($x);unset($x);if(!array_is_list($v))ksort($v);return $v;}
    public function record(Utilisateur $user,Request $request,int $id,int $receiptId): array{return $this->execute($user,$request,$id,$receiptId,false);}
    public function void(Utilisateur $user,Request $request,int $id,int $receiptId): array{return $this->execute($user,$request,$id,$receiptId,true);}
    private function execute(Utilisateur $user,Request $request,int $id,int $receiptId,bool $void): array
    {
        $a=$this->context->selectedAgency($user,$request);$this->authorize($a,$void);
        try{$d=json_decode($request->getContent(),true,512,JSON_THROW_ON_ERROR);}catch(\JsonException){throw new BadRequestHttpException('Invalid JSON.');}
        if(!is_array($d)||!str_starts_with(ltrim($request->getContent()),'{')||array_diff(array_keys($d),['expectedVersion','expectedCreditVersion','correctedAmount','reviewedProposal','requestKey','reason']))throw new UnprocessableEntityHttpException('Use current source versions, reviewed proposal, key and reason.');
        foreach(['expectedVersion','expectedCreditVersion'] as $k)if(!is_int($d[$k]??null)||$d[$k]<1)throw new UnprocessableEntityHttpException('Positive rental and credit versions are required.');
        if(!is_array($d['reviewedProposal']??null)||array_is_list($d['reviewedProposal'])||strlen(json_encode($d['reviewedProposal']))>25000||!is_string($d['requestKey']??null)||!preg_match('/\A[A-Za-z0-9_-]{8,80}\z/',$d['requestKey'])||!is_string($d['reason']??null)||trim($d['reason'])===''||mb_strlen($d['reason'])>1000)throw new UnprocessableEntityHttpException('A bounded reviewed proposal, valid key and correction reason are required.');
        $new=WorkspacePricingMoney::cents($d['correctedAmount']??($void?'0.00':null),false);if(($void&&$new!==0)||(!$void&&$new<=0))throw new UnprocessableEntityHttpException('Use the separately authorized void action for zero.');if($void)$d['operation']='void';$d['correctedAmount']=WorkspacePricingMoney::format($new);$d['reason']=trim($d['reason']);$d=$this->canonical($d);
        return $this->em->wrapInTransaction(function()use($a,$user,$request,$id,$receiptId,$d,$void):array{
            $this->em->refresh($user,LockMode::PESSIMISTIC_WRITE);$this->resolver->lockSharedBanks($a);$this->em->refresh($a->bureau,LockMode::PESSIMISTIC_WRITE);$this->em->refresh($a->membership,LockMode::PESSIMISTIC_WRITE);
            $assignment=$this->em->getRepository(AgencyMembership::class)->findOneBy(['membership'=>$a->membership,'bureau'=>$a->bureau]);if($assignment)$this->em->refresh($assignment,LockMode::PESSIMISTIC_WRITE);
            $a=$this->resolver->resolve($user,$a->membership->getCompany()->getId(),$a->bureau->getId());$this->authorize($a,$void);
            $existing=$this->em->getRepository(ExcessPaymentCorrection::class)->createQueryBuilder('x')->where('x.companyId=:company AND x.bureauId=:agency AND (x.requestKey=:key OR (x.receipt=:receipt AND x.sourceVersion=:version))')->setParameter('company',$a->membership->getCompany()->getId())->setParameter('agency',$a->bureau->getId())->setParameter('key',$d['requestKey'])->setParameter('receipt',$receiptId)->setParameter('version',$d['expectedVersion'])->setMaxResults(2)->getQuery()->setLockMode(LockMode::PESSIMISTIC_WRITE)->getResult();
            if(count($existing)>1)throw new ConflictHttpException('These identifiers belong to different corrections.');$existing=$existing[0]??null;
            if($existing){if(!$existing->matches($id,$receiptId,$d))throw new ConflictHttpException('A different correction owns this key or source version.');$this->credits->review($existing->getCreditId(),$a,true);$r=$this->sources->rental($a,$id,true);$receipt=$this->em->find(RentalPaymentReceipt::class,$receiptId);$this->rentalHistory->review($r,$a,true);$this->ledger->balances([$receipt->getAccount()],$a,true);return $existing->data();}
            $input=array_intersect_key($d,array_flip(['expectedVersion','expectedCreditVersion','correctedAmount']));$preview=Request::create('/excess-preview','POST',server:$request->server->all(),content:json_encode($input));
            $p=$this->previews->excessPreview($user,$preview,$id,$receiptId,$void);
            if($this->canonical($p)!==$d['reviewedProposal'])throw new ConflictHttpException('Excess correction sources changed; review their current effects again.');
            if($p['issues']!==[])throw new ConflictHttpException('Credit shortfalls, dependent funds or counted cash require dedicated settlement review.');
            $r=$this->em->find(Reservation::class,$id);$receipt=$this->em->find(RentalPaymentReceipt::class,$receiptId);$credit=$this->em->find(CustomerCredit::class,$p['creditId']);$this->em->refresh($credit,LockMode::PESSIMISTIC_WRITE);$at=new \DateTimeImmutable('now',new \DateTimeZone('UTC'));
            $entry=FinancialAccountEntry::excessPaymentCorrection($receipt->getAccount(),$receiptId,$d['expectedVersion'],$p['accountChange'],$user->getId(),$d['reason'],$at);
            $proof=new ExcessPaymentCorrection($r,$receipt,$credit,$entry,$user->getId(),$d,$d['reviewedProposal'],$at);$this->em->persist($entry);$this->em->persist($proof);$this->em->flush();
            $credit->recordSourceCorrection($proof);$r->setMontantPaye($p['proposedRentalPaidAmount'])->setWorkspaceDraftVersion($d['expectedVersion']+1);$this->em->flush();
            $this->proof->reviewCredit($credit->getId(),$a,true);$this->credits->review($credit->getId(),$a,true);$this->rentalHistory->review($r,$a,true);$this->ledger->balances([$receipt->getAccount()],$a,true);
            $result=$proof->data();$this->activity->logCreate('ExcessPaymentCorrection',$proof->getId(),$result+['reviewedProposal'=>$p],$a->bureau);return $result;
        });
    }
}
