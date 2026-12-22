<?php

declare(strict_types=1);
namespace App\Service;

use App\Security\Workspace\WorkspaceAccess;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Component\HttpKernel\Exception\{ConflictHttpException, NotFoundHttpException};

/** Current financial backing and use reconciliation; callers authorize the context. */
final class WorkspaceCustomerCreditHistory
{
    public function __construct(private EntityManagerInterface $em) {}
    public function review(int $id, WorkspaceAccess $a, bool $lock = false): array
    {
        $db=$this->em->getConnection();
        if($lock&&!$db->isTransactionActive())throw new \LogicException('Credit review requires a transaction.');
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
        $uses=$db->fetchAllAssociative('SELECT u.*,r.client_id AS target_client,r.voiture_id AS target_vehicle,r.bureau_id AS target_agency,f.reservation_id AS confirmed_rental,f.company_id AS confirmed_company,f.bureau_id AS confirmed_agency,f.accepted_price_id AS confirmed_price FROM customer_credit_use u LEFT JOIN reservation r ON r.id=u.reservation_id LEFT JOIN rental_confirmation f ON f.id=u.confirmation_id WHERE u.credit_id=? ORDER BY u.credit_version'.($lock?' FOR UPDATE':''),[$id]);
        $used=0;$version=1;
        foreach($uses as $use){
            $amount=WorkspacePricingMoney::cents($use['amount'],false);
            if((int)$use['company_id']!==(int)$row['company_id']||(int)$use['bureau_id']!==(int)$row['bureau_id']||(int)$use['client_id']!==(int)$row['client_id']||(int)$use['target_client']!==(int)$use['client_id']||(int)$use['target_vehicle']!==(int)$use['vehicle_id']||($use['target_agency']!==null&&(int)$use['target_agency']!==(int)$use['bureau_id'])
                ||(int)$use['confirmed_rental']!==(int)$use['reservation_id']||(int)$use['confirmed_company']!==(int)$use['company_id']||(int)$use['confirmed_agency']!==(int)$use['bureau_id']||(int)$use['confirmed_price']!==(int)$use['accepted_price_id']
                ||!(bool)$use['customer_approved']||(int)$use['credit_version']!==$version||$amount<=0||$amount>$original-$used||$use['available_after_use']!==WorkspacePricingMoney::format($original-$used-$amount))throw new ConflictHttpException('Customer credit use history requires reconciliation.');
            $used+=$amount;++$version;
        }
        if($row['used_amount']!==WorkspacePricingMoney::format($used)||(int)$row['usage_version']!==$version)throw new ConflictHttpException('Customer credit balance does not match retained uses.');
        return $row+['usedCents'=>$used,'availableCents'=>$original-$used];
    }
}
