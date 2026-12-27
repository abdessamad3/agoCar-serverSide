<?php
declare(strict_types=1);
namespace App\Service;

use Doctrine\DBAL\{ArrayParameterType, LockMode};
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Component\HttpKernel\Exception\ConflictHttpException;

/** Batches retained correction chains; does not call the ledger recursively. */
final class FinancialOpeningHistory
{
    public function __construct(private EntityManagerInterface $em) {}

    public function review(array $accounts, bool $lock): array
    {
        $result = [];
        foreach (array_chunk($accounts, 400) as $chunk) {
            $byId = [];
            foreach ($chunk as $account) {
                if ($lock) $this->em->refresh($account, LockMode::PESSIMISTIC_WRITE);
                $byId[$account->getId()] = $account;
                $result[$account->getId()] = ['currentOpeningAmount' => $account->getOpeningAmount(), 'openingVersion' => 1];
            }
            $rows = $this->em->getConnection()->fetchAllAssociative('SELECT c.*, e.account_id AS entry_account,
                e.company_id AS entry_company, e.bureau_id AS entry_agency, e.kind, e.entry_key,
                e.amount AS entry_amount, e.occurred_at, e.recorded_at AS entry_recorded,
                e.actor_user_id AS entry_actor, e.reason AS entry_reason
                FROM financial_opening_correction c LEFT JOIN financial_account_entry e ON e.id=c.entry_id
                WHERE c.account_id IN (?) ORDER BY c.account_id,c.source_version'.($lock ? ' FOR UPDATE' : ''),
                [array_keys($byId)], [ArrayParameterType::INTEGER]);
            foreach ($rows as $row) {
                $id = (int)$row['account_id']; $account = $byId[$id]; $current = $result[$id];
                $delta = WorkspacePricingMoney::cents($row['new_amount'], false) - WorkspacePricingMoney::cents($row['old_amount'], false);
                if ((int)$row['company_id'] !== $account->getCompanyId() || (int)$row['bureau_id'] !== $account->getBureau()->getId()
                    || (int)$row['source_version'] !== $current['openingVersion'] || $row['old_amount'] !== $current['currentOpeningAmount']
                    || $delta === 0 || $row['adjustment_amount'] !== WorkspacePricingMoney::format($delta)
                    || (int)$row['entry_account'] !== $id || (int)$row['entry_company'] !== $account->getCompanyId()
                    || (int)$row['entry_agency'] !== $account->getBureau()->getId() || $row['kind'] !== 'opening_correction'
                    || $row['entry_key'] !== 'opening-correction:'.$row['source_version'] || $row['entry_amount'] !== $row['adjustment_amount']
                    || $row['occurred_at'] !== $row['corrected_at'] || $row['entry_recorded'] !== $row['recorded_at']
                    || (int)$row['entry_actor'] !== (int)$row['actor_user_id'] || $row['entry_reason'] !== $row['reason']
                    || $row['corrected_at'] < $account->getOpenedAt()->format('Y-m-d H:i:s') || $row['corrected_at'] > $row['recorded_at']) {
                    throw new ConflictHttpException('Opening correction evidence requires reconciliation.');
                }
                $result[$id] = ['currentOpeningAmount' => $row['new_amount'], 'openingVersion' => $current['openingVersion'] + 1];
            }
        }
        return $result;
    }
}
