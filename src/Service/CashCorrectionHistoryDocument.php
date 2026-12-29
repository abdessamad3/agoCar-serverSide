<?php
declare(strict_types=1);
namespace App\Service;
use Dompdf\{Dompdf,Options};
use Symfony\Component\HttpKernel\Exception\HttpException;

/** Read-only report of the already scoped/reconciled export; no remote assets or saved files. */
final class CashCorrectionHistoryDocument
{
    public const MAX_GROUPS=100;
    public function html(array $report): string
    {
        if(count($report['data'])>self::MAX_GROUPS)throw new HttpException(413,'Narrow the filters to export at most '.self::MAX_GROUPS.' correction groups.');
        $e=static fn(mixed $value):string=>htmlspecialchars((string)$value,ENT_QUOTES|ENT_SUBSTITUTE,'UTF-8');
        $labels=['reversed'=>'Reprise de règlement','related_zero'=>'Effet lié net nul','keep_settlement'=>'Règlement conservé'];
        $html='<html><head><meta charset="utf-8"><style>body{font-family:DejaVu Sans,sans-serif;font-size:9px;color:#15213a}h1{font-size:18px}table{width:100%;border-collapse:collapse}thead{display:table-header-group}td,th{border:1px solid #ddd;padding:5px;vertical-align:top}th{text-align:left;background:#eef2f7}.amount{text-align:right;white-space:nowrap}.reason{white-space:pre-wrap;overflow-wrap:break-word}</style></head><body><h1>Historique des corrections de caisse</h1>';
        $html.='<p>'.$e($report['context']['company']).' — '.$e($report['context']['agency']).'<br>Compte '.$e($report['context']['account']).' (#'.$e($report['accountId']).')<br>Généré le '.$e($report['context']['generatedAt']).'</p>';
        $html.='<p>Période ('.$e($report['filters']['timezone']).') : '.$e($report['filters']['dateFrom']??'début').' — '.$e($report['filters']['dateTo']??'fin').'</p>';
        $html.='<p>Filtres : '.$e($report['filters']['effect']==='all'?'Tous les effets':$labels[$report['filters']['effect']]).' ; règlement '.$e($report['filters']['settlementId']??'tous').' ; utilisateur '.$e($report['filters']['actorId']??'tous').' ; motif contient : '.$e($report['filters']['search']===''?'tous':$report['filters']['search']).'.<br>'.$e($report['meta']['total']).' groupe(s) — MAD</p><table><thead><tr><th>Correction / règlement</th><th>Date (UTC) / utilisateur</th><th>Effet sur le règlement</th><th>Correction des paiements</th><th>Reprise du règlement</th><th>Variation de caisse</th></tr></thead><tbody>';
        foreach($report['data'] as $row)$html.='<tr><td>'.$e($row['id']).' / '.$e($row['settlementId']).'</td><td>'.$e($row['recordedAt']).'<br>#'.$e($row['actorUserId']).'</td><td>'.$e($labels[$row['effect']]).'</td><td class="amount">'.$e($row['paymentAdjustment']).'</td><td class="amount">'.$e($row['settlementReversal']).'</td><td class="amount">'.$e($row['netCashAdjustment']).'</td></tr>';
        $html.='</tbody></table><p>Totaux de tous les groupes filtrés : correction des paiements '.$e($report['totals']['paymentAdjustment']).' MAD ; reprise du règlement '.$e($report['totals']['settlementReversal']).' MAD ; variation de caisse '.$e($report['totals']['netCashAdjustment']).' MAD.</p><h2>Motifs complets</h2>';
        foreach($report['data'] as $row)$html.='<p class="reason"><strong>#'.$e($row['id']).' :</strong> '.$e($row['reason']).'</p>';
        $html.='<p>Écritures de correction. Ce rapport ne constitue pas un reçu de paiement ou de remboursement.</p></body></html>';
        return $html;
    }
    public function render(array $report): string
    {
        $html=$this->html($report);$options=new Options();$options->set('isRemoteEnabled',false);$options->set('isPhpEnabled',false);$options->set('isJavascriptEnabled',false);$options->set('isFontSubsettingEnabled',true);
        $pdf=new Dompdf($options);$pdf->loadHtml($html,'UTF-8');$pdf->setPaper('A4','landscape');$pdf->render();$bytes=$pdf->output();
        if(!str_starts_with($bytes,'%PDF-'))throw new \RuntimeException('Cash correction report generation failed.');
        return $bytes;
    }
}
