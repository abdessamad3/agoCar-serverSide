<?php

declare(strict_types=1);
namespace App\Service;

use App\Entity\AgencyMembership;
use App\Entity\FinancialAccount;
use App\Entity\FinancialAccountEntry;
use App\Entity\Utilisateur;
use App\Security\Workspace\WorkspaceAccess;
use App\Security\Workspace\WorkspaceAccessResolver;
use App\Security\Workspace\WorkspaceRequestContext;
use Doctrine\DBAL\ArrayParameterType;
use Doctrine\DBAL\LockMode;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpKernel\Exception\AccessDeniedHttpException;
use Symfony\Component\HttpKernel\Exception\BadRequestHttpException;
use Symfony\Component\HttpKernel\Exception\ConflictHttpException;
use Symfony\Component\HttpKernel\Exception\NotFoundHttpException;
use Symfony\Component\HttpKernel\Exception\UnprocessableEntityHttpException;

/** Agency-owned accounts only; no shared bank visibility or external bank integration. */
final class WorkspaceFinancialAccounts
{
    public function __construct(private EntityManagerInterface $em, private WorkspaceRequestContext $context,
        private WorkspaceAccessResolver $resolver, private ActivityLogService $activity, private FinancialAccountLedger $ledger, private WorkspaceRentalPolicies $policies, private WorkspaceCalendarRange $calendar) {}

    private function authorize(WorkspaceAccess $access, bool $write = false): void
    {
        if (!$access->allows('report.financial_view') || ($write && !$access->allows('financial.account_open'))) throw new AccessDeniedHttpException('Financial account permission is required.');
    }
    private function query(WorkspaceAccess $access): \Doctrine\ORM\QueryBuilder
    {
        return $this->em->getRepository(FinancialAccount::class)->createQueryBuilder('a')
            ->where('a.bureau = :agency AND a.companyId = :company')->setParameter('agency', $access->bureau)->setParameter('company', $access->membership->getCompany()->getId());
    }
    private function source(WorkspaceAccess $access, int $id): FinancialAccount
    {
        $a = $this->query($access)->andWhere('a.id = :id')->setParameter('id', $id)->getQuery()->getOneOrNullResult();
        if (!$a) throw new NotFoundHttpException('Financial account not found.'); return $a;
    }
    public function openingDefinition(Request $request): array
    {
        try { $d = json_decode($request->getContent(), true, 512, JSON_THROW_ON_ERROR); }
        catch (\JsonException) { throw new BadRequestHttpException('Invalid JSON.'); }
        if (!is_array($d) || !str_starts_with(ltrim($request->getContent()), '{')) throw new BadRequestHttpException('A JSON object is required.');
        if (array_diff(array_keys($d), ['requestKey', 'name', 'kind', 'openingAmount', 'openedAt', 'reason'])) throw new UnprocessableEntityHttpException('Unsupported financial account fields.');
        if (!is_string($d['requestKey'] ?? null) || !preg_match('/\A[A-Za-z0-9_-]{8,80}\z/', $d['requestKey'])) throw new UnprocessableEntityHttpException('Use an 8–80 character request key.');
        foreach (['name' => 100, 'reason' => 1000] as $key => $max) {
            if (!is_string($d[$key] ?? null) || trim($d[$key]) === '' || mb_strlen($d[$key]) > $max) throw new UnprocessableEntityHttpException('A nonempty account name and opening reason are required.');
            $d[$key] = trim($d[$key]);
        }
        if (!in_array($d['kind'] ?? null, ['cash', 'bank'], true)) throw new UnprocessableEntityHttpException('Choose cash or bank.');
        $d['openingAmount'] = WorkspacePricingMoney::format(WorkspacePricingMoney::cents($d['openingAmount'] ?? '0.00', false));
        if (!is_string($d['openedAt'] ?? null) || !preg_match('/\A[1-9][0-9]{3}-[0-9]{2}-[0-9]{2}T[0-9]{2}:[0-9]{2}:[0-9]{2}(?:Z|[+-](?:(?:0[0-9]|1[0-3]):[0-5][0-9]|14:00))\z/', $d['openedAt'])) throw new UnprocessableEntityHttpException('Use an explicit-offset opening date/time.');
        $text = str_ends_with($d['openedAt'], 'Z') ? substr($d['openedAt'], 0, -1).'+00:00' : $d['openedAt'];
        $date = \DateTimeImmutable::createFromFormat('!Y-m-d\TH:i:sP', $text);
        if (!$date || $date->format('Y-m-d\TH:i:sP') !== $text || $date > new \DateTimeImmutable()) throw new UnprocessableEntityHttpException('Use a valid opening time that has already occurred.');
        $d['openedAt'] = $date->setTimezone(new \DateTimeZone('UTC'));
        if ((int)$d['openedAt']->format('Y') < 1000 || (int)$d['openedAt']->format('Y') > 9999) throw new UnprocessableEntityHttpException('Opening date is outside storage limits.');
        return $d;
    }
    public function open(Utilisateur $user, Request $request): array
    {
        $access = $this->context->selectedAgency($user, $request); $this->authorize($access, true); $data = $this->openingDefinition($request);
        return $this->em->wrapInTransaction(function () use ($user, $access, $data): array {
            $this->em->refresh($user, LockMode::PESSIMISTIC_WRITE); $this->resolver->lockSharedBanks($access); $this->em->refresh($access->bureau, LockMode::PESSIMISTIC_WRITE); $this->em->refresh($access->membership, LockMode::PESSIMISTIC_WRITE);
            $assignment = $this->em->getRepository(AgencyMembership::class)->findOneBy(['membership' => $access->membership, 'bureau' => $access->bureau]);
            if ($assignment) $this->em->refresh($assignment, LockMode::PESSIMISTIC_WRITE);
            $current = $this->resolver->resolve($user, $access->membership->getCompany()->getId(), $access->bureau->getId()); $this->authorize($current, true);
            $account = $this->em->getRepository(FinancialAccount::class)->createQueryBuilder('a')->where('a.bureau = :agency AND a.requestKey = :key')
                ->setParameter('agency', $current->bureau)->setParameter('key', $data['requestKey'])->getQuery()->setLockMode(LockMode::PESSIMISTIC_WRITE)->getOneOrNullResult();
            if ($account) {
                $this->em->refresh($account, LockMode::PESSIMISTIC_WRITE);
                if ($account->getSharedBank()) throw new ConflictHttpException('This request key belongs to a shared bank channel.');
                if ($account->getCompanyId() !== $current->membership->getCompany()->getId() || !$account->matches($data)) throw new ConflictHttpException('This request key already identifies a different account opening.');
                return $this->serialize($account, $current, true);
            }
            $account = new FinancialAccount($current->bureau, $current->membership->getCompany()->getId(), $user->getId(), $data);
            $entry = new FinancialAccountEntry($account, $user->getId()); $this->em->persist($account); $this->em->persist($entry); $this->em->flush();
            $this->activity->logCreate('FinancialAccount', $account->getId(), $account->data() + ['openingEntryId' => $entry->getId(), 'reason' => $data['reason']], $current->bureau);
            return $this->serialize($account, $current, true);
        });
    }
    /** Current reads on writes avoid accepting stale/missing opening evidence on retry. */
    private function balances(array $accounts, WorkspaceAccess $access, bool $lock = false): array
    {
        return $this->ledger->balances($accounts, $access, $lock);
    }

