<?php

declare(strict_types=1);

namespace App\Service;

use App\Entity\Utilisateur;
use App\Security\Workspace\WorkspaceRequestContext;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpKernel\Exception\{AccessDeniedHttpException, ConflictHttpException, NotFoundHttpException};

/** Customer credit is a liability, separate from rental debt and cash income. */
final class WorkspaceCustomerCredits
{
    public function __construct(private EntityManagerInterface $em, private WorkspaceRequestContext $context, private WorkspaceCustomerCreditHistory $history) {}

    public function listing(Utilisateur $user, Request $request, int $clientId): array
    {
        $access = $this->context->selectedAgency($user, $request);
        foreach (['customer.view', 'rental.view', 'vehicle.view', 'pricing.view'] as $permission) {
            if (!$access->allows($permission)) throw new AccessDeniedHttpException('Customer credit context permission is required.');
        }
        if (!$access->allows('payment.record') && !$access->allows('report.financial_view')) throw new AccessDeniedHttpException('Financial viewing or payment recording permission is required.');
        $db = $this->em->getConnection();
        return $db->transactional(function () use ($db, $access, $request, $clientId): array {
            $company = $access->membership->getCompany()->getId();
            $agency = $access->bureau->getId();
            // Raw scoped historical reads intentionally include archived customers and sources.
            if (!$db->fetchOne('SELECT id FROM client WHERE id=? AND bureau_id=?', [$clientId, $agency])) throw new NotFoundHttpException('Customer not found.');
            $page = max(1, $request->query->getInt('page', 1));
            $limit = min(100, max(1, $request->query->getInt('limit', 20)));
            $rows = $db->iterateAssociative("SELECT cc.*,rp.reservation_id,rp.amount AS received,rp.allocated_amount,rp.retain_excess_as_credit,rp.client_id AS source_client,rp.company_id AS source_company,rp.bureau_id AS source_agency,
                rp.payment_id,rp.account_id,rp.received_at,p.montant,p.statut,p.deleted_at,p.credit_id,p.reservation_id AS paid_rental,p.date_paiement,
                e.amount AS ledger_amount,e.kind,e.entry_key,e.company_id AS ledger_company,e.bureau_id AS ledger_agency,e.account_id AS ledger_account,e.occurred_at,
                a.company_id AS account_company,a.bureau_id AS account_agency
                FROM rental_payment_receipt rp LEFT JOIN customer_credit cc ON rp.id=cc.source_receipt_id
                LEFT JOIN paiement p ON p.id=rp.payment_id LEFT JOIN financial_account_entry e ON e.id=rp.ledger_entry_id LEFT JOIN financial_account a ON a.id=rp.account_id
                WHERE rp.company_id=? AND rp.bureau_id=? AND rp.client_id=? AND (rp.amount<>rp.allocated_amount OR cc.id IS NOT NULL) ORDER BY cc.id DESC", [$company, $agency, $clientId]);
            $total = 0; $count = 0; $items = [];
            foreach ($rows as $row) {
                if (!$row['id'] || (int)$row['company_id'] !== $company || (int)$row['bureau_id'] !== $agency || (int)$row['client_id'] !== $clientId || (int)$row['source_company'] !== $company || (int)$row['source_agency'] !== $agency || (int)$row['source_client'] !== $clientId
                    || (int)$row['account_company'] !== $company || (int)$row['account_agency'] !== $agency
                    || (int)$row['ledger_company'] !== $company || (int)$row['ledger_agency'] !== $agency || (int)$row['ledger_account'] !== (int)$row['account_id']
                    || !(bool)$row['retain_excess_as_credit'] || $row['montant'] !== $row['received'] || $row['ledger_amount'] !== $row['received']
                    || $row['statut'] !== 'payee' || $row['deleted_at'] !== null || $row['credit_id'] !== null || (int)$row['paid_rental'] !== (int)$row['reservation_id']
                    || $row['received_at'] !== $row['date_paiement'] || $row['occurred_at'] !== $row['received_at'] || $row['kind'] !== 'rental_payment' || $row['entry_key'] !== 'payment:'.$row['payment_id']) {
                    throw new ConflictHttpException('Customer credit backing requires reconciliation.');
                }
                $amount = WorkspacePricingMoney::cents($row['amount'], false);
                $allocated = WorkspacePricingMoney::cents($row['allocated_amount'], false);
                if ($amount <= 0 || $allocated <= 0 || $amount !== WorkspacePricingMoney::cents($row['received'], false) - $allocated || $total > PHP_INT_MAX - $amount) throw new ConflictHttpException('Customer credit allocation requires reconciliation.');
                $balance=$this->history->review((int)$row['id'],$access);
                $row['effective_amount']=WorkspacePricingMoney::format($balance['effectiveAmountCents']);$row['fee_consumed_cents']=$balance['feeConsumedCents']??0;$row['available_amount']=WorkspacePricingMoney::format($balance['availableCents']);$row['used_amount']=$balance['used_amount'];$row['refunded_amount']=$balance['refunded_amount'];$row['usage_version']=(int)$balance['usage_version'];
                $total += $balance['availableCents'];
                if ($count >= ($page - 1) * $limit && count($items) < $limit) $items[] = $row;
                ++$count;
            }
            return ['clientId' => $clientId, 'availableCredit' => WorkspacePricingMoney::format($total), 'currency' => 'MAD',
                'data' => array_map(static fn(array $row) => ['id' => (int)$row['id'], 'sourceReceiptId' => (int)$row['source_receipt_id'],
                    'reservationId' => (int)$row['reservation_id'], 'amount' => $row['effective_amount'],...($row['effective_amount']!==$row['amount']?['originalAmount'=>$row['amount']]:[]), 'availableAmount' => $row['available_amount'], 'usedAmount' => $row['used_amount'], 'refundedAmount' => $row['refunded_amount'], 'creditVersion' => $row['usage_version'],
                    'recordedAt' => (new \DateTimeImmutable($row['recorded_at'], new \DateTimeZone('UTC')))->format(DATE_ATOM), 'expiresAt' => null,
                    'newCashMovement' => '0.00', 'newRentalIncome' => '0.00']+(($row['fee_consumed_cents']??0)>0?['usedForCancellationFees'=>WorkspacePricingMoney::format($row['fee_consumed_cents']),'usedForRentals'=>WorkspacePricingMoney::format(WorkspacePricingMoney::cents($row['used_amount'],false)-$row['fee_consumed_cents'])]:[]), $items),
                'meta' => ['total' => $count, 'page' => $page, 'limit' => $limit]];
        });
    }
}
