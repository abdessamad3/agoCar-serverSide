<?php
declare(strict_types=1);
namespace App\Service;
use Symfony\Component\HttpKernel\Exception\HttpException;

/** Native SpreadsheetML 2003; caller supplies bounded rows of values/money-column indexes. */
final class SpreadsheetXmlDocument
{
    private const NS='urn:schemas-microsoft-com:office:spreadsheet';
    public function render(string $sheetName,iterable $rows): string
    {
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
        $sheet->setAttributeNS(self::NS,'ss:Name',$sheetName);
        $table=$sheet->appendChild($xml->createElementNS(self::NS,'Table'));
        foreach($rows as [$values,$money]){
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
        }
        return $xml->saveXML();
    }
}
