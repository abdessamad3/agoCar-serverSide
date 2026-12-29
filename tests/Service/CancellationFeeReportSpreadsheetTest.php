<?php
declare(strict_types=1);
namespace App\Tests\Service;
use App\Service\CancellationFeeReportSpreadsheet;
use PHPUnit\Framework\TestCase;
use Symfony\Component\HttpKernel\Exception\HttpException;
final class CancellationFeeReportSpreadsheetTest extends TestCase
{
    public function testNativeWorkbookKeepsScopeLiteralAndWideTotalsExact(): void
    {
        $report=['context'=>['company'=>'=HYPERLINK("https://invalid.example")','agency'=>'شركة & Agence','generatedAt'=>'2026-01-01T00:00:00+00:00'],'period'=>['mode'=>'local_days','timezone'=>'Africa/Casablanca','dateFrom'=>'2026-01-01','dateTo'=>null],'meta'=>['total'=>0],'data'=>[],'summary'=>['recognizedFeeIncome'=>'1234567890123456.78','retainedAdvanceIncome'=>'1.20','approvedDifferenceIncome'=>'1234567890123455.58','waivedDifferences'=>'20.00']];$document=new CancellationFeeReportSpreadsheet();$xml=$document->render($report);$dom=new \DOMDocument();$this->assertTrue($dom->loadXML($xml,LIBXML_NONET));$xp=new \DOMXPath($dom);$xp->registerNamespace('s','urn:schemas-microsoft-com:office:spreadsheet');$this->assertSame(0,$xp->query('//@s:Formula')->length);$this->assertSame('String',$xp->query('//s:Data[starts-with(text(),"=HYPERLINK")]')->item(0)->getAttributeNS('urn:schemas-microsoft-com:office:spreadsheet','Type'));$this->assertSame('String',$xp->query('//s:Data[text()="1234567890123456.78"]')->item(0)->getAttributeNS('urn:schemas-microsoft-com:office:spreadsheet','Type'));$this->assertStringContainsString('شركة &amp; Agence',$xml);$this->assertStringContainsString('Africa/Casablanca',$xml);$this->assertStringContainsString('ne constitue pas un reçu',$xml);
        $report['period']=['mode'=>'instants','from'=>'2026-01-01T00:00:00Z','to'=>'2026-02-01T00:00:00Z'];$xml=$document->render($report);$this->assertStringContainsString('Instant exclu',$xml);$this->assertStringContainsString('2026-02-01T00:00:00Z',$xml);
    }
    public function testOversizedReportStopsBeforeBuildingWorkbook(): void
    {
        $this->expectException(HttpException::class);(new CancellationFeeReportSpreadsheet())->render(['data'=>array_fill(0,101,[])]);
    }
}
