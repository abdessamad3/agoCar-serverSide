<?php

declare(strict_types=1);
namespace App\Service;
use App\Entity\Reservation;
use App\Security\Workspace\WorkspaceAccess;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Component\HttpKernel\Exception\ConflictHttpException;

/** Internal current evidence review; caller authorizes and locks the scoped parent. */
final class WorkspaceRentalPaymentHistory
{
    public function __construct(private EntityManagerInterface $em) {}
    /** Current payment history must be fully represented by scoped receipt and ledger evidence. */
    public function review(Reservation $r, WorkspaceAccess $a): array
    {
        if (!$this->em->getConnection()->isTransactionActive()) throw new \LogicException('Payment reconciliation requires a transaction.');
        $rows=$this->em->getConnection()->fetchAllAssociative('SELECT p.id,p.montant,p.statut,p.deleted_at,p.credit_id,
            rp.id AS receipt_id,e.id AS ledger_entry_id,rp.reservation_id AS proof_reservation,rp.company_id,rp.bureau_id,rp.client_id,rp.vehicle_id,rp.amount,rp.account_id,
            a.company_id AS account_company,a.bureau_id AS account_agency,rp.received_at,p.date_paiement,e.occurred_at,e.amount AS ledger_amount,e.kind,e.entry_key,e.company_id AS ledger_company,e.bureau_id AS ledger_agency,e.account_id AS ledger_account
            FROM paiement p LEFT JOIN rental_payment_receipt rp ON rp.payment_id=p.id LEFT JOIN financial_account_entry e ON e.id=rp.ledger_entry_id LEFT JOIN financial_account a ON a.id=rp.account_id
            WHERE p.reservation_id=? ORDER BY p.id FOR UPDATE',[$r->getId()]);$sum=0;$payments=[];
        foreach($rows as $row){
            if(!$row['receipt_id']||(int)$row['proof_reservation']!==$r->getId()||(int)$row['account_company']!==$a->membership->getCompany()->getId()||(int)$row['account_agency']!==$a->bureau->getId()||$row['received_at']!==$row['date_paiement']||$row['received_at']!==$row['occurred_at']||$row['statut']!=='payee'||$row['deleted_at']!==null||$row['credit_id']!==null||(int)$row['company_id']!==$a->membership->getCompany()->getId()||(int)$row['bureau_id']!==$a->bureau->getId()
                ||(int)$row['client_id']!==$r->getClient()->getId()||(int)$row['vehicle_id']!==$r->getVoiture()->getId()||$row['montant']!==$row['amount']||$row['ledger_amount']!==$row['amount']
                ||$row['kind']!=='rental_payment'||$row['entry_key']!=='payment:'.$row['id']||(int)$row['ledger_company']!==(int)$row['company_id']||(int)$row['ledger_agency']!==(int)$row['bureau_id']||(int)$row['ledger_account']!==(int)$row['account_id'])throw new ConflictHttpException('Payment history requires scoped ledger reconciliation.');
            $amount=WorkspacePricingMoney::cents($row['amount'],false);if($amount<=0||$sum>WorkspacePricingMoney::MAX-$amount)throw new ConflictHttpException('Payment history exceeds supported monetary limits.');$sum+=$amount;
            $payments[]=['receiptId'=>(int)$row['receipt_id'],'paymentId'=>(int)$row['id'],'ledgerEntryId'=>(int)$row['ledger_entry_id'],'accountId'=>(int)$row['account_id'],'amount'=>$row['amount'],'receivedAt'=>(new \DateTimeImmutable($row['received_at'],new \DateTimeZone('UTC')))->format(DATE_ATOM)];
        }
        if($sum!==WorkspacePricingMoney::cents($r->getMontantPaye()??'0.00',false))throw new ConflictHttpException('Recorded paid total does not match scoped payment history.');return ['collectedCents'=>$sum,'payments'=>$payments];
    }
}
