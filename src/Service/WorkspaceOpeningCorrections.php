<?php
declare(strict_types=1);
namespace App\Service;

use App\Entity\{AgencyMembership, FinancialAccount, FinancialAccountEntry, FinancialOpeningCorrection, Utilisateur};
use App\Security\Workspace\{WorkspaceAccess, WorkspaceAccessResolver, WorkspaceRequestContext};
use Doctrine\DBAL\LockMode;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpKernel\Exception\{AccessDeniedHttpException, BadRequestHttpException, ConflictHttpException, HttpException, NotFoundHttpException, UnprocessableEntityHttpException};

final class WorkspaceOpeningCorrections
{
    public function __construct(private EntityManagerInterface $em, private WorkspaceRequestContext $context,
        private WorkspaceAccessResolver $resolver, private FinancialAccountLedger $ledger, private ActivityLogService $activity, private CashSettlementHistory $cashSettlements) {}

    private function authorize(WorkspaceAccess $access, bool $write): void
    {
        if (!$access->allows('report.financial_view') || ($write && !$access->allows('financial.account_correct_opening'))) {
            throw new AccessDeniedHttpException('Opening correction permission is required.');
        }
    }
    private function source(WorkspaceAccess $access, int $id, bool $lock): FinancialAccount
    {
        $query = $this->em->getRepository(FinancialAccount::class)->createQueryBuilder('a')
            ->where('a.id=:id AND a.companyId=:company AND a.bureau=:agency')
            ->setParameter('id', $id)->setParameter('company', $access->membership->getCompany()->getId())
            ->setParameter('agency', $access->bureau)->getQuery();
        if ($lock) $query->setLockMode(LockMode::PESSIMISTIC_WRITE);
        $account = $query->getOneOrNullResult();
        if (!$account) throw new NotFoundHttpException('Financial account not found.');
        if ($lock) $this->em->refresh($account, LockMode::PESSIMISTIC_WRITE);
        if ($account->getCompanyId() !== $access->membership->getCompany()->getId() || $account->getBureau()->getId() !== $access->bureau->getId()) {
            throw new NotFoundHttpException('Financial account not found.');
        }
        if ($account->getSharedBank()) throw new ConflictHttpException('Shared bank opening must be managed as a whole.');
        return $account;
    }
    public function correctionDefinition(Request $request): array
    {
        try { $data = json_decode($request->getContent(), true, 512, JSON_THROW_ON_ERROR); }
        catch (\JsonException) { throw new BadRequestHttpException('Invalid JSON.'); }
        if (!is_array($data) || !str_starts_with(ltrim($request->getContent()), '{')) throw new BadRequestHttpException('A JSON object is required.');
        if (array_diff(array_keys($data), ['expectedVersion', 'requestKey', 'newAmount', 'correctedAt', 'reason'])) throw new UnprocessableEntityHttpException('Unsupported opening correction fields.');
        if (!array_key_exists('expectedVersion', $data)) throw new HttpException(428, 'Current opening version is required.');
        if (!is_int($data['expectedVersion']) || $data['expectedVersion'] < 1) throw new UnprocessableEntityHttpException('Use a positive opening version.');
        if (!is_string($data['requestKey'] ?? null) || !preg_match('/\A[A-Za-z0-9_-]{8,80}\z/', $data['requestKey'])) throw new UnprocessableEntityHttpException('Use an 8–80 character request key.');
        if (!is_string($data['reason'] ?? null) || trim($data['reason']) === '' || mb_strlen($data['reason']) > 1000) throw new UnprocessableEntityHttpException('A correction reason is required.');
        $data['reason'] = trim($data['reason']);
        $data['newAmount'] = WorkspacePricingMoney::format(WorkspacePricingMoney::cents($data['newAmount'] ?? null, false));
        $value = $data['correctedAt'] ?? null;
        if (!is_string($value) || !preg_match('/\A[1-9][0-9]{3}-[0-9]{2}-[0-9]{2}T[0-9]{2}:[0-9]{2}:[0-9]{2}(?:Z|[+-](?:(?:0[0-9]|1[0-3]):[0-5][0-9]|14:00))\z/', $value)) throw new UnprocessableEntityHttpException('Use an explicit-offset correction time.');
        $value = str_ends_with($value, 'Z') ? substr($value, 0, -1).'+00:00' : $value;
        $at = \DateTimeImmutable::createFromFormat('!Y-m-d\TH:i:sP', $value);
        if (!$at || $at->format('Y-m-d\TH:i:sP') !== $value || $at > new \DateTimeImmutable()) throw new UnprocessableEntityHttpException('Use a valid correction time that has already occurred.');
        $data['correctedAt'] = $at->setTimezone(new \DateTimeZone('UTC'));
        if ((int)$data['correctedAt']->format('Y') < 1000 || (int)$data['correctedAt']->format('Y') > 9999) throw new UnprocessableEntityHttpException('Correction time is outside storage limits.');
        return $data;
    }
    public function record(Utilisateur $user, Request $request, int $id): array
    {
        $access = $this->context->selectedAgency($user, $request); $this->authorize($access, true);
        $data = $this->correctionDefinition($request);
        return $this->em->wrapInTransaction(function () use ($user, $access, $data, $id): array {
            $this->em->refresh($user, LockMode::PESSIMISTIC_WRITE);
            $this->resolver->lockSharedBanks($access);
            $this->em->refresh($access->bureau, LockMode::PESSIMISTIC_WRITE);
            $this->em->refresh($access->membership, LockMode::PESSIMISTIC_WRITE);
            $assignment = $this->em->getRepository(AgencyMembership::class)->findOneBy(['membership' => $access->membership, 'bureau' => $access->bureau]);
            if ($assignment) $this->em->refresh($assignment, LockMode::PESSIMISTIC_WRITE);
            $current = $this->resolver->resolve($user, $access->membership->getCompany()->getId(), $access->bureau->getId());
            $this->authorize($current, true); $account = $this->source($current, $id, true);
            $balance = $this->ledger->balances([$account], $current, true)[$id];
            $existing = $this->em->getRepository(FinancialOpeningCorrection::class)->createQueryBuilder('c')
                ->where('c.bureauId=:agency AND c.requestKey=:key')->setParameter('agency', $current->bureau->getId())
                ->setParameter('key', $data['requestKey'])->getQuery()->setLockMode(LockMode::PESSIMISTIC_WRITE)->getOneOrNullResult();
            if ($existing) {
                $this->em->refresh($existing, LockMode::PESSIMISTIC_WRITE);
                if ($existing->matches($id, $data)) return $existing->data();
                throw new ConflictHttpException('This key identifies another opening correction.');
            }
            $this->cashSettlements->assertHistoricalCorrectionAllowed($account,0,$current);
            if ($account->isArchived() || $balance['openingVersion'] !== $data['expectedVersion']) throw new ConflictHttpException('Use the current opening version of an active account.');
            if ($data['correctedAt'] < $account->getOpenedAt()) throw new ConflictHttpException('Correction cannot precede account opening.');
            $delta = WorkspacePricingMoney::cents($data['newAmount'], false) - WorkspacePricingMoney::cents($balance['currentOpeningAmount'], false);
            if ($delta === 0) throw new ConflictHttpException('The opening amount is unchanged.');
            if (abs(WorkspacePricingMoney::cents($balance['recordedBalance']) + $delta) > WorkspacePricingMoney::MAX) throw new ConflictHttpException('Corrected account balance exceeds supported monetary limits.');
            $entry = FinancialAccountEntry::openingCorrection($account, $user->getId(), $data, WorkspacePricingMoney::format($delta));
            $proof = new FinancialOpeningCorrection($account, $entry, $user->getId(), $data, $balance['currentOpeningAmount']);
            $this->em->persist($entry); $this->em->persist($proof); $this->em->flush();
            $this->activity->logCreate('FinancialOpeningCorrection', $proof->getId(), $proof->data(), $current->bureau);
            return $proof->data();
        });
    }
    public function history(Utilisateur $user, Request $request, int $id): array
    {
        $access = $this->context->selectedAgency($user, $request); $this->authorize($access, false);
        return $this->em->getConnection()->transactional(function () use ($access, $request, $id): array {
            $account = $this->source($access, $id, false); $balance = $this->ledger->balances([$account], $access)[$id];
            $query = $this->em->getRepository(FinancialOpeningCorrection::class)->createQueryBuilder('c')->where('c.account=:account')->setParameter('account', $account);
            $total = (int)(clone $query)->select('COUNT(c.id)')->getQuery()->getSingleScalarResult();
            $page = max(1, $request->query->getInt('page', 1)); $limit = min(100, max(1, $request->query->getInt('limit', 20)));
            $rows = $query->orderBy('c.sourceVersion', 'DESC')->setFirstResult(($page - 1) * $limit)->setMaxResults($limit)->getQuery()->getResult();
            return ['account' => $account->data() + $balance, 'data' => array_map(fn(FinancialOpeningCorrection $c) => $c->data(), $rows), 'meta' => ['total' => $total, 'page' => $page, 'limit' => $limit]];
        });
    }
}
