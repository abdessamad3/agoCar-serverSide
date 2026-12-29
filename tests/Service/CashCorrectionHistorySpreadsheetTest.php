<?php
declare(strict_types=1);
namespace App\Tests\Service;
use App\Service\CashCorrectionHistorySpreadsheet;
use PHPUnit\Framework\TestCase;
use Symfony\Component\HttpKernel\Exception\HttpException;
final class CashCorrectionHistorySpreadsheetTest extends TestCase
{
    private function report(): array
    {
        return ['accountId'=>1,'context'=>['company'=>'شركة & Company','agency'=>'Agency','account'=>'Cash','generatedAt'=>'2026-01-01T00:00:00+00:00'],'filters'=>['effect'=>'all','settlementId'=>null,'actorId'=>null,'search'=>'=HYPERLINK("https://example.invalid")','dateFrom'=>'2026-01-01','dateTo'=>null,'timezone'=>'Africa/Casablanca'],'meta'=>['total'=>1],'totals'=>['paymentAdjustment'=>'-1.20','settlementReversal'=>'1.20','netCashAdjustment'=>'0.00'],'data'=>[['id'=>1,'settlementId'=>2,'recordedAt'=>'2026-01-01T00:00:00+00:00','actorUserId'=>3,'effect'=>'reversed','paymentAdjustment'=>'-1.20','settlementReversal'=>'1.20','netCashAdjustment'=>'0.00','reason'=>"=1+1\n<b>& original\x01"]]];
    }
    public function testNativeExcelXmlKeepsTextLiteralAndMoneyNumericWithoutFormulas(): void
    {
        $xml=(new CashCorrectionHistorySpreadsheet())->render($this->report());$dom=new \DOMDocument();$this->assertTrue($dom->loadXML($xml,LIBXML_NONET));$xp=new \DOMXPath($dom);$xp->registerNamespace('s','urn:schemas-microsoft-com:office:spreadsheet');$this->assertSame(0,$xp->query('//@s:Formula')->length);$this->assertSame("=1+1\n<b>& original",$xp->query('//s:Data[starts-with(text(),"=1+1")]')->item(0)->textContent);$this->assertSame('String',$xp->query('//s:Data[starts-with(text(),"=1+1")]')->item(0)->getAttributeNS('urn:schemas-microsoft-com:office:spreadsheet','Type'));$this->assertSame(6,$xp->query('//s:Data[@s:Type="Number"]')->length);$this->assertStringContainsString('شركة &amp; Company',$xml);$this->assertStringContainsString('Africa/Casablanca',$xml);$this->assertStringContainsString('2026-01-01',$xml);$this->assertStringNotContainsString('<b>',$xml);$this->assertStringNotContainsString('<!DOCTYPE',$xml);
    }
    public function testWideTotalsAreExactTextBeyondExcelPrecision(): void
    {
        $r=$this->report();$r['totals']['paymentAdjustment']='1234567890123456.78';$dom=new \DOMDocument();$dom->loadXML((new CashCorrectionHistorySpreadsheet())->render($r));$xp=new \DOMXPath($dom);$xp->registerNamespace('s','urn:schemas-microsoft-com:office:spreadsheet');$cell=$xp->query('//s:Data[text()="1234567890123456.78"]')->item(0);$this->assertSame('String',$cell->getAttributeNS('urn:schemas-microsoft-com:office:spreadsheet','Type'));
    }
    public function testOversizedReportIsRejectedBeforeBuildingXml(): void
    {
        $this->expectException(HttpException::class);(new CashCorrectionHistorySpreadsheet())->render(['data'=>array_fill(0,101,[])]);
    }
    public function testOversizedTextIsRejectedWithoutSilentTruncation(): void
    {
        $r=$this->report();$r['data'][0]['reason']=str_repeat('x',32768);$this->expectException(HttpException::class);(new CashCorrectionHistorySpreadsheet())->render($r);
    }
}
