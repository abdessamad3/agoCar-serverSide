<?php
declare(strict_types=1);
namespace App\Service;
use Symfony\Component\HttpKernel\Exception\HttpException;

final class CancellationFeeReportSpreadsheet
{
    public function __construct(private SpreadsheetXmlDocument $document=new SpreadsheetXmlDocument()){}
    public function render(array $report): string
    {
        if(count($report['data'])>CancellationFeeReportDocument::MAX_EVENTS)throw new HttpException(413,'Narrow the filters to export at most '.CancellationFeeReportDocument::MAX_EVENTS.' fee events.');
        $rows=[];$row=static function(array $values,array $money=[])use(&$rows):void{$rows[]=[$values,$money];};
        $row(['Rapport des frais d’annulation']);
        $row(['Société',$report['context']['company'],'Agence',$report['context']['agency']]);
        $row(['Généré (UTC)',$report['context']['generatedAt'],'Devise','MAD']);
        $p=$report['period'];
        if($p['mode']==='local_days')$row(['Jours inclus ('.$p['timezone'].')',$p['dateFrom']??'début',$p['dateTo']??'fin']);
        elseif($p['mode']==='instants')$row(['Instant inclus',$p['from'],'Instant exclu',$p['to']]);
        else $row(['Toutes les dates']);
        $row(['Événements',(string)$report['meta']['total']]);
        $row(['Événement','Nature','Date (UTC)','Réservation','Annulation','Décision','Client','Véhicule','Revenu reconnu (MAD)','Montant abandonné (MAD)']);
        $labels=['retained_credit'=>'Crédit retenu','retained_advance'=>'Avance conservée','fee_approved'=>'Différence approuvée','fee_waived'=>'Différence abandonnée'];
        foreach($report['data'] as $r)$row([$r['id'],$labels[$r['type']],$r['recognizedAt'],$r['reservationId'],$r['cancellationId'],$r['decisionId']??'—',$r['clientId'],$r['vehicleId'],$r['feeIncome'],$r['waivedAmount']],[8,9]);
        $s=$report['summary'];$row(['Totaux filtrés','','','','','','','',$s['recognizedFeeIncome'],$s['waivedDifferences']],[8,9]);
        $row(['Avances conservées',$s['retainedAdvanceIncome']],[1]);
        $row(['Crédit retenu',$s['retainedCreditIncome']??'0.00'],[1]);
        $row(['Différences approuvées',$s['approvedDifferenceIncome']],[1]);
        $row(['Différences abandonnées',$s['waivedDifferences']],[1]);
        $row(['Reconnaissance de frais, distincte des encaissements et du revenu de location. Aucun nouveau mouvement de trésorerie. Ce rapport ne constitue pas un reçu de paiement ou de remboursement.']);
        return $this->document->render('Frais d’annulation',$rows);
    }
}