    private function serialize(FinancialAccount $a, WorkspaceAccess $access, bool $lock = false): array
    {
        $balance=$this->balances([$a], $access, $lock)[$a->getId()];
        return $a->getSharedBank()?$a->data()+['balanceVisible'=>false,'movementScope'=>'selected_agency']:$a->data()+$balance;
    }
    public function listing(Utilisateur $user, Request $request,bool $exportAll=false): array
    {
        $access = $this->context->selectedAgency($user, $request); $this->authorize($access);
        if($exportAll){if(!$access->allows('list.export'))throw new AccessDeniedHttpException('Account directory export permission is required.');if(array_diff(array_keys($request->query->all()),['status','kind','search']))throw new UnprocessableEntityHttpException('Export includes all matching accounts; omit pagination and unsupported filters.');}
        $q = $this->query($access);
        $state=$request->query->getString('status','active');if(!in_array($state,['active','archived','all'],true))throw new BadRequestHttpException('Invalid account status.');if($state!=='all')$q->andWhere($state==='active'?'a.archivedAt IS NULL':'a.archivedAt IS NOT NULL');
        $kind = $request->query->getString('kind');
        if ($kind !== '' && !in_array($kind, ['cash', 'bank'], true)) throw new BadRequestHttpException('Invalid account kind.');
        if ($kind !== '') $q->andWhere('a.kind = :kind')->setParameter('kind', $kind);
        if (($search = trim($request->query->getString('search'))) !== '') $q->andWhere('a.name LIKE :search')->setParameter('search', '%'.$search.'%');
        $page = max(1, $request->query->getInt('page', 1)); $limit = min(100, max(1, $request->query->getInt('limit', 20)));
        $total = (int)(clone $q)->select('COUNT(a.id)')->getQuery()->getSingleScalarResult();
        if($exportAll){if($total>ScopedTableDocument::MAX_ROWS)throw new \Symfony\Component\HttpKernel\Exception\HttpException(413,'Narrow filters to export at most 100 accounts.');$page=1;$limit=max(1,$total);}
        $rows = $q->orderBy('a.id', 'ASC')->setFirstResult(($page - 1) * $limit)->setMaxResults($limit)->getQuery()->getResult();
        $balances = $this->balances($rows, $access);
        return ['data' => array_map(fn(FinancialAccount $a) => $a->getSharedBank()?$a->data()+['balanceVisible'=>false,'movementScope'=>'selected_agency']:$a->data()+$balances[$a->getId()], $rows), 'meta' => ['total' => $total, 'page' => $page, 'limit' => $limit]]+($exportAll?['context'=>['company'=>$access->membership->getCompany()->getNom(),'agency'=>$access->bureau->getNom(),'generatedAt'=>(new \DateTimeImmutable('now',new \DateTimeZone('UTC')))->format(DATE_ATOM)],'filters'=>['status'=>$state,'kind'=>$kind,'search'=>$search]]:[]);
    }
    public function receivingOptions(Utilisateur $user, Request $request): array
    {
        return $this->options($user, $request, 'payment.record');
    }
    public function refundOptions(Utilisateur $user, Request $request): array
    {
        return $this->options($user, $request, 'payment.refund');
    }
    private function options(Utilisateur $user, Request $request, string $permission): array
    {
        $access = $this->context->selectedAgency($user, $request);
        if (!$access->allows($permission)) throw new AccessDeniedHttpException('Payment recording permission is required.');
        $q = $this->query($access)->andWhere('a.archivedAt IS NULL')->select('a.id', 'a.name', 'a.kind', 'IDENTITY(a.sharedBank) AS sharedBankId')->orderBy('a.id', 'ASC');
        $page = max(1, $request->query->getInt('page', 1)); $limit = min(100, max(1, $request->query->getInt('limit', 20)));
        $total = (int)(clone $q)->select('COUNT(a.id)')->getQuery()->getSingleScalarResult();
        $rows=$q->setFirstResult(($page - 1) * $limit)->setMaxResults($limit)->getQuery()->getArrayResult();
        foreach($rows as &$row)if($row['sharedBankId']===null)unset($row['sharedBankId']);unset($row);
        return ['data' => $rows, 'meta' => ['total' => $total, 'page' => $page, 'limit' => $limit]];
    }
    public function show(Utilisateur $user, Request $request, int $id): array
    {
        $access = $this->context->selectedAgency($user, $request); $this->authorize($access);
        return $this->serialize($this->source($access, $id), $access);
    }
    public function entries(Utilisateur $user, Request $request, int $id,bool $exportAll=false): array
    {
        $access = $this->context->selectedAgency($user, $request); $this->authorize($access);
        if($exportAll){if(!$access->allows('list.export'))throw new AccessDeniedHttpException('Account export permission is required.');if(array_diff(array_keys($request->query->all()),['dateFrom','dateTo']))throw new UnprocessableEntityHttpException('Export uses all filtered entries; omit pagination and unsupported filters.');}
        $account = $this->source($access, $id);
        $this->balances([$account], $access);
        $q = $this->em->getRepository(FinancialAccountEntry::class)->createQueryBuilder('e')->where('e.account = :account AND e.companyId = :company AND e.bureauId = :agency')
            ->setParameter('account', $account)->setParameter('company', $access->membership->getCompany()->getId())->setParameter('agency', $access->bureau->getId());
        if($account->getSharedBank())$q->andWhere("e.kind NOT IN ('opening_balance','opening_correction')");
        $range=null;$query=$request->query->all();
        if(array_key_exists('timezone',$query))throw new UnprocessableEntityHttpException('The account calendar uses the workspace timezone.');
        if(array_key_exists('dateFrom',$query)||array_key_exists('dateTo',$query)){
            $range=$this->calendar->parse($query,$this->policies->availabilityValues($access)['timezone']);
            if($range['fromUtc']!==null)$q->andWhere('e.occurredAt>=:fromUtc')->setParameter('fromUtc',$range['fromUtc']);
            if($range['toExclusiveUtc']!==null)$q->andWhere('e.occurredAt<:toUtc')->setParameter('toUtc',$range['toExclusiveUtc']);
        }
        $total = (int)(clone $q)->select('COUNT(e.id)')->getQuery()->getSingleScalarResult();
        if($exportAll&&$total>ScopedTableDocument::MAX_ROWS)throw new \Symfony\Component\HttpKernel\Exception\HttpException(413,'Narrow filters to export at most 100 entries.');
        $page = $exportAll?1:max(1, $request->query->getInt('page', 1)); $limit = $exportAll?max(1,$total):min(100, max(1, $request->query->getInt('limit', 20)));
        $rows = $q->orderBy('e.id', 'DESC')->setFirstResult(($page - 1) * $limit)->setMaxResults($limit)->getQuery()->getResult();
        return ['accountId' => $id, 'data' => array_map(fn(FinancialAccountEntry $e) => $e->data(), $rows), 'meta' => ['total' => $total, 'page' => $page, 'limit' => $limit]]+($range!==null?['calendar'=>array_intersect_key($range,array_flip(['dateFrom','dateTo','timezone']))]:[])+($exportAll?['context'=>['company'=>$access->membership->getCompany()->getNom(),'agency'=>$access->bureau->getNom(),'generatedAt'=>(new \DateTimeImmutable('now',new \DateTimeZone('UTC')))->format(DATE_ATOM)],'accountName'=>$account->data()['name']]:[]);
    }
}
