<?php
declare(strict_types=1);
namespace App\Service;
use Dompdf\{Dompdf,Options};
use Symfony\Component\HttpKernel\Exception\HttpException;

final class ExpenseListDocument
{
    public function html(array $report): string
    {
        if(count($report['data'])>ExpenseListSpreadsheet::MAX_EXPENSES)throw new HttpException(413,'Narrow the filters to export at most '.ExpenseListSpreadsheet::MAX_EXPENSES.' expenses.');
        $e=static fn(mixed $v):string=>htmlspecialchars((string)$v,ENT_QUOTES|ENT_SUBSTITUTE,'UTF-8');
        $html='<html><head><meta charset="utf-8"><style>body{font-family:DejaVu Sans,sans-serif;font-size:9px;color:#15213a}h1{font-size:18px}table{width:100%;border-collapse:collapse}thead{display:table-header-group}td,th{border:1px solid #ddd;padding:4px;vertical-align:top}th{text-align:left;background:#eef2f7}.amount{text-align:right;white-space:nowrap}.detail{white-space:pre-wrap;overflow-wrap:break-word}</style></head><body><h1>Liste des dépenses</h1>';
        $f=$report['filters'];$html.='<p>'.$e($report['context']['company']).' — '.$e($report['context']['agency']).'<br>Généré (UTC) : '.$e($report['context']['generatedAt']).'<br>Jours inclus ('.$e($f['timezone']).') : '.$e($f['dateFrom']??'début').' — '.$e($f['dateTo']??'fin').'<br>Fournisseur ID : '.$e($f['supplierId']??'tous').' ; véhicule ID : '.$e($f['vehicleId']??'tous').' ; état paiement : '.$e($f['paymentStatus']).'<br>Catégorie : '.$e($f['category']??'toutes').' ; recherche littérale : '.$e($f['search']===''?'toutes':$f['search']).'<br>'.$e($report['meta']['total']).' dépense(s) — MAD</p>';
        $html.='<table><thead><tr><th>Dépense / source</th><th>Date (UTC)</th><th>Fournisseur ID / véhicule ID</th><th>État paiement</th><th>Montant</th><th>Payé</th><th>Restant</th><th>Coût exploitation</th><th>TVA récupérable</th></tr></thead><tbody>';
        foreach($report['data'] as $r)$html.='<tr><td>#'.$e($r['expenseId']).'<br>'.$e($r['source']==='transfer_bank_fee'?'Frais bancaires de transfert':'Dépense enregistrée').'</td><td>'.$e($r['incurredAt']).'</td><td>'.$e($r['supplierId']??'—').' / '.$e($r['vehicleId']??'—').'</td><td>'.$e($r['paymentStatus']).'</td><td class="amount">'.$e($r['amount']).'</td><td class="amount">'.$e($r['paidAmount']).'</td><td class="amount">'.$e($r['outstandingAmount']).'</td><td class="amount">'.$e($r['operatingCost']).'</td><td class="amount">'.$e($r['recoverableVatAmount']).'</td></tr>';
        $t=$report['totals'];$html.='</tbody></table><p>Totaux filtrés (MAD) : montant '.$e($t['expenseAmount']).' ; payé '.$e($t['paidAmount']).' ; restant '.$e($t['outstandingAmount']).' ; coût exploitation '.$e($t['operatingCost']).'.</p><h2>Détails complets</h2>';
        foreach($report['data'] as $r)$html.='<p class="detail"><strong>#'.$e($r['expenseId']).'</strong> — Fournisseur (nom enregistré) : '.$e($r['supplierName']??'—').' ; catégorie : '.$e($r['category']).' ; échéance : '.$e($r['dueDate']??'—').' ; archivée : '.($r['archived']?'Oui':'Non').'<br>'.$e($r['description']??'').'</p>';
        return $html.'<p>Montants et paiements enregistrés, distincts du coût d’exploitation. Aucun nouveau mouvement financier. Ce rapport ne constitue pas un reçu de paiement.</p></body></html>';
    }
    public function render(array $report): string
    {
        $html=$this->html($report);$options=new Options();$options->set('isRemoteEnabled',false);$options->set('isPhpEnabled',false);$options->set('isJavascriptEnabled',false);$options->set('isFontSubsettingEnabled',true);
        $pdf=new Dompdf($options);$pdf->loadHtml($html,'UTF-8');$pdf->setPaper('A4','landscape');$pdf->render();$bytes=$pdf->output();
        if(!str_starts_with($bytes,'%PDF-'))throw new \RuntimeException('Expense report generation failed.');
        return $bytes;
    }
}
