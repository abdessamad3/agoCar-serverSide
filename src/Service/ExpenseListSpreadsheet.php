<?php
declare(strict_types=1);
namespace App\Service;
use Symfony\Component\HttpKernel\Exception\HttpException;

final class ExpenseListSpreadsheet
{
    public const MAX_EXPENSES=100;
    public function __construct(private SpreadsheetXmlDocument $document=new SpreadsheetXmlDocument()){}
    public function render(array $report): string
    {
        if(count($report['data'])>self::MAX_EXPENSES)throw new HttpException(413,'Narrow the filters to export at most '.self::MAX_EXPENSES.' expenses.');
        $rows=[];$row=static function(array $values,array $money=[])use(&$rows):void{$rows[]=[$values,$money];};
        $row(['Liste des dépenses']);$row(['Société',$report['context']['company'],'Agence',$report['context']['agency']]);
        $row(['Généré (UTC)',$report['context']['generatedAt'],'Devise','MAD']);$f=$report['filters'];
        $row(['Jours inclus ('.$f['timezone'].')',$f['dateFrom']??'début',$f['dateTo']??'fin']);
        $row(['Fournisseur ID',$f['supplierId']??'tous','Véhicule ID',$f['vehicleId']??'tous']);
        $row(['État paiement',$f['paymentStatus'],'Catégorie',$f['category']??'toutes','Recherche littérale',$f['search']]);
        $row(['Dépenses',(string)$report['meta']['total']]);
        $row(['Dépense ID','Source','Date (UTC)','Fournisseur (nom enregistré / ID)','Véhicule ID','Catégorie','Description','État paiement','Montant (MAD)','Payé (MAD)','Restant (MAD)','Coût exploitation (MAD)','TVA récupérable (MAD)','Échéance','Archivée']);
        foreach($report['data'] as $r)$row([$r['expenseId'],$r['source']==='transfer_bank_fee'?'Frais bancaires de transfert':'Dépense enregistrée',$r['incurredAt'],($r['supplierName']??'—').' / '.($r['supplierId']??'—'),$r['vehicleId']??'—',$r['category'],$r['description']??'',$r['paymentStatus'],$r['amount'],$r['paidAmount'],$r['outstandingAmount'],$r['operatingCost'],$r['recoverableVatAmount'],$r['dueDate']??'—',$r['archived']?'Oui':'Non'],[8,9,10,11,12]);
        $t=$report['totals'];$row(['Totaux filtrés','','','','','','','',$t['expenseAmount'],$t['paidAmount'],$t['outstandingAmount'],$t['operatingCost']],[8,9,10,11]);
        $row(['Montants et paiements enregistrés, distincts du coût d’exploitation. Aucun nouveau mouvement financier. Ce rapport ne constitue pas un reçu de paiement.']);
        return $this->document->render('Dépenses',$rows);
    }
}
