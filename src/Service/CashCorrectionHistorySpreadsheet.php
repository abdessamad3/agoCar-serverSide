<?php
declare(strict_types=1);
namespace App\Service;

use Symfony\Component\HttpKernel\Exception\HttpException;

/** Native Excel XML (SpreadsheetML 2003), explicitly typed cells without formulas. */
final class CashCorrectionHistorySpreadsheet
{
    public const MAX_GROUPS=100;
    public function __construct(private SpreadsheetXmlDocument $document=new SpreadsheetXmlDocument()){}

    public function render(array $report): string
    {
        if(count($report['data'])>self::MAX_GROUPS)throw new HttpException(413,'Narrow the filters to export at most '.self::MAX_GROUPS.' correction groups.');
        $rows=[];$row=static function(array $values,array $money=[])use(&$rows):void{$rows[]=[$values,$money];};
        $row(['Historique des corrections de caisse']);
        $row(['Société',$report['context']['company'],'Agence',$report['context']['agency']]);
        $row(['Compte',$report['context']['account'],'ID',(string)$report['accountId']]);
        $row(['Généré (UTC)',$report['context']['generatedAt'],'Devise','MAD']);
        $f=$report['filters'];
        $row(['Période ('.$f['timezone'].')',$f['dateFrom']??'début',$f['dateTo']??'fin']);
        $row(['Effet',$f['effect'],'Règlement',$f['settlementId']??'tous','Utilisateur',$f['actorId']??'tous']);
        $row(['Motif contient',$f['search'],'Groupes',(string)$report['meta']['total']]);
        $row(['Correction','Règlement','Date (UTC)','Utilisateur','Effet','Correction paiements (MAD)','Reprise règlement (MAD)','Variation caisse (MAD)','Motif complet']);
        $labels=['reversed'=>'Reprise de règlement','related_zero'=>'Effet lié net nul','keep_settlement'=>'Règlement conservé'];
        foreach($report['data'] as $r)$row([$r['id'],$r['settlementId'],$r['recordedAt'],$r['actorUserId'],$labels[$r['effect']],$r['paymentAdjustment'],$r['settlementReversal'],$r['netCashAdjustment'],$r['reason']],[5,6,7]);
        $t=$report['totals'];$row(['Totaux filtrés','','','','',$t['paymentAdjustment'],$t['settlementReversal'],$t['netCashAdjustment']],[5,6,7]);
        $row(['Écritures de correction. Ce rapport ne constitue pas un reçu de paiement ou de remboursement.']);
        return $this->document->render('Corrections de caisse',$rows);
    }
}
