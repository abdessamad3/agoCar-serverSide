<?php
declare(strict_types=1);
namespace App\Tests\Service;
use App\Service\CashCorrectionHistoryDocument;
use PHPUnit\Framework\TestCase;
use Symfony\Component\HttpKernel\Exception\HttpException;
final class CashCorrectionHistoryDocumentTest extends TestCase
{
    public function testOversizedSynchronousReportStopsBeforeRendering(): void
    {
        $document=new CashCorrectionHistoryDocument();$this->expectException(HttpException::class);$document->render(['data'=>array_fill(0,CashCorrectionHistoryDocument::MAX_GROUPS+1,[])]);
    }
    public function testLongReasonsRemainCompleteOutsideTableCells(): void
    {
        $reason=str_repeat('Reviewed original receipt. ',35);$report=['accountId'=>1,'context'=>['company'=>'Company','agency'=>'Agency','account'=>'Cash','generatedAt'=>'2026-01-01T00:00:00+00:00'],'filters'=>['effect'=>'all','settlementId'=>null,'actorId'=>null,'search'=>'','dateFrom'=>null,'dateTo'=>null,'timezone'=>'UTC'],'meta'=>['total'=>1],'totals'=>['paymentAdjustment'=>'-1.00','settlementReversal'=>'1.00','netCashAdjustment'=>'0.00'],'data'=>[['id'=>1,'settlementId'=>1,'recordedAt'=>'2026-01-01T00:00:00+00:00','actorUserId'=>1,'effect'=>'reversed','paymentAdjustment'=>'-1.00','settlementReversal'=>'1.00','netCashAdjustment'=>'0.00','reason'=>$reason]]];$dom=new \DOMDocument();$dom->loadHTML((new CashCorrectionHistoryDocument())->html($report));$xpath=new \DOMXPath($dom);$this->assertSame(0,$xpath->query('//table//p[@class="reason"]')->length);$this->assertSame(1,$xpath->query('//p[@class="reason"]')->length);$this->assertStringContainsString($reason,$xpath->query('//p[@class="reason"]')->item(0)->textContent);
    }
}
