<?php
declare(strict_types=1);
namespace App\Tests\Service;
use App\Service\ScopedTableDocument;
use PHPUnit\Framework\TestCase;
use Symfony\Component\HttpKernel\Exception\HttpException;
final class ScopedTableDocumentTest extends TestCase
{
    public function testUntrustedTextIsLiteralAndLongDetailsAreOutsideTable(): void
    {
        $d=new ScopedTableDocument();$text=str_repeat('Original <img src="https://invalid.example"> & reason ',20);$r=['title'=>'<script>title</script>','sheet'=>'Test','context'=>['company'=>'=1+1','agency'=>'Agence','generatedAt'=>'2026-01-01T00:00:00Z'],'filters'=>['search'=>'<b>filter</b>'],'headers'=>['ID','Montant'],'rows'=>[['=HYPERLINK("x")','1234567890123456.78']],'moneyColumns'=>[1],'details'=>[['#1',$text]]];$html=$d->html($r);$this->assertStringNotContainsString('<script>',$html);$this->assertStringNotContainsString('<img src=',$html);$dom=new \DOMDocument();$dom->loadHTML('<?xml encoding="UTF-8">'.$html);$xp=new \DOMXPath($dom);$this->assertSame(0,$xp->query('//table//p[@class="detail"]')->length);$this->assertStringContainsString($text,$xp->query('//p[@class="detail"]')->item(0)->textContent);$xml=$d->render($r,'excel');$this->assertTrue($dom->loadXML($xml,LIBXML_NONET));$xp=new \DOMXPath($dom);$xp->registerNamespace('s','urn:schemas-microsoft-com:office:spreadsheet');$this->assertSame(0,$xp->query('//@s:Formula')->length);$this->assertStringContainsString('1234567890123456.78',$dom->textContent);
    }
    public function testLargeExportIsRejected(): void{$this->expectException(HttpException::class);(new ScopedTableDocument())->render(['rows'=>array_fill(0,101,[])],'pdf');}
}
