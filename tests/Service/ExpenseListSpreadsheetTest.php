<?php
declare(strict_types=1);
namespace App\Tests\Service;
use App\Service\ExpenseListSpreadsheet;
use PHPUnit\Framework\TestCase;
use Symfony\Component\HttpKernel\Exception\HttpException;
final class ExpenseListSpreadsheetTest extends TestCase
{
    public function testWorkbookPreservesLiteralFiltersAndExactWideTotals(): void
    {
        $r=['context'=>['company'=>'شركة & Company','agency'=>'Agency','generatedAt'=>'2026-01-01T00:00:00Z'],'filters'=>['timezone'=>'Africa/Casablanca','dateFrom'=>null,'dateTo'=>null,'supplierId'=>null,'vehicleId'=>null,'paymentStatus'=>'all','category'=>null,'search'=>'=HYPERLINK("https://invalid.example")'],'meta'=>['total'=>0],'data'=>[],'totals'=>['expenseAmount'=>'1234567890123456.78','paidAmount'=>'0.00','outstandingAmount'=>'1234567890123456.78','operatingCost'=>'1234567890123456.78']];$xml=(new ExpenseListSpreadsheet())->render($r);$dom=new \DOMDocument();$this->assertTrue($dom->loadXML($xml,LIBXML_NONET));$xp=new \DOMXPath($dom);$xp->registerNamespace('s','urn:schemas-microsoft-com:office:spreadsheet');$this->assertSame(0,$xp->query('//@s:Formula')->length);$this->assertSame('String',$xp->query('//s:Data[starts-with(text(),"=HYPERLINK")]')->item(0)->getAttributeNS('urn:schemas-microsoft-com:office:spreadsheet','Type'));$this->assertSame('String',$xp->query('//s:Data[text()="1234567890123456.78"]')->item(0)->getAttributeNS('urn:schemas-microsoft-com:office:spreadsheet','Type'));$this->assertStringContainsString('شركة &amp; Company',$xml);$this->assertStringContainsString('ne constitue pas un reçu',$xml);
    }
    public function testOversizedListIsRejectedBeforeEncoding(): void
    {
        $this->expectException(HttpException::class);(new ExpenseListSpreadsheet())->render(['data'=>array_fill(0,101,[])]);
    }
}
