<?php
declare(strict_types=1);
namespace App\Service;
use App\Security\Workspace\WorkspaceAccess;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Component\HttpKernel\Exception\{ConflictHttpException,NotFoundHttpException};

/** Shared original receipt/ledger backing validation; no event or cache reconstruction. */
final class CustomerCreditBacking
{
    public function __construct(private EntityManagerInterface $em){}
    public function review(int $id,WorkspaceAccess $a,bool $lock=false): array
    {
        $db=$this->em->getConnection();if($lock&&!$db->isTransactionActive())throw new \LogicException('Credit backing locks require a transaction.');
        $row=$db->fetchAssociative("SELECT cc.*,rp.amount AS received,rp.allocated_amount,rp.retain_excess_as_credit,rp.company_id AS source_company,rp.bureau_id AS source_agency,rp.client_id AS source_client,rp.reservation_id,rp.payment_id,rp.account_id,rp.received_at,
            p.montant,p.statut,p.deleted_at,p.credit_id,p.reservation_id AS paid_rental,p.date_paiement,
            e.amount AS ledger_amount,e.kind,e.entry_key,e.company_id AS ledger_company,e.bureau_id AS ledger_agency,e.account_id AS ledger_account,e.occurred_at,
            account.company_id AS account_company,account.bureau_id AS account_agency
            FROM customer_credit cc LEFT JOIN rental_payment_receipt rp ON rp.id=cc.source_receipt_id LEFT JOIN paiement p ON p.id=rp.payment_id LEFT JOIN financial_account_entry e ON e.id=rp.ledger_entry_id LEFT JOIN financial_account account ON account.id=rp.account_id
            WHERE cc.id=? AND cc.company_id=? AND cc.bureau_id=?".($lock?' FOR UPDATE':''),[$id,$a->membership->getCompany()->getId(),$a->bureau->getId()]);
        if(!$row)throw new NotFoundHttpException('Customer credit not found.');
        if((int)$row['source_company']!==(int)$row['company_id']||(int)$row['source_agency']!==(int)$row['bureau_id']||(int)$row['source_client']!==(int)$row['client_id']
            ||(int)$row['account_company']!==(int)$row['company_id']||(int)$row['account_agency']!==(int)$row['bureau_id']||(int)$row['ledger_company']!==(int)$row['company_id']||(int)$row['ledger_agency']!==(int)$row['bureau_id']||(int)$row['ledger_account']!==(int)$row['account_id']
            ||!(bool)$row['retain_excess_as_credit']||$row['montant']!==$row['received']||$row['ledger_amount']!==$row['received']||$row['statut']!=='payee'||$row['deleted_at']!==null||$row['credit_id']!==null||(int)$row['paid_rental']!==(int)$row['reservation_id']
            ||$row['received_at']!==$row['date_paiement']||$row['occurred_at']!==$row['received_at']||$row['kind']!=='rental_payment'||$row['entry_key']!=='payment:'.$row['payment_id'])throw new ConflictHttpException('Customer credit backing requires reconciliation.');
        $original=WorkspacePricingMoney::cents($row['amount'],false);$allocated=WorkspacePricingMoney::cents($row['allocated_amount'],false);
        if($original<=0||$allocated<=0||$original!==WorkspacePricingMoney::cents($row['received'],false)-$allocated)throw new ConflictHttpException('Customer credit allocation requires reconciliation.');
        return $row;
    }
}
