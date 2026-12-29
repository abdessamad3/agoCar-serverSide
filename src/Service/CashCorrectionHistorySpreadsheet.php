<?php
declare(strict_types=1);
namespace App\Service;

use Symfony\Component\HttpKernel\Exception\HttpException;

/** Native Excel XML (SpreadsheetML 2003), explicitly typed cells without formulas. */
final class CashCorrectionHistorySpreadsheet
{
    public const MAX_GROUPS=100;
    private const NS='urn:schemas-microsoft-com:office:spreadsheet';

    public function render(array $report): string
    {
        if(count($report['data'])>self::MAX_GROUPS)throw new HttpException(413,'Narrow the filters to export at most '.self::MAX_GROUPS.' correction groups.');
        $xml=new \DOMDocument('1.0','UTF-8');
        $xml->appendChild($xml->createProcessingInstruction('mso-application','progid="Excel.Sheet"'));
        $book=$xml->appendChild($xml->createElementNS(self::NS,'Workbook'));
        $book->setAttributeNS('http://www.w3.org/2000/xmlns/','xmlns:ss',self::NS);
        $styles=$book->appendChild($xml->createElementNS(self::NS,'Styles'));
        $style=$styles->appendChild($xml->createElementNS(self::NS,'Style'));
        $style->setAttributeNS(self::NS,'ss:ID','Money');
        $format=$style->appendChild($xml->createElementNS(self::NS,'NumberFormat'));
        $format->setAttributeNS(self::NS,'ss:Format','0.00');
        $sheet=$book->appendChild($xml->createElementNS(self::NS,'Worksheet'));
        $sheet->setAttributeNS(self::NS,'ss:Name','Corrections de caisse');
        $table=$sheet->appendChild($xml->createElementNS(self::NS,'Table'));
        $row=function(array $values,array $money=[])use($xml,$table):void{
            $r=$table->appendChild($xml->createElementNS(self::NS,'Row'));
            foreach($values as $i=>$value){
                $text=mb_convert_encoding((string)$value,'UTF-8','UTF-8');
                if(mb_strlen($text)>32767)throw new HttpException(413,'A report cell exceeds the Excel text limit; narrow the filters.');
                $text=preg_replace('/[^\x{9}\x{A}\x{D}\x{20}-\x{D7FF}\x{E000}-\x{FFFD}\x{10000}-\x{10FFFF}]/u','',$text);
                $cell=$r->appendChild($xml->createElementNS(self::NS,'Cell'));
                // Preserve amounts beyond Excel's 15-digit precision as exact text.
                $numeric=in_array($i,$money,true)&&preg_match('/\A-?[0-9]+\.[0-9]{2}\z/',$text)&&strlen(str_replace(['-','.'],'',$text))<=15;
                if($numeric)$cell->setAttributeNS(self::NS,'ss:StyleID','Money');
                $data=$cell->appendChild($xml->createElementNS(self::NS,'Data'));
                $data->setAttributeNS(self::NS,'ss:Type',$numeric?'Number':'String');
                $data->appendChild($xml->createTextNode($text));
            }
        };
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
        return $xml->saveXML();
    }
}
