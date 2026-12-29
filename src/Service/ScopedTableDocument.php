<?php
declare(strict_types=1);
namespace App\Service;
use Dompdf\{Dompdf,Options};
use Symfony\Component\HttpKernel\Exception\HttpException;

/** Internal rendering of a preauthorized bounded table, never a data source. */
final class ScopedTableDocument
{
    public const MAX_ROWS=100;
    public function __construct(private SpreadsheetXmlDocument $xml=new SpreadsheetXmlDocument()){}
    private function check(array $r): void{if(count($r['rows'])>self::MAX_ROWS)throw new HttpException(413,'Narrow filters to export at most 100 rows.');}
    public function html(array $r): string
    {
        $this->check($r);$e=static fn(mixed $v):string=>htmlspecialchars((string)$v,ENT_QUOTES|ENT_SUBSTITUTE,'UTF-8');
        $html='<html><head><meta charset="utf-8"><style>body{font-family:DejaVu Sans,sans-serif;font-size:9px}table{width:100%;border-collapse:collapse}td,th{border:1px solid #ddd;padding:4px}thead{display:table-header-group}.detail{white-space:pre-wrap;overflow-wrap:break-word}</style></head><body><h1>'.$e($r['title']).'</h1><p>'.$e($r['context']['company']).' — '.$e($r['context']['agency']).'<br>Généré (UTC) : '.$e($r['context']['generatedAt']).'<br>'.$e(json_encode($r['filters'],JSON_UNESCAPED_UNICODE|JSON_UNESCAPED_SLASHES)).'<br>'.count($r['rows']).' ligne(s) — MAD</p><table><thead><tr>';
        foreach($r['headers'] as $v)$html.='<th>'.$e($v).'</th>';$html.='</tr></thead><tbody>';
        foreach($r['rows'] as $row){$html.='<tr>';foreach($row as $v)$html.='<td>'.$e($v).'</td>';$html.='</tr>';}$html.='</tbody></table>';
        foreach($r['details']??[] as $d)$html.='<p class="detail"><strong>'.$e($d[0]).'</strong><br>'.$e($d[1]).'</p>';
        return $html.'<p>Rapport de consultation. Aucun nouveau mouvement financier. Ce document ne constitue pas un reçu de paiement ou de remboursement.</p></body></html>';
    }
    public function render(array $r,string $format): string
    {
        $this->check($r);
        if($format==='excel'){
            $rows=[[[$r['title']],[]],[['Société',$r['context']['company'],'Agence',$r['context']['agency']],[]],[['Généré (UTC)',$r['context']['generatedAt'],'Devise','MAD'],[]],[['Filtres',json_encode($r['filters'],JSON_UNESCAPED_UNICODE|JSON_UNESCAPED_SLASHES)],[]],[$r['headers'],[]]];
            foreach($r['rows'] as $row)$rows[]=[$row,$r['moneyColumns']??[]];foreach($r['details']??[] as $d)$rows[]=[$d,[]];return $this->xml->render($r['sheet'],$rows);
        }
        if($format!=='pdf')throw new \InvalidArgumentException('Unsupported internal report format.');
        $html=$this->html($r);$o=new Options();$o->set('isRemoteEnabled',false);$o->set('isPhpEnabled',false);$o->set('isJavascriptEnabled',false);$o->set('isFontSubsettingEnabled',true);$pdf=new Dompdf($o);$pdf->loadHtml($html,'UTF-8');$pdf->setPaper('A4','landscape');$pdf->render();$bytes=$pdf->output();if(!str_starts_with($bytes,'%PDF-'))throw new \RuntimeException('Report generation failed.');return $bytes;
    }
}
