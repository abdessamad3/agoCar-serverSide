<?php

declare(strict_types=1);
namespace App\Service;

use App\Entity\{CustomerCredit,CustomerCreditUse,CustomerCreditRestoration,RentalCancellation};
use App\Security\Workspace\WorkspaceAccess;
use Doctrine\DBAL\LockMode;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Component\HttpKernel\Exception\{AccessDeniedHttpException,ConflictHttpException};

/** Internal atomic full credit restoration; invoked from reviewed cancellation with no credit-funded fees. */
final class WorkspaceCreditCancellationRestoration
{
    public function __construct(private EntityManagerInterface $em,private WorkspaceCustomerCreditHistory $history,private ActivityLogService $activity) {}
    public function plan(array $uses,WorkspaceAccess $a): array
    {
        if(!$uses)return [];
        if(!$a->allows('payment.credit_restore'))throw new AccessDeniedHttpException('Credit restoration permission is required.');
        usort($uses,static fn(array $a,array $b)=>[(int)$a['credit_id'],(int)$a['id']]<=>[(int)$b['credit_id'],(int)$b['id']]);$balances=[];$plan=[];
        foreach($uses as $use){$id=(int)$use['credit_id'];if(!isset($balances[$id])){$credit=$this->em->find(CustomerCredit::class,$id);$this->em->refresh($credit,LockMode::PESSIMISTIC_WRITE);$balances[$id]=$this->history->review($id,$a,true);}
            $balance=&$balances[$id];$amount=WorkspacePricingMoney::cents($use['amount'],false);if(isset($balance['restoredUseIds'][(int)$use['id']])||$amount>$balance['usedCents'])throw new ConflictHttpException('Credit use already restored or inconsistent.');$balance['usedCents']-=$amount;$balance['availableCents']+=$amount;
            $plan[]=['creditUseId'=>(int)$use['id'],'creditId'=>$id,'amount'=>$use['amount'],'creditVersion'=>(int)$balance['usage_version'],'availableAfterRestoration'=>WorkspacePricingMoney::format($balance['availableCents'])];++$balance['usage_version'];unset($balance);
        }return $plan;
    }
    public function record(RentalCancellation $cancel,array $plan,int $actor): void
    {
        if(!$this->em->getConnection()->isTransactionActive()||$cancel->getId()===null)throw new \LogicException('A persisted cancellation in a transaction is required.');
        foreach($plan as $item){$credit=$this->em->find(CustomerCredit::class,$item['creditId']);$use=$this->em->find(CustomerCreditUse::class,$item['creditUseId']);$proof=new CustomerCreditRestoration($credit,$use,$cancel,$actor,$item['creditVersion'],$item['availableAfterRestoration']);$this->em->persist($proof);$this->em->flush();$credit->recordRestoration($proof);$this->em->flush();$this->activity->logCreate('CustomerCreditRestoration',$proof->getId(),$proof->data(),$this->em->getReference(\App\Entity\Bureau::class,$credit->getBureauId()));}
    }
}
