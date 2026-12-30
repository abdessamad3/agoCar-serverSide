<?php
declare(strict_types=1);
namespace App\Service;
use Dompdf\{Dompdf,Options};
use Symfony\Component\HttpKernel\Exception\HttpException;

final class CancellationFeeReportDocument
{
    public const MAX_EVENTS=100;
    public function html(array $report): string
    {
        if(count($report['data'])>self::MAX_EVENTS)throw new HttpException(413,'Narrow the filters to export at most '.self::MAX_EVENTS.' fee events.');
        $e=static fn(mixed $v):string=>htmlspecialchars((string)$v,ENT_QUOTES|ENT_SUBSTITUTE,'UTF-8');
        $p=$report['period'];$period=match($p['mode']){
            'local_days'=>'Jours locaux ('.$p['timezone'].') : '.($p['dateFrom']??'début').' — '.($p['dateTo']??'fin').' (jours inclus)',
            'instants'=>'Instants : '.$p['from'].' (inclus) — '.$p['to'].' (exclu)',
            default=>'Toutes les dates',
        };
        $html='<html><head><meta charset="utf-8"><style>body{font-family:DejaVu Sans,sans-serif;font-size:9px;color:#15213a}h1{font-size:18px}table{width:100%;border-collapse:collapse}thead{display:table-header-group}td,th{border:1px solid #ddd;padding:5px}th{text-align:left;background:#eef2f7}.amount{text-align:right;white-space:nowrap}</style></head><body><h1>Rapport des frais d’annulation</h1>';
        $html.='<p>'.$e($report['context']['company']).' — '.$e($report['context']['agency']).'<br>Généré (UTC) : '.$e($report['context']['generatedAt']).'<br>'.$e($period).'<br>'.$e($report['meta']['total']).' événement(s) — MAD</p>';
        $html.='<table><thead><tr><th>Événement / nature</th><th>Date (UTC)</th><th>Réservation / annulation / décision</th><th>Client / véhicule</th><th>Revenu reconnu (MAD)</th><th>Montant abandonné (MAD)</th></tr></thead><tbody>';
        $labels=['retained_credit'=>'Crédit retenu','retained_advance'=>'Avance conservée','fee_approved'=>'Différence approuvée','fee_waived'=>'Différence abandonnée'];
        foreach($report['data'] as $r)$html.='<tr><td>'.$e($r['id']).'<br>'.$e($labels[$r['type']]).'</td><td>'.$e($r['recognizedAt']).'</td><td>'.$e($r['reservationId']).' / '.$e($r['cancellationId']).' / '.$e($r['decisionId']??'—').'</td><td>'.$e($r['clientId']).' / '.$e($r['vehicleId']).'</td><td class="amount">'.$e($r['feeIncome']).'</td><td class="amount">'.$e($r['waivedAmount']).'</td></tr>';
        $t=$report['summary'];$html.='</tbody></table><p>Totaux filtrés (MAD) : revenu reconnu '.$e($t['recognizedFeeIncome']).' ; avances conservées '.$e($t['retainedAdvanceIncome']).' ; crédit retenu '.$e($t['retainedCreditIncome']??'0.00').' ; différences approuvées '.$e($t['approvedDifferenceIncome']).' ; différences abandonnées '.$e($t['waivedDifferences']).'.</p>';
        return $html.'<p>Reconnaissance de frais, distincte des encaissements et du revenu de location. Aucun nouveau mouvement de trésorerie. Ce rapport ne constitue pas un reçu de paiement ou de remboursement.</p></body></html>';
    }
    public function render(array $report): string
    {
        $html=$this->html($report);$options=new Options();$options->set('isRemoteEnabled',false);$options->set('isPhpEnabled',false);$options->set('isJavascriptEnabled',false);$options->set('isFontSubsettingEnabled',true);
        $pdf=new Dompdf($options);$pdf->loadHtml($html,'UTF-8');$pdf->setPaper('A4','landscape');$pdf->render();$bytes=$pdf->output();
        if(!str_starts_with($bytes,'%PDF-'))throw new \RuntimeException('Cancellation fee report generation failed.');
        return $bytes;
    }
}
